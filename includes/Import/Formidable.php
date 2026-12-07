<?php
/**
 * Formidable Forms → Formume: fields, choices, required, widths, page breaks as steps, email actions and the
 * confirmation, with a report.
 *
 * @package Formume
 */

namespace Formume\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Reads Formidable's own tables (frm_forms, frm_fields) and its form actions (posts of type frm_form_actions), so it
 * also works with Formidable switched off. Nothing in Formidable is changed.
 */
final class Formidable {

	const TYPES = array(
		'text'     => 'text',
		'email'    => 'email',
		'phone'    => 'phone',
		'textarea' => 'textarea',
		'rte'      => 'textarea',
		'number'   => 'number',
		'range'    => 'slider',
		'url'      => 'url',
		'website'  => 'url',
		'select'   => 'select',
		'radio'    => 'radio',
		'checkbox' => 'checkbox',
		'date'     => 'date',
		'time'     => 'time',
		'file'     => 'file',
		'hidden'   => 'hidden',
		'html'     => 'content',
		'divider'  => 'heading',
		'name'     => 'name',
		'address'  => 'address',
		'star'     => 'rating',
		'gdpr'     => 'consent',
	);

	const WIDTHS = array(
		'frm_full'          => 12,
		'frm_half'          => 6,
		'frm_third'         => 4,
		'frm_two_thirds'    => 8,
		'frm_fourth'        => 3,
		'frm_three_fourths' => 9,
		'frm_sixth'         => 2,
	);

	/**
	 * Formidable forms on this site: id, title. Templates, trashed forms and repeater child forms are left out.
	 *
	 * @return array
	 */
	public static function forms() {
		global $wpdb;
		$table = $wpdb->prefix . 'frm_forms';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Formidable's table, read only.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Formidable's table, read only.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, name FROM %i WHERE is_template = 0 AND ( parent_form_id = 0 OR parent_form_id IS NULL ) AND ( status IS NULL OR status <> %s ) ORDER BY id LIMIT %d', $table, 'trash', 200 ), ARRAY_A );
		return array_map(
			static function ( $r ) {
				return array(
					'id'    => (int) $r['id'],
					'title' => (string) $r['name'],
				);
			},
			is_array( $rows ) ? $rows : array()
		);
	}

