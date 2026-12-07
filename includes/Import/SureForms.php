<?php
/**
 * SureForms → Formume: field blocks, choices, required, widths, page breaks as steps, email notifications and the
 * confirmation, with a report.
 *
 * @package Formume
 */

namespace Formume\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the blocks SureForms keeps in its form posts and the form's settings in post meta. Nothing in SureForms is
 * changed.
 */
final class SureForms {

	const TYPES = array(
		'srfm/input'            => 'text',
		'srfm/email'            => 'email',
		'srfm/textarea'         => 'textarea',
		'srfm/phone'            => 'phone',
		'srfm/number'           => 'number',
		'srfm/url'              => 'url',
		'srfm/dropdown'         => 'select',
		'srfm/multi-choice'     => 'radio',
		'srfm/checkbox'         => 'consent',
		'srfm/gdpr'             => 'consent',
		'srfm/address'          => 'address',
		'srfm/date-picker'      => 'date',
		'srfm/time-picker'      => 'time',
		'srfm/upload'           => 'file',
		'srfm/hidden'           => 'hidden',
		'srfm/rating'           => 'rating',
		'srfm/slider'           => 'slider',
		'srfm/html'             => 'content',
		'core/paragraph'        => 'content',
		'core/html'             => 'content',
		'core/list'             => 'content',
		'core/heading'          => 'heading',
		'srfm/advanced-heading' => 'heading',
		'srfm/separator'        => 'divider',
		'core/separator'        => 'divider',
	);

	/**
	 * Labels SureForms shows when a block keeps its default label (Gutenberg does not store default attributes).
	 */
	const LABELS = array(
		'srfm/input'        => 'Text Field',
		'srfm/email'        => 'Email',
		'srfm/textarea'     => 'Textarea',
		'srfm/phone'        => 'Phone',
		'srfm/number'       => 'Number',
		'srfm/url'          => 'URL',
		'srfm/dropdown'     => 'Dropdown',
		'srfm/multi-choice' => 'Multi Choice',
		'srfm/checkbox'     => 'Checkbox',
		'srfm/gdpr'         => 'I consent to have this website store my submitted information so they can respond to my inquiry.',
		'srfm/address'      => 'Address',
		'srfm/date-picker'  => 'Date',
		'srfm/time-picker'  => 'Time',
		'srfm/upload'       => 'Upload',
		'srfm/hidden'       => 'Hidden',
		'srfm/rating'       => 'Rating',
		'srfm/slider'       => 'Slider',
	);

