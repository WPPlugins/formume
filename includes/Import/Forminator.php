<?php
/**
 * Forminator → Formume: fields, choices, required, widths, page breaks as steps, emails and the after-submit
 * behaviour, with a report.
 *
 * @package Formume
 */

namespace Formume\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the settings Forminator keeps with its form posts (post meta forminator_form_meta). Only forms: polls and
 * quizzes are other post types and are not listed. Nothing in Forminator is changed.
 */
final class Forminator {

	const POST_TYPE = 'forminator_forms';
	const META      = 'forminator_form_meta';

	const TYPES = array(
		'name'         => 'name',
		'email'        => 'email',
		'phone'        => 'phone',
		'text'         => 'text',
		'textarea'     => 'textarea',
		'number'       => 'number',
		'currency'     => 'number',
		'slider'       => 'slider',
		'rating'       => 'rating',
		'url'          => 'url',
		'website'      => 'url',
		'select'       => 'select',
		'radio'        => 'radio',
		'checkbox'     => 'checkbox',
		'date'         => 'date',
		'time'         => 'time',
		'address'      => 'address',
		'upload'       => 'file',
		'hidden'       => 'hidden',
		'gdprcheckbox' => 'consent',
		'consent'      => 'consent',
		'html'         => 'content',
		'section'      => 'heading',
	);

	/**
	 * Forminator forms on this site: id, title. Read straight from the posts, so it works with Forminator switched off.
	 *
	 * @return array
	 */
	public static function forms() {
		$posts = get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'numberposts' => 200,
				'post_status' => array( 'publish', 'draft', 'private' ),
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
		return array_map(
			static function ( $p ) {
				return array(
					'id'    => (int) $p->ID,
					'title' => self::title( $p, get_post_meta( $p->ID, self::META, true ) ),
				);
			},
			$posts
		);
	}