	/**
	 * One Formidable form as a Formume form, or null.
	 *
	 * @param int $id Formidable form id.
	 * @return array|null
	 */
	public static function read( $id ) {
		global $wpdb;
		$forms  = $wpdb->prefix . 'frm_forms';
		$fields = $wpdb->prefix . 'frm_fields';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Formidable's table, read only.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $forms ) ) ) !== $forms ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Formidable's table, read only.
		$form = $wpdb->get_row( $wpdb->prepare( 'SELECT id, name, status, parent_form_id, is_template, options FROM %i WHERE id = %d', $forms, (int) $id ), ARRAY_A );
		if ( ! $form || 'trash' === $form['status'] || (int) $form['parent_form_id'] > 0 || (int) $form['is_template'] ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Formidable's table, read only.
		$rows    = $wpdb->get_results( $wpdb->prepare( 'SELECT id, field_key, name, description, type, default_value, options, field_order, required, field_options FROM %i WHERE form_id = %d ORDER BY field_order, id', $fields, (int) $id ), ARRAY_A );
		$actions = array();
		foreach ( get_posts(
			array(
				'post_type'   => 'frm_form_actions',
				'post_status' => 'publish',
				'menu_order'  => (int) $id,
				'numberposts' => 50,
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		) as $p ) {
			if ( (int) $p->menu_order === (int) $id ) {
				$actions[] = array(
					'post_excerpt' => $p->post_excerpt,
					'post_content' => $p->post_content,
				);
			}
		}
		return self::convert( $form, is_array( $rows ) ? $rows : array(), $actions );
	}

	/**
	 * Converts Formidable's stored rows. Pure (self-checks).
	 *
	 * @param array $form    frm_forms row (name, options as stored).
	 * @param array $rows    frm_fields rows as stored, in field order.
	 * @param array $actions Active form actions: post_excerpt (email, on_submit, …), post_content (JSON).
	 * @return array title, config, report, map
	 */
	public static function convert( array $form, array $rows, array $actions ) {
		$options = self::decode( isset( $form['options'] ) ? $form['options'] : '' );
		$options = is_array( $options ) ? $options : array();
		$fields  = array();
		$report  = array();
		$map     = array(); // Formidable field id => Formume id.
		$keys    = array(); // Formidable field key => Formume id (emails may use either).
		$taken   = array();
		$submit  = '';
		$steps   = array(
			array(
				'id'    => 's_1',
				'title' => '',
			),
		);
		$step    = 's_1';
		foreach ( $rows as $r ) {
			$wtype = isset( $r['type'] ) ? (string) $r['type'] : '';
			$fo    = self::decode( isset( $r['field_options'] ) ? $r['field_options'] : '' );
			$fo    = is_array( $fo ) ? $fo : array();
			$label = isset( $r['name'] ) ? trim( wp_strip_all_tags( (string) $r['name'] ) ) : '';
			$fid   = isset( $r['id'] ) ? (string) $r['id'] : '';
			if ( 'break' === $wtype ) {
				$step    = 's_' . ( count( $steps ) + 1 );
				$steps[] = array(
					'id'    => $step,
					'title' => '',
				);
				continue;
			}
			if ( 'end_divider' === $wtype ) {
				continue;
			}
			if ( 'submit' === $wtype ) {
				$submit = $label;
				continue;
			}
			if ( 'divider' === $wtype && ! empty( $fo['repeat'] ) ) {
				/* translators: %s: section label. */
				$report[] = sprintf( __( 'Repeating section %s was left out with the fields inside it; rebuild it in the builder.', 'formume' ), '' !== $label ? $label : $fid );
				continue;
			}
			$type = isset( self::TYPES[ $wtype ] ) ? self::TYPES[ $wtype ] : '';
			if ( '' === $type ) {
				if ( 'captcha' === $wtype ) {
					$report[] = __( 'The CAPTCHA field was left out; switch on spam protection in the form settings instead.', 'formume' );
				} elseif ( in_array( $wtype, array( 'credit_card', 'product', 'quantity', 'total' ), true ) ) {
					/* translators: %s: field label. */
					$report[] = sprintf( __( 'Payment field %s was left out: payments come with Formume Pro.', 'formume' ), '' !== $label ? $label : $wtype );
				} else {
					/* translators: 1: field label, 2: Formidable field type. */
					$report[] = sprintf( __( '%1$s (%2$s) has no match in Formume and was left out.', 'formume' ), '' !== $label ? $label : $fid, $wtype );
				}
				continue;
			}
			$id      = Cf7::id( '' !== $label ? $label : $type, $taken );
			$taken[] = $id;
			$f       = array(
				'id'       => $id,
				'type'     => $type,
				'label'    => '' !== $label ? $label : ucfirst( $type ),
				'required' => ! empty( $r['required'] ) || 'consent' === $type,
				'step'     => $step,
				'cols'     => self::cols( isset( $fo['classes'] ) ? (string) $fo['classes'] : '' ),
			);
			$desc    = isset( $r['description'] ) ? (string) $r['description'] : '';
			if ( '' !== trim( $desc ) && ! in_array( $type, array( 'content', 'heading' ), true ) ) {
				$f['help'] = wp_strip_all_tags( $desc );
			}
			if ( ! empty( $fo['placeholder'] ) && is_scalar( $fo['placeholder'] ) ) {
				$f['placeholder'] = (string) $fo['placeholder'];
			}
			if ( in_array( $type, array( 'select', 'radio', 'checkbox' ), true ) ) {
				$f['options'] = self::choices( isset( $r['options'] ) ? $r['options'] : '' );
				if ( 'select' === $type && ! empty( $fo['multiple'] ) ) {
					$f['type'] = 'multiselect';
				}
			}
			$default = self::decode( isset( $r['default_value'] ) ? $r['default_value'] : '' );
			$default = is_scalar( $default ) ? trim( (string) $default ) : '';
			switch ( $type ) {
				case 'content':
					$f['html']  = $desc;
					$f['label'] = '';
					break;
				case 'heading':
					$f['level'] = 3;
					break;
				case 'consent':
					$text = isset( $fo['gdpr_agreement_text'] ) ? trim( wp_strip_all_tags( (string) $fo['gdpr_agreement_text'] ) ) : '';
					if ( '' !== $text ) {
						$f['label'] = $text;
					}
					break;
				case 'number':
				case 'slider':
					if ( isset( $fo['minnum'] ) && is_numeric( $fo['minnum'] ) ) {
						$f['min'] = $fo['minnum'] + 0;
					}
					if ( isset( $fo['maxnum'] ) && is_numeric( $fo['maxnum'] ) ) {
						$f['max'] = $fo['maxnum'] + 0;
					}
					if ( isset( $fo['step'] ) && is_numeric( $fo['step'] ) && $fo['step'] > 0 ) {
						$f['stepBy'] = $fo['step'] + 0;
					}
					break;
				case 'rating':
					$f['max'] = isset( $fo['maxnum'] ) && is_numeric( $fo['maxnum'] ) ? (int) $fo['maxnum'] : 5;
					break;
				case 'file':
					$f['max']    = ! empty( $fo['multiple'] ) ? 5 : 1;
					$f['maxMb']  = isset( $fo['size'] ) && is_numeric( $fo['size'] ) && (int) $fo['size'] > 0 ? (int) $fo['size'] : 5;
					$f['accept'] = 'documents';
					$report[]    = __( 'File upload: allowed file types were set to documents; check them in the builder.', 'formume' );
					break;
				case 'hidden':
					if ( preg_match( '/^\[get param=["\']?([A-Za-z0-9_\-]+)["\']?[^\]]*\]$/', $default, $m ) ) {
						$f['source'] = 'url';
						$f['key']    = $m[1];
					} elseif ( false !== strpos( $default, '[' ) ) {
						/* translators: %s: field label. */
						$report[] = sprintf( __( '%s had a dynamic default value; set it again in the builder.', 'formume' ), $f['label'] );
					} else {
						$f['default'] = $default;
					}
					break;
				case 'text':
				case 'textarea':
				case 'email':
				case 'phone':
				case 'url':
					if ( '' !== $default && false === strpos( $default, '[' ) ) {
						$f['default'] = $default;
					}
					if ( 'rte' === $wtype ) {
						/* translators: %s: field label. */
						$report[] = sprintf( __( '%s was a rich text box; it is now a plain paragraph box.', 'formume' ), $f['label'] );
					}
					break;
			}
			if ( ! empty( $fo['hide_field'] ) && is_array( $fo['hide_field'] ) && array_filter( $fo['hide_field'] ) ) {
				/* translators: %s: field label. */
				$report[] = sprintf( __( '%s had conditional logic; add it again as a rule in the Logic tab.', 'formume' ), '' !== $f['label'] ? $f['label'] : ucfirst( $type ) );
			}
			if ( ! in_array( $type, array( 'content', 'heading' ), true ) && '' !== $fid ) {
				$map[ $fid ] = $id;
				if ( ! empty( $r['field_key'] ) ) {
					$keys[ (string) $r['field_key'] ] = $id;
				}
			}
			$fields[] = $f;
		}

		$tag     = static function ( $text ) use ( $map, $keys ) {
			return preg_replace_callback(
				'/\[([A-Za-z0-9_\-]+)(?:\s[^\]]*)?\]/',
				static function ( $m ) use ( $map, $keys ) {
					$k = $m[1];
					if ( isset( $map[ $k ] ) ) {
						return '{' . $map[ $k ] . '}';
					}
					if ( isset( $keys[ $k ] ) ) {
						return '{' . $keys[ $k ] . '}';
					}
					$known = array(
						'default-message' => '{all_fields}',
						'default_message' => '{all_fields}',
						'admin_email'     => '{admin_email}',
						'default-email'   => '{admin_email}',
						'sitename'        => '{site_name}',
						'siteurl'         => '{site_name}',
						'form_name'       => '{form}',
						'date'            => '{date}',
						'referrer'        => '{page_url}',
					);
					return isset( $known[ $k ] ) ? $known[ $k ] : '';
				},
				(string) $text
			);
		};
		$notify  = array();
		$submits = array();
		foreach ( $actions as $a ) {
			$kind = isset( $a['post_excerpt'] ) ? (string) $a['post_excerpt'] : '';
			$c    = isset( $a['post_content'] ) ? self::decode( $a['post_content'] ) : array();
			$c    = is_array( $c ) ? $c : array();
			if ( 'on_submit' === $kind ) {
				$submits[] = $c;
				continue;
			}
			if ( 'email' !== $kind ) {
				if ( '' !== $kind ) {
					/* translators: %s: Formidable action name. */
					$report[] = sprintf( __( 'The "%s" form action was left out; set it up again in Formume.', 'formume' ), $kind );
				}
				continue;
			}
			if ( count( $notify ) >= 10 ) {
				continue;
			}
			$to       = isset( $c['email_to'] ) ? trim( $tag( $c['email_to'] ) ) : '';
			$subject  = isset( $c['email_subject'] ) && '' !== trim( (string) $c['email_subject'] ) ? $tag( $c['email_subject'] ) : '{form} Form submitted on {site_name}';
			$body     = isset( $c['email_message'] ) ? preg_replace( '#<br\s*/?>|</p>#i', "\n", (string) $c['email_message'] ) : '';
			$body     = trim( wp_strip_all_tags( $tag( $body ) ) );
			$notify[] = array(
				'id'      => 'n_' . ( count( $notify ) + 1 ),
				'to'      => '' !== trim( $to, ', ' ) ? $to : '{admin_email}',
				'subject' => $subject,
				'body'    => '' !== $body ? $body : '{all_fields}',
			);
			if ( ! empty( $c['cc'] ) || ! empty( $c['bcc'] ) ) {
				$report[] = __( 'An email had CC or BCC addresses; add them to the "To" line in the Emails tab.', 'formume' );
			}
			if ( isset( $c['conditions'] ) && is_array( $c['conditions'] ) && array_filter( array_keys( $c['conditions'] ), 'is_int' ) ) {
				$report[] = __( 'An email had conditions; add them again in the Emails tab.', 'formume' );
			}
		}

		// The confirmation lives in an on_submit action (Formidable 6+) or, before that, in the form options.
		$s     = $submits ? $submits[0] : $options;
		$after = array(
			'type'    => 'message',
			'message' => __( 'Thanks! We got your message.', 'formume' ),
		);
		$how   = isset( $s['success_action'] ) ? (string) $s['success_action'] : 'message';
		if ( 'redirect' === $how && ! empty( $s['success_url'] ) ) {
			$after = array(
				'type' => 'redirect',
				'url'  => (string) $s['success_url'],
			);
			if ( false !== strpos( (string) $s['success_url'], '[' ) ) {
				$report[] = __( 'The redirect address used form answers; Formume redirects to the fixed part only. Check it in the After sending tab.', 'formume' );
			}
		} elseif ( 'page' === $how && ! empty( $s['success_page_id'] ) && function_exists( 'get_permalink' ) ) {
			$after = array(
				'type' => 'redirect',
				'url'  => (string) get_permalink( (int) $s['success_page_id'] ),
			);
		} elseif ( ! empty( $s['success_msg'] ) ) {
			$after['message'] = trim( (string) preg_replace( '/\s*\[[A-Za-z0-9_\-]+(?:\s[^\]]*)?\]/', '', (string) $s['success_msg'] ) ); // Answers are not shown there.
		}
		if ( count( $submits ) > 1 ) {
			$report[] = __( 'Only the first confirmation came over; the others depended on conditions.', 'formume' );
		}
		if ( '' === $submit && ! empty( $options['submit_value'] ) ) {
			$submit = (string) $options['submit_value'];
		}
		return array(
			'title'  => isset( $form['name'] ) ? (string) $form['name'] : '',
			'config' => array(
				'steps'   => $steps,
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
	 * A stored Formidable value: serialized arrays (opened without creating objects), JSON, or plain text.
	 *
	 * @param mixed $raw Stored value.
	 * @return mixed
	 */
	public static function decode( $raw ) {
		if ( ! is_string( $raw ) ) {
			return $raw;
		}
		$s = trim( $raw );
		if ( preg_match( '/^a:\d+:\{/', $s ) ) {
			$v = unserialize( $s, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- array data, no objects.
			return is_array( $v ) ? $v : $raw;
		}
		if ( '' !== $s && ( '{' === $s[0] || '[' === $s[0] ) ) {
			$v = json_decode( $s, true );
			return is_array( $v ) ? $v : $raw;
		}
		return $raw;
	}

	/**
	 * Choice labels from a stored options list (plain labels, or label/value pairs).
	 *
	 * @param mixed $raw Stored options.
	 * @return string[]
	 */
	private static function choices( $raw ) {
		$out = array();
		$raw = self::decode( $raw );
		foreach ( is_array( $raw ) ? $raw : array() as $o ) {
			$l = is_array( $o ) ? ( isset( $o['label'] ) ? $o['label'] : ( isset( $o['value'] ) ? $o['value'] : '' ) ) : $o;
			$l = is_scalar( $l ) ? trim( wp_strip_all_tags( (string) $l ) ) : '';
			if ( '' !== $l ) {
				$out[] = $l;
			}
		}
		return $out;
	}

	/**
	 * Width from Formidable's layout classes (frm_half, frm6, …).
	 *
	 * @param string $classes CSS classes.
	 * @return int
	 */
	private static function cols( $classes ) {
		foreach ( preg_split( '/\s+/', $classes ) as $c ) {
			if ( isset( self::WIDTHS[ $c ] ) ) {
				return self::WIDTHS[ $c ];
			}
			if ( preg_match( '/^frm([1-9]|1[0-2])$/', $c, $m ) ) {
				return (int) $m[1];
			}
		}
		return 12;
	}
}
