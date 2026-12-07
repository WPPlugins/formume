<?php
/**
 * JetFormBuilder → Formume: fields, choices, required, page breaks as steps, the Send Email and Redirect actions and
 * the success message, with a report.
 *
 * @package Formume
 */

namespace Formume\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Reads JetFormBuilder's form posts (Gutenberg blocks in post_content) and its `_jf_actions` / `_jf_messages` meta.
 * Nothing in JetFormBuilder is changed.
 */
final class JetFormBuilder {

	const POST_TYPE = 'jet-form-builder';

	/**
	 * Block name (without "jet-forms/") => Formume type.
	 */
	const TYPES = array(
		'text-field'         => 'text',
		'textarea-field'     => 'textarea',
		'wysiwyg-field'      => 'textarea',
		'number-field'       => 'number',
		'range-field'        => 'slider',
		'phone-field'        => 'phone',
		'select-field'       => 'select',
		'radio-field'        => 'radio',
		'checkbox-field'     => 'checkbox',
		'choices-field'      => 'radio',
		'date-field'         => 'date',
		'datetime-field'     => 'date',
		'time-field'         => 'time',
		'color-picker-field' => 'color',
		'media-field'        => 'file',
		'hidden-field'       => 'hidden',
		'switcher'           => 'consent',
		'heading-field'      => 'heading',
	);

	/**
	 * Text field "field_type" => Formume type.
	 */
	const TEXT_TYPES = array(
		'text'  => 'text',
		'email' => 'email',
		'tel'   => 'phone',
		'url'   => 'url',
	);

	/**
	 * Blocks that carry no answer and need nothing in Formume.
	 */
	const SKIP = array( 'submit-field', 'form-break-start', 'progress-bar', 'group-break-field', 'captcha-container', 'macros-inserter' );

	/**
	 * JetFormBuilder forms on this site: id, title.
	 *
	 * @return array
	 */
	public static function forms() {
		global $wpdb;
		// The post type is only registered while JetFormBuilder is active, so its posts are looked up directly.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- read-only list of another plugin's posts.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = %s AND post_status NOT IN ('trash', 'auto-draft') ORDER BY ID DESC LIMIT 200", self::POST_TYPE ) );
		return array_map(
			static function ( $p ) {
				return array(
					'id'    => (int) $p->ID,
					'title' => (string) $p->post_title,
				);
			},
			is_array( $rows ) ? $rows : array()
		);
	}

