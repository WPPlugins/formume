<?php
/**
 * Ninja Forms → Formume: fields, choices, required, widths, multi-part steps, emails, the success message or redirect,
 * with a report.
 *
 * @package Formume
 */

namespace Formume\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Reads Ninja Forms 3's own tables (nf3_forms, nf3_fields, nf3_actions and their meta), so it also works while Ninja
 * Forms is turned off. Nothing in Ninja Forms is changed.
 */
final class Ninja {

	const TYPES = array(
		'firstname'       => 'text',
		'lastname'        => 'text',
		'textbox'         => 'text',
		'address'         => 'text',
		'address2'        => 'text',
		'city'            => 'text',
		'zip'             => 'text',
		'email'           => 'email',
		'phone'           => 'phone',
		'textarea'        => 'textarea',
		'number'          => 'number',
		'listselect'      => 'select',
		'liststate'       => 'select',
		'listmultiselect' => 'multiselect',
		'listradio'       => 'radio',
		'listimage'       => 'radio',
		'listcheckbox'    => 'checkbox',
		'listcountry'     => 'country',
		'date'            => 'date',
		'checkbox'        => 'consent',
		'hidden'          => 'hidden',
		'starrating'      => 'rating',
		'color'           => 'color',
		'file_upload'     => 'file',
		'html'            => 'content',
		'hr'              => 'divider',
	);

	const PAYMENT = array( 'product', 'quantity', 'shipping', 'total', 'tax' );

	const CAPTCHA = array( 'recaptcha', 'recaptcha_v3', 'hcaptcha', 'turnstile', 'spam' );

