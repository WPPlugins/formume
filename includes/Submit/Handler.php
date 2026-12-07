<?php
/**
 * The submit pipeline: form check → rate limit → spam → clean + check answers → filter → save → action.
 *
 * @package Formume
 */

namespace Formume\Submit;

use Formume\Entries\EntryRepository;
use Formume\Fields\Types;
use Formume\Rules\Evaluator;
use Formume\Spam\Gate;
use Formume\Spam\RateLimiter;
use Formume\Spam\Token;
use Formume\Uploads\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a posted answer into a saved entry, or a list of fixes for the visitor.
 */
final class Handler {

	/**
	 * Handles one submission. Returns array( HTTP status, body ).
	 *
	 * @param array $form    Form from FormRepository (published).
	 * @param array $payload Posted body: t (token), hp (decoy), values (field id => answer), page, ref.
	 * @return array
	 */
	public static function handle( array $form, array $payload ) {
		if ( RateLimiter::exceeded( $form['id'] ) ) {
			return array(
				429,
				array(
					'ok'      => false,
					'message' => __( 'You sent this form several times in a few minutes. Wait a little and try again.', 'formume' ),
				),
			);
		}

		/**
		 * Lets an add-on refuse new entries (Formume Pro: schedule, entry limits). Return a WP_Error with the message
		 * visitors see; true to go on.
		 *
		 * @param true|\WP_Error $ok   true.
		 * @param array          $form Form.
		 */
		$ok = apply_filters( 'formume_can_submit', true, $form );
		if ( is_wp_error( $ok ) ) {
			return array(
				403,
				array(
					'ok'      => false,
					'message' => $ok->get_error_message(),
				),
			);
		}

		$config = $form['config'];
		$values = isset( $payload['values'] ) && is_array( $payload['values'] ) ? $payload['values'] : array();
		$spam   = Gate::judge( $payload, $form['id'], time(), wp_salt( 'auth' ), (int) apply_filters( 'formume_min_submit_seconds', Gate::MIN_SECONDS, $form ) );

		// Optional human check chosen for this form (only once the free checks passed).
		$captcha = null === $spam ? \Formume\Spam\Captcha::active( $config ) : '';
		$checked = '' !== $captcha ? \Formume\Spam\Captcha::check( $captcha, isset( $payload['cap'] ) ? $payload['cap'] : '' ) : '';
		if ( 'missing' === $checked ) {
			return array(
				422,
				array(
					'ok'      => false,
					'message' => __( 'Complete the check above the send button, then send again.', 'formume' ),
					'errors'  => array( '_' => __( 'Complete the check above the send button, then send again.', 'formume' ) ),
				),
			);
		}
		if ( 'failed' === $checked ) {
			$spam = 'captcha';
		}

		list( $data, $errors ) = self::clean( $config, $values, $form['id'] );

		$meta = self::meta( $payload, $form['id'] );
		if ( 'unreachable' === $checked ) {
			// The provider did not answer: the entry is kept (never lost), with a note.
			$meta['captcha'] = 'unreachable';
		}
		if ( null === $spam && ! $errors && \Formume\Spam\Akismet::enabled() && \Formume\Spam\Akismet::is_spam( $form, $data, $meta ) ) {
			$spam = 'akismet';
		}

		if ( null !== $spam ) {
			\Formume\Stats\Counter::bump( $form['id'], 'blocked' );
			// A filled trap field or no security code is a bot, never a person: counted, not stored (so bots cannot fill
			// the database). The other reasons can be false alarms: saved in the Spam view with the reason, to rescue.
			// The sender sees the normal success. Files stay in the pending folder and are cleared within a day.
			if ( in_array( $spam, array( 'honeypot', 'no_token' ), true ) ) {
				return array( 200, self::success( $config ) );
			}
			$meta['spam'] = $spam;
			foreach ( Service::ids_in( $config, $data ) ? $config['fields'] : array() as $f ) {
				if ( 'file' === $f['type'] ) {
					unset( $data[ $f['id'] ] );
				}
			}
			if ( ! \Formume\Settings::get( 'testMode' ) ) {
				EntryRepository::insert( $form['id'], 'spam', $data, $meta );
			}
			return array( 200, self::success( $config ) );
		}
		if ( $errors ) {
			return array(
				422,
				array(
					'ok'      => false,
					'message' => __( 'Some answers need a fix.', 'formume' ),
					'errors'  => $errors,
				),
			);
		}

		// Test mode (Settings → Emails): every check runs, but nothing is saved and no email goes out.
		// Chosen files stay in the pending folder and are cleared within a day.
		if ( \Formume\Settings::get( 'testMode' ) ) {
			return array( 200, self::success( $config, $data ) );
		}

		$entry = array(
			'form_id' => $form['id'],
			'status'  => 'new',
			'data'    => $data,
			'meta'    => $meta,
		);
		/**
		 * Last chance to change or refuse an entry before it is saved.
		 *
		 * @param array $entry Entry (form_id, status, data, meta).
		 * @param array $form  Form.
		 */
		$entry = apply_filters( 'formume_before_save_entry', $entry, $form );
		if ( is_wp_error( $entry ) ) {
			return array(
				422,
				array(
					'ok'      => false,
					'message' => $entry->get_error_message(),
				),
			);
		}

		$id = Service::commit( $config, $entry['data'] ) ? EntryRepository::insert( $form['id'], $entry['status'], $entry['data'], $entry['meta'] ) : 0;
		if ( ! $id ) {
			return array(
				500,
				array(
					'ok'      => false,
					'message' => __( 'Your answers could not be saved. Please try again in a minute.', 'formume' ),
				),
			);
		}

		// The answers saved on leaving (partial entry) are now part of a real entry.
		\Formume\Entries\Partial::forget( $form['id'], $payload );
		\Formume\Stats\Tracker::completed( $form, $entry['data'], isset( $entry['meta']['page'] ) ? $entry['meta']['page'] : '' );

		/**
		 * Fires after an entry is saved.
		 *
		 * @param int   $id    Entry id.
		 * @param array $entry Entry.
		 * @param array $form  Form.
		 */
		do_action( 'formume_after_save_entry', $id, $entry, $form );

		/**
		 * The answer the visitor's browser gets after a saved entry: an add-on can send them on, e.g. to a payment page
		 * (Formume Pro) with array( 'ok' => true, 'redirect' => $url ).
		 *
		 * @param array $body  ok + message, or ok + redirect.
		 * @param int   $id    Entry id.
		 * @param array $entry Entry.
		 * @param array $form  Form.
		 */
		$body = (array) apply_filters( 'formume_submit_response', self::success( $config, $entry['data'] ), $id, $entry, $form );
		return array( 200, $body );
	}

