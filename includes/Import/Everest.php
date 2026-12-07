<?php
/**
 * Everest Forms → Formume: fields in their rows, choices, required, multi-part steps, email notifications and the
 * confirmation, with a report.
 *
 * @package Formume
 */

namespace Formume\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the JSON Everest Forms keeps in its form posts (form_fields, structure, settings). Nothing in Everest Forms
 * is changed.
 */
final class Everest {

	const TYPES = array(
		'first-name'     => 'text',
		'last-name'      => 'text',
		'text'           => 'text',
		'textarea'       => 'textarea',
		'wysiwyg'        => 'textarea',
		'email'          => 'email',
		'url'            => 'url',
		'phone'          => 'phone',
		'number'         => 'number',
		'range-slider'   => 'slider',
		'select'         => 'select',
		'radio'          => 'radio',
		'checkbox'       => 'checkbox',
		'yes-no'         => 'radio',
		'country'        => 'country',
		'address'        => 'address',
		'file-upload'    => 'file',
		'image-upload'   => 'file',
		'hidden'         => 'hidden',
		'privacy-policy' => 'consent',
		'rating'         => 'rating',
		'color'          => 'color',
		'html'           => 'content',
		'title'          => 'heading',
		'divider'        => 'divider',
	);

	/**
	 * Field types that never hold an answer and are left out without a report line.
	 */
	const SILENT = array( 'recaptcha', 'hcaptcha', 'turnstile', 'captcha', 'reset', 'progress', 'private-note' );

