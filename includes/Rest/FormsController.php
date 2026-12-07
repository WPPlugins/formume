<?php
/**
 * Admin REST routes for forms: list, create, read, save draft, publish, trash, delete; and the field type list.
 *
 * @package Formume
 */

namespace Formume\Rest;

use Formume\Fields\Types;
use Formume\Forms\FormRepository;
use Formume\Forms\Schema;
use Formume\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Every route needs the formume_manage_forms capability (and WordPress's REST nonce, checked by core for cookies).
 */
final class FormsController {

	const NS = 'formume/v1';

	/**
	 * Registers the routes.
	 */
	public static function register() {
		$can = array( __CLASS__, 'can_manage' );
		$id  = array(
			'id' => array(
				'type'     => 'integer',
				'required' => true,
			),
		);
		register_rest_route(
			self::NS,
			'/forms',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'index' ),
					'permission_callback' => $can,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'create' ),
					'permission_callback' => $can,
				),
			)
		);
		register_rest_route(
			self::NS,
			'/forms/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'show' ),
					'permission_callback' => $can,
					'args'                => $id,
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( __CLASS__, 'update' ),
					'permission_callback' => $can,
					'args'                => $id,
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( __CLASS__, 'destroy' ),
					'permission_callback' => $can,
					'args'                => $id,
				),
			)
		);
		register_rest_route(
			self::NS,
			'/forms/(?P<id>\d+)/publish',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'publish' ),
				'permission_callback' => $can,
				'args'                => $id,
			)
		);
		register_rest_route(
			self::NS,
			'/forms/(?P<id>\d+)/unpublish',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'unpublish' ),
				'permission_callback' => $can,
				'args'                => $id,
			)
		);
		register_rest_route(
			self::NS,
			'/forms/(?P<id>\d+)/restore',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'restore' ),
				'permission_callback' => $can,
				'args'                => $id,
			)
		);
		register_rest_route(
			self::NS,
			'/render',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'render' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			self::NS,
			'/field-types',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'field_types' ),
				'permission_callback' => $can,
			)
		);
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( Installer::CAP_FORMS );
	}

	/**
	 * GET /forms (?trash=1 for the trash).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function index( $request ) {
		$counts = \Formume\Entries\EntryRepository::per_form();
		$forms  = FormRepository::all( (bool) $request->get_param( 'trash' ) );
		foreach ( $forms as &$f ) {
			$f['entries'] = isset( $counts[ $f['id'] ] ) ? $counts[ $f['id'] ] : 0;
		}
		unset( $f );
		return rest_ensure_response( $forms );
	}

	/**
	 * POST /forms {title, config?}
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function create( $request ) {
		$title = sanitize_text_field( (string) $request->get_param( 'title' ) );
		$id    = FormRepository::create( $title, self::keep_private( Schema::clean( $request->get_param( 'config' ) ), Schema::blank() ) );
		if ( ! $id ) {
			return new \WP_Error( 'formume_db', __( 'The form could not be saved.', 'formume' ), array( 'status' => 500 ) );
		}
		$response = rest_ensure_response( self::out( FormRepository::find( $id ) ) );
		$response->set_status( 201 );
		return $response;
	}

	/**
	 * GET /forms/{id}
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function show( $request ) {
		$form = FormRepository::find( (int) $request['id'] );
		return $form ? rest_ensure_response( self::out( $form ) ) : self::missing();
	}

	/**
	 * PATCH /forms/{id} {revision, title?, config?} — saves the draft. 409 when someone saved in between.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function update( $request ) {
		$id     = (int) $request['id'];
		$config = $request->has_param( 'config' ) ? Schema::clean( $request->get_param( 'config' ) ) : null;
		if ( null !== $config ) {
			$form   = FormRepository::find( $id );
			$config = self::keep_private( $config, $form ? ( null !== $form['draft'] ? $form['draft'] : $form['config'] ) : Schema::blank() );
		}
		$result = FormRepository::save_draft( $id, (int) $request->get_param( 'revision' ), $config, sanitize_text_field( (string) $request->get_param( 'title' ) ) );
		return self::result( $result, $id );
	}

	/**
	 * POST /forms/{id}/publish {revision}
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function publish( $request ) {
		$id = (int) $request['id'];
		return self::result( FormRepository::publish( $id, (int) $request->get_param( 'revision' ) ), $id );
	}

	/**
	 * DELETE /forms/{id} — to the trash; ?force=1 deletes for good.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function destroy( $request ) {
		$id = (int) $request['id'];
		if ( ! FormRepository::find( $id ) ) {
			return self::missing();
		}
		if ( $request->get_param( 'force' ) && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'formume_forbidden', __( 'Only site administrators can delete a form for good, because its entries go with it.', 'formume' ), array( 'status' => 403 ) );
		}
		if ( $request->get_param( 'force' ) ) {
			// Deleting a form for good takes its entries, notes and files with it (nothing is left behind unseen).
			foreach ( \Formume\Entries\EntryRepository::ids_for_form( $id ) as $entry_id ) {
				\Formume\Entries\EntryRepository::delete( $entry_id );
			}
		}
		$ok = $request->get_param( 'force' ) ? FormRepository::delete( $id ) : FormRepository::set_status( $id, 'trash' );
		return rest_ensure_response( array( 'deleted' => (bool) $ok ) );
	}

	/**
	 * POST /forms/{id}/unpublish — visitors stop seeing the form; the content stays.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function unpublish( $request ) {
		$id = (int) $request['id'];
		return FormRepository::set_status( $id, 'draft' ) ? rest_ensure_response( self::out( FormRepository::find( $id ) ) ) : self::missing();
	}

	/**
	 * POST /forms/{id}/restore — back from the trash, as a draft.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function restore( $request ) {
		return self::unpublish( $request );
	}

	/**
	 * POST /render {config, title} — the form exactly as visitors will see it (for the builder's preview).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function render( $request ) {
		$form = array(
			'id'     => 0,
			'title'  => sanitize_text_field( (string) $request->get_param( 'title' ) ),
			'config' => Schema::clean( $request->get_param( 'config' ) ),
		);
		return rest_ensure_response( array( 'html' => \Formume\Front\Renderer::form( $form ) ) );
	}

	/**
	 * GET /field-types — what the builder palette may offer (free + add-ons).
	 *
	 * @return \WP_REST_Response
	 */
	public static function field_types() {
		return rest_ensure_response( Types::all() );
	}

	/**
	 * People who build forms but may not read entries cannot change what reaches entries' contents: emails, how long
	 * entries are kept, partial entries and mailing lists stay as they were (Team access). Pure apart from the cap check.
	 *
	 * @param array $config New form JSON (cleaned).
	 * @param array $base   The form as it was.
	 * @return array
	 */
	public static function keep_private( array $config, array $base ) {
		if ( current_user_can( Installer::CAP_ENTRY ) ) {
			return $config;
		}
		$config['emails'] = $base['emails'];
		foreach ( array( 'retentionDays', 'partials', 'marketing' ) as $k ) {
			if ( isset( $base['options'][ $k ] ) ) {
				$config['options'][ $k ] = $base['options'][ $k ];
			}
		}
		// The webhook receives every answer: only people who may read entries can point it somewhere.
		$config['options']['webhook'] = isset( $base['options']['webhook'] ) ? $base['options']['webhook'] : '';
		// Add-on settings: when no add-on is active to say which are safe, all of them stay as they were (otherwise
		// they could be filled in while the add-on is off and start sending answers once it is back on).
		if ( ! has_filter( 'formume_keep_private' ) ) {
			$config['options']['pro'] = isset( $base['options']['pro'] ) ? $base['options']['pro'] : array();
		}
		/**
		 * Keeps add-on settings that reach entries (Formume Pro: scheduled exports) as they were when the person saving
		 * may build forms but not read entries.
		 *
		 * @param array $config Form being saved.
		 * @param array $base   Stored form.
		 */
		return (array) apply_filters( 'formume_keep_private', $config, $base );
	}

	/**
	 * Maps a repository result to a response.
	 *
	 * @param string $result ok | stale | missing.
	 * @param int    $id     Form id.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private static function result( $result, $id ) {
		if ( 'missing' === $result ) {
			return self::missing();
		}
		$form = FormRepository::find( $id );
		if ( 'stale' === $result ) {
			return new \WP_Error(
				'formume_stale',
				__( 'This form was changed in another tab or by someone else. Reload to see the latest version.', 'formume' ),
				array(
					'status'   => 409,
					'revision' => $form['revision'],
				)
			);
		}
		return rest_ensure_response( self::out( $form ) );
	}

	/**
	 * Form as the builder needs it: the draft when there is one.
	 *
	 * @param array $form Form.
	 * @return array
	 */
	private static function out( array $form ) {
		$form['editing'] = null !== $form['draft'] ? $form['draft'] : $form['config'];
		return $form;
	}

	/**
	 * 404.
	 *
	 * @return \WP_Error
	 */
	private static function missing() {
		return new \WP_Error( 'formume_missing', __( 'That form does not exist.', 'formume' ), array( 'status' => 404 ) );
	}
}
