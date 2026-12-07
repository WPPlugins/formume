<?php
/**
 * Fluent Forms → Formume: fields (also inside columns), choices, required, steps, notifications and the confirmation,
 * with a report.
 *
 * @package Formume
 */

namespace Formume\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Reads Fluent Forms' own tables (fluentform_forms, fluentform_form_meta), so it also works while Fluent Forms is
 * turned off. Nothing in Fluent Forms is changed.
 */
final class Fluent {

	const TYPES = array(
		'input_name'          => 'name',
		'input_email'         => 'email',
		'input_text'          => 'text',
		'input_mask'          => 'text',
		'textarea'            => 'textarea',
		'input_number'        => 'number',
		'phone'               => 'phone',
		'input_url'           => 'url',
		'select'              => 'select',
		'multi_select'        => 'multiselect',
		'input_radio'         => 'radio',
		'input_checkbox'      => 'checkbox',
		'select_country'      => 'country',
		'address'             => 'address',
		'input_date'          => 'date',
		'input_file'          => 'file',
		'input_image'         => 'file',
		'input_hidden'        => 'hidden',
		'terms_and_condition' => 'consent',
		'gdpr_agreement'      => 'consent',
		'ratings'             => 'rating',
		'rangeslider'         => 'slider',
		'color_picker'        => 'color',
		'custom_html'         => 'content',
		'section_break'       => 'heading',
	);

	/**
	 * Fluent Forms forms on this site: id, title.
	 *
	 * @return array
	 */
	public static function forms() {
		global $wpdb;
		$table = $wpdb->prefix . 'fluentform_forms';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- another plugin's table, read once.
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, title FROM %i ORDER BY id DESC LIMIT %d', $table, 200 ), ARRAY_A );
		return array_map(
			static function ( $r ) {
				return array(
					'id'    => (int) $r['id'],
					'title' => (string) $r['title'],
				);
			},
			is_array( $rows ) ? $rows : array()
		);
	}

	/**
	 * One Fluent Forms form as a Formume form, or null.
	 *
	 * @param int $id Fluent Forms form id.
	 * @return array|null
	 */
	public static function read( $id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'fluentform_forms';
		$meta  = $wpdb->prefix . 'fluentform_form_meta';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- another plugin's table, read once.
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, title, form_fields FROM %i WHERE id = %d', $table, (int) $id ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		$form = json_decode( (string) $row['form_fields'], true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb->prefix.
		$metas    = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, value FROM %i WHERE form_id = %d AND meta_key IN ('formSettings', 'notifications') ORDER BY id", $meta, (int) $id ), ARRAY_A );
		$settings = array();
		$notify   = array();
		foreach ( is_array( $metas ) ? $metas : array() as $m ) {
			$v = json_decode( (string) $m['value'], true );
			if ( ! is_array( $v ) ) {
				continue;
			}
			if ( 'formSettings' === $m['meta_key'] ) {
				$settings = $v;
			} else {
				$notify[] = $v;
			}
		}
		$out = self::convert( (string) $row['title'], is_array( $form ) ? $form : array(), $settings, $notify );
		if ( 'page' === $out['config']['after']['type'] ) {
			$url                    = function_exists( 'get_permalink' ) ? (string) get_permalink( (int) $out['config']['after']['page'] ) : '';
			$out['config']['after'] = '' !== $url ? array(
				'type' => 'redirect',
				'url'  => $url,
			) : array(
				'type'    => 'message',
				'message' => __( 'Thanks! We got your message.', 'formume' ),
			);
		}
		return $out;
	}

