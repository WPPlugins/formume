<?php
/**
 * Form JSON v2: cleans everything the builder sends before it is stored (BUILD.md §4).
 *
 * @package Formume
 */

namespace Formume\Forms;

use Formume\Fields\Types;

defined( 'ABSPATH' ) || exit;

/**
 * Pure logic, covered by the self-checks.
 */
final class Schema {

	const VERSION    = 2;
	const MAX_FIELDS = 200;
	const MAX_STEPS  = 20;
	const MAX_RULES  = 100;
	const OPS        = array( 'is', 'is_not', 'contains', 'starts_with', 'empty', 'not_empty', 'gt', 'lt', 'checked' );

	/**
	 * A new, empty form.
	 *
	 * @return array
	 */
	public static function blank() {
		return self::clean( array() );
	}

	/**
	 * Cleans a whole form. Unknown keys are dropped; missing parts get their defaults.
	 *
	 * @param mixed $raw Form as sent by the builder.
	 * @return array
	 */
	public static function clean( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();

		$steps = array();
		foreach ( isset( $raw['steps'] ) && is_array( $raw['steps'] ) ? $raw['steps'] : array() as $s ) {
			if ( count( $steps ) >= self::MAX_STEPS || ! is_array( $s ) || ! isset( $s['id'] ) || ! preg_match( '/^s_[a-z0-9_]{1,40}$/', (string) $s['id'] ) || isset( $steps[ $s['id'] ] ) ) {
				continue;
			}
			$steps[ $s['id'] ] = array(
				'id'    => (string) $s['id'],
				'title' => Types::text( $s, 'title', 120 ),
			);
		}
		if ( ! $steps ) {
			$steps['s_1'] = array(
				'id'    => 's_1',
				'title' => '',
			);
		}
		$first = array_keys( $steps )[0];

		$fields = array();
		foreach ( isset( $raw['fields'] ) && is_array( $raw['fields'] ) ? $raw['fields'] : array() as $f ) {
			if ( count( $fields ) >= self::MAX_FIELDS ) {
				break;
			}
			$f = Types::clean_field( $f );
			if ( null === $f || isset( $fields[ $f['id'] ] ) ) {
				continue;
			}
			if ( ! isset( $steps[ $f['step'] ] ) ) {
				$f['step'] = $first;
			}
			$fields[ $f['id'] ] = $f;
		}

		$rules = array();
		foreach ( isset( $raw['rules'] ) && is_array( $raw['rules'] ) ? $raw['rules'] : array() as $r ) {
			if ( count( $rules ) >= self::MAX_RULES ) {
				break;
			}
			$r = self::rule( $r, $fields, $steps );
			if ( null !== $r && ! isset( $rules[ $r['id'] ] ) ) {
				$rules[ $r['id'] ] = $r;
			}
		}

		return array(
			'version' => self::VERSION,
			'steps'   => array_values( $steps ),
			'fields'  => array_values( $fields ),
			'rules'   => array_values( $rules ),
			'design'  => self::design( isset( $raw['design'] ) ? $raw['design'] : array() ),
			'after'   => self::after( isset( $raw['after'] ) ? $raw['after'] : array(), $fields ),
			'emails'  => self::emails( isset( $raw['emails'] ) ? $raw['emails'] : array(), $fields ),
			'options' => self::options( isset( $raw['options'] ) ? $raw['options'] : array() ),
		);
	}

	/**
	 * One rule: a target, show or hide, and a condition tree one level deep.
	 *
	 * @param mixed $r      Rule.
	 * @param array $fields Cleaned fields by id.
	 * @param array $steps  Cleaned steps by id.
	 * @return array|null
	 */
	private static function rule( $r, array $fields, array $steps ) {
		if ( ! is_array( $r ) || ! isset( $r['id'] ) || ! preg_match( '/^r_[a-z0-9_]{1,40}$/', (string) $r['id'] ) ) {
			return null;
		}
		$t    = isset( $r['target'] ) && is_array( $r['target'] ) ? $r['target'] : array();
		$kind = isset( $t['kind'] ) ? (string) $t['kind'] : '';
		$tid  = isset( $t['id'] ) ? (string) $t['id'] : '';
		$ok   = ( 'field' === $kind && isset( $fields[ $tid ] ) ) || ( 'step' === $kind && isset( $steps[ $tid ] ) ) || 'submit' === $kind;
		$when = self::group( isset( $r['when'] ) ? $r['when'] : null, $fields, 1 );
		if ( ! $ok || null === $when ) {
			return null;
		}
		return array(
			'id'     => (string) $r['id'],
			'target' => array(
				'kind' => $kind,
				'id'   => 'submit' === $kind ? '' : $tid,
			),
			'action' => isset( $r['action'] ) && 'hide' === $r['action'] ? 'hide' : 'show',
			'when'   => $when,
		);
	}

