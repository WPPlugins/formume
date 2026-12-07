<?php
/**
 * Gravity Forms → Formume: fields, choices, required, pages as steps, notifications and the confirmation, with a report.
 *
 * @package Formume
 */

namespace Formume\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Reads Gravity Forms' own tables (gf_form, gf_form_meta), so it also works while Gravity Forms is inactive.
 * Only the tables of Gravity Forms 2.3 and later are read (older versions used rg_form). Nothing is changed.
 */
final class Gravity {

	const TYPES = array(
		'text'         => 'text',
		'textarea'     => 'textarea',
		'post_title'   => 'text',
		'post_content' => 'textarea',
		'email'        => 'email',
		'phone'        => 'phone',
		'website'      => 'url',
		'number'       => 'number',
		'name'         => 'name',
		'address'      => 'address',
		'date'         => 'date',
		'time'         => 'time',
		'select'       => 'select',
		'multiselect'  => 'multiselect',
		'radio'        => 'radio',
		'checkbox'     => 'checkbox',
		'fileupload'   => 'file',
		'hidden'       => 'hidden',
		'consent'      => 'consent',
		'html'         => 'content',
		'section'      => 'heading',
	);

	const PAYMENT = array( 'product', 'option', 'quantity', 'shipping', 'total', 'creditcard', 'stripe_creditcard', 'paypal', 'square_creditcard', 'calculation', 'singleproduct', 'donation' );