	/**
	 * Converts Fluent Forms' stored form. Pure (self-checks).
	 * A confirmation that opens a page comes back as after.type "page" with the page id; read() turns it into a link.
	 *
	 * @param string $title         Title.
	 * @param array  $form          Decoded form_fields (fields, submitButton, stepsWrapper).
	 * @param array  $settings      Decoded formSettings meta.
	 * @param array  $notifications Decoded notifications meta rows.
	 * @return array title, config, report, map
	 */
	public static function convert( $title, array $form, array $settings, array $notifications ) {
		$titles = isset( $form['stepsWrapper']['stepStart']['settings']['step_titles'] ) && is_array( $form['stepsWrapper']['stepStart']['settings']['step_titles'] ) ? array_values( $form['stepsWrapper']['stepStart']['settings']['step_titles'] ) : array();
		$state  = array(
			'steps'  => array(
				array(
					'id'    => 's_1',
					'title' => isset( $titles[0] ) ? (string) $titles[0] : '',
				),
			),
			'step'   => 's_1',
			'titles' => $titles,
			'fields' => array(),
			'report' => array(),
			'map'    => array(), // Fluent field name => Formume id.
		);
		self::walk( isset( $form['fields'] ) && is_array( $form['fields'] ) ? $form['fields'] : array(), 12, $state );
		$map    = $state['map'];
		$report = $state['report'];

		$tag = static function ( $text ) use ( $map ) {
			$text = preg_replace_callback(
				'/\{inputs\.([\w\-]+)(?:\.[\w\-]+)?\}/',
				static function ( $m ) use ( $map ) {
					return isset( $map[ $m[1] ] ) ? '{' . $map[ $m[1] ] . '}' : '';
				},
				(string) $text
			);
			$text = str_replace(
				array( '{all_data}', '{all_data_without_hidden_fields}', '{wp.admin_email}', '{wp.site_title}', '{form_title}', '{embed_post.permalink}' ),
				array( '{all_fields}', '{all_fields}', '{admin_email}', '{site_name}', '{form}', '{page_url}' ),
				$text
			);
			$text = preg_replace( '/\{date\.[^}]*\}/', '{date}', $text );
			// Anything else Fluent Forms fills in has no match in Formume.
			return preg_replace( '/\{(?!f_|all_fields\}|admin_email\}|site_name\}|form\}|page_url\}|date\})[a-z_]+(?:\.[^}]*)?\}/i', '', $text );
		};
		$notify = array();
		$off    = 0;
		foreach ( $notifications as $n ) {
			if ( ! is_array( $n ) ) {
				continue;
			}
			if ( empty( $n['enabled'] ) || 'false' === $n['enabled'] ) {
				++$off;
				continue;
			}
			if ( count( $notify ) >= 10 ) {
				continue;
			}
			$send = isset( $n['sendTo'] ) && is_array( $n['sendTo'] ) ? $n['sendTo'] : array();
			$type = isset( $send['type'] ) ? (string) $send['type'] : 'email';
			$to   = '{admin_email}';
			if ( 'field' === $type && ! empty( $send['field'] ) && isset( $map[ (string) $send['field'] ] ) ) {
				$to = '{' . $map[ (string) $send['field'] ] . '}';
			} elseif ( 'email' === $type && ! empty( $send['email'] ) ) {
				$to = $tag( $send['email'] );
			} elseif ( 'routing' === $type ) {
				$report[] = __( 'A notification sent to different people by answer (routing); it now goes to the site admin. Check it in the Emails tab.', 'formume' );
			}
			$body     = isset( $n['message'] ) ? preg_replace( '#<br\s*/?>|</p>|</div>|</li>|</h\d>#i', "\n", (string) $n['message'] ) : '';
			$body     = trim( preg_replace( "/\n{3,}/", "\n\n", wp_strip_all_tags( $tag( $body ) ) ) );
			$notify[] = array(
				'id'      => 'n_' . ( count( $notify ) + 1 ),
				'to'      => '' !== trim( $to ) ? $to : '{admin_email}',
				'subject' => $tag( isset( $n['subject'] ) ? $n['subject'] : '' ),
				'body'    => '' !== $body ? $body : '{all_fields}',
			);
			if ( ! empty( $n['conditionals']['status'] ) ) {
				$report[] = __( 'A notification had conditions; add them again in the Emails tab.', 'formume' );
			}
		}
		if ( $off ) {
			/* translators: %d: number of notifications. */
			$report[] = sprintf( _n( '%d notification was turned off in Fluent Forms and was left out.', '%d notifications were turned off in Fluent Forms and were left out.', $off, 'formume' ), $off );
		}

		$after = array(
			'type'    => 'message',
			'message' => __( 'Thanks! We got your message.', 'formume' ),
		);
		$conf  = isset( $settings['confirmation'] ) && is_array( $settings['confirmation'] ) ? $settings['confirmation'] : array();
		$go    = isset( $conf['redirectTo'] ) ? (string) $conf['redirectTo'] : 'samePage';
		if ( 'customUrl' === $go && ! empty( $conf['customUrl'] ) ) {
			$after = array(
				'type' => 'redirect',
				'url'  => (string) $conf['customUrl'],
			);
		} elseif ( 'customPage' === $go && ! empty( $conf['customPage'] ) ) {
			$after = array(
				'type' => 'page',
				'page' => (int) $conf['customPage'],
			);
		} elseif ( ! empty( $conf['messageToShow'] ) ) {
			$after['message'] = $tag( (string) $conf['messageToShow'] );
		}

		$button  = isset( $form['submitButton']['settings'] ) && is_array( $form['submitButton']['settings'] ) ? $form['submitButton']['settings'] : array();
		$submit  = isset( $button['button_ui']['text'] ) ? (string) $button['button_ui']['text'] : ( isset( $button['btn_text'] ) ? (string) $button['btn_text'] : '' );
		$options = '' !== trim( $submit ) ? array( 'submitLabel' => wp_strip_all_tags( $submit ) ) : array();

		return array(
			'title'  => (string) $title,
			'config' => array(
				'steps'   => $state['steps'],
				'fields'  => $state['fields'],
				'emails'  => array( 'notify' => $notify ),
				'after'   => $after,
				'options' => $options,
			),
			'report' => array_values( array_unique( $report ) ),
			'map'    => $map,
		);
	}

