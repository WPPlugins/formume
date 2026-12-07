<?php
/**
 * Admin REST routes for starting forms: templates, the setup wizard, form files, and importing from other form plugins.
 *
 * @package Formume
 */

namespace Formume\Rest;

use Formume\Forms\FormRepository;
use Formume\Forms\Schema;
use Formume\Import\Sources;
use Formume\Marketing\Lists;
use Formume\Templates\Library;

defined( 'ABSPATH' ) || exit;

/**
 * Every route needs formume_manage_forms.
 */
final class LibraryController {

	const FILE_FORMAT = 'formume-form';

	/**
	 * Registers the routes.
	 */
	public static function register() {
		$can = array( FormsController::class, 'can_manage' );
		$ns  = FormsController::NS;
		$routes = array(
			array( '/templates', 'GET', 'templates' ),
			array( '/templates/(?P<tpl>[a-z0-9-]+)/use', 'POST', 'use_template' ),
			array( '/wizard', 'POST', 'wizard' ),
			array( '/forms/(?P<id>\d+)/export', 'GET', 'export' ),
			array( '/forms/import', 'POST', 'import_file' ),
			// Other plugins' forms hold their mail recipients: site administrators only.
			array( '/import/sources', 'GET', 'sources', 'admin' ),
			array( '/import/run', 'POST', 'import_run', 'admin' ),
			array( '/marketing/lists', 'GET', 'marketing_lists' ),
			array( '/design/site', 'GET', 'design_site' ),
		);
		$admin = static function () {
			return current_user_can( 'manage_options' );
		};
		foreach ( $routes as $r ) {
			register_rest_route(
				$ns,
				$r[0],
				array(
					'methods'             => $r[1],
					'callback'            => array( __CLASS__, $r[2] ),
					'permission_callback' => isset( $r[3] ) ? $admin : $can,
				)
			);
		}
	}

	/**
	 * The questions of a template's first step (at most 12), to draw a true-to-life preview on its card.
	 *
	 * @param array $config Template form JSON.
	 * @return array
	 */
	public static function preview_fields( array $config ) {
		$first = isset( $config['steps'][0]['id'] ) ? $config['steps'][0]['id'] : '';
		$out   = array();
		foreach ( isset( $config['fields'] ) ? $config['fields'] : array() as $f ) {
			$kind = \Formume\Fields\Types::kind( isset( $f['type'] ) ? $f['type'] : '' );
			if ( count( $out ) >= 12 || 'layout' === $kind || 'hidden' === $f['type'] || ( '' !== $first && isset( $f['step'] ) && $f['step'] !== $first ) ) {
				continue;
			}
			$out[] = array(
				'label'   => (string) $f['label'],
				'type'    => (string) $f['type'],
				'kind'    => $kind,
				'cols'    => isset( $f['cols'] ) ? (int) $f['cols'] : 12,
				'options' => isset( $f['options'] ) ? array_slice( array_column( $f['options'], 'label' ), 0, 3 ) : array(),
			);
		}
		return $out;
	}

	/**
	 * GET /templates — the library without the forms themselves.
	 *
	 * @return \WP_REST_Response
	 */
	public static function templates() {
		$list = array_map(
			static function ( $t ) {
				$fields = isset( $t['config']['fields'] ) ? $t['config']['fields'] : array();
				return array(
					'id'       => $t['id'],
					'title'    => $t['title'],
					'category' => $t['category'],
					'summary'  => $t['summary'],
					'steps'    => isset( $t['steps'] ) ? (int) $t['steps'] : 1,
					'pro'      => ! empty( $t['pro'] ),
					// Shape of the first rows, for the card's little preview: widths of up to 5 fields.
					'shape'    => array_map(
						static function ( $f ) {
							return (int) $f['cols'];
						},
						array_slice( $fields, 0, 5 )
					),
					// The first questions of step 1, for the card's mini form: label, type, width, a few choices.
					'preview'  => self::preview_fields( $t['config'] ),
					'button'   => isset( $t['config']['options']['submitLabel'] ) ? (string) $t['config']['options']['submitLabel'] : '',
				);
			},
			Library::all()
		);
		return rest_ensure_response(
			array(
				'templates'  => $list,
				'categories' => Library::categories(),
			)
		);
	}

