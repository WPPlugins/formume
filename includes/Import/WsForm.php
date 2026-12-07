<?php
/**
 * WS Form → Formume: fields, choices, required, widths, tabs as steps, the Send Email, Show Message and Redirect
 * actions, with a report.
 *
 * @package Formume
 */

namespace Formume\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the form WS Form keeps in {prefix}wsf_form.published (the whole published form as JSON: tabs → sections →
 * fields, each with its meta). Nothing in WS Form is changed.
 */
final class WsForm {

	/**
	 * WS Form field type => Formume type ('' = layout handled below).
	 */
	const TYPES = array(
		'text'       => 'text',
		'search'     => 'text',
		'textarea'   => 'textarea',
		'number'     => 'number',
		'tel'        => 'phone',
		'email'      => 'email',
		'url'        => 'url',
		'select'     => 'select',
		'checkbox'   => 'checkbox',
		'radio'      => 'radio',
		'datetime'   => 'date',
		'range'      => 'slider',
		'color'      => 'color',
		'rating'     => 'rating',
		'file'       => 'file',
		'hidden'     => 'hidden',
		'texteditor' => 'content',
		'html'       => 'content',
		'legal'      => 'content',
		'message'    => 'content',
		'divider'    => 'divider',
	);

	/**
	 * Buttons and helpers that need nothing in Formume (it has its own buttons).
	 */
	const SKIP = array( 'submit', 'save', 'reset', 'clear', 'tab_previous', 'tab_next', 'button', 'section_add', 'section_delete', 'section_up', 'section_down', 'section_icons', 'spacer', 'note' );

	/**
	 * WS Form forms on this site: id, title.
	 *
	 * @return array
	 */
	public static function forms() {
		global $wpdb;
		$table = $wpdb->prefix . 'wsf_form';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- another plugin's table, read once.
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, label FROM %i WHERE status <> %s ORDER BY id DESC LIMIT 200', $table, 'trash' ) );
		return array_map(
			static function ( $r ) {
				return array(
					'id'    => (int) $r->id,
					'title' => (string) $r->label,
				);
			},
			is_array( $rows ) ? $rows : array()
		);
	}