	/**
	 * Cleans every answer and collects the fixes. Pure logic (covered by the self-checks).
	 *
	 * @param array $config  Form JSON v2.
	 * @param array $values  Field id => answer as posted.
	 * @param int   $form_id Form id (file tickets are bound to it).
	 * @return array array( data, errors )
	 */
	public static function clean( array $config, array $values, $form_id = 0 ) {
		$block   = ! empty( $config['options']['blockDisposable'] );
		$checked = array();
		$valid   = array();
		foreach ( $config['fields'] as $f ) {
			$raw = isset( $values[ $f['id'] ] ) ? $values[ $f['id'] ] : null;
			if ( 'file' === $f['type'] ) {
				list( $records, $error ) = Service::verify( $form_id, $f, $raw );
				list( $value, $error )   = array( $records ? $records : null, $error );
			} else {
				list( $value, $error ) = Types::clean_value( $f, $raw );
			}
			if ( '' === $error && 'email' === $f['type'] && null !== $value && $block && Types::disposable( $value ) ) {
				$error = Types::msg( 'disposable' );
			}
			$checked[ $f['id'] ] = array( $value, $error );
			if ( '' === $error && null !== $value ) {
				$valid[ $f['id'] ] = $value;
			}
		}

		// Smart rules decide from the cleaned answers (and the calculations they give): hidden fields are never
		// required and never saved.
		$hidden = Evaluator::hidden( $config, \Formume\Fields\Calc::fill( $config['fields'], $valid ) );
		$data   = array();
		$errors = array();
		foreach ( $checked as $id => $result ) {
			if ( in_array( $id, $hidden['fields'], true ) ) {
				continue;
			}
			if ( '' !== $result[1] ) {
				$errors[ $id ] = $result[1];
			} elseif ( null !== $result[0] ) {
				$data[ $id ] = $result[0];
			}
		}
		// Calculations count only the answers that are kept (a hidden field adds nothing).
		$data = \Formume\Fields\Calc::fill(
			array_filter(
				$config['fields'],
				static function ( $f ) use ( $hidden ) {
					return ! in_array( $f['id'], $hidden['fields'], true );
				}
			),
			$data
		);
		if ( $hidden['submit'] && ! $errors ) {
			$errors['_'] = __( 'This form cannot be sent with these answers.', 'formume' );
		}
		return array( $data, $errors );
	}

