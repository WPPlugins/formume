<?php
/**
 * WPForms → Formume: fields, choices, required, page breaks as steps, notifications and the confirmation, with a report.
 *
 * @package Formume
 */

namespace Formume\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the JSON WPForms keeps in its form posts. Nothing in WPForms is changed.
 */
final class WpForms {

	const TYPES = array(
		'name'          => 'name',
		'email'         => 'email',
		'text'          => 'text',
		'textarea'      => 'textarea',
		'number'        => 'number',
		'number-slider' => 'slider',
		'phone'         => 'phone',
		'url'           => 'url',
		'select'        => 'select',
		'radio'         => 'radio',
		'checkbox'      => 'checkbox',
		'address'       => 'address',
		'file-upload'   => 'file',
		'hidden'        => 'hidden',
		'gdpr-checkbox' => 'consent',
		'rating'        => 'rating',
		'html'          => 'content',
		'content'       => 'content',
		'divider'       => 'heading',
	);

	/**
	 * WPForms forms on this site: id, title.
	 *
	 * @return array
	 */
	public static function forms() {
		if ( ! post_type_exists( 'wpforms' ) ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'   => 'wpforms',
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
	 * One WPForms form as a Formume form, or null.
	 *
	 * @param int $id WPForms form id.
	 * @return array|null
	 */
	public static function read( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || 'wpforms' !== $post->post_type ) {
			return null;
		}
		$data = json_decode( $post->post_content, true );
		return is_array( $data ) ? self::convert( $post->post_title, $data ) : null;
	}

	/**
	 * Converts the WPForms JSON. Pure (self-checks).
	 *
	 * @param string $title Title.
	 * @param array  $data  WPForms form data.
	 * @return array title, config, report
	 */
	public static function convert( $title, array $data ) {
		$fields = array();
		$report = array();
		$map    = array(); // WPForms field id => Formume id.
		$steps  = array(
			array(
				'id'    => 's_1',
				'title' => '',
			),
		);
		$step   = 's_1';
		foreach ( isset( $data['fields'] ) && is_array( $data['fields'] ) ? $data['fields'] : array() as $w ) {
			$wtype = isset( $w['type'] ) ? (string) $w['type'] : '';
			$label = isset( $w['label'] ) ? wp_strip_all_tags( (string) $w['label'] ) : '';
			if ( 'pagebreak' === $wtype ) {
				if ( isset( $w['position'] ) && 'bottom' === $w['position'] ) {
					continue;
				}
				$step    = 's_' . ( count( $steps ) + 1 );
				$steps[] = array(
					'id'    => $step,
					'title' => isset( $w['title'] ) ? (string) $w['title'] : '',
				);
				continue;
			}
			if ( 'date-time' === $wtype ) {
				$format = isset( $w['format'] ) ? (string) $w['format'] : 'date-time';
				$wtype  = 'time' === $format ? '_time' : '_date';
				if ( 'date-time' === $format ) {
					/* translators: %s: field label. */
					$report[] = sprintf( __( '%s asked for a date and a time; it came over as a date only.', 'formume' ), $label );
				}
			}
			$type = '_date' === $wtype ? 'date' : ( '_time' === $wtype ? 'time' : ( isset( self::TYPES[ $wtype ] ) ? self::TYPES[ $wtype ] : '' ) );
			if ( '' === $type ) {
				/* translators: 1: field label, 2: WPForms field type. */
				$report[] = sprintf( __( '%1$s (%2$s) has no match in Formume and was left out.', 'formume' ), '' !== $label ? $label : $wtype, $wtype );
				continue;
			}
			$id = Cf7::id( '' !== $label ? $label : $type, array_values( $map ) );
			$f  = array(
				'id'       => $id,
				'type'     => $type,
				'label'    => '' !== $label ? $label : ucfirst( $type ),
				'required' => ! empty( $w['required'] ) || 'consent' === $type,
				'step'     => $step,
				'cols'     => isset( $w['size'] ) && 'small' === $w['size'] ? 6 : 12,
			);
			if ( ! empty( $w['description'] ) ) {
				$f['help'] = wp_strip_all_tags( (string) $w['description'] );
			}
			if ( ! empty( $w['placeholder'] ) ) {
				$f['placeholder'] = (string) $w['placeholder'];
			}
			if ( isset( $w['choices'] ) && is_array( $w['choices'] ) ) {
				$opts = array();
				foreach ( $w['choices'] as $c ) {
					if ( isset( $c['label'] ) && '' !== trim( (string) $c['label'] ) ) {
						$opts[] = wp_strip_all_tags( (string) $c['label'] );
					}
				}
				if ( 'consent' === $type ) {
					$f['label'] = $opts ? $opts[0] : $f['label'];
				} else {
					$f['options'] = $opts;
				}
				if ( 'select' === $type && ! empty( $w['multiple'] ) ) {
					$f['type'] = 'multiselect';
				}
			}
			if ( 'content' === $type ) {
				$f['html'] = isset( $w['code'] ) ? (string) $w['code'] : ( isset( $w['content'] ) ? (string) $w['content'] : '' );
				$f['label'] = '';
			}
			if ( 'heading' === $type ) {
				$f['level'] = 3;
			}
			if ( 'slider' === $type ) {
				$f['min'] = isset( $w['min'] ) ? (float) $w['min'] : 0;
				$f['max'] = isset( $w['max'] ) ? (float) $w['max'] : 10;
			}
			if ( 'rating' === $type ) {
				$f['max'] = isset( $w['scale'] ) ? (int) $w['scale'] : 5;
			}
			if ( 'file' === $type ) {
				$f['maxMb']  = isset( $w['max_size'] ) && (int) $w['max_size'] ? (int) $w['max_size'] : 5;
				$f['max']    = isset( $w['max_file_number'] ) ? max( 1, min( 5, (int) $w['max_file_number'] ) ) : 1;
				$f['accept'] = 'documents';
				$report[]    = __( 'File upload: allowed file types were set to documents; check them in the builder.', 'formume' );
			}
			if ( 'hidden' === $type && isset( $w['default_value'] ) ) {
				$f['default'] = (string) $w['default_value'];
			}
			if ( ! empty( $w['conditional_logic'] ) ) {
				/* translators: %s: field label. */
				$report[] = sprintf( __( '%s had conditional logic; add it again as a rule in the Logic tab.', 'formume' ), $f['label'] );
			}
			if ( isset( $w['id'] ) ) {
				$map[ (string) $w['id'] ] = $id;
			}
			$fields[] = $f;
		}

		$settings = isset( $data['settings'] ) && is_array( $data['settings'] ) ? $data['settings'] : array();
		$tag      = static function ( $text ) use ( $map ) {
			$text = preg_replace_callback(
				'/\{field_id="(\d+)(?:\|[^"]*)?"\}/',
				static function ( $m ) use ( $map ) {
					return isset( $map[ $m[1] ] ) ? '{' . $map[ $m[1] ] . '}' : '';
				},
				(string) $text
			);
			return str_replace( array( '{form_name}', '{page_url}', '{url_referer}', '{date format="m/d/Y"}', '{site_name}' ), array( '{form}', '{page_url}', '{page_url}', '{date}', '{site_name}' ), $text );
		};
		$notify = array();
		foreach ( isset( $settings['notifications'] ) && is_array( $settings['notifications'] ) ? $settings['notifications'] : array() as $n ) {
			if ( count( $notify ) >= 10 || ! is_array( $n ) ) {
				continue;
			}
			$notify[] = array(
				'id'      => 'n_' . ( count( $notify ) + 1 ),
				'to'      => $tag( isset( $n['email'] ) ? $n['email'] : '{admin_email}' ),
				'subject' => $tag( isset( $n['subject'] ) ? $n['subject'] : '' ),
				'body'    => trim( wp_strip_all_tags( $tag( isset( $n['message'] ) ? $n['message'] : '{all_fields}' ) ) ),
			);
			if ( ! empty( $n['conditional_logic'] ) ) {
				$report[] = __( 'A notification had conditions; add them again in the Emails tab.', 'formume' );
			}
		}
		$after = array(
			'type'    => 'message',
			'message' => __( 'Thanks! We got your message.', 'formume' ),
		);
		$conf  = isset( $settings['confirmations'] ) && is_array( $settings['confirmations'] ) ? reset( $settings['confirmations'] ) : null;
		if ( is_array( $conf ) ) {
			$ctype = isset( $conf['type'] ) ? $conf['type'] : 'message';
			if ( 'redirect' === $ctype && ! empty( $conf['redirect'] ) ) {
				$after = array(
					'type' => 'redirect',
					'url'  => (string) $conf['redirect'],
				);
			} elseif ( 'page' === $ctype && ! empty( $conf['page'] ) && function_exists( 'get_permalink' ) ) {
				$after = array(
					'type' => 'redirect',
					'url'  => (string) get_permalink( (int) $conf['page'] ),
				);
			} elseif ( ! empty( $conf['message'] ) ) {
				$after['message'] = (string) $conf['message'];
			}
		}
		$options = array();
		if ( ! empty( $settings['submit_text'] ) ) {
			$options['submitLabel'] = (string) $settings['submit_text'];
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