	/**
	 * A Gravity Forms table name, or '' when it is not there.
	 *
	 * @param string $name Table without prefix (gf_form, gf_form_meta, gf_entry, gf_entry_meta).
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		$table = $wpdb->prefix . $name;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Gravity Forms' table, read only.
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		return $found === $table ? $table : '';
	}

	/**
	 * Gravity Forms forms on this site (not trashed): id, title.
	 *
	 * @return array
	 */
	public static function forms() {
		global $wpdb;
		$table = self::table( 'gf_form' );
		if ( '' === $table ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Gravity Forms' table, read only.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, title FROM %i WHERE is_trash = %d ORDER BY id LIMIT %d', $table, 0, 200 ), ARRAY_A );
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
	 * The stored form (display_meta with its notifications and confirmations), as Gravity Forms builds it, or null.
	 *
	 * @param int $id Gravity Forms form id.
	 * @return array|null
	 */
	public static function form( $id ) {
		global $wpdb;
		$table = self::table( 'gf_form_meta' );
		if ( '' === $table ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Gravity Forms' table, read only.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT display_meta, notifications, confirmations FROM %i WHERE form_id = %d', $table, (int) $id ), ARRAY_A );
		$form = is_array( $row ) ? json_decode( (string) $row['display_meta'], true ) : null;
		if ( ! is_array( $form ) ) {
			return null;
		}
		foreach ( array( 'notifications', 'confirmations' ) as $k ) {
			$v          = json_decode( (string) $row[ $k ], true );
			$form[ $k ] = is_array( $v ) ? $v : array();
		}
		return $form;
	}

	/**
	 * One Gravity Forms form as a Formume form, or null.
	 *
	 * @param int $id Gravity Forms form id.
	 * @return array|null
	 */
	public static function read( $id ) {
		$form = self::form( $id );
		if ( ! $form ) {
			return null;
		}
		$conv = self::convert( $form );
		if ( function_exists( 'get_permalink' ) && 'redirect' === $conv['config']['after']['type'] && 0 === strpos( $conv['config']['after']['url'], 'page:' ) ) {
			$conv['config']['after']['url'] = (string) get_permalink( (int) substr( $conv['config']['after']['url'], 5 ) );
		}
		return $conv;
	}

	/**
	 * Converts a Gravity Forms form object (as in its export file). Pure (self-checks).
	 * A "page" confirmation comes back as the url "page:<id>"; read() turns it into the page address.
	 *
	 * @param array $form Gravity Forms form.
	 * @return array title, config, report, map
	 */
	public static function convert( array $form ) {
		$fields = array();
		$report = array();
		$map    = array(); // Gravity field id => Formume id.
		$pages  = isset( $form['pagination']['pages'] ) && is_array( $form['pagination']['pages'] ) ? array_values( $form['pagination']['pages'] ) : array();
		$steps  = array(
			array(
				'id'    => 's_1',
				'title' => isset( $pages[0] ) ? (string) $pages[0] : '',
			),
		);
		$step   = 's_1';
		$paid   = false;
		foreach ( isset( $form['fields'] ) && is_array( $form['fields'] ) ? $form['fields'] : array() as $g ) {
			if ( ! is_array( $g ) ) {
				continue;
			}
			$gtype = isset( $g['type'] ) ? (string) $g['type'] : '';
			$label = isset( $g['label'] ) ? wp_strip_all_tags( (string) $g['label'] ) : '';
			if ( 'page' === $gtype ) {
				$n       = count( $steps );
				$step    = 's_' . ( $n + 1 );
				$steps[] = array(
					'id'    => $step,
					'title' => isset( $pages[ $n ] ) ? (string) $pages[ $n ] : '',
				);
				continue;
			}
			if ( in_array( $gtype, self::PAYMENT, true ) || ( 'number' === $gtype && ! empty( $g['enableCalculation'] ) ) ) {
				$paid = true;
				/* translators: %s: field label. */
				$report[] = sprintf( __( '%s is a payment or calculation field and was left out; set it up again in Formume.', 'formume' ), '' !== $label ? $label : $gtype );
				continue;
			}
			if ( 'captcha' === $gtype ) {
				$report[] = __( 'The CAPTCHA field was left out.', 'formume' );
				continue;
			}
			// Post fields and others built on a basic input (post_custom_field with inputType "text", say).
			if ( ! isset( self::TYPES[ $gtype ] ) && isset( $g['inputType'] ) && isset( self::TYPES[ (string) $g['inputType'] ] ) && 0 === strpos( $gtype, 'post_' ) ) {
				$gtype = (string) $g['inputType'];
			}
			if ( ! isset( self::TYPES[ $gtype ] ) ) {
				/* translators: 1: field label, 2: Gravity Forms field type. */
				$report[] = sprintf( __( '%1$s (%2$s) has no match in Formume and was left out.', 'formume' ), '' !== $label ? $label : $gtype, $gtype );
				continue;
			}
			$type = self::TYPES[ $gtype ];
			$id   = Cf7::id( '' !== $label ? $label : $type, array_merge( array_values( $map ), array_column( $fields, 'id' ) ) );
			$span = isset( $g['layoutGridColumnSpan'] ) ? (int) $g['layoutGridColumnSpan'] : 12;
			$f    = array(
				'id'       => $id,
				'type'     => $type,
				'label'    => '' !== $label ? $label : ucfirst( $type ),
				'required' => ! empty( $g['isRequired'] ),
				'step'     => $step,
				'cols'     => $span >= 1 && $span <= 12 ? $span : 12,
			);
			if ( ! empty( $g['description'] ) ) {
				$f['help'] = wp_strip_all_tags( (string) $g['description'] );
			}
			if ( ! empty( $g['placeholder'] ) && is_scalar( $g['placeholder'] ) ) {
				$f['placeholder'] = (string) $g['placeholder'];
			}
			if ( ! empty( $g['maxLength'] ) && in_array( $type, array( 'text', 'textarea' ), true ) ) {
				$f['maxLength'] = (int) $g['maxLength'];
			}
			if ( in_array( $type, array( 'select', 'multiselect', 'radio', 'checkbox' ), true ) ) {
				$opts = array();
				foreach ( isset( $g['choices'] ) && is_array( $g['choices'] ) ? $g['choices'] : array() as $c ) {
					if ( is_array( $c ) && isset( $c['text'] ) && '' !== trim( (string) $c['text'] ) ) {
						$opts[] = wp_strip_all_tags( (string) $c['text'] );
					}
				}
				$f['options'] = $opts;
				if ( ! empty( $g['enableOtherChoice'] ) ) {
					/* translators: %s: field label. */
					$report[] = sprintf( __( '%s had an "Other" choice with its own text box; it did not come over.', 'formume' ), $f['label'] );
				}
			}
			if ( 'consent' === $type ) {
				$f['required'] = true;
				if ( ! empty( $g['checkboxLabel'] ) ) {
					$f['label'] = wp_strip_all_tags( (string) $g['checkboxLabel'] );
				}
			}
			if ( 'content' === $type ) {
				$f['html']  = isset( $g['content'] ) ? (string) $g['content'] : '';
				$f['label'] = '';
			}
			if ( 'heading' === $type ) {
				$f['level'] = 3;
			}
			if ( 'number' === $type ) {
				foreach ( array( 'rangeMin' => 'min', 'rangeMax' => 'max' ) as $from => $to ) {
					if ( isset( $g[ $from ] ) && is_numeric( $g[ $from ] ) ) {
						$f[ $to ] = (float) $g[ $from ];
					}
				}
			}
			if ( 'file' === $type ) {
				$f['maxMb']  = ! empty( $g['maxFileSize'] ) ? (int) $g['maxFileSize'] : 5;
				$f['max']    = ! empty( $g['multipleFiles'] ) ? max( 1, min( 5, ! empty( $g['maxFiles'] ) ? (int) $g['maxFiles'] : 5 ) ) : 1;
				$f['accept'] = 'documents';
				$report[]    = __( 'File upload: allowed file types were set to documents; check them in the builder.', 'formume' );
				if ( ! empty( $g['multipleFiles'] ) && ( empty( $g['maxFiles'] ) || (int) $g['maxFiles'] > 5 ) ) {
					/* translators: %s: field label. */
					$report[] = sprintf( __( '%s allowed more than 5 files; Formume takes up to 5 per field.', 'formume' ), $f['label'] );
				}
			}
			if ( 'hidden' === $type && isset( $g['defaultValue'] ) && is_scalar( $g['defaultValue'] ) ) {
				$f['default'] = (string) $g['defaultValue'];
			}
			if ( 'email' === $type && ! empty( $g['emailConfirmEnabled'] ) ) {
				/* translators: %s: field label. */
				$report[] = sprintf( __( '%s asked for the email twice; Formume asks once.', 'formume' ), $f['label'] );
			}
			if ( ! empty( $g['conditionalLogic'] ) ) {
				/* translators: %s: field label. */
				$report[] = sprintf( __( '%s had conditional logic; add it again as a rule in the Logic tab.', 'formume' ), '' !== $f['label'] ? $f['label'] : ucfirst( $type ) );
			}
			if ( isset( $g['id'] ) && ! in_array( $type, array( 'content', 'heading' ), true ) ) {
				$map[ (string) $g['id'] ] = $id;
			}
			$fields[] = $f;
		}

		$tag = static function ( $text ) use ( $map ) {
			// {Label:1.3} and {:5} → the whole Formume field.
			$text = preg_replace_callback(
				'/\{[^{}:]*:(\d+)(?:\.\d+)?(?::[^{}]*)?\}/',
				static function ( $m ) use ( $map ) {
					return isset( $map[ $m[1] ] ) ? '{' . $map[ $m[1] ] . '}' : '';
				},
				(string) $text
			);
			$text = preg_replace( '/\{all_fields(?::[^}]*)?\}/', '{all_fields}', $text );
			return str_replace(
				array( '{form_title}', '{embed_url}', '{entry_url}', '{date_mdy}', '{date_dmy}', '{site_name}' ),
				array( '{form}', '{page_url}', '', '{date}', '{date}', '{site_name}' ),
				$text
			);
		};
		$notify = array();
		foreach ( isset( $form['notifications'] ) && is_array( $form['notifications'] ) ? $form['notifications'] : array() as $n ) {
			if ( ! is_array( $n ) || count( $notify ) >= 10 ) {
				continue;
			}
			if ( ( isset( $n['isActive'] ) && ! $n['isActive'] ) || ( isset( $n['event'] ) && 'form_submission' !== $n['event'] ) ) {
				/* translators: %s: notification name. */
				$report[] = sprintf( __( 'Notification "%s" was off or sent at another moment, so it was left out.', 'formume' ), isset( $n['name'] ) ? (string) $n['name'] : '' );
				continue;
			}
			$to_type = isset( $n['toType'] ) ? (string) $n['toType'] : 'email';
			$to      = isset( $n['to'] ) ? (string) $n['to'] : '';
			if ( 'field' === $to_type ) {
				$to = isset( $map[ $to ] ) ? '{' . $map[ $to ] . '}' : '';
			} elseif ( 'routing' === $to_type ) {
				$to       = '';
				$report[] = __( 'A notification sent to different people by rules; it now goes to the site admin. Set the rules again in the Emails tab.', 'formume' );
			}
			$notify[] = array(
				'id'      => 'n_' . ( count( $notify ) + 1 ),
				'to'      => '' !== trim( $to ) ? $tag( $to ) : '{admin_email}',
				'subject' => $tag( isset( $n['subject'] ) ? $n['subject'] : '' ),
				'body'    => trim( wp_strip_all_tags( $tag( isset( $n['message'] ) ? $n['message'] : '{all_fields}' ) ) ),
			);
			if ( ! empty( $n['conditionalLogic'] ) ) {
				$report[] = __( 'A notification had conditions; add them again in the Emails tab.', 'formume' );
			}
		}

		$after = array(
			'type'    => 'message',
			'message' => __( 'Thanks! We got your message.', 'formume' ),
		);
		$confs = isset( $form['confirmations'] ) && is_array( $form['confirmations'] ) ? array_values( array_filter( $form['confirmations'], 'is_array' ) ) : array();
		$conf  = $confs ? $confs[0] : null;
		foreach ( $confs as $c ) {
			if ( ! empty( $c['isDefault'] ) ) {
				$conf = $c;
			}
		}
		if ( count( $confs ) > 1 ) {
			$report[] = __( 'Only the default confirmation came over; the ones with conditions did not.', 'formume' );
		}
		if ( is_array( $conf ) ) {
			$ctype = isset( $conf['type'] ) ? (string) $conf['type'] : 'message';
			if ( 'redirect' === $ctype && ! empty( $conf['url'] ) ) {
				$after = array(
					'type' => 'redirect',
					'url'  => (string) $conf['url'],
				);
				if ( ! empty( $conf['queryString'] ) ) {
					$report[] = __( 'The redirect passed answers in its address; that part did not come over.', 'formume' );
				}
			} elseif ( 'page' === $ctype && ! empty( $conf['pageId'] ) ) {
				$after = array(
					'type' => 'redirect',
					'url'  => 'page:' . (int) $conf['pageId'],
				);
			} elseif ( ! empty( $conf['message'] ) ) {
				$after['message'] = trim( $tag( (string) $conf['message'] ) );
			}
		}

		$options = array();
		if ( ! empty( $form['button']['text'] ) ) {
			$options['submitLabel'] = (string) $form['button']['text'];
		}
		if ( $paid ) {
			$report[] = __( 'Payments did not come over; Formume Pro takes payments.', 'formume' );
		}
		return array(
			'title'  => isset( $form['title'] ) ? (string) $form['title'] : '',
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