	/**
	 * Ninja Forms forms on this site: id, title.
	 *
	 * @return array
	 */
	public static function forms() {
		global $wpdb;
		$table = $wpdb->prefix . 'nf3_forms';
		if ( ! self::has_table( $table ) ) {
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
	 * One Ninja Forms form as a Formume form, or null.
	 *
	 * @param int $id Ninja Forms form id.
	 * @return array|null
	 */
	public static function read( $id ) {
		global $wpdb;
		$p = $wpdb->prefix . 'nf3_';
		if ( ! self::has_table( $p . 'forms' ) ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from $wpdb->prefix.
		$form = $wpdb->get_row( $wpdb->prepare( 'SELECT id, title FROM %i WHERE id = %d', $p . 'forms', (int) $id ), ARRAY_A );
		if ( ! $form ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from $wpdb->prefix.
		$settings = self::pairs( $wpdb->get_results( $wpdb->prepare( 'SELECT parent_id, `key`, value FROM %i WHERE parent_id = %d', $p . 'form_meta', (int) $id ), ARRAY_A ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from $wpdb->prefix.
		$frows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, `key`, type, label FROM %i WHERE parent_id = %d', $p . 'fields', (int) $id ), ARRAY_A );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from $wpdb->prefix.
		$fmeta = self::pairs( $wpdb->get_results( $wpdb->prepare( 'SELECT m.parent_id, m.`key`, m.value FROM %i m INNER JOIN %i f ON f.id = m.parent_id WHERE f.parent_id = %d', $p . 'field_meta', $p . 'fields', (int) $id ), ARRAY_A ), true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from $wpdb->prefix.
		$arows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, type, active, label FROM %i WHERE parent_id = %d ORDER BY id', $p . 'actions', (int) $id ), ARRAY_A );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from $wpdb->prefix.
		$ameta = self::pairs( $wpdb->get_results( $wpdb->prepare( 'SELECT m.parent_id, m.`key`, m.value FROM %i m INNER JOIN %i a ON a.id = m.parent_id WHERE a.parent_id = %d', $p . 'action_meta', $p . 'actions', (int) $id ), ARRAY_A ), true );

		$fields = array();
		foreach ( is_array( $frows ) ? $frows : array() as $r ) {
			$fields[] = array_merge( isset( $fmeta[ $r['id'] ] ) ? $fmeta[ $r['id'] ] : array(), self::filled( $r ) );
		}
		$actions = array();
		foreach ( is_array( $arows ) ? $arows : array() as $r ) {
			$actions[] = array_merge( isset( $ameta[ $r['id'] ] ) ? $ameta[ $r['id'] ] : array(), self::filled( $r ) );
		}
		return self::convert( (string) $form['title'], $settings, $fields, $actions );
	}

	/**
	 * Converts a Ninja Forms form: the same shape as its own export (settings, fields with their settings, actions).
	 * Pure (self-checks).
	 *
	 * @param string $title    Title.
	 * @param array  $settings Form settings (formContentData, conditions, calculations, …).
	 * @param array  $fields   Fields: id, key, type, label + their settings.
	 * @param array  $actions  Actions: type, active + their settings.
	 * @return array title, config, report, map
	 */
	public static function convert( $title, array $settings, array $fields, array $actions ) {
		$report = array();
		$map    = array(); // Ninja field id => Formume id.
		$keys   = array(); // Ninja field key => Formume id (for merge tags).
		$out    = array();
		$submit = '';

		// Layout: multi-part steps, column widths, order.
		$steps  = array();
		$place  = array(); // Field key => array( step, cols, position ).
		$layout = isset( $settings['formContentData'] ) && is_array( $settings['formContentData'] ) ? $settings['formContentData'] : array();
		$first  = $layout ? reset( $layout ) : null;
		if ( is_array( $first ) && isset( $first['formContentData'] ) ) {
			foreach ( $layout as $part ) {
				if ( ! is_array( $part ) ) {
					continue;
				}
				$sid     = 's_' . ( count( $steps ) + 1 );
				$steps[] = array(
					'id'    => $sid,
					'title' => isset( $part['title'] ) ? wp_strip_all_tags( (string) $part['title'] ) : '',
				);
				self::place( isset( $part['formContentData'] ) && is_array( $part['formContentData'] ) ? $part['formContentData'] : array(), $sid, 12, $place );
			}
		} else {
			self::place( $layout, 's_1', 12, $place );
		}
		if ( ! $steps ) {
			$steps[] = array(
				'id'    => 's_1',
				'title' => '',
			);
		}

		usort(
			$fields,
			static function ( $a, $b ) use ( $place ) {
				return self::position( $a, $place ) - self::position( $b, $place );
			}
		);

		foreach ( $fields as $w ) {
			if ( ! is_array( $w ) ) {
				continue;
			}
			$ntype = isset( $w['type'] ) ? (string) $w['type'] : '';
			$key   = isset( $w['key'] ) ? (string) $w['key'] : '';
			$label = isset( $w['label'] ) ? trim( wp_strip_all_tags( (string) $w['label'] ) ) : '';
			if ( 'submit' === $ntype ) {
				$submit = $label;
				continue;
			}
			if ( 'note' === $ntype ) {
				continue; // Admin-only note, never shown on the form.
			}
			if ( ! isset( self::TYPES[ $ntype ] ) ) {
				if ( in_array( $ntype, self::CAPTCHA, true ) ) {
					$report[] = __( 'The spam check (captcha) was left out; turn on Formume\'s own spam protection in the form settings.', 'formume' );
				} elseif ( in_array( $ntype, self::PAYMENT, true ) ) {
					/* translators: %s: field label. */
					$report[] = sprintf( __( 'Payment field "%s" was left out: payments come with Formume Pro.', 'formume' ), '' !== $label ? $label : $ntype );
				} elseif ( '' !== $ntype ) {
					/* translators: 1: field label, 2: Ninja Forms field type. */
					$report[] = sprintf( __( '%1$s (%2$s) has no match in Formume and was left out.', 'formume' ), '' !== $label ? $label : $ntype, $ntype );
				}
				continue;
			}
			$type = self::TYPES[ $ntype ];
			$at   = isset( $place[ $key ] ) ? $place[ $key ] : null;
			$f    = array(
				'type'     => $type,
				'label'    => $label,
				'required' => self::on( $w, 'required' ),
				'cols'     => $at && $at[1] < 12 ? $at[1] : self::width( isset( $w['container_class'] ) ? (string) $w['container_class'] : '' ),
				'step'     => $at ? $at[0] : $steps[0]['id'],
			);
			if ( ! empty( $w['desc_text'] ) ) {
				$f['help'] = trim( wp_strip_all_tags( (string) $w['desc_text'] ) );
			}
			if ( ! empty( $w['placeholder'] ) && is_scalar( $w['placeholder'] ) ) {
				$f['placeholder'] = (string) $w['placeholder'];
			}
			$default = isset( $w['default'] ) && is_scalar( $w['default'] ) ? (string) $w['default'] : '';
			if ( '' !== $default && 'content' !== $type ) {
				if ( 'hidden' === $type && preg_match( '/^\{querystring:([A-Za-z0-9_\-]+)\}$/', $default, $m ) ) {
					$f['source'] = 'url';
					$f['key']    = $m[1];
				} elseif ( 'hidden' === $type && '{wp:post_url}' === $default ) {
					$f['source'] = 'page';
				} elseif ( false !== strpos( $default, '{' ) ) {
					/* translators: %s: field label. */
					$report[] = sprintf( __( '%s had a dynamic default value; set it again in the builder.', 'formume' ), '' !== $label ? $label : $key );
				} elseif ( in_array( \Formume\Fields\Types::kind( $type ), array( 'text', 'long', 'number' ), true ) ) {
					$f['default'] = $default;
				}
			}
			if ( 'hidden' === $type && '' === $f['label'] ) {
				$f['label'] = $key;
			}
			if ( in_array( $type, array( 'select', 'multiselect', 'radio', 'checkbox' ), true ) ) {
				$f['options'] = self::labels( isset( $w['options'] ) ? $w['options'] : ( isset( $w['image_options'] ) ? $w['image_options'] : array() ) );
				if ( 'listimage' === $ntype ) {
					/* translators: %s: field label. */
					$report[] = sprintf( __( '%s showed images as choices; it came over as plain choices.', 'formume' ), $label );
				}
				if ( ! $f['options'] ) {
					/* translators: %s: field label. */
					$report[] = sprintf( __( '%s had no choices to bring over.', 'formume' ), $label );
				}
			}
			if ( 'content' === $type ) {
				$f['html']  = $default;
				$f['label'] = '';
			}
			if ( 'divider' === $type ) {
				$f['label'] = '';
			}
			if ( in_array( $type, array( 'text', 'textarea' ), true ) && ! empty( $w['input_limit'] ) && ( ! isset( $w['input_limit_type'] ) || 'characters' === $w['input_limit_type'] ) ) {
				$f['maxLength'] = (int) $w['input_limit'];
			}
			if ( 'number' === $type ) {
				foreach ( array(
					'num_min'  => 'min',
					'num_max'  => 'max',
					'num_step' => 'stepBy',
				) as $from => $to ) {
					if ( isset( $w[ $from ] ) && is_numeric( $w[ $from ] ) ) {
						$f[ $to ] = (float) $w[ $from ];
					}
				}
			}
			if ( 'rating' === $type ) {
				$f['max'] = isset( $w['number_of_stars'] ) && (int) $w['number_of_stars'] ? (int) $w['number_of_stars'] : 5;
			}
			if ( 'date' === $type && isset( $w['date_mode'] ) && 'date_only' !== $w['date_mode'] && '' !== $w['date_mode'] ) {
				/* translators: %s: field label. */
				$report[] = sprintf( __( '%s asked for a time as well; it came over as a date only.', 'formume' ), $label );
			}
			if ( 'file' === $type ) {
				$f['maxMb']  = isset( $w['max_file_size'] ) && (int) $w['max_file_size'] ? max( 1, (int) $w['max_file_size'] ) : 5;
				$f['accept'] = 'documents';
				$report[]    = __( 'File upload: allowed file types were set to documents; check them in the builder.', 'formume' );
			}
			$f['id'] = Cf7::id( '' !== $key ? $key : ( '' !== $label ? $label : $type ), array_column( $out, 'id' ) );
			if ( ! in_array( $type, array( 'content', 'divider' ), true ) ) {
				$map[ isset( $w['id'] ) ? (string) $w['id'] : $key ] = $f['id'];
				$keys[ $key ] = $f['id'];
			}
			$out[] = $f;
		}

		if ( ! empty( $settings['conditions'] ) ) {
			$report[] = __( 'This form had conditional logic; add it again as rules in the Logic tab.', 'formume' );
		}
		if ( ! empty( $settings['calculations'] ) ) {
			$report[] = __( 'This form had calculations; add them again with a Calculation field.', 'formume' );
		}

		$tag = static function ( $text ) use ( $keys ) {
			$text = str_replace(
				array( '{all_fields_table}', '{fields_table}', '{field:all_fields}', '{wp:admin_email}', '{system:admin_email}', '{wp:site_title}', '{form:title}', '{wp:post_url}', '{other:date}' ),
				array( '{all_fields}', '{all_fields}', '{all_fields}', '{admin_email}', '{admin_email}', '{site_name}', '{form}', '{page_url}', '{date}' ),
				(string) $text
			);
			$text = preg_replace_callback(
				'/\{field:([^}:]+)(?::[^}]*)?\}/',
				static function ( $m ) use ( $keys ) {
					return isset( $keys[ $m[1] ] ) ? '{' . $keys[ $m[1] ] . '}' : '';
				},
				$text
			);
			// Any other merge tag ({wp:user_email}, {querystring:x}, …) has no match in Formume.
			return preg_replace( '/\{[a-z_]+:[^}]*\}/i', '', $text );
		};

		$notify = array();
		$after  = array(
			'type'    => 'message',
			'message' => __( 'Thanks! We got your message.', 'formume' ),
		);
		$went   = false;
		foreach ( $actions as $a ) {
			if ( ! is_array( $a ) || ! self::on( $a, 'active', true ) ) {
				continue;
			}
			$atype = isset( $a['type'] ) ? (string) $a['type'] : '';
			if ( 'email' === $atype ) {
				if ( count( $notify ) >= 10 ) {
					continue;
				}
				$to       = isset( $a['to'] ) ? ( is_array( $a['to'] ) ? implode( ',', array_filter( $a['to'], 'is_scalar' ) ) : (string) $a['to'] ) : '';
				$to       = trim( $tag( $to ), " ,\t" );
				$body     = isset( $a['email_message'] ) ? preg_replace( '#<br\s*/?>|</p>|</div>|</li>|</h\d>#i', "\n", (string) $a['email_message'] ) : '';
				$body     = trim( preg_replace( "/\n{3,}/", "\n\n", wp_strip_all_tags( $tag( $body ) ) ) );
				$notify[] = array(
					'id'      => 'n_' . ( count( $notify ) + 1 ),
					'to'      => '' !== $to ? $to : '{admin_email}',
					'subject' => trim( $tag( isset( $a['email_subject'] ) ? $a['email_subject'] : '' ) ),
					'body'    => '' !== $body ? $body : '{all_fields}',
				);
			} elseif ( 'successmessage' === $atype && ! $went ) {
				$msg = isset( $a['success_msg'] ) ? trim( $tag( (string) $a['success_msg'] ) ) : '';
				if ( '' !== $msg ) {
					$after['message'] = $msg;
				}
			} elseif ( 'redirect' === $atype && ! empty( $a['redirect_url'] ) ) {
				$after = array(
					'type' => 'redirect',
					'url'  => (string) $a['redirect_url'],
				);
				$went  = true;
			} elseif ( ! in_array( $atype, array( 'save', '' ), true ) ) {
				/* translators: %s: Ninja Forms action name. */
				$report[] = sprintf( __( 'The "%s" action was left out; set it up again in Formume if you still need it.', 'formume' ), isset( $a['label'] ) && '' !== (string) $a['label'] ? (string) $a['label'] : $atype );
			}
		}

		return array(
			'title'  => (string) $title,
			'config' => array(
				'steps'   => $steps,
				'fields'  => $out,
				'emails'  => array( 'notify' => $notify ),
				'after'   => $after,
				'options' => '' !== $submit ? array( 'submitLabel' => $submit ) : array(),
			),
			'report' => array_values( array_unique( $report ) ),
			'map'    => $map,
		);
	}

	/**
	 * Walks Ninja Forms' formContentData (plain keys, or Layout rows with cells) and notes each field's step and width.
	 *
	 * @param array  $list  Layout items.
	 * @param string $step  Step id.
	 * @param int    $cols  Width here.
	 * @param array  $place Key => array( step, cols, position ).
	 */
	private static function place( array $list, $step, $cols, array &$place ) {
		foreach ( $list as $item ) {
			if ( is_string( $item ) || is_int( $item ) ) {
				if ( ! isset( $place[ (string) $item ] ) ) {
					$place[ (string) $item ] = array( $step, $cols, count( $place ) );
				}
			} elseif ( is_array( $item ) && isset( $item['cells'] ) && is_array( $item['cells'] ) ) {
				foreach ( $item['cells'] as $cell ) {
					$width = isset( $cell['width'] ) && (float) $cell['width'] > 0 ? (int) round( 12 * (float) $cell['width'] / 100 ) : 12;
					self::place( isset( $cell['fields'] ) && is_array( $cell['fields'] ) ? $cell['fields'] : array(), $step, max( 1, min( 12, $width ) ), $place );
				}
			}
		}
	}

	/**
	 * Sort position of a field: its place in the layout, else its order setting.
	 *
	 * @param mixed $w     Field.
	 * @param array $place Layout places.
	 * @return int
	 */
	private static function position( $w, array $place ) {
		$key = is_array( $w ) && isset( $w['key'] ) ? (string) $w['key'] : '';
		if ( isset( $place[ $key ] ) ) {
			return (int) $place[ $key ][2];
		}
		return 100000 + ( is_array( $w ) && isset( $w['order'] ) ? (int) $w['order'] : 0 );
	}

	/**
	 * Width from Ninja Forms' column classes ("one-half first").
	 *
	 * @param string $class Container class.
	 * @return int
	 */
	private static function width( $class ) {
		$widths = array(
			'three-fourths' => 9,
			'two-thirds'    => 8,
			'one-half'      => 6,
			'two-fourths'   => 6,
			'one-third'     => 4,
			'one-fourth'    => 3,
		);
		foreach ( $widths as $c => $n ) {
			if ( preg_match( '/(^|\s)' . $c . '(\s|$)/', $class ) ) {
				return $n;
			}
		}
		return 12;
	}

	/**
	 * Choice labels in Ninja Forms' order.
	 *
	 * @param mixed $options Ninja Forms options.
	 * @return string[]
	 */
	public static function labels( $options ) {
		$list = array();
		foreach ( is_array( $options ) ? $options : array() as $i => $o ) {
			if ( is_array( $o ) && isset( $o['label'] ) && '' !== trim( (string) $o['label'] ) ) {
				$list[] = array( isset( $o['order'] ) && is_numeric( $o['order'] ) ? (int) $o['order'] : (int) $i, wp_strip_all_tags( (string) $o['label'] ) );
			}
		}
		usort(
			$list,
			static function ( $a, $b ) {
				return $a[0] - $b[0];
			}
		);
		return array_column( $list, 1 );
	}

	/**
	 * A Ninja Forms on/off setting ("1", 1, true, "on").
	 *
	 * @param array  $w     Settings.
	 * @param string $k     Key.
	 * @param bool   $empty Value when the setting is missing.
	 * @return bool
	 */
	private static function on( array $w, $k, $empty = false ) {
		if ( ! isset( $w[ $k ] ) ) {
			return $empty;
		}
		return in_array( $w[ $k ], array( true, 1, '1', 'on', 'true' ), true );
	}

	/**
	 * Meta rows as arrays (serialized values opened as plain arrays only).
	 *
	 * @param mixed $rows  Rows of parent_id, key, value.
	 * @param bool  $group Group by parent_id.
	 * @return array
	 */
	private static function pairs( $rows, $group = false ) {
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $r ) {
			$v = $r['value'];
			if ( is_string( $v ) && is_serialized( $v ) ) {
				$v = @unserialize( trim( $v ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- plain arrays only.
			}
			if ( $group ) {
				$out[ $r['parent_id'] ][ $r['key'] ] = $v;
			} else {
				$out[ $r['key'] ] = $v;
			}
		}
		return $out;
	}

	/**
	 * A row without its empty columns.
	 *
	 * @param array $r Row.
	 * @return array
	 */
	private static function filled( array $r ) {
		return array_filter(
			$r,
			static function ( $v ) {
				return null !== $v && '' !== (string) $v;
			}
		);
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Table name.
	 * @return bool
	 */
	private static function has_table( $table ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- another plugin's table, read once.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}
}