	/**
	 * One Forminator form as a Formume form, or null.
	 *
	 * @param int $id Forminator form id.
	 * @return array|null
	 */
	public static function read( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}
		$meta = get_post_meta( $post->ID, self::META, true );
		return is_array( $meta ) ? self::convert( self::title( $post, $meta ), $meta ) : null;
	}

	/**
	 * The name people gave the form (the post title is a slug of it).
	 *
	 * @param \WP_Post $post Post.
	 * @param mixed    $meta Form meta.
	 * @return string
	 */
	private static function title( $post, $meta ) {
		return is_array( $meta ) && ! empty( $meta['settings']['formName'] ) ? (string) $meta['settings']['formName'] : (string) $post->post_title;
	}

	/**
	 * Converts Forminator's form meta. Pure (self-checks).
	 *
	 * @param string $title Title.
	 * @param array  $meta  forminator_form_meta: fields, settings, notifications, behaviors.
	 * @return array title, config, report, map
	 */
	public static function convert( $title, array $meta ) {
		$fields   = array();
		$report   = array();
		$map      = array(); // Forminator element id (name-1) => Formume id.
		$settings = isset( $meta['settings'] ) && is_array( $meta['settings'] ) ? $meta['settings'] : array();
		$pages    = isset( $settings['paginationData'] ) && is_array( $settings['paginationData'] ) ? $settings['paginationData'] : array();
		$custom   = isset( $pages['pagination-labels'] ) && 'custom' === $pages['pagination-labels'];
		$steps    = array(
			array(
				'id'    => 's_1',
				'title' => '',
			),
		);
		$step     = 's_1';
		$groups   = array();
		$taken    = array();
		foreach ( isset( $meta['fields'] ) && is_array( $meta['fields'] ) ? $meta['fields'] : array() as $w ) {
			if ( ! is_array( $w ) ) {
				continue;
			}
			$slug  = isset( $w['element_id'] ) ? (string) $w['element_id'] : ( isset( $w['id'] ) ? (string) $w['id'] : '' );
			$wtype = isset( $w['type'] ) ? (string) $w['type'] : '';
			$label = isset( $w['field_label'] ) ? trim( wp_strip_all_tags( (string) $w['field_label'] ) ) : '';
			if ( ! empty( $w['parent_group'] ) ) {
				continue; // Inside a repeating group: reported with the group.
			}
			if ( 'page-break' === $wtype ) {
				// A page's label is kept under the id of the page break that ends it.
				$last = count( $steps ) - 1;
				if ( $custom && ! empty( $pages[ $slug . '-steps' ] ) ) {
					$steps[ $last ]['title'] = (string) $pages[ $slug . '-steps' ];
				}
				$step    = 's_' . ( count( $steps ) + 1 );
				$steps[] = array(
					'id'    => $step,
					'title' => '',
				);
				continue;
			}
			if ( 'group' === $wtype ) {
				$groups[] = '' !== $label ? $label : $slug;
				continue;
			}
			if ( 'hidden' === $wtype && isset( $w['default_value'] ) && 'user_ip' === $w['default_value'] ) {
				/* translators: %s: field label. */
				$report[] = sprintf( __( 'Hidden field %s saved the visitor\'s IP address and was left out: Formume never stores IP addresses.', 'formume' ), '' !== $label ? $label : $slug );
				continue;
			}
			$type = isset( self::TYPES[ $wtype ] ) ? self::TYPES[ $wtype ] : '';
			if ( 'name' === $type && empty( $w['multiple_name'] ) ) {
				$type = 'text'; // One box for the whole name.
			}
			if ( '' === $type ) {
				if ( 'captcha' === $wtype ) {
					$report[] = __( 'The CAPTCHA field was left out; switch on spam protection in the form settings instead.', 'formume' );
				} elseif ( 'calculation' === $wtype ) {
					/* translators: %s: field label. */
					$report[] = sprintf( __( 'Calculation %s was left out; add it again with a Formume calculation field.', 'formume' ), '' !== $label ? $label : $slug );
				} elseif ( in_array( $wtype, array( 'stripe', 'stripe-ocs', 'paypal' ), true ) ) {
					/* translators: %s: field label. */
					$report[] = sprintf( __( 'Payment field %s was left out: payments come with Formume Pro.', 'formume' ), '' !== $label ? $label : $wtype );
				} else {
					/* translators: 1: field label, 2: Forminator field type. */
					$report[] = sprintf( __( '%1$s (%2$s) has no match in Formume and was left out.', 'formume' ), '' !== $label ? $label : $slug, $wtype );
				}
				continue;
			}
			if ( 'heading' === $type ) {
				$label = isset( $w['section_title'] ) ? trim( wp_strip_all_tags( (string) $w['section_title'] ) ) : '';
			}
			$id      = Cf7::id( '' !== $label ? $label : $type, $taken );
			$taken[] = $id;
			$f  = array(
				'id'       => $id,
				'type'     => $type,
				'label'    => '' !== $label ? $label : ucfirst( $type ),
				'required' => self::yes( isset( $w['required'] ) ? $w['required'] : false ) || 'consent' === $type,
				'step'     => $step,
				'cols'     => isset( $w['cols'] ) && is_numeric( $w['cols'] ) ? max( 1, min( 12, (int) $w['cols'] ) ) : 12,
			);
			if ( ! empty( $w['description'] ) && is_scalar( $w['description'] ) ) {
				$f['help'] = wp_strip_all_tags( (string) $w['description'] );
			}
			if ( ! empty( $w['placeholder'] ) && is_scalar( $w['placeholder'] ) && 'date' !== $type ) {
				$f['placeholder'] = (string) $w['placeholder'];
			}
			if ( isset( $w['options'] ) && is_array( $w['options'] ) && in_array( $type, array( 'select', 'radio', 'checkbox' ), true ) ) {
				$opts = array();
				foreach ( $w['options'] as $o ) {
					if ( is_array( $o ) && isset( $o['label'] ) && '' !== trim( (string) $o['label'] ) ) {
						$opts[] = wp_strip_all_tags( (string) $o['label'] );
					}
				}
				$f['options'] = $opts;
				if ( 'select' === $type && isset( $w['value_type'] ) && 'multiselect' === $w['value_type'] ) {
					$f['type'] = 'multiselect';
				}
			}
			switch ( $type ) {
				case 'consent':
					$key  = 'gdprcheckbox' === $wtype ? 'gdpr_description' : 'consent_description';
					$text = isset( $w[ $key ] ) ? trim( wp_strip_all_tags( (string) $w[ $key ] ) ) : '';
					if ( '' !== $text ) {
						$f['label'] = $text;
					}
					break;
				case 'content':
					$f['html']  = isset( $w['variations'] ) ? (string) $w['variations'] : '';
					$f['label'] = '';
					break;
				case 'heading':
					$f['level'] = 3;
					break;
				case 'number':
				case 'slider':
					foreach ( array(
						'min' => 'slider' === $type ? 'slider_min' : 'limit_min',
						'max' => 'slider' === $type ? 'slider_max' : 'limit_max',
					) as $to => $from ) {
						if ( isset( $w[ $from ] ) && is_numeric( $w[ $from ] ) ) {
							$f[ $to ] = $w[ $from ] + 0;
						}
					}
					break;
				case 'rating':
					$f['max'] = isset( $w['max_rating'] ) && is_numeric( $w['max_rating'] ) ? (int) $w['max_rating'] : 5;
					break;
				case 'textarea':
				case 'text':
					if ( isset( $w['limit'] ) && is_numeric( $w['limit'] ) && ( ! isset( $w['limit_type'] ) || 'characters' === $w['limit_type'] ) ) {
						$f['maxLength'] = (int) $w['limit'];
					}
					break;
				case 'file':
					$multi       = isset( $w['file-type'] ) && 'multiple' === $w['file-type'];
					$f['maxMb']  = isset( $w['upload-limit'] ) && is_numeric( $w['upload-limit'] ) && ( ! isset( $w['filesize'] ) || 'MB' === $w['filesize'] ) ? max( 1, (int) $w['upload-limit'] ) : 5;
					$f['max']    = $multi ? ( isset( $w['file-limit'] ) && is_numeric( $w['file-limit'] ) ? max( 1, min( 5, (int) $w['file-limit'] ) ) : 5 ) : 1;
					$f['accept'] = 'documents';
					$report[]    = __( 'File upload: allowed file types were set to documents; check them in the builder.', 'formume' );
					break;
				case 'hidden':
					$src = isset( $w['default_value'] ) ? (string) $w['default_value'] : '';
					if ( 'custom_value' === $src ) {
						$f['default'] = isset( $w['custom_value'] ) ? (string) $w['custom_value'] : '';
					} elseif ( 'query' === $src && ! empty( $w['query_value'] ) ) {
						$f['source'] = 'url';
						$f['key']    = (string) $w['query_value'];
					} elseif ( in_array( $src, array( 'embed_url', 'refer_url' ), true ) ) {
						$f['source'] = 'page';
					} elseif ( '' !== $src ) {
						/* translators: %s: field label. */
						$report[] = sprintf( __( 'Hidden field %s filled itself in a way Formume does not; set its value again in the builder.', 'formume' ), $f['label'] );
					}
					break;
			}
			if ( 'date' === $type && isset( $w['field_type'] ) && 'picker' !== $w['field_type'] ) {
				/* translators: %s: field label. */
				$report[] = sprintf( __( '%s used separate day, month and year boxes; it is now one date picker.', 'formume' ), $f['label'] );
			}
			if ( ! empty( $w['conditions'] ) && is_array( $w['conditions'] ) ) {
				/* translators: %s: field label. */
				$report[] = sprintf( __( '%s had conditional logic; add it again as a rule in the Logic tab.', 'formume' ), '' !== $f['label'] ? $f['label'] : ucfirst( $type ) );
			}
			if ( '' !== $slug && ! in_array( $type, array( 'content', 'heading' ), true ) ) {
				$map[ $slug ] = $id;
			}
			$fields[] = $f;
		}
		if ( $custom && ! empty( $pages['last-steps'] ) && count( $steps ) > 1 ) {
			$steps[ count( $steps ) - 1 ]['title'] = (string) $pages['last-steps'];
		}
		foreach ( $groups as $g ) {
			/* translators: %s: group label. */
			$report[] = sprintf( __( 'Repeating group %s was left out with the fields inside it; rebuild it in the builder.', 'formume' ), $g );
		}

		$tag    = static function ( $text ) use ( $map ) {
			return preg_replace_callback(
				'/\{([a-z0-9_-]+)\}/i',
				static function ( $m ) use ( $map ) {
					$k = $m[1];
					if ( isset( $map[ $k ] ) ) {
						return '{' . $map[ $k ] . '}';
					}
					// Parts of a field, like {name-1-first-name}: the whole answer.
					if ( preg_match( '/^([a-z]+(?:-[a-z]+)*-\d+)-/', $k, $p ) && isset( $map[ $p[1] ] ) ) {
						return '{' . $map[ $p[1] ] . '}';
					}
					$known = array(
						'all_fields'           => '{all_fields}',
						'all_non_empty_fields' => '{all_fields}',
						'form_name'            => '{form}',
						'admin_email'          => '{admin_email}',
						'site_title'           => '{site_name}',
						'site_url'             => '{site_name}',
						'embed_url'            => '{page_url}',
						'refer_url'            => '{page_url}',
						'date_mdy'             => '{date}',
						'date_dmy'             => '{date}',
						'submission_date'      => '{date}',
						'submission_date_mdy'  => '{date}',
						'submission_date_dmy'  => '{date}',
					);
					return isset( $known[ $k ] ) ? $known[ $k ] : '';
				},
				(string) $text
			);
		};
		$notify = array();
		foreach ( isset( $meta['notifications'] ) && is_array( $meta['notifications'] ) ? $meta['notifications'] : array() as $n ) {
			if ( count( $notify ) >= 10 || ! is_array( $n ) ) {
				continue;
			}
			$to = isset( $n['recipients'] ) ? trim( (string) $n['recipients'] ) : '';
			if ( isset( $n['email-recipients'] ) && 'routing' === $n['email-recipients'] ) {
				$to       = '';
				$report[] = __( 'A notification sent to different people by answer; it now goes to the site admin. Set the routing again with conditions in the Emails tab.', 'formume' );
			}
			// HTML body: line breaks first, then plain text.
			$body     = isset( $n['email-editor'] ) ? preg_replace( '#<br\s*/?>|</p>#i', "\n", (string) $n['email-editor'] ) : '';
			$body     = trim( preg_replace( "/[ \t]*\n[ \t]*/", "\n", wp_strip_all_tags( $tag( $body ) ) ) );
			$notify[] = array(
				'id'      => 'n_' . ( count( $notify ) + 1 ),
				'to'      => '' !== $to ? $tag( $to ) : '{admin_email}',
				'subject' => $tag( isset( $n['email-subject'] ) ? $n['email-subject'] : '' ),
				'body'    => '' !== $body ? $body : '{all_fields}',
			);
			if ( ! empty( $n['conditions'] ) && is_array( $n['conditions'] ) ) {
				$report[] = __( 'A notification had conditions; add them again in the Emails tab.', 'formume' );
			}
		}

		$after     = array(
			'type'    => 'message',
			'message' => __( 'Thanks! We got your message.', 'formume' ),
		);
		$behaviors = isset( $meta['behaviors'] ) && is_array( $meta['behaviors'] ) ? array_values( $meta['behaviors'] ) : array();
		$b         = $behaviors && is_array( $behaviors[0] ) ? $behaviors[0] : $settings; // Old forms keep it in the settings.
		$kind      = isset( $b['submission-behaviour'] ) ? (string) $b['submission-behaviour'] : 'behaviour-thankyou';
		if ( 'behaviour-redirect' === $kind && ! empty( $b['redirect-url'] ) ) {
			$after = array(
				'type' => 'redirect',
				'url'  => (string) $b['redirect-url'],
			);
			if ( false !== strpos( (string) $b['redirect-url'], '{' ) ) {
				$report[] = __( 'The redirect address used form answers; Formume redirects to the fixed part only. Check it in the After sending tab.', 'formume' );
			}
		} elseif ( 'behaviour-thankyou' === $kind && ! empty( $b['thankyou-message'] ) ) {
			$after['message'] = (string) preg_replace( '/\s*\{[a-z0-9_-]+\}/i', '', (string) $b['thankyou-message'] ); // Answers are not shown there.
		} elseif ( 'behaviour-hide' === $kind ) {
			$report[] = __( 'The form used to just disappear after sending; it now shows a thank-you message.', 'formume' );
		}
		if ( count( $behaviors ) > 1 ) {
			$report[] = __( 'Only the first after-sending behaviour came over; the others depended on conditions.', 'formume' );
		}
		$options = array();
		if ( ! empty( $settings['submitData']['custom-submit-text'] ) ) {
			$options['submitLabel'] = (string) $settings['submitData']['custom-submit-text'];
		}
		if ( $custom && ! empty( $pages['last-previous'] ) ) {
			$options['backLabel'] = (string) $pages['last-previous'];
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
	 * Forminator keeps yes/no as true, 'true', '1' or 1.
	 *
	 * @param mixed $v Value.
	 * @return bool
	 */
	private static function yes( $v ) {
		return true === $v || 1 === $v || in_array( $v, array( 'true', '1', 'on', 'yes' ), true );
	}
}