	/**
	 * One JetFormBuilder form as a Formume form, or null.
	 *
	 * @param int $id Form post id.
	 * @return array|null
	 */
	public static function read( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}
		$actions  = json_decode( (string) get_post_meta( $post->ID, '_jf_actions', true ), true );
		$messages = json_decode( (string) get_post_meta( $post->ID, '_jf_messages', true ), true );
		$result   = self::convert( $post->post_title, parse_blocks( $post->post_content ), is_array( $actions ) ? $actions : array(), is_array( $messages ) ? $messages : array() );
		// A "Redirect to page" action that points at a page of this site.
		if ( isset( $result['config']['after']['page'] ) ) {
			$url = (string) get_permalink( (int) $result['config']['after']['page'] );
			unset( $result['config']['after']['page'] );
			if ( '' !== $url ) {
				$result['config']['after'] = array(
					'type' => 'redirect',
					'url'  => $url,
				);
			}
		}
		return $result;
	}

	/**
	 * Converts the parsed blocks, actions and messages. Pure (self-checks).
	 *
	 * @param string $title    Form title.
	 * @param array  $blocks   parse_blocks() of the form content.
	 * @param array  $actions  Decoded `_jf_actions`.
	 * @param array  $messages Decoded `_jf_messages`.
	 * @return array title, config, report, map
	 */
	public static function convert( $title, array $blocks, array $actions, array $messages ) {
		$state = array(
			'fields' => array(),
			'report' => array(),
			'map'    => array(), // JetFormBuilder field name => Formume id.
			'ids'    => array(),
			'steps'  => array(
				array(
					'id'    => 's_1',
					'title' => '',
				),
			),
			'step'   => 's_1',
			'submit' => '',
		);
		self::walk( $blocks, $state, 12 );

		// A page break at the very end (after the submit button) leaves an empty last step: drop it.
		$used  = array_unique( array_column( $state['fields'], 'step' ) );
		$steps = array_values(
			array_filter(
				$state['steps'],
				static function ( $s ) use ( $used ) {
					return 's_1' === $s['id'] || in_array( $s['id'], $used, true );
				}
			)
		);
		$report = $state['report'];
		$map    = $state['map'];

		$tag    = static function ( $text ) use ( $map ) {
			$text = str_replace( array( '%CT::SiteName%', '%CT::SiteUrl%' ), array( '{site_name}', '' ), (string) $text );
			return preg_replace_callback(
				'/%(?:FIELD::)?([\w\-]+)(?:\|[^%]*)?%/',
				static function ( $m ) use ( $map ) {
					return isset( $map[ $m[1] ] ) ? '{' . $map[ $m[1] ] . '}' : '';
				},
				$text
			);
		};
		$notify = array();
		$after  = array(
			'type'    => 'message',
			'message' => ! empty( $messages['success'] ) && is_scalar( $messages['success'] ) ? (string) $messages['success'] : __( 'Thanks! We got your message.', 'formume' ),
		);
		foreach ( $actions as $a ) {
			if ( ! is_array( $a ) || empty( $a['type'] ) ) {
				continue;
			}
			$type = (string) $a['type'];
			$set  = isset( $a['settings'][ $type ] ) && is_array( $a['settings'][ $type ] ) ? $a['settings'][ $type ] : ( isset( $a['settings'] ) && is_array( $a['settings'] ) ? $a['settings'] : array() );
			if ( isset( $a['is_execute'] ) && ! $a['is_execute'] ) {
				continue;
			}
			if ( 'send_email' === $type && count( $notify ) < 10 ) {
				$mail_to = isset( $set['mail_to'] ) ? (string) $set['mail_to'] : 'admin';
				if ( 'form' === $mail_to ) {
					$field = isset( $set['from_field'] ) ? (string) $set['from_field'] : '';
					$to    = isset( $map[ $field ] ) ? '{' . $map[ $field ] . '}' : '{admin_email}';
				} elseif ( 'custom' === $mail_to && ! empty( $set['custom_email'] ) ) {
					$to = $tag( $set['custom_email'] );
				} else {
					$to = '{admin_email}';
				}
				$body     = isset( $set['content'] ) ? trim( wp_strip_all_tags( $tag( $set['content'] ) ) ) : '';
				$notify[] = array(
					'id'      => 'n_' . ( count( $notify ) + 1 ),
					'to'      => $to,
					'subject' => ! empty( $set['subject'] ) ? $tag( $set['subject'] ) : __( 'New entry: {form}', 'formume' ),
					'body'    => '' !== $body ? $body : '{all_fields}',
				);
				if ( ! empty( $a['conditions'] ) ) {
					$report[] = __( 'A Send Email action had conditions; add them again in the Emails tab.', 'formume' );
				}
			} elseif ( 'redirect_to_page' === $type ) {
				$rtype = isset( $set['redirect_type'] ) ? (string) $set['redirect_type'] : 'static_page';
				if ( 'custom_url' === $rtype && ! empty( $set['redirect_url'] ) && preg_match( '#^https?://#i', (string) $set['redirect_url'] ) ) {
					$after = array(
						'type' => 'redirect',
						'url'  => (string) $set['redirect_url'],
					);
				} elseif ( 'static_page' === $rtype && ! empty( $set['redirect_page'] ) ) {
					$after['page'] = (int) $set['redirect_page']; // read() turns it into the page address.
				} else {
					$report[] = __( 'The Redirect to Page action could not be brought over; set the after-submit page again.', 'formume' );
				}
			} elseif ( 'save_record' !== $type ) {
				/* translators: %s: JetFormBuilder action type. */
				$report[] = sprintf( __( 'The "%s" action was not brought over.', 'formume' ), str_replace( '_', ' ', $type ) );
			}
		}

		return array(
			'title'  => (string) $title,
			'config' => array(
				'steps'   => $steps,
				'fields'  => $state['fields'],
				'emails'  => array( 'notify' => $notify ),
				'after'   => $after,
				'options' => '' !== $state['submit'] ? array( 'submitLabel' => $state['submit'] ) : array(),
			),
			'report' => array_values( array_unique( $report ) ),
			'map'    => $map,
		);
	}

	/**
	 * Walks the block tree in order, adding fields and steps to $state.
	 *
	 * @param array $blocks Blocks.
	 * @param array $state  Conversion state.
	 * @param int   $cols   Width of the surrounding column (12 = full).
	 */
	private static function walk( array $blocks, array &$state, $cols ) {
		foreach ( $blocks as $b ) {
			if ( ! is_array( $b ) || empty( $b['blockName'] ) ) {
				continue;
			}
			$name  = (string) $b['blockName'];
			$attrs = isset( $b['attrs'] ) && is_array( $b['attrs'] ) ? $b['attrs'] : array();
			$inner = isset( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ? $b['innerBlocks'] : array();

			if ( 0 !== strpos( $name, 'jet-forms/' ) ) {
				self::core_block( $name, $b, $inner, $state, $cols );
				continue;
			}
			$jet   = substr( $name, 10 );
			$label = isset( $attrs['label'] ) ? trim( wp_strip_all_tags( (string) $attrs['label'] ) ) : '';
			if ( 'form-break-field' === $jet ) {
				// The break closes the page above it; its progress label names that page.
				if ( ! empty( $attrs['label_progress'] ) ) {
					foreach ( $state['steps'] as $i => $s ) {
						if ( $s['id'] === $state['step'] ) {
							$state['steps'][ $i ]['title'] = (string) $attrs['label_progress'];
						}
					}
				}
				$state['step']    = 's_' . ( count( $state['steps'] ) + 1 );
				$state['steps'][] = array(
					'id'    => $state['step'],
					'title' => '',
				);
				continue;
			}
			if ( 'submit-field' === $jet ) {
				$state['submit'] = '' !== $label ? $label : $state['submit'];
				continue;
			}
			if ( 'conditional-block' === $jet ) {
				$state['report'][] = __( 'A conditional block came over without its conditions; add them again as rules in the Logic tab.', 'formume' );
				self::walk( $inner, $state, $cols );
				continue;
			}
			if ( in_array( $jet, self::SKIP, true ) ) {
				continue;
			}
			if ( 'calculated-field' === $jet ) {
				/* translators: %s: field label. */
				$state['report'][] = sprintf( __( 'Calculated field "%s" was left out: add it again as a Calculation field with a Formume formula.', 'formume' ), '' !== $label ? $label : __( 'Calculated Field', 'formume' ) );
				continue;
			}
			if ( 'repeater-field' === $jet ) {
				/* translators: %s: field label or name. */
				$state['report'][] = sprintf( __( 'Repeater "%s" was left out: Formume has no repeater field.', 'formume' ), '' !== $label ? $label : ( isset( $attrs['name'] ) ? (string) $attrs['name'] : 'repeater' ) );
				continue;
			}
			if ( ! isset( self::TYPES[ $jet ] ) ) {
				/* translators: 1: field label, 2: JetFormBuilder block. */
				$state['report'][] = sprintf( __( '%1$s (%2$s) has no match in Formume and was left out.', 'formume' ), '' !== $label ? $label : $jet, $jet );
				continue;
			}
			self::field( $jet, $attrs, $inner, $label, $state, $cols );
		}
	}

	/**
	 * Adds one JetFormBuilder field.
	 *
	 * @param string $jet   Block name without the prefix.
	 * @param array  $attrs Block attributes.
	 * @param array  $inner Inner blocks.
	 * @param string $label Plain label.
	 * @param array  $state Conversion state.
	 * @param int    $cols  Column width.
	 */
	private static function field( $jet, array $attrs, array $inner, $label, array &$state, $cols ) {
		$type = self::TYPES[ $jet ];
		$name = isset( $attrs['name'] ) && '' !== (string) $attrs['name'] ? (string) $attrs['name'] : 'field_name'; // Block default.
		if ( 'text-field' === $jet ) {
			$ftype = isset( $attrs['field_type'] ) ? (string) $attrs['field_type'] : 'text';
			if ( 'password' === $ftype ) {
				/* translators: %s: field label. */
				$state['report'][] = sprintf( __( 'Password field "%s" was left out: Formume does not collect passwords.', 'formume' ), '' !== $label ? $label : $name );
				return;
			}
			$type = isset( self::TEXT_TYPES[ $ftype ] ) ? self::TEXT_TYPES[ $ftype ] : 'text';
		}
		if ( 'heading' === $type ) {
			$id                 = Cf7::id( '' !== $label ? $label : 'heading', $state['ids'] );
			$state['ids'][]     = $id;
			$state['fields'][]  = array(
				'id'    => $id,
				'type'  => 'heading',
				'label' => $label,
				'level' => 3,
				'step'  => $state['step'],
				'cols'  => 12,
			);
			if ( ! empty( $attrs['desc'] ) ) {
				$id                = Cf7::id( 'text', $state['ids'] );
				$state['ids'][]    = $id;
				$state['fields'][] = array(
					'id'    => $id,
					'type'  => 'content',
					'label' => '',
					'html'  => (string) $attrs['desc'],
					'step'  => $state['step'],
					'cols'  => 12,
				);
			}
			return;
		}
		$id = Cf7::id( '' !== $label ? $label : $name, $state['ids'] );
		$f  = array(
			'id'       => $id,
			'type'     => $type,
			'label'    => '' !== $label ? $label : self::humanize( $name ),
			'required' => ! empty( $attrs['required'] ),
			'step'     => $state['step'],
			'cols'     => $cols,
		);
		if ( ! empty( $attrs['desc'] ) ) {
			$f['help'] = wp_strip_all_tags( (string) $attrs['desc'] );
		}
		if ( ! empty( $attrs['placeholder'] ) ) {
			$f['placeholder'] = (string) $attrs['placeholder'];
		}
		if ( isset( $attrs['default'] ) && is_scalar( $attrs['default'] ) && '' !== (string) $attrs['default'] ) {
			$f['default'] = (string) $attrs['default'];
		}
		if ( ! empty( $attrs['maxlength'] ) && is_numeric( $attrs['maxlength'] ) ) {
			$f['maxLength'] = (int) $attrs['maxlength'];
		}
		if ( in_array( $type, array( 'number', 'slider' ), true ) ) {
			foreach ( array( 'min' => 'min', 'max' => 'max', 'step' => 'stepBy' ) as $from => $to ) {
				if ( isset( $attrs[ $from ] ) && is_numeric( $attrs[ $from ] ) ) {
					$f[ $to ] = $attrs[ $from ] + 0;
				}
			}
		}
		if ( in_array( $type, array( 'select', 'radio', 'checkbox' ), true ) ) {
			$f['options'] = 'choices-field' === $jet ? self::choices( $inner ) : self::options( $attrs );
			if ( 'choices-field' === $jet && ! empty( $attrs['allow_multiple'] ) ) {
				$f['type'] = 'checkbox';
			}
			if ( 'select-field' === $jet && ! empty( $attrs['multiple'] ) ) {
				$f['type'] = 'multiselect';
			}
			$from = isset( $attrs['field_options_from'] ) ? (string) $attrs['field_options_from'] : 'manual_input';
			if ( 'choices-field' !== $jet && 'manual_input' !== $from ) {
				/* translators: %s: field label. */
				$state['report'][] = sprintf( __( '%s filled its choices from site data; add the choices by hand in the builder.', 'formume' ), $f['label'] );
			}
		}
		if ( 'datetime-field' === $jet ) {
			/* translators: %s: field label. */
			$state['report'][] = sprintf( __( '%s asked for a date and a time; it came over as a date only.', 'formume' ), $f['label'] );
		}
		if ( 'wysiwyg-field' === $jet ) {
			/* translators: %s: field label. */
			$state['report'][] = sprintf( __( '%s was a rich text editor; it came over as a paragraph box.', 'formume' ), $f['label'] );
		}
		if ( 'file' === $type ) {
			$mimes       = isset( $attrs['allowed_mimes'] ) ? implode( ' ', (array) $attrs['allowed_mimes'] ) : '';
			$images      = '' !== $mimes && ! preg_match( '#(?:^|\s)(?!image/)\S#', $mimes );
			$f['accept'] = $images ? 'images' : 'documents';
			$f['max']    = ! empty( $attrs['max_files'] ) ? max( 1, min( 5, (int) $attrs['max_files'] ) ) : 1;
			$f['maxMb']  = ! empty( $attrs['max_size'] ) ? max( 1, min( 50, (int) ceil( (float) $attrs['max_size'] ) ) ) : 5;
			if ( ! $images ) {
				$state['report'][] = __( 'File upload: allowed file types were set to documents; check them in the builder.', 'formume' );
			}
			if ( ! empty( $attrs['max_files'] ) && (int) $attrs['max_files'] > 5 ) {
				/* translators: %s: field label. */
				$state['report'][] = sprintf( __( '%s allowed more than 5 files; Formume allows up to 5.', 'formume' ), $f['label'] );
			}
		}
		if ( 'hidden' === $type ) {
			$source =isset( $attrs['field_value'] ) ? (string) $attrs['field_value'] : 'post_id';
			if ( 'manual_input' === $source ) {
				$f['source']  = 'static';
				$f['default'] = isset( $attrs['hidden_value'] ) ? (string) $attrs['hidden_value'] : '';
			} elseif ( 'query_var' === $source ) {
				$f['source'] = 'url';
				$f['key']    = isset( $attrs['query_var_key'] ) ? (string) $attrs['query_var_key'] : '';
			} elseif ( in_array( $source, array( 'post_url', 'referer_url' ), true ) ) {
				$f['source'] = 'page';
			} else {
				$f['source'] = 'static';
				/* translators: 1: field label, 2: JetFormBuilder value source. */
				$state['report'][] = sprintf( __( 'Hidden field "%1$s" was filled with "%2$s"; set its value again in the builder.', 'formume' ), $f['label'], str_replace( '_', ' ', $source ) );
			}
		}
		$state['ids'][]        = $id;
		$state['map'][ $name ] = $id;
		$state['fields'][]     = $f;
	}

	/**
	 * Core blocks around and between the fields: columns give widths, headings and text become layout fields.
	 *
	 * @param string $name  Block name.
	 * @param array  $b     Block.
	 * @param array  $inner Inner blocks.
	 * @param array  $state Conversion state.
	 * @param int    $cols  Column width.
	 */
	private static function core_block( $name, array $b, array $inner, array &$state, $cols ) {
		$html = isset( $b['innerHTML'] ) ? trim( (string) $b['innerHTML'] ) : '';
		if ( 'core/columns' === $name ) {
			$count = max( 1, count( $inner ) );
			self::walk( $inner, $state, $count > 1 ? max( 3, (int) floor( 12 / $count ) ) : $cols );
			return;
		}
		if ( 'core/heading' === $name && '' !== trim( wp_strip_all_tags( $html ) ) ) {
			$id                = Cf7::id( trim( wp_strip_all_tags( $html ) ), $state['ids'] );
			$state['ids'][]    = $id;
			$state['fields'][] = array(
				'id'    => $id,
				'type'  => 'heading',
				'label' => trim( wp_strip_all_tags( $html ) ),
				'level' => isset( $b['attrs']['level'] ) ? (int) $b['attrs']['level'] : 2,
				'step'  => $state['step'],
				'cols'  => 12,
			);
			return;
		}
		if ( in_array( $name, array( 'core/paragraph', 'core/html', 'core/list', 'core/image' ), true ) && '' !== $html ) {
			$id                = Cf7::id( 'text', $state['ids'] );
			$state['ids'][]    = $id;
			$state['fields'][] = array(
				'id'    => $id,
				'type'  => 'content',
				'label' => '',
				'html'  => $html,
				'step'  => $state['step'],
				'cols'  => $cols,
			);
			return;
		}
		if ( 'core/separator' === $name ) {
			$id                = Cf7::id( 'divider', $state['ids'] );
			$state['ids'][]    = $id;
			$state['fields'][] = array(
				'id'    => $id,
				'type'  => 'divider',
				'label' => '',
				'step'  => $state['step'],
				'cols'  => 12,
			);
			return;
		}
		// core/column, core/group and the like: only their content matters.
		self::walk( $inner, $state, $cols );
	}

	/**
	 * Choices of a select / radio / checkbox field.
	 *
	 * @param array $attrs Block attributes.
	 * @return array
	 */
	private static function options( array $attrs ) {
		$out = array();
		foreach ( isset( $attrs['field_options'] ) && is_array( $attrs['field_options'] ) ? $attrs['field_options'] : array() as $o ) {
			if ( ! is_array( $o ) ) {
				continue;
			}
			$label = isset( $o['label'] ) ? trim( wp_strip_all_tags( (string) $o['label'] ) ) : '';
			$value = isset( $o['value'] ) && is_scalar( $o['value'] ) ? trim( (string) $o['value'] ) : '';
			if ( '' === $label && '' === $value ) {
				continue;
			}
			$out[] = array(
				'label' => '' !== $label ? $label : $value,
				'value' => '' !== $value ? $value : $label,
			);
		}
		return $out;
	}

	/**
	 * Choices of an Advanced Choices field (inner "choice" blocks).
	 *
	 * @param array $inner Inner blocks.
	 * @return array
	 */
	private static function choices( array $inner ) {
		$out = array();
		foreach ( $inner as $c ) {
			if ( ! is_array( $c ) || 'jet-forms/choice' !== ( isset( $c['blockName'] ) ? $c['blockName'] : '' ) ) {
				continue;
			}
			$value = isset( $c['attrs']['value'] ) && is_scalar( $c['attrs']['value'] ) ? trim( (string) $c['attrs']['value'] ) : '';
			$text  = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( self::html_of( $c ) ) ) );
			if ( '' !== $value || '' !== $text ) {
				$out[] = array(
					'label' => '' !== $text ? $text : $value,
					'value' => '' !== $value ? $value : $text,
				);
			}
		}
		return $out;
	}

	/**
	 * All HTML inside a block and its inner blocks.
	 *
	 * @param array $b Block.
	 * @return string
	 */
	private static function html_of( array $b ) {
		$html = isset( $b['innerHTML'] ) ? (string) $b['innerHTML'] : '';
		foreach ( isset( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ? $b['innerBlocks'] : array() as $c ) {
			$html .= ' ' . ( is_array( $c ) ? self::html_of( $c ) : '' );
		}
		return $html;
	}

	/**
	 * "first-name" → "First name".
	 *
	 * @param string $name Field name.
	 * @return string
	 */
	private static function humanize( $name ) {
		return ucfirst( trim( str_replace( array( '-', '_' ), ' ', (string) $name ) ) );
	}
}