	/**
	 * A condition group: match all/any of its items. Items are conditions, or (one level down) groups.
	 *
	 * @param mixed $g      Group.
	 * @param array $fields Cleaned fields by id.
	 * @param int   $depth  1 for the outer group, 2 for a nested one.
	 * @return array|null
	 */
	private static function group( $g, array $fields, $depth ) {
		if ( ! is_array( $g ) || ! isset( $g['items'] ) || ! is_array( $g['items'] ) ) {
			return null;
		}
		$items = array();
		foreach ( $g['items'] as $item ) {
			if ( ! is_array( $item ) || count( $items ) >= 20 ) {
				continue;
			}
			if ( isset( $item['items'] ) ) {
				$sub = 1 === $depth ? self::group( $item, $fields, 2 ) : null;
				if ( null !== $sub ) {
					$items[] = $sub;
				}
				continue;
			}
			$field = isset( $item['field'] ) ? (string) $item['field'] : '';
			$op    = isset( $item['op'] ) ? (string) $item['op'] : '';
			if ( ! isset( $fields[ $field ] ) || ! in_array( $op, self::OPS, true ) ) {
				continue;
			}
			$items[] = array(
				'field' => $field,
				'op'    => $op,
				'value' => Types::text( $item, 'value', 200 ),
			);
		}
		if ( ! $items ) {
			return null;
		}
		return array(
			'match' => isset( $g['match'] ) && 'any' === $g['match'] ? 'any' : 'all',
			'items' => $items,
		);
	}

	/**
	 * The form's look.
	 *
	 * @param mixed $d Design settings.
	 * @return array
	 */
	private static function design( $d ) {
		$d       = is_array( $d ) ? $d : array();
		$accent  = isset( $d['accent'] ) && preg_match( '/^#[0-9a-f]{6}$/i', (string) $d['accent'] ) ? strtolower( $d['accent'] ) : '';
		$spacing = isset( $d['spacing'] ) ? (string) $d['spacing'] : 'comfortable';
		$theme   = isset( $d['theme'] ) ? (string) $d['theme'] : 'light';
		return array(
			'accent'     => $accent,
			'radius'     => isset( $d['radius'] ) && is_numeric( $d['radius'] ) ? max( 0, min( 24, (int) $d['radius'] ) ) : 12,
			'spacing'    => in_array( $spacing, array( 'compact', 'comfortable', 'roomy' ), true ) ? $spacing : 'comfortable',
			'theme'      => in_array( $theme, array( 'light', 'dark', 'auto' ), true ) ? $theme : 'light',
			'fullButton' => ! empty( $d['fullButton'] ),
			'themeFont'  => ! isset( $d['themeFont'] ) || ! empty( $d['themeFont'] ),
		);
	}

	/**
	 * What happens after a visitor sends the form.
	 *
	 * @param mixed $a      After-submit settings.
	 * @param array $fields Cleaned fields by id.
	 * @return array
	 */
	private static function after( $a, array $fields ) {
		$a       = is_array( $a ) ? $a : array();
		$message = isset( $a['message'] ) && is_scalar( $a['message'] ) ? self::rich( $a['message'] ) : '';
		$by      = array();
		// A different message by answer: the same all/any condition group as an email condition (first match wins).
		foreach ( isset( $a['byAnswer'] ) && is_array( $a['byAnswer'] ) ? $a['byAnswer'] : array() as $b ) {
			$when = is_array( $b ) && isset( $b['when'] ) ? self::group( $b['when'], $fields, 1 ) : null;
			if ( null !== $when && count( $by ) < 10 ) {
				$by[] = array(
					'when'    => $when,
					'message' => isset( $b['message'] ) && is_scalar( $b['message'] ) ? self::rich( $b['message'] ) : '',
				);
			}
		}
		$url = isset( $a['url'] ) && is_scalar( $a['url'] ) && preg_match( '#^https?://#i', (string) $a['url'] ) ? esc_url_raw( (string) $a['url'] ) : '';
		return array(
			'type'     => isset( $a['type'] ) && 'redirect' === $a['type'] && '' !== $url ? 'redirect' : 'message',
			'message'  => '' !== $message ? $message : __( 'Thanks! We got your message.', 'formume' ),
			'url'      => $url,
			'byAnswer' => $by,
		);
	}

