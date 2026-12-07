<?php
/**
 * Public REST routes used by the form on a page: a fresh security token, and sending the answers.
 *
 * @package Formume
 */

namespace Formume\Rest;

use Formume\Forms\FormRepository;
use Formume\Spam\RateLimiter;
use Formume\Spam\Token;
use Formume\Submit\Handler;
use Formume\Uploads\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Open to everyone by design (visitors are not logged in); protected by the token, the decoy field and the rate limit.
 * No nonce, so cached pages keep working. Responses are never cached.
 */
final class VisitorController {

	/**
	 * The last finish-later request checked and its result. WordPress asks the permission callback again for the
	 * Allow header, and one visit must count once for the rate limit.
	 *
	 * @var array|null array( request, true|WP_Error )
	 */
	private static $checked = null;

	/**
	 * Registers the routes. Open routes: token, submit, track, partial and "save for later" take data from any visitor
	 * and give nothing private back. Routes that need a secret check it in their permission callback: resume (the key
	 * in the link) and upload (the form's security code).
	 */
	public static function register() {
		$id = array(
			'id' => array(
				'type'     => 'integer',
				'required' => true,
			),
		);
		register_rest_route(
			FormsController::NS,
			'/token/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'token' ),
				'permission_callback' => '__return_true',
				'args'                => $id,
			)
		);
		register_rest_route(
			FormsController::NS,
			'/submit/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'submit' ),
				'permission_callback' => '__return_true',
				'args'                => $id,
			)
		);
		register_rest_route(
			FormsController::NS,
			'/track/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'track' ),
				'permission_callback' => '__return_true',
				'args'                => $id,
			)
		);
		register_rest_route(
			FormsController::NS,
			'/partial/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'partial' ),
				'permission_callback' => '__return_true',
				'args'                => $id,
			)
		);
		register_rest_route(
			FormsController::NS,
			'/resume/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'save_later' ),
					'permission_callback' => '__return_true',
					'args'                => $id,
				),
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'resume' ),
					'permission_callback' => array( __CLASS__, 'can_resume' ),
					'args'                => $id,
				),
			)
		);
		register_rest_route(
			FormsController::NS,
			'/upload/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'upload' ),
				'permission_callback' => array( __CLASS__, 'can_upload' ),
				'args'                => $id,
			)
		);
	}

	/**
	 * GET /token/{id}: issued when the visitor first touches the form.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function token( $request ) {
		self::no_cache();
		$form = self::live( (int) $request['id'] );
		if ( ! $form ) {
			return self::missing();
		}
		return rest_ensure_response( array( 't' => Token::make( $form['id'], time(), wp_salt( 'auth' ) ) ) );
	}

	/**
	 * POST /submit/{id} {t, hp, values, page, ref}
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function submit( $request ) {
		self::no_cache();
		$form = self::live( (int) $request['id'] );
		if ( ! $form ) {
			return self::missing();
		}
		$payload = $request->get_json_params();
		list( $status, $body ) = Handler::handle( $form, is_array( $payload ) ? $payload : array() );
		$response = rest_ensure_response( $body );
		$response->set_status( $status );
		return $response;
	}

	/**
	 * POST /track/{id} {e: view|start|leave, t, l, s, p} — Insights counters (sendBeacon). Always a quiet 204.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function track( $request ) {
		self::no_cache();
		$form = self::live( (int) $request['id'] );
		if ( $form ) {
			$payload = $request->get_json_params();
			\Formume\Stats\Tracker::record( $form, is_array( $payload ) ? $payload : array() );
		}
		$response = rest_ensure_response( null );
		$response->set_status( 204 );
		return $response;
	}

	/**
	 * POST /partial/{id} {t, hp, pk, values, at, page, ref} — sent by the browser (sendBeacon) when a visitor leaves
	 * a form with partial entries switched on. Always a quiet 204: nobody reads the answer.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function partial( $request ) {
		self::no_cache();
		$form = self::live( (int) $request['id'] );
		if ( $form ) {
			$payload = $request->get_json_params();
			\Formume\Entries\Partial::save( $form, is_array( $payload ) ? $payload : array() );
		}
		$response = rest_ensure_response( null );
		$response->set_status( 204 );
		return $response;
	}

	/**
	 * POST /resume/{id} {t, hp, rk, values, page} — "Save and finish later". Returns the link.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function save_later( $request ) {
		self::no_cache();
		$form = self::live( (int) $request['id'] );
		if ( ! $form ) {
			return self::missing();
		}
		$payload = $request->get_json_params();
		list( $status, $body ) = \Formume\Entries\Partial::save_for_later( $form, is_array( $payload ) ? $payload : array() );
		$response = rest_ensure_response( $body );
		$response->set_status( $status );
		return $response;
	}

	/**
	 * GET /resume/{id}?k=… — the saved answers behind a "finish later" link (the key is the secret).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function resume( $request ) {
		self::no_cache();
		$form = self::live( (int) $request['id'] );
		$data = $form ? \Formume\Entries\Partial::resume( $form, $request->get_param( 'k' ) ) : null;
		return null === $data ? self::gone() : rest_ensure_response( array( 'values' => $data ) );
	}

	/**
	 * Only someone with the secret key from the link may read the saved answers (limited tries).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public static function can_resume( $request ) {
		if ( ! in_array( $request->get_method(), array( 'GET', 'HEAD' ), true ) ) {
			return true; // Not a read: WordPress only asks so it can list this route's methods.
		}
		if ( null === self::$checked || self::$checked[0] !== $request ) {
			self::$checked = array( $request, self::check_resume( $request ) );
		}
		return self::$checked[1];
	}

	/**
	 * The check behind can_resume().
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	private static function check_resume( $request ) {
		self::no_cache();
		$form = self::live( (int) $request['id'] );
		if ( ! $form ) {
			return self::missing();
		}
		if ( RateLimiter::exceeded( $form['id'], 'resume_get', 30 ) ) {
			return new \WP_Error( 'formume_resume_rate', __( 'Too many tries. Wait a little and reload the page.', 'formume' ), array( 'status' => 429 ) );
		}
		return null === \Formume\Entries\Partial::resume( $form, $request->get_param( 'k' ) ) ? self::gone() : true;
	}

	/**
	 * Only the form itself may add a file: its security code must be valid.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public static function can_upload( $request ) {
		self::no_cache();
		$form = self::live( (int) $request['id'] );
		if ( ! $form ) {
			return self::missing();
		}
		if ( null === Token::age( $request->get_param( 't' ), $form['id'], time(), wp_salt( 'auth' ) ) ) {
			return new \WP_Error( 'formume_upload_token', __( 'Please reload the page and add the file again.', 'formume' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * POST /upload/{id} (multipart: field, t, file) — one file, as soon as it is chosen. Returns a ticket for the submit.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function upload( $request ) {
		self::no_cache();
		$form = self::live( (int) $request['id'] );
		if ( ! $form ) {
			return self::missing();
		}
		$field = null;
		foreach ( $form['config']['fields'] as $f ) {
			if ( 'file' === $f['type'] && $f['id'] === (string) $request->get_param( 'field' ) ) {
				$field = $f;
			}
		}
		if ( ! $field ) {
			return new \WP_Error( 'formume_upload_field', __( 'This form has no such file field.', 'formume' ), array( 'status' => 400 ) );
		}
		// Not too many in a few minutes (the form's security code was checked in can_upload).
		if ( RateLimiter::exceeded( $form['id'], 'upload', 30 ) ) {
			return new \WP_Error( 'formume_upload_rate', __( 'You added many files in a few minutes. Wait a little and try again.', 'formume' ), array( 'status' => 429 ) );
		}
		$files = $request->get_file_params();
		if ( empty( $files['file'] ) || ! is_array( $files['file'] ) ) {
			return new \WP_Error( 'formume_upload_failed', __( 'The file could not be uploaded. Please try again.', 'formume' ), array( 'status' => 400 ) );
		}
		$result = Service::take( $form, $field, $files['file'] );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	/**
	 * A published form, or null.
	 *
	 * @param int $id Form id.
	 * @return array|null
	 */
	private static function live( $id ) {
		$form = FormRepository::find( $id );
		return $form && 'published' === $form['status'] ? $form : null;
	}

	/**
	 * Keeps page caches (LiteSpeed caches REST GET responses by default) away from these answers.
	 */
	private static function no_cache() {
		nocache_headers();
		do_action( 'litespeed_control_set_nocache', 'formume visitor route' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own hook.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- shared constant read by cache plugins.
		}
	}

	/**
	 * 404 for a finish-later link that does not work (any more).
	 *
	 * @return \WP_Error
	 */
	private static function gone() {
		return new \WP_Error( 'formume_resume_gone', __( 'This link has expired or the form was already sent. Please fill it in again.', 'formume' ), array( 'status' => 404 ) );
	}

	/**
	 * 404 for a form that is not live.
	 *
	 * @return \WP_Error
	 */
	private static function missing() {
		return new \WP_Error( 'formume_missing', __( 'This form is not available.', 'formume' ), array( 'status' => 404 ) );
	}
}