	/**
	 * POST /templates/{tpl}/use {title?} — a new draft form from a template.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function use_template( $request ) {
		$t = Library::find( (string) $request['tpl'] );
		if ( ! $t ) {
			return new \WP_Error( 'formume_missing', __( 'That template does not exist.', 'formume' ), array( 'status' => 404 ) );
		}
		return self::created( FormRepository::create( $t['title'], $t['config'] ) );
	}

	/**
	 * POST /wizard {template, notifyTo, autoReply, page: '' | title} — the setup wizard's finish.
	 * With a page title the form is published and placed on a new published page.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function wizard( $request ) {
		$tpl    = (string) $request->get_param( 'template' );
		$t      = '' !== $tpl ? Library::find( $tpl ) : null;
		$config = $t ? $t['config'] : Schema::blank();
		$to     = sanitize_text_field( (string) $request->get_param( 'notifyTo' ) );
		$addrs  = \Formume\Mail\Mailer::addresses( $to );
		if ( '' !== $to && ! $addrs ) {
			return new \WP_Error( 'formume_wizard', __( 'Add a full email address, like you@your-site.com.', 'formume' ), array( 'status' => 422 ) );
		}
		$config['emails']['notify'] = $addrs ? array(
			array(
				'id'      => 'n_1',
				'to'      => implode( ', ', $addrs ),
				'subject' => __( 'New entry: {form}', 'formume' ),
				'body'    => '{all_fields}',
			),
		) : array();
		$emails = array_values(
			array_filter(
				$config['fields'],
				static function ( $f ) {
					return 'email' === $f['type'];
				}
			)
		);
		if ( $request->get_param( 'autoReply' ) && $emails ) {
			$config['emails']['autoReply'] = array(
				'on'      => true,
				'to'      => $emails[0]['id'],
				'subject' => '',
				'body'    => '',
			);
		}
		$config = FormsController::keep_private( Schema::clean( $config ), Schema::blank() );
		$title  = $t ? $t['title'] : __( 'Untitled form', 'formume' );
		$id     = FormRepository::create( $title, $config );
		if ( ! $id ) {
			return self::created( 0 );
		}
		$page_title = sanitize_text_field( (string) $request->get_param( 'page' ) );
		$page_url   = '';
		if ( '' !== $page_title && current_user_can( 'publish_pages' ) ) {
			$form = FormRepository::find( $id );
			FormRepository::publish( $id, $form['revision'] );
			$page = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => $page_title,
					'post_content' => '<!-- wp:shortcode -->[formume id="' . $form['slug'] . '"]<!-- /wp:shortcode -->',
				)
			);
			$page_url = $page && ! is_wp_error( $page ) ? (string) get_permalink( $page ) : '';
		}
		$response = self::created( $id );
		$data     = $response->get_data();
		$data['pageUrl'] = $page_url;
		$response->set_data( $data );
		return $response;
	}

	/**
	 * GET /forms/{id}/export — the form as a file (the draft when there is one).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function export( $request ) {
		$form = FormRepository::find( (int) $request['id'] );
		if ( ! $form ) {
			return new \WP_Error( 'formume_missing', __( 'That form does not exist.', 'formume' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response(
			array(
				'format'  => self::FILE_FORMAT,
				'version' => 1,
				'title'   => $form['title'],
				'config'  => null !== $form['draft'] ? $form['draft'] : $form['config'],
			)
		);
	}

	/**
	 * POST /forms/import {file: the JSON of a form file} — a new draft form.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function import_file( $request ) {
		$file = $request->get_param( 'file' );
		$file = is_string( $file ) ? json_decode( $file, true ) : $file;
		if ( ! is_array( $file ) || ! isset( $file['format'], $file['config'] ) || self::FILE_FORMAT !== $file['format'] || ! is_array( $file['config'] ) ) {
			return new \WP_Error( 'formume_import', __( 'This is not a Formume form file. Export one from the Forms screen (Export) and try again.', 'formume' ), array( 'status' => 422 ) );
		}
		$config = Schema::clean( $file['config'] );
		if ( ! $config['fields'] ) {
			return new \WP_Error( 'formume_import', __( 'The file has no fields Formume can use.', 'formume' ), array( 'status' => 422 ) );
		}
		return self::created( FormRepository::create( sanitize_text_field( isset( $file['title'] ) ? (string) $file['title'] : '' ), FormsController::keep_private( $config, Schema::blank() ) ) );
	}

	/**
	 * GET /import/sources — forms found in Contact Form 7 and WPForms.
	 *
	 * @return \WP_REST_Response
	 */
	public static function sources() {
		return rest_ensure_response(
			array(
				'sources' => Sources::overview(),
				/**
				 * Whether old entries can come over too (Formume Pro).
				 *
				 * @param bool $can false.
				 */
				'entries' => (bool) apply_filters( 'formume_import_entries', false ),
			)
		);
	}