	/**
	 * Where the visitor came from. Only the page on this site, the referring site, campaign tags and the device type.
	 *
	 * @param array $payload Posted body.
	 * @param int   $form_id Form id.
	 * @return array
	 */
	public static function meta( array $payload, $form_id ) {
		$meta = array();
		$page = isset( $payload['page'] ) && is_string( $payload['page'] ) ? esc_url_raw( $payload['page'] ) : '';
		if ( '' !== $page && Types::host( $page ) === Types::host( home_url() ) ) {
			$meta['page'] = substr( $page, 0, 500 );
			$query        = wp_parse_url( $page, PHP_URL_QUERY );
			if ( is_string( $query ) ) {
				parse_str( $query, $q );
				foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ) as $k ) {
					if ( isset( $q[ $k ] ) && is_string( $q[ $k ] ) && '' !== $q[ $k ] ) {
						$meta[ $k ] = substr( sanitize_text_field( $q[ $k ] ), 0, 100 );
					}
				}
			}
		}
		$ref = isset( $payload['ref'] ) && is_string( $payload['ref'] ) ? esc_url_raw( $payload['ref'] ) : '';
		if ( '' !== $ref && Types::host( $ref ) !== Types::host( home_url() ) ) {
			$meta['referrer'] = Types::host( $ref );
		}
		$ua             = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$meta['device'] = preg_match( '/iPad|Tablet/i', $ua ) ? 'tablet' : ( preg_match( '/Mobi|Android|iPhone/i', $ua ) ? 'mobile' : 'desktop' );
		$age            = Token::age( isset( $payload['t'] ) ? $payload['t'] : null, $form_id, time(), wp_salt( 'auth' ) );
		if ( null !== $age ) {
			$meta['seconds'] = $age;
		}
		return $meta;
	}

	/**
	 * Success response: a message (maybe chosen by answer) or a redirect. Pure (self-checks).
	 *
	 * @param array $config Form JSON.
	 * @param array $data   Saved answers.
	 * @return array
	 */
	public static function success( array $config, array $data = array() ) {
		$after = $config['after'];
		if ( 'redirect' === $after['type'] && '' !== $after['url'] ) {
			return array(
				'ok'       => true,
				'redirect' => $after['url'],
			);
		}
		// A different message for some answers (first match), e.g. "Online shop" → shop-specific next steps.
		$message = $after['message'];
		foreach ( isset( $after['byAnswer'] ) ? $after['byAnswer'] : array() as $b ) {
			if ( '' !== $b['message'] && Evaluator::matches( $b['when'], $data ) ) {
				$message = $b['message'];
				break;
			}
		}
		return array(
			'ok'      => true,
			'message' => $message,
		);
	}
}
