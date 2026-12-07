<?php
/**
 * Merge tags in email addresses, subjects and messages: {f_email}, {all_fields}, {form}, {page_url}, {entry_url},
 * {date}, {admin_email}, {site_name}. Pure logic apart from the WordPress helpers (covered by the self-checks).
 *
 * @package Formume
 */

namespace Formume\Mail;

use Formume\Entries\Format;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a template and an entry into text or email-safe HTML.
 */
final class Tags {

	const PATTERN = '/\{([a-z][a-z0-9_]{0,60})\}/';

	/**
	 * Tag => value for an entry. {all_fields} is built separately (it is a table in HTML).
	 *
	 * @param array $ctx config, data, meta, entry_id, title.
	 * @return array
	 */
	public static function values( array $ctx ) {
		$tags = array(
			'form'        => (string) $ctx['title'],
			'page_url'    => isset( $ctx['meta']['page'] ) ? (string) $ctx['meta']['page'] : '',
			'entry_url'   => ! empty( $ctx['entry_id'] ) ? admin_url( 'admin.php?page=formume-entries&entry=' . (int) $ctx['entry_id'] ) : '',
			'date'        => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
			'admin_email' => (string) get_option( 'admin_email' ),
			'site_name'   => wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES ),
		);
		foreach ( $ctx['config']['fields'] as $f ) {
			$tags[ $f['id'] ] = isset( $ctx['data'][ $f['id'] ] ) ? Format::text( $f, $ctx['data'][ $f['id'] ] ) : '';
		}
		/**
		 * Adds or changes merge tags (name without braces => text).
		 *
		 * @param array $tags Tags.
		 * @param array $ctx  config, data, meta, entry_id, title.
		 */
		return (array) apply_filters( 'formume_merge_tags', $tags, $ctx );
	}

	/**
	 * Plain text (subjects, addresses). Unknown tags stay as they are; line breaks are removed.
	 *
	 * @param string $tpl  Template.
	 * @param array  $tags Values.
	 * @param array  $ctx  Context (for {all_fields}).
	 * @return string
	 */
	public static function text( $tpl, array $tags, array $ctx ) {
		$out = preg_replace_callback(
			self::PATTERN,
			static function ( $m ) use ( $tags, $ctx ) {
				if ( 'all_fields' === $m[1] ) {
					return Tags::all_fields_text( $ctx );
				}
				return array_key_exists( $m[1], $tags ) ? (string) $tags[ $m[1] ] : $m[0];
			},
			(string) $tpl
		);
		return $out;
	}

	/**
	 * Email-safe HTML: the template's own text is escaped and keeps its line breaks; values are escaped;
	 * {all_fields} becomes a table.
	 *
	 * @param string $tpl  Template.
	 * @param array  $tags Values.
	 * @param array  $ctx  Context.
	 * @return string
	 */
	public static function html( $tpl, array $tags, array $ctx ) {
		$parts = preg_split( self::PATTERN, (string) $tpl, -1, PREG_SPLIT_DELIM_CAPTURE );
		$out   = '';
		foreach ( $parts as $i => $part ) {
			if ( 0 === $i % 2 ) {
				$out .= nl2br( esc_html( $part ), false );
			} elseif ( 'all_fields' === $part ) {
				$out .= self::all_fields_html( $ctx );
			} elseif ( array_key_exists( $part, $tags ) ) {
				$value = (string) $tags[ $part ];
				// A value that is just a web address becomes a link (the entry link, the page, a Website answer).
				$out .= preg_match( '#^https?://\S+$#i', $value ) ? '<a href="' . esc_url( $value ) . '" style="color:#4338ca">' . esc_html( $value ) . '</a>' : nl2br( esc_html( $value ), false );
			} else {
				$out .= esc_html( '{' . $part . '}' );
			}
		}
		return $out;
	}

	/**
	 * Every answer as "Label: answer" lines.
	 *
	 * @param array $ctx Context.
	 * @return string
	 */
	public static function all_fields_text( array $ctx ) {
		$lines = array();
		foreach ( self::answers( $ctx ) as $a ) {
			$lines[] = $a[0] . ': ' . $a[1];
		}
		return implode( "\n", $lines );
	}

	/**
	 * Every answer as a two-column table (inline styles only: email apps drop style sheets).
	 *
	 * @param array $ctx Context.
	 * @return string
	 */
	public static function all_fields_html( array $ctx ) {
		$rows = '';
		foreach ( self::answers( $ctx ) as $a ) {
			$rows .= '<tr><td style="padding:8px 12px 8px 0;vertical-align:top;color:#5d6679;font-size:13px;white-space:nowrap;border-bottom:1px solid #e7e9f2">' . esc_html( $a[0] ) . '</td>'
				. '<td style="padding:8px 0;vertical-align:top;font-size:14px;border-bottom:1px solid #e7e9f2">' . nl2br( esc_html( $a[1] ), false ) . '</td></tr>';
		}
		return '' === $rows ? '' : '<table role="presentation" cellpadding="0" cellspacing="0" style="border-collapse:collapse;width:100%">' . $rows . '</table>';
	}

	/**
	 * Answered fields as (label, text) pairs, in form order.
	 *
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function answers( array $ctx ) {
		$out = array();
		foreach ( Format::answer_fields( $ctx['config'] ) as $f ) {
			$t = isset( $ctx['data'][ $f['id'] ] ) ? Format::text( $f, $ctx['data'][ $f['id'] ] ) : '';
			if ( '' !== $t ) {
				$out[] = array( '' !== $f['label'] ? $f['label'] : $f['id'], $t );
			}
		}
		return $out;
	}
}