	/**
	 * POST /import/run {source: cf7|wpforms, ids: []} — each form becomes a Formume draft; returns a report per form.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function import_run( $request ) {
		$source = (string) $request->get_param( 'source' );
		if ( ! isset( Sources::all()[ $source ] ) ) {
			return new \WP_Error( 'formume_import', __( 'Unknown source.', 'formume' ), array( 'status' => 400 ) );
		}
		$done = array();
		foreach ( array_slice( (array) $request->get_param( 'ids' ), 0, 50 ) as $raw_id ) {
			$sid  = Sources::clean_id( $raw_id );
			$read = null === $sid ? null : Sources::read( $source, $sid );
			if ( ! $read ) {
				continue;
			}
			$config = Schema::clean( $read['config'] );
			$report = $read['report'];
			$lost   = count( $read['config']['fields'] ) - count( $config['fields'] );
			if ( $lost > 0 ) {
				/* translators: %d: number of fields. */
				$report[] = sprintf( _n( '%d field could not be kept.', '%d fields could not be kept.', $lost, 'formume' ), $lost );
			}
			$id  = FormRepository::create( sanitize_text_field( (string) $read['title'] ), $config );
			$row = array(
				'source' => $sid,
				'title'  => $read['title'],
				'id'     => $id,
				'fields' => count( $config['fields'] ),
				'steps'  => count( $config['steps'] ),
				'emails' => count( $config['emails']['notify'] ),
				'report' => $report,
			);
			if ( $id && $request->get_param( 'entries' ) ) {
				// Only fields that are really in the new form.
				$map = array_intersect( (array) $read['map'], array_column( $config['fields'], 'id' ) );
				/**
				 * Brings the old entries of an imported form over (Formume Pro). Adds 'entries' (count) to the row.
				 *
				 * @param array      $row    Result row.
				 * @param string     $source Source id.
				 * @param int|string $sid    Form id in that plugin.
				 * @param int        $id     New Formume form id.
				 * @param array      $map    Source field key => Formume field id.
				 */
				$row = (array) apply_filters( 'formume_import_result', $row, $source, $sid, (int) $id, $map );
			}
			$done[] = $row;
		}
		return rest_ensure_response( array( 'imported' => $done ) );
	}

	/**
	 * GET /marketing/lists ?provider — the lists to choose from in the builder.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function marketing_lists( $request ) {
		$provider = (string) $request->get_param( 'provider' );
		if ( ! in_array( $provider, Lists::PROVIDERS, true ) ) {
			return new \WP_Error( 'formume_marketing', __( 'Unknown provider.', 'formume' ), array( 'status' => 400 ) );
		}
		$lists = Lists::lists( $provider );
		if ( is_wp_error( $lists ) ) {
			return new \WP_Error( 'formume_marketing', $lists->get_error_message(), array( 'status' => 422 ) );
		}
		return rest_ensure_response( array( 'lists' => $lists ) );
	}

	/**
	 * GET /design/site — "Match my site": the theme's (or Elementor kit's) accent colour and button corners.
	 *
	 * @return \WP_REST_Response
	 */
	public static function design_site() {
		return rest_ensure_response( \Formume\Front\Design::site() );
	}

	/**
	 * 201 with the new form's id, or a 500.
	 *
	 * @param int $id New form id.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private static function created( $id ) {
		if ( ! $id ) {
			return new \WP_Error( 'formume_db', __( 'The form could not be saved.', 'formume' ), array( 'status' => 500 ) );
		}
		$response = rest_ensure_response( array( 'id' => (int) $id ) );
		$response->set_status( 201 );
		return $response;
	}
}