	/**
	 * SureForms forms on this site: id, title.
	 *
	 * @return array
	 */
	public static function forms() {
		$posts = get_posts(
			array(
				'post_type'   => 'sureforms_form',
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
	 * One SureForms form as a Formume form, or null.
	 *
	 * @param int $id SureForms form id.
	 * @return array|null
	 */
	public static function read( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || 'sureforms_form' !== $post->post_type ) {
			return null;
		}
		$meta = array();
		foreach ( array( '_srfm_email_notification', '_srfm_form_confirmation', '_srfm_submit_button_text', '_srfm_page_break_settings' ) as $key ) {
			$meta[ $key ] = get_post_meta( $post->ID, $key, true );
		}
		return self::convert( $post->post_title, parse_blocks( $post->post_content ), $meta );
	}

	/**
	 * Field blocks in form order; layout blocks (columns, groups) are opened up. The address block keeps its parts.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return array
	 */
	public static function flatten( array $blocks ) {
		$out = array();
		foreach ( $blocks as $b ) {
			if ( ! is_array( $b ) || empty( $b['blockName'] ) ) {
				continue;
			}
			$inner = isset( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ? $b['innerBlocks'] : array();
			if ( $inner && 'srfm/address' !== $b['blockName'] && 0 !== strpos( (string) $b['blockName'], 'srfm/repeater' ) ) {
				$out = array_merge( $out, self::flatten( $inner ) );
				continue;
			}
			$out[] = $b;
		}
		return $out;
	}

	/**
	 * Converts the parsed blocks and settings. Pure (self-checks).
	 *
	 * @param string $title  Title.
	 * @param array  $blocks Blocks (parse_blocks() of the form post).
	 * @param array  $meta   Post meta: _srfm_email_notification, _srfm_form_confirmation, _srfm_submit_button_text,
	 *                       _srfm_page_break_settings.
	 * @return array title, config, report, map
	 */
	public static function convert( $title, array $blocks, array $meta ) {
		$fields  = array();
		$report  = array();
		$map     = array(); // SureForms block id => Formume id.
		$slugs   = array(); // SureForms slug => Formume id (for {form:slug} tags).
		$taken   = array();
		$options = array();
		$breaks  = isset( $meta['_srfm_page_break_settings'] ) && is_array( $meta['_srfm_page_break_settings'] ) ? $meta['_srfm_page_break_settings'] : array();
		$steps   = array(
			array(
				'id'    => 's_1',
				'title' => isset( $breaks['first_page_label'] ) ? (string) $breaks['first_page_label'] : '',
			),
		);
		$step    = 's_1';
		foreach ( self::flatten( $blocks ) as $b ) {
			$name = (string) $b['blockName'];
			$a    = isset( $b['attrs'] ) && is_array( $b['attrs'] ) ? $b['attrs'] : array();
			if ( 'srfm/page-break' === $name ) {
				$step    = 's_' . ( count( $steps ) + 1 );
				$steps[] = array(
					'id'    => $step,
					'title' => isset( $a['label'] ) ? wp_strip_all_tags( (string) $a['label'] ) : '',
				);
				continue;
			}
			if ( 'srfm/inline-button' === $name ) {
				if ( ! empty( $a['buttonText'] ) ) {
					$options['submitLabel'] = (string) $a['buttonText'];
				}
				continue;
			}
			$type  = isset( self::TYPES[ $name ] ) ? self::TYPES[ $name ] : '';
			$label = isset( $a['label'] ) ? trim( wp_strip_all_tags( (string) $a['label'] ) ) : ( isset( self::LABELS[ $name ] ) ? self::LABELS[ $name ] : '' );
			if ( '' === $type ) {
				if ( 0 === strpos( $name, 'srfm/' ) ) {
					$kind = substr( $name, 5 );
					/* translators: 1: field label, 2: SureForms block type. */
					$report[] = sprintf( __( '%1$s (%2$s) has no match in Formume and was left out.', 'formume' ), '' !== $label ? $label : $kind, $kind );
				}
				continue;
			}
			$layout  = in_array( $type, array( 'content', 'heading', 'divider' ), true );
			$id      = Cf7::id( '' !== $label && ! $layout ? $label : $type, $taken );
			$taken[] = $id;
			$f       = array(
				'id'       => $id,
				'type'     => $type,
				'label'    => '' !== $label ? $label : ucfirst( $type ),
				'required' => ! empty( $a['required'] ) || 'srfm/gdpr' === $name,
				'step'     => $step,
				'cols'     => self::cols( isset( $a['fieldWidth'] ) ? $a['fieldWidth'] : 100 ),
			);
			if ( ! empty( $a['help'] ) ) {
				$f['help'] = wp_strip_all_tags( (string) $a['help'] );
			}
			if ( ! empty( $a['placeholder'] ) && 'srfm/dropdown' !== $name ) {
				$f['placeholder'] = (string) $a['placeholder'];
			}
			if ( isset( $a['defaultValue'] ) && is_scalar( $a['defaultValue'] ) && '' !== (string) $a['defaultValue'] ) {
				$f['default'] = (string) $a['defaultValue'];
			}
			if ( 'srfm/dropdown' === $name || 'srfm/multi-choice' === $name ) {
				$key  = 'srfm/dropdown' === $name ? 'label' : 'optionTitle';
				$list = isset( $a['options'] ) && is_array( $a['options'] ) ? $a['options'] : array( array( $key => 'Option 1' ) );
				$opts = array();
				foreach ( $list as $o ) {
					if ( is_array( $o ) && isset( $o[ $key ] ) && '' !== trim( (string) $o[ $key ] ) ) {
						$opts[] = wp_strip_all_tags( (string) $o[ $key ] );
					}
				}
				$f['options'] = $opts;
				if ( 'srfm/dropdown' === $name && ! empty( $a['multiSelect'] ) ) {
					$f['type'] = 'multiselect';
				}
				if ( 'srfm/multi-choice' === $name && empty( $a['singleSelection'] ) ) {
					$f['type'] = 'checkbox';
				}
			}
			if ( in_array( $type, array( 'number', 'slider' ), true ) ) {
				foreach ( array(
					'minValue' => 'min',
					'maxValue' => 'max',
					'min'      => 'min',
					'max'      => 'max',
					'step'     => 'stepBy',
				) as $from => $to ) {
					if ( isset( $a[ $from ] ) && is_numeric( $a[ $from ] ) ) {
						$f[ $to ] = (float) $a[ $from ];
					}
				}
			}
			if ( 'content' === $type ) {
				$f['html']  = isset( $a['htmlContent'] ) ? (string) $a['htmlContent'] : ( isset( $b['innerHTML'] ) ? trim( (string) $b['innerHTML'] ) : '' );
				$f['label'] = '';
			}
			if ( 'heading' === $type ) {
				$text       = isset( $a['headingTitle'] ) ? (string) $a['headingTitle'] : ( isset( $b['innerHTML'] ) ? (string) $b['innerHTML'] : '' );
				$f['label'] = trim( wp_strip_all_tags( $text ) );
				$f['level'] = isset( $a['level'] ) ? max( 2, min( 4, (int) $a['level'] ) ) : 3;
			}
			if ( 'divider' === $type ) {
				$f['label'] = '';
			}
			if ( 'file' === $type ) {
				$f['maxMb']  = isset( $a['fileSizeLimit'] ) && (int) $a['fileSizeLimit'] ? (int) $a['fileSizeLimit'] : 5;
				$f['max']    = isset( $a['maxFiles'] ) && (int) $a['maxFiles'] ? max( 1, min( 5, (int) $a['maxFiles'] ) ) : 1;
				$f['accept'] = 'documents';
				/* translators: %s: field label. */
				$report[] = sprintf( __( '%s: allowed file types were set to documents; check them in the builder.', 'formume' ), $f['label'] );
			}
			if ( 'hidden' === $type ) {
				$f['source'] = 'static';
			}
			if ( ! empty( $a['conditionalLogic']['status'] ) ) {
				/* translators: %s: field label. */
				$report[] = sprintf( __( '%s had conditional logic; add it again as a rule in the Logic tab.', 'formume' ), $f['label'] );
			}
			if ( ! $layout && ! empty( $a['block_id'] ) ) {
				$map[ (string) $a['block_id'] ] = $id;
				if ( ! empty( $a['slug'] ) ) {
					$slugs[ (string) $a['slug'] ] = $id;
				}
				// Parts of an address: {form:delivery-address-city} names the whole address in Formume.
				foreach ( 'address' === $type && ! empty( $b['innerBlocks'] ) ? $b['innerBlocks'] : array() as $part ) {
					if ( ! empty( $part['attrs']['slug'] ) ) {
						$slugs[ (string) $part['attrs']['slug'] ] = $id;
					}
				}
			}
			$fields[] = $f;
		}

		$tag    = static function ( $text ) use ( $slugs ) {
			$text = preg_replace_callback(
				'/\{form:([^}]+)\}/',
				static function ( $m ) use ( $slugs ) {
					return isset( $slugs[ $m[1] ] ) ? '{' . $slugs[ $m[1] ] . '}' : '';
				},
				(string) $text
			);
			return str_replace(
				array( '{all_data}', '{form_title}', '{site_title}', '{current_page_url}', '{http_referer}', '{date_mdy}', '{date_dmy}' ),
				array( '{all_fields}', '{form}', '{site_name}', '{page_url}', '{page_url}', '{date}', '{date}' ),
				$text
			);
		};
		$notify = array();
		foreach ( isset( $meta['_srfm_email_notification'] ) && is_array( $meta['_srfm_email_notification'] ) ? $meta['_srfm_email_notification'] : array() as $n ) {
			if ( count( $notify ) >= 10 || ! is_array( $n ) || empty( $n['status'] ) ) {
				continue;
			}
			$body     = isset( $n['email_body'] ) && '' !== trim( (string) $n['email_body'] ) ? (string) $n['email_body'] : '{all_data}';
			$body     = preg_replace( '#<br\s*/?>|</p>#i', "\n", $body );
			$notify[] = array(
				'id'      => 'n_' . ( count( $notify ) + 1 ),
				'to'      => $tag( isset( $n['email_to'] ) && '' !== trim( (string) $n['email_to'] ) ? $n['email_to'] : '{admin_email}' ),
				'subject' => $tag( isset( $n['subject'] ) ? $n['subject'] : '' ),
				'body'    => trim( wp_strip_all_tags( $tag( $body ) ) ),
			);
			if ( ! empty( $n['email_cc'] ) || ! empty( $n['email_bcc'] ) ) {
				$report[] = __( 'A notification had CC or BCC addresses; add them to the recipients in the Emails tab.', 'formume' );
			}
		}

		$after = array(
			'type'    => 'message',
			'message' => __( 'Thanks! We got your message.', 'formume' ),
		);
		$conf  = isset( $meta['_srfm_form_confirmation'] ) && is_array( $meta['_srfm_form_confirmation'] ) ? reset( $meta['_srfm_form_confirmation'] ) : null;
		if ( is_array( $conf ) ) {
			$ctype = isset( $conf['confirmation_type'] ) ? (string) $conf['confirmation_type'] : 'same page';
			$url   = 'different page' === $ctype && ! empty( $conf['page_url'] ) ? (string) $conf['page_url'] : ( 'custom url' === $ctype && ! empty( $conf['custom_url'] ) ? (string) $conf['custom_url'] : '' );
			if ( '' !== $url ) {
				$after = array(
					'type' => 'redirect',
					'url'  => $url,
				);
			} elseif ( ! empty( $conf['message'] ) ) {
				$after['message'] = trim( (string) $conf['message'] );
			}
		}
		if ( ! empty( $meta['_srfm_submit_button_text'] ) && ! isset( $options['submitLabel'] ) ) {
			$options['submitLabel'] = (string) $meta['_srfm_submit_button_text'];
		}
		return array(
			'title'  => (string) $title,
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

	/**
	 * SureForms field width (percent) as Formume columns out of 12.
	 *
	 * @param mixed $width Width.
	 * @return int
	 */
	private static function cols( $width ) {
		$w = is_numeric( $width ) ? (float) $width : 100;
		return max( 1, min( 12, (int) round( 12 * $w / 100 ) ) );
	}
}