	/**
	 * Walks a list of Fluent Forms elements (columns go one level down).
	 *
	 * @param array $list  Elements.
	 * @param int   $cols  Width for these elements (1–12).
	 * @param array $state Steps, fields, report, map so far.
	 */
	private static function walk( array $list, $cols, array &$state ) {
		foreach ( $list as $el ) {
			if ( ! is_array( $el ) ) {
				continue;
			}
			$kind = isset( $el['element'] ) ? (string) $el['element'] : '';
			if ( 'container' === $kind && isset( $el['columns'] ) && is_array( $el['columns'] ) ) {
				$count = max( 1, count( $el['columns'] ) );
				foreach ( $el['columns'] as $col ) {
					$width = isset( $col['width'] ) && (float) $col['width'] > 0 ? (int) round( 12 * (float) $col['width'] / 100 ) : (int) floor( 12 / $count );
					self::walk( isset( $col['fields'] ) && is_array( $col['fields'] ) ? $col['fields'] : array(), max( 1, min( 12, $width ) ), $state );
				}
				continue;
			}
			if ( 'form_step' === $kind ) {
				$n               = count( $state['steps'] );
				$state['step']   = 's_' . ( $n + 1 );
				$state['steps'][] = array(
					'id'    => $state['step'],
					'title' => isset( $state['titles'][ $n ] ) ? (string) $state['titles'][ $n ] : '',
				);
				continue;
			}
			self::field( $el, $kind, $cols, $state );
		}
	}

