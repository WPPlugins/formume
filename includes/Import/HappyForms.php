<?php
/**
 * HappyForms → Formume: parts, choices, required, widths, page breaks as steps, the email alert, the confirmation
 * email and the confirmation message, with a report.
 *
 * @package Formume
 */

namespace Formume\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the HappyForms form posts: the part order in `_happyforms_layout`, each part in `_happyforms_<part id>`, the
 * form settings in `_happyforms_<setting>`. Nothing in HappyForms is changed.
 */
final class HappyForms {

	const TYPES = array(
		'single_line_text' => 'text',
		'multi_line_text'  => 'textarea',
		'rich_text'        => 'textarea',
		'email'            => 'email',
		'number'           => 'number',
		'phone'            => 'phone',
		'website_url'      => 'url',
		'date'             => 'date',
		'address'          => 'address',
		'select'           => 'select',
		'radio'            => 'radio',
		'checkbox'         => 'checkbox',
		'hidden_text'      => 'hidden',
		'attachment'       => 'file',
		'legal'            => 'consent',
		'rating'           => 'rating',
		'scale'            => 'slider',
		'placeholder'      => 'content',
		'layout_title'     => 'heading',
		'divider'          => 'divider',
	);

	/**
	 * Form settings read from post meta (without the `_happyforms_` prefix).
	 */
	const SETTINGS = array( 'receive_email_alerts', 'email_recipient', 'email_bccs', 'alert_email_subject', 'send_confirmation_email', 'confirmation_email_subject', 'confirmation_email_content', 'confirmation_message', 'submit_button_label', 'redirect_url' );

	/**
	 * Columns for HappyForms widths.
	 */
	const WIDTHS = array(
		'half'    => 6,
		'third'   => 4,
		'quarter' => 3,
	);