	/**
	 * Notification emails and the auto-reply.
	 *
	 * @param mixed $e      Email settings.
	 * @param array $fields Cleaned fields by id.
	 * @return array
	 */
	private static function emails( $e, array $fields ) {
		$e      = is_array( $e ) ? $e : array();
		$notify = array();
		$list   = isset( $e['notify'] ) && is_array( $e['notify'] ) ? $e['notify'] : array(
			array(
				'id'      => 'n_1',
				'to'      => '{admin_email}',
				'subject' => __( 'New entry: {form}', 'formume' ),
				'body'    => '{all_fields}',
			),
		);
		foreach ( $list as $n ) {
			if ( count( $notify ) >= 10 || ! is_array( $n ) || ! isset( $n['id'] ) || ! preg_match( '/^n_[a-z0-9_]{1,40}$/', (string) $n['id'] ) ) {
				continue;
			}
			$notify[] = array(
				'id'      => (string) $n['id'],
				'to'      => Types::text( $n, 'to', 500 ),
				'subject' => Types::text( $n, 'subject', 200 ),
				'body'    => isset( $n['body'] ) && is_scalar( $n['body'] ) ? substr( sanitize_textarea_field( (string) $n['body'] ), 0, 5000 ) : '',
				// Optional condition: the same all/any group as a rule's "when" (fields that no longer exist drop out).
				'when'    => isset( $n['when'] ) ? self::group( $n['when'], $fields, 1 ) : null,
			);
		}
		$ar = isset( $e['autoReply'] ) && is_array( $e['autoReply'] ) ? $e['autoReply'] : array();
		$to = isset( $ar['to'] ) ? (string) $ar['to'] : '';
		return array(
			'notify'    => $notify,
			'autoReply' => array(
				'on'      => ! empty( $ar['on'] ) && isset( $fields[ $to ] ) && 'email' === $fields[ $to ]['type'],
				'to'      => isset( $fields[ $to ] ) ? $to : '',
				'subject' => Types::text( $ar, 'subject', 200 ),
				'body'    => isset( $ar['body'] ) && is_scalar( $ar['body'] ) ? substr( sanitize_textarea_field( (string) $ar['body'] ), 0, 5000 ) : '',
			),
		);
	}

	/**
	 * Mailchimp / Brevo sign-up: provider, list, optional consent field, Mailchimp double opt-in.
	 *
	 * @param mixed $m Settings.
	 * @return array
	 */
	private static function marketing( $m ) {
		$m        = is_array( $m ) ? $m : array();
		$provider = isset( $m['provider'] ) ? (string) $m['provider'] : '';
		$list     = isset( $m['list'] ) && is_scalar( $m['list'] ) ? (string) $m['list'] : '';
		$consent  = isset( $m['consent'] ) ? (string) $m['consent'] : '';
		return array(
			'provider'    => in_array( $provider, array( 'mailchimp', 'brevo' ), true ) ? $provider : '',
			'list'        => preg_match( '/^[A-Za-z0-9_\-]{1,64}$/', $list ) ? $list : '',
			'consent'     => preg_match( '/^f_[a-z0-9_]{1,40}$/', $consent ) ? $consent : '',
			'doubleOptIn' => ! empty( $m['doubleOptIn'] ),
		);
	}