	/**
	 * One Fluent Forms element as a Formume field (or a report line).
	 *
	 * @param array  $el    Element.
	 * @param string $kind  Fluent element name.
	 * @param int    $cols  Width.
	 * @param array  $state State.
	 */
	private static function field( array $el, $kind, $cols, array &$state ) {
		$s     = isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : array();
		$a     = isset( $el['attributes'] ) && is_array( $el['attributes'] ) ? $el['attributes'] : array();
		$name  = isset( $a['name'] ) ? (string) $a['name'] : '';
		$label = ! empty( $s['label'] ) ? (string) $s['label'] : ( ! empty( $s['admin_field_label'] ) ? (string) $s['admin_field_label'] : '' );
		$label = trim( wp_strip_all_tags( $label ) );
		if ( 'select' === $kind && ! empty( $a['multiple'] ) ) {
			$kind = 'multi_select';
		}
		if ( ! isset( self::TYPES[ $kind ] ) ) {
			if ( in_array( $kind, array( 'recaptcha', 'hcaptcha', 'turnstile' ), true ) ) {
				$state['report'][] = __( 'The spam check (captcha) was left out; turn on Formume\'s own spam protection in the form settings.', 'formume' );
			} elseif ( '' !== $kind ) {
				/* translators: 1: field label, 2: Fluent Forms element name. */
				$state['report'][] = sprintf( __( '%1$s (%2$s) has no match in Formume and was left out.', 'formume' ), '' !== $label ? $label : $kind, $kind );
			}
			return;
		}
		$type = self::TYPES[ $kind ];
		$req  = ! empty( $s['validation_rules']['required']['value'] );
		$f    = array(
			'type'     => $type,
			'label'    => $label,
			'required' => $req,
			'cols'     => $cols,
			'step'     => $state['step'],
		);
		if ( ! empty( $s['help_message'] ) ) {
			$f['help'] = wp_strip_all_tags( (string) $s['help_message'] );
		}
		if ( ! empty( $a['placeholder'] ) && is_scalar( $a['placeholder'] ) ) {
			$f['placeholder'] = (string) $a['placeholder'];
		}
		if ( isset( $a['value'] ) && is_scalar( $a['value'] ) && '' !== (string) $a['value'] && in_array( $type, array( 'text', 'email', 'number', 'textarea', 'url', 'phone', 'hidden' ), true ) ) {
			$value = (string) $a['value'];
			if ( preg_match( '/^\{get\.([A-Za-z0-9_\-]+)\}$/', $value, $m ) ) {
				$f['source'] = 'url';
				$f['key']    = $m[1];
			} elseif ( '{embed_post.permalink}' === $value ) {
				$f['source'] = 'page';
			} elseif ( false !== strpos( $value, '{' ) ) {
				/* translators: %s: field label. */
				$state['report'][] = sprintf( __( '%s had a dynamic default value; set it again in the builder.', 'formume' ), '' !== $label ? $label : $name );
			} else {
				$f['default'] = $value;
			}
			if ( 'hidden' !== $type ) {
				unset( $f['source'], $f['key'] );
			}
		}
		if ( 'hidden' === $type && '' === $f['label'] ) {
			$f['label'] = $name;
		}
		if ( in_array( $type, array( 'select', 'multiselect', 'radio', 'checkbox' ), true ) ) {
			$opts = array();
			if ( isset( $s['advanced_options'] ) && is_array( $s['advanced_options'] ) ) {
				foreach ( $s['advanced_options'] as $o ) {
					if ( is_array( $o ) && isset( $o['label'] ) && '' !== trim( (string) $o['label'] ) ) {
						$opts[] = wp_strip_all_tags( (string) $o['label'] );
					}
				}
			} elseif ( isset( $el['options'] ) && is_array( $el['options'] ) ) {
				foreach ( $el['options'] as $o ) {
					if ( is_scalar( $o ) && '' !== trim( (string) $o ) ) {
						$opts[] = wp_strip_all_tags( (string) $o );
					}
				}
			}
			$f['options'] = $opts;
			if ( ! empty( $s['placeholder'] ) && 'select' === $type ) {
				$f['placeholder'] = (string) $s['placeholder'];
			}
		}
		if ( 'name' === $type || 'address' === $type ) {
			$req = false;
			foreach ( isset( $el['fields'] ) && is_array( $el['fields'] ) ? $el['fields'] : array() as $sub => $part ) {
				$ps = isset( $part['settings'] ) && is_array( $part['settings'] ) ? $part['settings'] : array();
				if ( isset( $ps['visible'] ) && ! $ps['visible'] ) {
					continue;
				}
				$req = $req || ! empty( $ps['validation_rules']['required']['value'] );
				if ( 'middle_name' === $sub ) {
					/* translators: %s: field label. */
					$state['report'][] = sprintf( __( '%s asked for a middle name; Formume names have a first and a last part.', 'formume' ), '' !== $label ? $label : __( 'Name', 'formume' ) );
				}
			}
			$f['required'] = $req;
			if ( '' === $f['label'] ) {
				$f['label'] = 'name' === $type ? __( 'Name', 'formume' ) : __( 'Address', 'formume' );
			}
		}
		if ( 'consent' === $type ) {
			$text       = isset( $s['tnc_html'] ) ? trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $s['tnc_html'] ) ) ) : '';
			$f['label'] = '' !== $text ? $text : $f['label'];
			if ( 'gdpr_agreement' === $kind ) {
				$f['required'] = true;
			}
		}
		if ( 'content' === $type ) {
			$f['html']  = isset( $s['html_codes'] ) ? (string) $s['html_codes'] : '';
			$f['label'] = '';
		}
		if ( 'heading' === $type ) {
			$f['level'] = 3;
		}
		if ( 'textarea' === $type && ! empty( $a['maxlength'] ) ) {
			$f['maxLength'] = (int) $a['maxlength'];
		}
		if ( 'text' === $type && ! empty( $a['maxlength'] ) ) {
			$f['maxLength'] = (int) $a['maxlength'];
		}
		if ( 'number' === $type || 'slider' === $type ) {
			foreach ( array( 'min', 'max' ) as $k ) {
				if ( isset( $s['validation_rules'][ $k ]['value'] ) && is_numeric( $s['validation_rules'][ $k ]['value'] ) ) {
					$f[ $k ] = (float) $s['validation_rules'][ $k ]['value'];
				} elseif ( isset( $a[ $k ] ) && is_numeric( $a[ $k ] ) ) {
					$f[ $k ] = (float) $a[ $k ];
				}
			}
			if ( isset( $s['number_step'] ) && is_numeric( $s['number_step'] ) && (float) $s['number_step'] > 0 ) {
				$f['stepBy'] = (float) $s['number_step'];
			}
			if ( ! empty( $s['calculation_settings']['status'] ) ) {
				/* translators: %s: field label. */
				$state['report'][] = sprintf( __( '%s was a calculation; it came over as a plain number. Add a Calculation field to work it out again.', 'formume' ), $f['label'] );
			}
		}
		if ( 'rating' === $type ) {
			$f['max'] = isset( $el['options'] ) && is_array( $el['options'] ) ? count( $el['options'] ) : 5;
		}
		if ( 'date' === $type && isset( $s['date_format'] ) && preg_match( '/[HhGgis]/', (string) $s['date_format'] ) ) {
			/* translators: %s: field label. */
			$state['report'][] = sprintf( __( '%s asked for a date and a time; it came over as a date only.', 'formume' ), $f['label'] );
		}
		if ( 'file' === $type ) {
			$rules       = isset( $s['validation_rules'] ) && is_array( $s['validation_rules'] ) ? $s['validation_rules'] : array();
			$bytes       = isset( $rules['max_file_size']['value'] ) ? (float) $rules['max_file_size']['value'] : 0;
			$f['maxMb']  = $bytes > 0 ? max( 1, (int) ceil( $bytes / 1048576 ) ) : 5;
			$f['max']    = isset( $rules['max_file_count']['value'] ) && (int) $rules['max_file_count']['value'] > 0 ? min( 5, (int) $rules['max_file_count']['value'] ) : 1;
			$f['accept'] = self::accept( 'input_image' === $kind, isset( $rules['allowed_file_types']['value'] ) ? (array) $rules['allowed_file_types']['value'] : ( isset( $rules['allowed_image_types']['value'] ) ? (array) $rules['allowed_image_types']['value'] : array() ) );
			if ( isset( $rules['max_file_count']['value'] ) && (int) $rules['max_file_count']['value'] > 5 ) {
				/* translators: %s: field label. */
				$state['report'][] = sprintf( __( '%s took more than 5 files; Formume takes up to 5.', 'formume' ), $f['label'] );
			}
		}
		if ( ! empty( $s['conditional_logics']['status'] ) ) {
			/* translators: %s: field label. */
			$state['report'][] = sprintf( __( '%s had conditional logic; add it again as a rule in the Logic tab.', 'formume' ), '' !== $f['label'] ? $f['label'] : $kind );
		}
		$f['id'] = Cf7::id( '' !== $name ? $name : ( '' !== $f['label'] ? $f['label'] : $type ), self::taken( $state['fields'] ) );
		if ( '' !== $name && ! in_array( $type, array( 'content', 'heading' ), true ) ) {
			$state['map'][ $name ] = $f['id'];
		}
		$state['fields'][] = $f;

		// A section break's description is kept as text under its heading.
		if ( 'heading' === $type && ! empty( $s['description'] ) ) {
			$state['fields'][] = array(
				'id'    => Cf7::id( substr( $f['id'], 2 ) . '_text', self::taken( $state['fields'] ) ),
				'type'  => 'content',
				'label' => '',
				'html'  => (string) $s['description'],
				'cols'  => $cols,
				'step'  => $state['step'],
			);
		}
	}

	/**
	 * Formume's file kinds from Fluent Forms' allowed types.
	 *
	 * @param bool  $image Image upload element.
	 * @param array $types Allowed type groups ("jpg|jpeg|gif|png|bmp", "pdf", …).
	 * @return string
	 */
	private static function accept( $image, array $types ) {
		if ( $image ) {
			return 'images';
		}
		$img = false;
		$doc = false;
		foreach ( $types as $t ) {
			if ( preg_match( '/jpe?g|png|gif|bmp|webp|svg/i', (string) $t ) ) {
				$img = true;
			} elseif ( '' !== trim( (string) $t ) ) {
				$doc = true;
			}
		}
		return $img && $doc ? 'both' : ( $img ? 'images' : 'documents' );
	}

	/**
	 * Formume ids already used.
	 *
	 * @param array $fields Fields so far.
	 * @return array
	 */
	private static function taken( array $fields ) {
		return array_column( $fields, 'id' );
	}
}
