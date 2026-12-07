<?php
/**
 * Contact Form 7 → Formume: fields, choices, required, the mail and the sent message, with a report.
 *
 * @package Formume
 */

namespace Formume\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Reads CF7's form template ([text* your-name placeholder "…"] tags inside <label>s) and its mail settings.
 * Nothing in CF7 is changed.
 */
final class Cf7 {

	const TYPES = array(
		'text'       => 'text',
		'email'      => 'email',
		'tel'        => 'phone',
		'url'        => 'url',
		'number'     => 'number',
		'range'      => 'slider',
		'date'       => 'date',
		'textarea'   => 'textarea',
		'select'     => 'select',
		'checkbox'   => 'checkbox',
		'radio'      => 'radio',
		'acceptance' => 'consent',
		'file'       => 'file',
		'hidden'     => 'hidden',
	);

	/**
	 * CF7 forms on this site: id, title.
	 *
	 * @return array
	 */
	public static function forms() {
		if ( ! post_type_exists( 'wpcf7_contact_form' ) ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'   => 'wpcf7_contact_form',
				'numberposts' => 200,
				'post_status' => 'any',
			)
		);
		return array_map(
			static function ( $p ) {
				return array(
					'id'    => (int) $p->ID,
					'title' => $p->post_title,
				);
			},
			$posts
		);
	}

	/**
	 * One CF7 form as a Formume form, or null.
	 *
	 * @param int $id CF7 form id.
	 * @return array|null title, config, report
	 */
	public static function read( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || 'wpcf7_contact_form' !== $post->post_type ) {
			return null;
		}
		$mail     = get_post_meta( $post->ID, '_mail', true );
		$messages = get_post_meta( $post->ID, '_messages', true );
		return self::convert( $post->post_title, (string) get_post_meta( $post->ID, '_form', true ), is_array( $mail ) ? $mail : array(), is_array( $messages ) ? $messages : array() );
	}

	/**
	 * Converts CF7's template and mail. Pure (self-checks).
	 *
	 * @param string $title    Form title.
	 * @param string $template CF7 form template.
	 * @param array  $mail     CF7 _mail.
	 * @param array  $messages CF7 _messages.
	 * @return array title, config, report
	 */
	public static function convert( $title, $template, array $mail, array $messages ) {
		$fields = array();
		$report = array();
		$names  = array(); // CF7 name => Formume id.
		$submit = '';

		// Labels: <label> Text [tag …] </label>, or the text right before a tag on its own line.
		preg_match_all( '/\[(\w+)(\*?)(\s[^\]]*)?\](?:([^\[]*)\[\/\1\])?/', $template, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		foreach ( $tags as $m ) {
			$kind = $m[1][0];
			$req  = '*' === $m[2][0];
			$rest = isset( $m[3] ) ? trim( $m[3][0] ) : '';
			if ( 'submit' === $kind ) {
				$submit = preg_match( '/"([^"]*)"/', $rest, $q ) ? $q[1] : '';
				continue;
			}
			if ( '/' === $kind[0] ) {
				continue;
			}
			if ( ! isset( self::TYPES[ $kind ] ) ) {
				/* translators: %s: Contact Form 7 tag. */
				$report[] = sprintf( __( 'The [%s] field has no match in Formume and was left out.', 'formume' ), $kind );
				continue;
			}
			$parts  = preg_split( '/\s+/', $rest, -1, PREG_SPLIT_NO_EMPTY );
			$name   = $parts ? array_shift( $parts ) : $kind;
			$quoted = preg_match_all( '/"([^"]*)"/', $rest, $qq ) ? $qq[1] : array();
			$type   = self::TYPES[ $kind ];
			$id     = self::id( $name, $names );
			$label  = self::label_before( $template, $m[0][1] );
			$f      = array(
				'id'       => $id,
				'type'     => $type,
				'label'    => '' !== $label ? $label : self::humanize( $name ),
				'required' => $req || 'acceptance' === $kind,
				'cols'     => 12,
			);
			if ( in_array( $type, array( 'select', 'checkbox', 'radio' ), true ) ) {
				$f['options'] = $quoted;
				if ( 'select' === $type && in_array( 'multiple', $parts, true ) ) {
					$f['type'] = 'multiselect';
				}
				if ( ! $quoted ) {
					/* translators: %s: field name. */
					$report[] = sprintf( __( '%s had no choices to bring over.', 'formume' ), $f['label'] );
				}
			} elseif ( 'consent' === $type ) {
				$text = isset( $m[4] ) ? trim( wp_strip_all_tags( $m[4][0] ) ) : '';
				if ( '' !== $text ) {
					$f['label'] = $text;
				}
			} elseif ( $quoted ) {
				if ( in_array( 'placeholder', $parts, true ) || in_array( 'watermark', $parts, true ) ) {
					$f['placeholder'] = $quoted[0];
				} else {
					$f['default'] = $quoted[0];
				}
			}
			foreach ( $parts as $opt ) {
				if ( preg_match( '/^(min|max):(-?\d+)$/', $opt, $mm ) ) {
					$f[ $mm[1] ] = (int) $mm[2];
				} elseif ( preg_match( '/^limit:(\d+)(kb|mb)?$/i', $opt, $mm ) ) {
					$f['maxMb'] = max( 1, (int) ceil( (int) $mm[1] / ( 'mb' === strtolower( isset( $mm[2] ) ? $mm[2] : '' ) ? 1 : ( 'kb' === strtolower( isset( $mm[2] ) ? $mm[2] : '' ) ? 1024 : 1048576 ) ) ) );
				} elseif ( preg_match( '/^maxlength:(\d+)$/', $opt, $mm ) ) {
					$f['maxLength'] = (int) $mm[1];
				}
			}
			if ( 'file' === $type ) {
				$f['accept'] = 'documents';
				$report[]    = __( 'File upload: allowed file types were set to documents; check them in the builder.', 'formume' );
			}
			$names[ $name ] = $id;
			$fields[]       = $f;
		}

		$tag = static function ( $text ) use ( $names ) {
			$text = str_replace( array( '[_site_admin_email]', '[_site_title]', '[_post_url]', '[_url]', '[_date]', '[_time]' ), array( '{admin_email}', '{site_name}', '{page_url}', '{page_url}', '{date}', '' ), (string) $text );
			return preg_replace_callback(
				'/\[([\w-]+)\]/',
				static function ( $m ) use ( $names ) {
					return isset( $names[ $m[1] ] ) ? '{' . $names[ $m[1] ] . '}' : '';
				},
				$text
			);
		};
		$notify = array();
		if ( ! empty( $mail['recipient'] ) || ! empty( $mail['subject'] ) ) {
			$body     = trim( wp_strip_all_tags( $tag( isset( $mail['body'] ) ? $mail['body'] : '' ) ) );
			$notify[] = array(
				'id'      => 'n_1',
				'to'      => $tag( isset( $mail['recipient'] ) ? $mail['recipient'] : '{admin_email}' ),
				'subject' => $tag( isset( $mail['subject'] ) ? $mail['subject'] : '' ),
				'body'    => '' !== $body ? $body : '{all_fields}',
			);
		}

		return array(
			'title'  => $title,
			'config' => array(
				'fields'  => $fields,
				'emails'  => array( 'notify' => $notify ),
				'after'   => array(
					'type'    => 'message',
					'message' => ! empty( $messages['mail_sent_ok'] ) ? (string) $messages['mail_sent_ok'] : __( 'Thanks! We got your message.', 'formume' ),
				),
				'options' => '' !== $submit ? array( 'submitLabel' => $submit ) : array(),
			),
			'report' => array_values( array_unique( $report ) ),
			'map'    => $names,
		);
	}

	/**
	 * Text of the label around or just before a tag.
	 *
	 * @param string $template Template.
	 * @param int    $offset   Where the tag starts.
	 * @return string
	 */
	private static function label_before( $template, $offset ) {
		$before = substr( $template, 0, $offset );
		$open   = strrpos( $before, '<label' );
		$close  = strrpos( $before, '</label>' );
		if ( false !== $open && ( false === $close || $close < $open ) ) {
			$text = substr( $before, $open );
		} else {
			$lines = preg_split( '/\R/', $before );
			$text  = (string) end( $lines );
			if ( '' === trim( wp_strip_all_tags( $text ) ) && count( $lines ) > 1 ) {
				$text = (string) $lines[ count( $lines ) - 2 ];
			}
			if ( false !== strpos( $text, ']' ) ) {
				$text = substr( $text, strrpos( $text, ']' ) + 1 );
			}
		}
		$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( preg_replace( '/<label[^>]*>/', '', $text ) ) ) );
		// "Your message (optional)" → "Your message": Formume marks required fields itself.
		$text = preg_replace( '/\s*\((optional|required)\)\s*$/i', '', $text );
		return trim( $text, " \t:*" );
	}

	/**
	 * A Formume field id from a CF7 name, unique.
	 *
	 * @param string $name  CF7 name.
	 * @param array  $taken Names already used.
	 * @return string
	 */
	public static function id( $name, array $taken ) {
		$base = 'f_' . substr( trim( preg_replace( '/[^a-z0-9]+/', '_', strtolower( (string) $name ) ), '_' ), 0, 30 );
		$base = 'f_' === $base ? 'f_field' : $base;
		$id   = $base;
		for ( $i = 2; in_array( $id, $taken, true ); $i++ ) {
			$id = $base . '_' . $i;
		}
		return $id;
	}

	/**
	 * "your-name" → "Your name".
	 *
	 * @param string $name CF7 name.
	 * @return string
	 */
	private static function humanize( $name ) {
		return ucfirst( trim( str_replace( array( '-', '_' ), ' ', preg_replace( '/^your[-_]/', '', (string) $name ) ) ) );
	}
}