	/**
	 * HappyForms forms on this site: id, title.
	 *
	 * @return array
	 */
	public static function forms() {
		$posts = get_posts(
			array(
				'post_type'   => 'happyform',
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
	 * The parts of a form, in order (also used by Formume Pro to read old submissions).
	 *
	 * @param int $id HappyForms form id.
	 * @return array
	 */
	public static function parts( $id ) {
		$layout = get_post_meta( (int) $id, '_happyforms_layout', true );
		$parts  = array();
		foreach ( is_array( $layout ) ? $layout : array() as $part_id ) {
			$part = is_string( $part_id ) && preg_match( '/^[a-z0-9_]{1,80}$/', $part_id ) ? get_post_meta( (int) $id, '_happyforms_' . $part_id, true ) : null;
			if ( is_array( $part ) ) {
				$parts[] = $part + array( 'id' => $part_id );
			}
		}
		if ( ! $parts ) {
			// Forms saved by early versions kept every part in one list.
			$old   = get_post_meta( (int) $id, '_happyforms_parts', true );
			$parts = is_array( $old ) ? array_values( array_filter( $old, 'is_array' ) ) : array();
		}
		return $parts;
	}

	/**
	 * One HappyForms form as a Formume form, or null.
	 *
	 * @param int $id HappyForms form id.
	 * @return array|null
	 */
	public static function read( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || 'happyform' !== $post->post_type ) {
			return null;
		}
		$settings = array();
		foreach ( self::SETTINGS as $key ) {
			$value = get_post_meta( $post->ID, '_happyforms_' . $key, true );
			if ( '' !== $value && false !== $value ) {
				$settings[ $key ] = $value;
			}
		}
		return self::convert( $post->post_title, self::parts( $post->ID ), $settings );
	}

	/**
	 * Converts the parts and settings. Pure (self-checks).
	 *
	 * @param string $title    Title.
	 * @param array  $parts    Parts in order (each with id and type).
	 * @param array  $settings Form settings (keys of SETTINGS).
	 * @return array title, config, report, map
	 */
	public static function convert( $title, array $parts, array $settings ) {
		$fields = array();
		$report = array();
		$map    = array(); // HappyForms part id => Formume id.
		$taken  = array();
		$email  = '';
		$steps  = array(
			array(
				'id'    => 's_1',
				'title' => '',
			),
		);
		$step   = 's_1';
		foreach ( $parts as $p ) {
			if ( ! is_array( $p ) ) {
				continue;
			}
			$ptype = isset( $p['type'] ) ? (string) $p['type'] : '';
			$label = isset( $p['label'] ) ? trim( wp_strip_all_tags( (string) $p['label'] ) ) : '';
			if ( 'page_break' === $ptype ) {
				$step    = 's_' . ( count( $steps ) + 1 );
				$steps[] = array(
					'id'    => $step,
					'title' => $label,
				);
				continue;
			}
			$type = isset( self::TYPES[ $ptype ] ) ? self::TYPES[ $ptype ] : '';
			if ( '' === $type ) {
				if ( ! in_array( $ptype, array( 'media', 'image', 'audio', 'video' ), true ) ) {
					/* translators: 1: field label, 2: HappyForms part type. */
					$report[] = sprintf( __( '%1$s (%2$s) has no match in Formume and was left out.', 'formume' ), '' !== $label ? $label : $ptype, $ptype );
				} else {
					/* translators: %s: field label or part type. */
					$report[] = sprintf( __( 'Media block %s was left out; add the picture or video again as content.', 'formume' ), '' !== $label ? $label : $ptype );
				}
				continue;
			}
			$layout  = in_array( $type, array( 'content', 'heading', 'divider' ), true );
			$id      = Cf7::id( '' !== $label && 'content' !== $type ? $label : $type, $taken );
			$taken[] = $id;
			$width   = isset( $p['width'] ) ? (string) $p['width'] : 'full';
			$f       = array(
				'id'       => $id,
				'type'     => $type,
				'label'    => '' !== $label ? $label : ucfirst( $type ),
				'required' => ( ! empty( $p['required'] ) && ! $layout && 'hidden' !== $type ) || 'consent' === $type,
				'step'     => $step,
				'cols'     => isset( self::WIDTHS[ $width ] ) ? self::WIDTHS[ $width ] : 12,
			);
			if ( ! empty( $p['description'] ) ) {
				$f['help'] = wp_strip_all_tags( (string) $p['description'] );
			}
			if ( ! empty( $p['placeholder'] ) && is_string( $p['placeholder'] ) ) {
				$f['placeholder'] = (string) $p['placeholder'];
			}
			if ( isset( $p['default_value'] ) && is_scalar( $p['default_value'] ) && '' !== (string) $p['default_value'] ) {
				$f['default'] = (string) $p['default_value'];
			}
			if ( in_array( $type, array( 'select', 'radio', 'checkbox' ), true ) ) {
				$opts = array();
				foreach ( isset( $p['options'] ) && is_array( $p['options'] ) ? $p['options'] : array() as $o ) {
					$o = is_array( $o ) ? ( isset( $o['label'] ) ? $o['label'] : '' ) : $o;
					if ( is_scalar( $o ) && '' !== trim( (string) $o ) ) {
						$opts[] = wp_strip_all_tags( (string) $o );
					}
				}
				$f['options'] = $opts;
				if ( ! empty( $p['other_option'] ) ) {
					/* translators: %s: field label. */
					$report[] = sprintf( __( '%s had an "Other" answer with its own text box; Formume keeps the listed choices only.', 'formume' ), $f['label'] );
				}
			}
			if ( 'number' === $type ) {
				foreach ( array(
					'min_value' => 'min',
					'max_value' => 'max',
					'step'      => 'stepBy',
				) as $from => $to ) {
					if ( isset( $p[ $from ] ) && is_numeric( $p[ $from ] ) && '' !== (string) $p[ $from ] ) {
						$f[ $to ] = (float) $p[ $from ];
					}
				}
			}
			if ( 'content' === $type ) {
				$f['html']  = isset( $p['placeholder_text'] ) ? (string) $p['placeholder_text'] : '';
				$f['label'] = '';
			}
			if ( 'heading' === $type ) {
				$level      = isset( $p['level'] ) ? (int) preg_replace( '/\D/', '', (string) $p['level'] ) : 3;
				$f['level'] = max( 2, min( 4, $level ? $level : 3 ) );
			}
			if ( 'divider' === $type ) {
				$f['label'] = '';
			}
			if ( 'consent' === $type && ! empty( $p['legal_text'] ) ) {
				$f['label'] = trim( wp_strip_all_tags( (string) $p['legal_text'] ) );
			}
			if ( 'file' === $type ) {
				$f['accept'] = 'documents';
				$f['maxMb']  = 5;
				/* translators: %s: field label. */
				$report[] = sprintf( __( '%s: allowed file types were set to documents; check them in the builder.', 'formume' ), $f['label'] );
			}
			if ( 'hidden' === $type ) {
				$f['source'] = 'static';
			}
			if ( ! $layout && isset( $p['id'] ) ) {
				$map[ (string) $p['id'] ] = $id;
				if ( 'email' === $type && '' === $email ) {
					$email = $id;
				}
			}
			$fields[] = $f;
		}

		$notify = array();
		if ( ! isset( $settings['receive_email_alerts'] ) || ! empty( $settings['receive_email_alerts'] ) ) {
			$to = isset( $settings['email_recipient'] ) ? trim( (string) $settings['email_recipient'] ) : '';
			if ( ! empty( $settings['email_bccs'] ) ) {
				$to .= ( '' !== $to ? ', ' : '' ) . trim( (string) $settings['email_bccs'] );
				$report[] = __( 'The email alert had BCC addresses; they were added to the recipients.', 'formume' );
			}
			$notify[] = array(
				'id'      => 'n_1',
				'to'      => '' !== $to ? $to : '{admin_email}',
				'subject' => isset( $settings['alert_email_subject'] ) ? (string) $settings['alert_email_subject'] : '',
				'body'    => '{all_fields}',
			);
		}
		$emails = array( 'notify' => $notify );
		if ( ! empty( $settings['send_confirmation_email'] ) && '' !== $email ) {
			$emails['autoReply'] = array(
				'on'      => true,
				'to'      => $email,
				'subject' => isset( $settings['confirmation_email_subject'] ) ? (string) $settings['confirmation_email_subject'] : '',
				'body'    => trim( wp_strip_all_tags( html_entity_decode( isset( $settings['confirmation_email_content'] ) ? (string) $settings['confirmation_email_content'] : '', ENT_QUOTES, 'UTF-8' ) ) ),
			);
		}

		$after = array(
			'type'    => 'message',
			'message' => __( 'Thanks! We got your message.', 'formume' ),
		);
		if ( ! empty( $settings['redirect_url'] ) && preg_match( '#^https?://#i', (string) $settings['redirect_url'] ) ) {
			$after = array(
				'type' => 'redirect',
				'url'  => (string) $settings['redirect_url'],
			);
		} elseif ( ! empty( $settings['confirmation_message'] ) ) {
			// HappyForms keeps the message HTML-escaped.
			$after['message'] = html_entity_decode( (string) $settings['confirmation_message'], ENT_QUOTES, 'UTF-8' );
		}
		$options = array();
		if ( ! empty( $settings['submit_button_label'] ) ) {
			$options['submitLabel'] = (string) $settings['submit_button_label'];
		}
		return array(
			'title'  => (string) $title,
			'config' => array(
				'steps'   => $steps,
				'fields'  => $fields,
				'emails'  => $emails,
				'after'   => $after,
				'options' => $options,
			),
			'report' => array_values( array_unique( $report ) ),
			'map'    => $map,
		);
	}
}