	/**
	 * Form options.
	 *
	 * @param mixed $o Options.
	 * @return array
	 */
	private static function options( $o ) {
		$o        = is_array( $o ) ? $o : array();
		$captcha  = isset( $o['captcha'] ) ? (string) $o['captcha'] : 'none';
		$progress = isset( $o['progress'] ) ? (string) $o['progress'] : 'bar';
		$label    = static function ( $key, $fallback ) use ( $o ) {
			$v = Types::text( $o, $key, 60 );
			return '' !== $v ? $v : $fallback;
		};
		return array(
			'partials'        => ! empty( $o['partials'] ),
			'retentionDays'   => isset( $o['retentionDays'] ) && is_numeric( $o['retentionDays'] ) ? max( 0, min( 3650, (int) $o['retentionDays'] ) ) : 0,
			'blockDisposable' => ! isset( $o['blockDisposable'] ) || ! empty( $o['blockDisposable'] ),
			'captcha'         => in_array( $captcha, array( 'none', 'turnstile', 'hcaptcha', 'recaptcha' ), true ) ? $captcha : 'none',
			'progress'        => in_array( $progress, array( 'bar', 'steps', 'none' ), true ) ? $progress : 'bar',
			'nextLabel'       => $label( 'nextLabel', __( 'Next step', 'formume' ) ),
			'backLabel'       => $label( 'backLabel', __( 'Back', 'formume' ) ),
			'submitLabel'     => $label( 'submitLabel', __( 'Send', 'formume' ) ),
			// Mailchimp / Brevo sign-up for this form (added in D8; empty provider = off).
			'marketing'       => self::marketing( isset( $o['marketing'] ) ? $o['marketing'] : array() ),
			// "Save and finish later" button: a link that fills the form in again (kept 30 days).
			'saveResume'      => ! empty( $o['saveResume'] ),
			// Each new entry is posted here as JSON: a Google Sheets script, Zapier, Make… ('' = off).
			'webhook'         => self::webhook_url( isset( $o['webhook'] ) ? $o['webhook'] : '' ),
			// Add-on settings (Formume Pro) live here; Free never reads them.
			'pro'             => self::pro( isset( $o['pro'] ) ? $o['pro'] : array() ),
		);
	}

	/**
	 * Add-on form settings. The add-on cleans them (formume_clean_pro_options); without it they are kept as plain,
	 * cleaned text so switching the add-on off and on again loses nothing.
	 *
	 * @param mixed $raw Settings.
	 * @return array
	 */
	private static function pro( $raw ) {
		$raw  = is_array( $raw ) ? $raw : array();
		$keep = static function ( $v, $depth ) use ( &$keep ) {
			if ( is_array( $v ) ) {
				if ( $depth > 4 ) {
					return array();
				}
				$out = array();
				foreach ( array_slice( $v, 0, 100, true ) as $k => $x ) {
					$out[ is_int( $k ) ? $k : substr( preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $k ), 0, 60 ) ] = $keep( $x, $depth + 1 );
				}
				return $out;
			}
			if ( is_bool( $v ) || is_int( $v ) || is_float( $v ) ) {
				return $v;
			}
			return is_scalar( $v ) ? substr( sanitize_textarea_field( (string) $v ), 0, 5000 ) : '';
		};
		$clean = $keep( $raw, 0 );
		/**
		 * Cleans the add-on's form settings.
		 *
		 * @param array $clean Settings made safe as plain text.
		 * @param array $raw   Settings as sent by the builder.
		 */
		return function_exists( 'apply_filters' ) ? (array) apply_filters( 'formume_clean_pro_options', $clean, $raw ) : $clean;
	}

	/**
	 * A webhook address: https only, at most 500 characters.
	 *
	 * @param mixed $url Address.
	 * @return string
	 */
	private static function webhook_url( $url ) {
		$url = is_scalar( $url ) ? trim( (string) $url ) : '';
		return preg_match( '#^https://[^\s]+$#i', $url ) && strlen( $url ) <= 500 ? esc_url_raw( $url, array( 'https' ) ) : '';
	}

	/**
	 * Short formatted text (links, bold, italics, line breaks) for messages shown after sending.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	private static function rich( $s ) {
		$allowed = array(
			'a'      => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
			'strong' => array(),
			'b'      => array(),
			'em'     => array(),
			'i'      => array(),
			'br'     => array(),
			'p'      => array(),
		);
		// Shorten first, then clean: cutting cleaned HTML could leave an open tag (and split a character).
		$s = function_exists( 'mb_substr' ) ? mb_substr( (string) $s, 0, 2000 ) : substr( (string) $s, 0, 2000 );
		return trim( wp_kses( $s, $allowed ) );
	}
}