	/**
	 * One WS Form form as a Formume form, or null.
	 *
	 * @param int $id WS Form form id.
	 * @return array|null
	 */
	public static function read( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- another plugin's table, read once.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT label, published FROM %i WHERE id = %d AND status <> %s', $wpdb->prefix . 'wsf_form', (int) $id, 'trash' ) );
		if ( ! $row ) {
			return null;
		}
		$data = json_decode( (string) $row->published, true );
		// Never published: WS Form's own reader builds the draft (only while WS Form is active).
		if ( ! is_array( $data ) && class_exists( 'WS_Form_Form' ) ) {
			try {
				$form     = new \WS_Form_Form();
				$form->id = (int) $id;
				$data     = json_decode( (string) wp_json_encode( $form->db_read( true, true, false, false, true ) ), true );
			} catch ( \Exception $e ) {
				$data = null;
			}
		}
		if ( ! is_array( $data ) ) {
			return null;
		}
		$data['label'] = (string) $row->label;
		return self::convert( $data, (string) get_bloginfo( 'name' ) );
	}

	/**
	 * Converts a WS Form form (the published JSON, decoded). Pure (self-checks).
	 *
	 * @param array  $data      Form: label, meta, groups[ sections[ fields ] ].
	 * @param string $site_name Site name, for #blog_name in labels.
	 * @return array title, config, report, map
	 */
	public static function convert( array $data, $site_name = '' ) {
		$fields = array();
		$report = array();
		$map    = array(); // WS Form field id => Formume id.
		$ids    = array();
		$steps  = array();
		$submit = '';
		$groups = isset( $data['groups'] ) && is_array( $data['groups'] ) ? array_values( $data['groups'] ) : array();
		$add    = static function ( array $f ) use ( &$fields, &$ids ) {
			$ids[]    = $f['id'];
			$fields[] = $f;
		};

		foreach ( $groups as $gi => $g ) {
			$step    = 's_' . ( $gi + 1 );
			$steps[] = array(
				'id'    => $step,
				'title' => count( $groups ) > 1 && isset( $g['label'] ) ? (string) $g['label'] : '',
			);
			foreach ( isset( $g['sections'] ) && is_array( $g['sections'] ) ? $g['sections'] : array() as $s ) {
				$smeta = isset( $s['meta'] ) && is_array( $s['meta'] ) ? $s['meta'] : array();
				if ( self::on( $smeta, 'label_render' ) && ! empty( $s['label'] ) ) {
					$add(
						array(
							'id'    => Cf7::id( (string) $s['label'], $ids ),
							'type'  => 'heading',
							'label' => (string) $s['label'],
							'level' => 3,
							'step'  => $step,
							'cols'  => 12,
						)
					);
				}
				if ( self::on( $smeta, 'section_repeatable' ) ) {
					/* translators: %s: section name. */
					$report[] = sprintf( __( 'Section "%s" was repeatable; its fields came over once.', 'formume' ), isset( $s['label'] ) ? (string) $s['label'] : '' );
				}
				foreach ( isset( $s['fields'] ) && is_array( $s['fields'] ) ? $s['fields'] : array() as $w ) {
					$wtype = isset( $w['type'] ) ? (string) $w['type'] : '';
					$meta  = isset( $w['meta'] ) && is_array( $w['meta'] ) ? $w['meta'] : array();
					$label = isset( $w['label'] ) ? trim( wp_strip_all_tags( (string) $w['label'] ) ) : '';
					if ( 'submit' === $wtype && '' !== $label ) {
						$submit = $label;
					}
					if ( in_array( $wtype, self::SKIP, true ) ) {
						continue;
					}
					$type = isset( self::TYPES[ $wtype ] ) ? self::TYPES[ $wtype ] : '';
					if ( '' === $type ) {
						$report[] = 'password' === $wtype
							/* translators: %s: field label. */
							? sprintf( __( 'Password field "%s" was left out: Formume does not collect passwords.', 'formume' ), $label )
							/* translators: 1: field label, 2: WS Form field type. */
							: sprintf( __( '%1$s (%2$s) has no match in Formume and was left out.', 'formume' ), '' !== $label ? $label : $wtype, $wtype );
						continue;
					}
					$f = self::field( $type, $wtype, $w, $meta, $label, $site_name, $report );
					if ( null === $f ) {
						continue;
					}
					$f['id']   = Cf7::id( '' !== $f['label'] ? $f['label'] : $f['type'], $ids );
					$f['step'] = $step;
					if ( ! in_array( $f['type'], array( 'content', 'heading', 'divider' ), true ) && isset( $w['id'] ) ) {
						$map[ (string) $w['id'] ] = $f['id'];
					}
					$add( $f );
				}
			}
		}

		$fmeta = isset( $data['meta'] ) && is_array( $data['meta'] ) ? $data['meta'] : array();
		if ( self::rows( isset( $fmeta['conditional'] ) ? $fmeta['conditional'] : null ) ) {
			$report[] = __( 'The form had conditional logic; add it again as rules in the Logic tab.', 'formume' );
		}

		// Actions: a data grid of rows ( label, JSON {id, meta, events} ).
		$tag    = static function ( $text ) use ( $map ) {
			$text = preg_replace_callback(
				'/#field\((\d+)[^)]*\)/',
				static function ( $m ) use ( $map ) {
					return isset( $map[ $m[1] ] ) ? '{' . $map[ $m[1] ] . '}' : '';
				},
				(string) $text
			);
			return str_replace(
				array( '#email_submission', '#blog_admin_email', '#blog_name', '#form_label', '#post_url', '#url', '#blog_date_custom', '#server_date_custom' ),
				array( '{all_fields}', '{admin_email}', '{site_name}', '{form}', '{page_url}', '{page_url}', '{date}', '{date}' ),
				$text
			);
		};
		$notify = array();
		$after  = array(
			'type'    => 'message',
			'message' => __( 'Thanks! We got your message.', 'formume' ),
		);
		$left   = false;
		foreach ( self::rows( isset( $fmeta['action'] ) ? $fmeta['action'] : null ) as $row ) {
			if ( ! empty( $row['disabled'] ) && 'on' === $row['disabled'] ) {
				continue;
			}
			$act = isset( $row['data'][1] ) ? ( is_array( $row['data'][1] ) ? $row['data'][1] : json_decode( (string) $row['data'][1], true ) ) : null;
			if ( ! is_array( $act ) || empty( $act['id'] ) ) {
				continue;
			}
			$am = isset( $act['meta'] ) && is_array( $act['meta'] ) ? $act['meta'] : array();
			switch ( (string) $act['id'] ) {
				case 'email':
					if ( count( $notify ) >= 10 ) {
						break;
					}
					$to = array();
					foreach ( isset( $am['action_email_to'] ) && is_array( $am['action_email_to'] ) ? $am['action_email_to'] : array() as $r ) {
						if ( is_array( $r ) && ! empty( $r['action_email_email'] ) ) {
							$to[] = $tag( $r['action_email_email'] );
						}
					}
					$subject = $tag( isset( $am['action_email_subject'] ) ? $am['action_email_subject'] : '' );
					$editor  = isset( $am['action_email_message_editor'] ) ? (string) $am['action_email_message_editor'] : 'text_editor';
					$body    = isset( $am[ 'action_email_message_' . $editor ] ) ? (string) $am[ 'action_email_message_' . $editor ] : '#email_submission';
					$body    = preg_replace( '#<br\s*/?>|</(?:p|div|h[1-6]|li|tr)>#i', "\n", str_replace( '#email_subject', $subject, $tag( $body ) ) );
					$body    = trim( preg_replace( "/\n{3,}/", "\n\n", wp_strip_all_tags( $body ) ) );
					$notify[] = array(
						'id'      => 'n_' . ( count( $notify ) + 1 ),
						'to'      => $to ? implode( ', ', $to ) : '{admin_email}',
						'subject' => '' !== $subject ? $subject : __( 'New entry: {form}', 'formume' ),
						'body'    => '' !== $body ? $body : '{all_fields}',
					);
					$left = $left || (bool) preg_match( '/#[a-z_]+/', $subject . ' ' . $body );
					break;
				case 'message':
					if ( ! empty( $am['action_message_message'] ) ) {
						$after = array(
							'type'    => 'message',
							'message' => (string) $am['action_message_message'],
						);
					}
					break;
				case 'redirect':
					$url = isset( $am['action_redirect_url'] ) ? (string) $am['action_redirect_url'] : '';
					if ( preg_match( '#^https?://#i', $url ) ) {
						$after = array(
							'type' => 'redirect',
							'url'  => $url,
						);
					} else {
						$report[] = __( 'The Redirect action could not be brought over; set the after-submit page again.', 'formume' );
					}
					break;
				case 'database':
					break;
				default:
					/* translators: %s: WS Form action name. */
					$report[] = sprintf( __( 'The "%s" action was not brought over.', 'formume' ), isset( $row['data'][0] ) ? (string) $row['data'][0] : (string) $act['id'] );
			}
		}
		if ( $left ) {
			$report[] = __( 'Some WS Form variables (#…) in an email could not be translated; check the Emails tab.', 'formume' );
		}

		return array(
			'title'  => isset( $data['label'] ) ? (string) $data['label'] : '',
			'config' => array(
				'steps'   => $steps ? $steps : array(
					array(
						'id'    => 's_1',
						'title' => '',
					),
				),
				'fields'  => $fields,
				'emails'  => array( 'notify' => $notify ),
				'after'   => $after,
				'options' => '' !== $submit ? array( 'submitLabel' => $submit ) : array(),
			),
			'report' => array_values( array_unique( $report ) ),
			'map'    => $map,
		);
	}

	/**
	 * One WS Form field as Formume settings (without id and step), or null when it is left out.
	 *
	 * @param string $type      Formume type.
	 * @param string $wtype     WS Form type.
	 * @param array  $w         Field.
	 * @param array  $meta      Field meta.
	 * @param string $label     Plain label.
	 * @param string $site_name Site name.
	 * @param array  $report    Report lines (added to).
	 * @return array|null
	 */
	private static function field( $type, $wtype, array $w, array $meta, $label, $site_name, array &$report ) {
		$f = array(
			'type'     => $type,
			'label'    => $label,
			'required' => self::on( $meta, 'required' ),
			'cols'     => isset( $meta['breakpoint_size_25'] ) && is_numeric( $meta['breakpoint_size_25'] ) ? max( 1, min( 12, (int) $meta['breakpoint_size_25'] ) ) : 12,
		);
		if ( ! empty( $meta['help'] ) && false === strpos( (string) $meta['help'], '#' ) ) {
			$f['help'] = wp_strip_all_tags( (string) $meta['help'] );
		}
		if ( ! empty( $meta['placeholder'] ) ) {
			$f['placeholder'] = (string) $meta['placeholder'];
		}
		foreach ( $meta as $k => $v ) {
			if ( 0 === strpos( (string) $k, 'default_value' ) && is_scalar( $v ) && '' !== (string) $v && false === strpos( (string) $v, '#' ) ) {
				$f['default'] = (string) $v;
				break;
			}
		}
		if ( ! empty( $meta['max_length'] ) && is_numeric( $meta['max_length'] ) ) {
			$f['maxLength'] = (int) $meta['max_length'];
		}
		foreach ( array( 'min' => 'min', 'max' => 'max', 'step' => 'stepBy' ) as $from => $to ) {
			if ( in_array( $type, array( 'number', 'slider' ), true ) && isset( $meta[ $from ] ) && is_numeric( $meta[ $from ] ) ) {
				$f[ $to ] = $meta[ $from ] + 0;
			}
		}

		switch ( $wtype ) {
			case 'select':
			case 'checkbox':
			case 'radio':
				$f['options'] = self::options( $meta, $wtype, $site_name );
				if ( count( $f['options'] ) > 100 ) {
					/* translators: %s: field label. */
					$report[] = sprintf( __( '%s had more than 100 choices; the first 100 came over.', 'formume' ), $label );
				}
				if ( 'select' === $wtype && self::on( $meta, 'multiple' ) ) {
					$f['type'] = 'multiselect';
				}
				// One required tick box ("I consent to …") is a consent field.
				$rows = self::rows( isset( $meta['data_grid_checkbox'] ) ? $meta['data_grid_checkbox'] : null );
				if ( 'checkbox' === $wtype && 1 === count( $rows ) && ( self::on( $rows[0], 'required' ) || $f['required'] ) && $f['options'] ) {
					$f = array(
						'type'     => 'consent',
						'label'    => $f['options'][0]['label'],
						'required' => true,
						'cols'     => $f['cols'],
					);
				}
				if ( ! empty( $meta['data_source_id'] ) ) {
					/* translators: %s: field label. */
					$report[] = sprintf( __( '%s filled its choices from a data source; check the choices in the builder.', 'formume' ), $label );
				}
				break;
			case 'datetime':
				$input = isset( $meta['input_type_datetime'] ) ? (string) $meta['input_type_datetime'] : 'date';
				if ( 'time' === $input ) {
					$f['type'] = 'time';
				} elseif ( 'datetime-local' === $input ) {
					/* translators: %s: field label. */
					$report[] = sprintf( __( '%s asked for a date and a time; it came over as a date only.', 'formume' ), $label );
				} elseif ( 'date' !== $input ) {
					$f['type'] = 'text';
					/* translators: 1: field label, 2: month or week. */
					$report[] = sprintf( __( '%1$s asked for a %2$s; it came over as a text field.', 'formume' ), $label, $input );
				}
				break;
			case 'textarea':
				if ( isset( $meta['input_type_textarea'] ) && in_array( $meta['input_type_textarea'], array( 'tinymce', 'html' ), true ) ) {
					/* translators: %s: field label. */
					$report[] = sprintf( __( '%s was a rich text editor; it came over as a paragraph box.', 'formume' ), $label );
				}
				break;
			case 'rating':
				$f['max'] = isset( $meta['rating_max'] ) ? (int) $meta['rating_max'] : 5;
				break;
			case 'file':
				$f['accept'] = 'documents';
				$f['max']    = self::on( $meta, 'multiple_file' ) ? 5 : 1;
				$report[]    = __( 'File upload: allowed file types were set to documents; check them in the builder.', 'formume' );
				break;
			case 'hidden':
				$def         = isset( $meta['default_value'] ) ? (string) $meta['default_value'] : '';
				$f['source'] = 'static';
				if ( preg_match( '/^#query_var\(\s*"?([A-Za-z0-9_\-]+)"?\s*\)$/', $def, $m ) ) {
					$f['source'] = 'url';
					$f['key']    = $m[1];
				} elseif ( in_array( $def, array( '#post_url', '#url' ), true ) ) {
					$f['source'] = 'page';
				} elseif ( false !== strpos( $def, '#' ) ) {
					/* translators: %s: field label. */
					$report[] = sprintf( __( 'Hidden field "%s" was filled by a WS Form variable; set its value again in the builder.', 'formume' ), $label );
				} else {
					$f['default'] = $def;
				}
				break;
			case 'texteditor':
			case 'legal':
			case 'message':
				$f['html']  = isset( $meta['text_editor'] ) ? (string) $meta['text_editor'] : '';
				$f['label'] = '';
				break;
			case 'html':
				$f['html']  = isset( $meta['html_editor'] ) ? (string) $meta['html_editor'] : '';
				$f['label'] = '';
				break;
			case 'divider':
				$f['label'] = '';
				$f['cols']  = 12;
				break;
		}
		if ( 'content' === $f['type'] && '' === trim( $f['html'] ) ) {
			return null;
		}
		return $f;
	}

	/**
	 * Choices of a select / checkbox / radio field from its data grid.
	 *
	 * @param array  $meta      Field meta.
	 * @param string $wtype     select, checkbox or radio.
	 * @param string $site_name Site name.
	 * @return array
	 */
	private static function options( array $meta, $wtype, $site_name ) {
		$lcol = isset( $meta[ $wtype . '_field_label' ] ) ? (int) $meta[ $wtype . '_field_label' ] : 0;
		$vcol = isset( $meta[ $wtype . '_field_value' ] ) ? (int) $meta[ $wtype . '_field_value' ] : $lcol;
		$out  = array();
		foreach ( self::rows( isset( $meta[ 'data_grid_' . $wtype ] ) ? $meta[ 'data_grid_' . $wtype ] : null ) as $r ) {
			$cells = isset( $r['data'] ) && is_array( $r['data'] ) ? array_values( $r['data'] ) : array();
			$text  = static function ( $i ) use ( $cells, $site_name ) {
				$v = isset( $cells[ $i ] ) && is_scalar( $cells[ $i ] ) ? (string) $cells[ $i ] : '';
				return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( '' !== $site_name ? str_replace( '#blog_name', $site_name, $v ) : $v ) ) );
			};
			$label = $text( $lcol );
			$value = $text( $vcol );
			if ( '' === $label || false !== strpos( $label, '#data_grid_row' ) ) {
				// Styled choices keep markup in the label column; use the first plain cell.
				foreach ( array_keys( $cells ) as $i ) {
					if ( '' !== $text( $i ) && false === strpos( $text( $i ), '#' ) ) {
						$label = $text( $i );
						break;
					}
				}
			}
			if ( '' === $value || false !== strpos( $value, '#data_grid_row' ) ) {
				$value = $label;
			}
			if ( '' !== $label ) {
				$out[] = array(
					'label' => $label,
					'value' => $value,
				);
			}
		}
		return $out;
	}

	/**
	 * Rows of a WS Form data grid (all groups).
	 *
	 * @param mixed $grid Data grid.
	 * @return array
	 */
	private static function rows( $grid ) {
		$out = array();
		foreach ( is_array( $grid ) && isset( $grid['groups'] ) && is_array( $grid['groups'] ) ? $grid['groups'] : array() as $g ) {
			foreach ( is_array( $g ) && isset( $g['rows'] ) && is_array( $g['rows'] ) ? $g['rows'] : array() as $r ) {
				if ( is_array( $r ) ) {
					$out[] = $r;
				}
			}
		}
		return $out;
	}

	/**
	 * Whether a WS Form switch is on.
	 *
	 * @param array  $meta Meta.
	 * @param string $key  Key.
	 * @return bool
	 */
	private static function on( array $meta, $key ) {
		return isset( $meta[ $key ] ) && ( 'on' === $meta[ $key ] || true === $meta[ $key ] || '1' === (string) $meta[ $key ] );
	}
}