	/**
	 * Everest Forms forms on this site: id, title.
	 *
	 * @return array
	 */
	public static function forms() {
		$posts = get_posts(
			array(
				'post_type'   => 'everest_form',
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
	 * One Everest Forms form as a Formume form, or null.
	 *
	 * @param int $id Everest Forms form id.
	 * @return array|null
	 */
	public static function read( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || 'everest_form' !== $post->post_type ) {
			return null;
		}
		$data = json_decode( $post->post_content, true );
		return is_array( $data ) ? self::convert( $post->post_title, $data ) : null;
	}

	/**
	 * Field ids in the order the form shows them (rows, then columns), with each field's column count and part.
	 *
	 * @param array $data Everest Forms form data.
	 * @return array field id => array( 'cols' => int, 'part' => int )
	 */
	private static function layout( array $data ) {
		$fields = isset( $data['form_fields'] ) && is_array( $data['form_fields'] ) ? $data['form_fields'] : array();
		$rows   = isset( $data['structure'] ) && is_array( $data['structure'] ) ? $data['structure'] : array();
		$parts  = array(); // Row key => part number.
		if ( ! empty( $data['settings']['enable_multi_part'] ) && isset( $data['multi_part'] ) && is_array( $data['multi_part'] ) ) {
			foreach ( array_values( $data['multi_part'] ) as $i => $part ) {
				foreach ( isset( $part['rows'] ) && is_array( $part['rows'] ) ? $part['rows'] : array() as $row_key ) {
					$parts[ (string) $row_key ] = $i + 1;
				}
			}
		}
		$out = array();
		foreach ( $rows as $row_key => $grids ) {
			if ( ! is_array( $grids ) ) {
				continue;
			}
			$cols = max( 1, count( $grids ) );
			foreach ( $grids as $ids ) {
				foreach ( is_array( $ids ) ? $ids : array() as $fid ) {
					if ( isset( $fields[ $fid ] ) && ! isset( $out[ $fid ] ) ) {
						$out[ $fid ] = array(
							'cols' => in_array( $cols, array( 2, 3, 4 ), true ) ? (int) ( 12 / $cols ) : 12,
							'part' => isset( $parts[ (string) $row_key ] ) ? $parts[ (string) $row_key ] : 1,
						);
					}
				}
			}
		}
		// Fields the layout does not list still come over, at the end.
		foreach ( array_keys( $fields ) as $fid ) {
			if ( ! isset( $out[ $fid ] ) ) {
				$out[ $fid ] = array(
					'cols' => 12,
					'part' => 1,
				);
			}
		}
		return $out;
	}

	/**
	 * Converts the Everest Forms JSON. Pure (self-checks).
	 *
	 * @param string $title Title.
	 * @param array  $data  Everest Forms form data.
	 * @return array title, config, report, map
	 */
	public static function convert( $title, array $data ) {
		$source   = isset( $data['form_fields'] ) && is_array( $data['form_fields'] ) ? $data['form_fields'] : array();
		$settings = isset( $data['settings'] ) && is_array( $data['settings'] ) ? $data['settings'] : array();
		$fields   = array();
		$report   = array();
		$map      = array(); // Everest field id => Formume id.
		$meta     = array(); // Everest meta key => Formume id (for smart tags).
		$steps    = array(
			array(
				'id'    => 's_1',
				'title' => '',
			),
		);
		if ( ! empty( $settings['enable_multi_part'] ) && isset( $data['multi_part'] ) && is_array( $data['multi_part'] ) && count( $data['multi_part'] ) > 1 ) {
			$steps = array();
			foreach ( array_values( $data['multi_part'] ) as $i => $part ) {
				$steps[] = array(
					'id'    => 's_' . ( $i + 1 ),
					'title' => isset( $part['name'] ) ? wp_strip_all_tags( (string) $part['name'] ) : '',
				);
			}
		}
		$taken = array();
		foreach ( self::layout( $data ) as $fid => $place ) {
			$w     = $source[ $fid ];
			$wtype = isset( $w['type'] ) ? (string) $w['type'] : '';
			$label = isset( $w['label'] ) ? trim( wp_strip_all_tags( (string) $w['label'] ) ) : '';
			if ( in_array( $wtype, self::SILENT, true ) ) {
				continue;
			}
			$type = isset( self::TYPES[ $wtype ] ) ? self::TYPES[ $wtype ] : '';
			if ( 'date-time' === $wtype ) {
				$format = isset( $w['datetime_format'] ) ? (string) $w['datetime_format'] : 'date';
				$type   = 'time' === $format ? 'time' : 'date';
				if ( 'date-time' === $format ) {
					/* translators: %s: field label. */
					$report[] = sprintf( __( '%s asked for a date and a time; it came over as a date only.', 'formume' ), $label );
				}
			}
			if ( '' === $type ) {
				/* translators: 1: field label, 2: Everest Forms field type. */
				$report[] = sprintf( __( '%1$s (%2$s) has no match in Formume and was left out.', 'formume' ), '' !== $label ? $label : $wtype, $wtype );
				continue;
			}
			$id      = Cf7::id( '' !== $label ? $label : $type, $taken );
			$taken[] = $id;
			$step    = 's_' . min( count( $steps ), max( 1, (int) $place['part'] ) );
			$f       = array(
				'id'       => $id,
				'type'     => $type,
				'label'    => '' !== $label ? $label : ucfirst( $type ),
				'required' => ! empty( $w['required'] ) || 'consent' === $type,
				'step'     => $step,
				'cols'     => $place['cols'],
			);
			if ( ! empty( $w['description'] ) ) {
				$f['help'] = wp_strip_all_tags( (string) $w['description'] );
			}
			if ( ! empty( $w['placeholder'] ) && is_string( $w['placeholder'] ) ) {
				$f['placeholder'] = (string) $w['placeholder'];
			}
			if ( isset( $w['default_value'] ) && is_scalar( $w['default_value'] ) && '' !== (string) $w['default_value'] && in_array( $type, array( 'text', 'textarea', 'email', 'phone', 'url', 'number', 'hidden' ), true ) ) {
				$f['default'] = (string) $w['default_value'];
			}
			if ( in_array( $type, array( 'select', 'radio', 'checkbox' ), true ) ) {
				$opts = array();
				if ( 'yes-no' === $wtype ) {
					$opts = array(
						isset( $w['yes_value'] ) && '' !== (string) $w['yes_value'] ? (string) $w['yes_value'] : __( 'Yes', 'formume' ),
						isset( $w['no_value'] ) && '' !== (string) $w['no_value'] ? (string) $w['no_value'] : __( 'No', 'formume' ),
					);
				}
				foreach ( isset( $w['choices'] ) && is_array( $w['choices'] ) ? $w['choices'] : array() as $c ) {
					if ( is_array( $c ) && isset( $c['label'] ) && '' !== trim( (string) $c['label'] ) ) {
						$opts[] = wp_strip_all_tags( (string) $c['label'] );
					}
				}
				$f['options'] = $opts;
				if ( 'select' === $type && ! empty( $w['multiple_choices'] ) ) {
					$f['type'] = 'multiselect';
				}
			}
			if ( 'consent' === $type ) {
				$consent = isset( $w['consent_message'] ) ? trim( wp_strip_all_tags( (string) $w['consent_message'] ) ) : '';
				if ( '' !== $consent ) {
					$f['label'] = $consent;
				}
			}
			if ( 'content' === $type ) {
				$f['html']  = isset( $w['code'] ) ? (string) $w['code'] : '';
				$f['label'] = '';
			}
			if ( 'heading' === $type ) {
				$f['level'] = 3;
			}
			if ( 'divider' === $type ) {
				$f['label'] = '';
			}
			if ( in_array( $type, array( 'number', 'slider' ), true ) ) {
				foreach ( array(
					'min_value' => 'min',
					'max_value' => 'max',
					'step'      => 'stepBy',
				) as $from => $to ) {
					if ( isset( $w[ $from ] ) && is_numeric( $w[ $from ] ) ) {
						$f[ $to ] = (float) $w[ $from ];
					}
				}
			}
			if ( 'rating' === $type ) {
				$f['max'] = isset( $w['number_of_stars'] ) ? (int) $w['number_of_stars'] : 5;
			}
			if ( 'file' === $type ) {
				$f['maxMb']  = isset( $w['max_size'] ) && (int) $w['max_size'] ? (int) $w['max_size'] : 5;
				$f['max']    = isset( $w['max_file_number'] ) && (int) $w['max_file_number'] ? max( 1, min( 5, (int) $w['max_file_number'] ) ) : 1;
				$f['accept'] = 'image-upload' === $wtype ? 'images' : 'documents';
				if ( 'file-upload' === $wtype ) {
					/* translators: %s: field label. */
					$report[] = sprintf( __( '%s: allowed file types were set to documents; check them in the builder.', 'formume' ), $f['label'] );
				}
			}
			if ( 'hidden' === $type ) {
				$f['source'] = 'static';
			}
			if ( ! empty( $w['conditional_logic_status'] ) ) {
				/* translators: %s: field label. */
				$report[] = sprintf( __( '%s had conditional logic; add it again as a rule in the Logic tab.', 'formume' ), $f['label'] );
			}
			if ( ! in_array( $type, array( 'content', 'heading', 'divider' ), true ) ) {
				$map[ (string) $fid ] = $id;
				if ( ! empty( $w['meta-key'] ) ) {
					$meta[ (string) $w['meta-key'] ] = $id;
				}
			}
			$fields[] = $f;
		}

		$tag    = static function ( $text ) use ( $map, $meta ) {
			$text = preg_replace_callback(
				'/\{field_id="([^"]+)"\}/',
				static function ( $m ) use ( $map, $meta ) {
					$key  = $m[1];
					$last = substr( (string) strrchr( '_' . $key, '_' ), 1 );
					if ( isset( $map[ $key ] ) ) {
						return '{' . $map[ $key ] . '}';
					}
					if ( isset( $map[ $last ] ) ) {
						return '{' . $map[ $last ] . '}';
					}
					$base = preg_replace( '/_[^_]+$/', '', $key );
					return isset( $meta[ $key ] ) ? '{' . $meta[ $key ] . '}' : ( isset( $meta[ $base ] ) ? '{' . $meta[ $base ] . '}' : '' );
				},
				(string) $text
			);
			return str_replace(
				array( '{form_name}', '{current_date}', '{referrer_url}' ),
				array( '{form}', '{date}', '{page_url}' ),
				$text
			);
		};
		$notify = array();
		$conns  = isset( $settings['email'] ) && is_array( $settings['email'] ) ? $settings['email'] : array();
		if ( isset( $conns['evf_to_email'] ) ) {
			$conns = array( 'connection_1' => $conns ); // Forms saved before connections existed.
		}
		if ( isset( $settings['email']['enable_email_notification'] ) && '0' === (string) $settings['email']['enable_email_notification'] ) {
			$conns = array();
		}
		foreach ( $conns as $n ) {
			if ( count( $notify ) >= 10 || ! is_array( $n ) || ! isset( $n['evf_to_email'] ) ) {
				continue;
			}
			if ( isset( $n['enable_email_notification'] ) && '0' === (string) $n['enable_email_notification'] ) {
				continue;
			}
			$notify[] = array(
				'id'      => 'n_' . ( count( $notify ) + 1 ),
				'to'      => $tag( '' !== trim( (string) $n['evf_to_email'] ) ? $n['evf_to_email'] : '{admin_email}' ),
				'subject' => $tag( isset( $n['evf_email_subject'] ) ? $n['evf_email_subject'] : '' ),
				'body'    => trim( wp_strip_all_tags( $tag( isset( $n['evf_email_message'] ) && '' !== trim( (string) $n['evf_email_message'] ) ? $n['evf_email_message'] : '{all_fields}' ) ) ),
			);
			if ( ! empty( $n['conditional_logic_status'] ) ) {
				$report[] = __( 'A notification had conditions; add them again in the Emails tab.', 'formume' );
			}
		}

		$after = array(
			'type'    => 'message',
			'message' => __( 'Thanks! We got your message.', 'formume' ),
		);
		$redir = isset( $settings['redirect_to'] ) ? (string) $settings['redirect_to'] : 'same';
		if ( in_array( $redir, array( 'external_url', '2' ), true ) && ! empty( $settings['external_url'] ) ) {
			$after = array(
				'type' => 'redirect',
				'url'  => (string) $settings['external_url'],
			);
		} elseif ( in_array( $redir, array( 'custom_page', '1' ), true ) && ! empty( $settings['custom_page'] ) && function_exists( 'get_permalink' ) ) {
			$after = array(
				'type' => 'redirect',
				'url'  => (string) get_permalink( (int) $settings['custom_page'] ),
			);
		} elseif ( ! empty( $settings['successful_form_submission_message'] ) ) {
			$after['message'] = (string) $settings['successful_form_submission_message'];
		}
		$options = array();
		if ( ! empty( $settings['submit_button_text'] ) ) {
			$options['submitLabel'] = (string) $settings['submit_button_text'];
		}
		return array(
			'title'  => '' !== (string) $title ? $title : ( isset( $settings['form_title'] ) ? (string) $settings['form_title'] : '' ),
			'config' => array(
				'steps'   => $steps,
				'fields'  => $fields,
				'emails'  => array( 'notify' => $notify ),
				'after'   => $after,
				'options' => $options,
			),
			'report' => array_values( array_unique( $report ) ),
			'map'    => $map,
		);
	}
}
