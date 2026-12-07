<?php
/**
 * Admin REST routes for Settings: read and save, send a test email, the delivery log and sending again.
 *
 * @package Formume
 */

namespace Formume\Rest;

use Formume\Forms\FormRepository;
use Formume\Mail\Log;
use Formume\Mail\Mailer;
use Formume\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Only for people who can manage the site (manage_options).
 */
final class SettingsController {

	/**
	 * Registers the routes.
	 */
	public static function register() {
		$can = array( __CLASS__, 'can_manage' );
		$ns  = FormsController::NS;
		register_rest_route(
			$ns,
			'/settings',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'show' ),
					'permission_callback' => $can,
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( __CLASS__, 'update' ),
					'permission_callback' => $can,
				),
			)
		);
		register_rest_route(
			$ns,
			'/settings/test-email',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'test_email' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			$ns,
			'/mail-log',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'log' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			$ns,
			'/mail-log/clear',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'clear_log' ),
				'permission_callback' => $can,
				'args'                => array(
					'which' => array(
						'type' => 'string',
						'enum' => array( 'all', 'sent', 'failed' ),
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/mail-log/(?P<id>\d+)/resend',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'resend' ),
				'permission_callback' => $can,
				'args'                => array(
					'id' => array(
						'type'     => 'integer',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * GET /settings
	 *
	 * @return \WP_REST_Response
	 */
	public static function show() {
		return rest_ensure_response( self::out() );
	}

	/**
	 * PATCH /settings {fromName, fromEmail, smtp{on, host, port, secure, user, newPassword, forgetPassword}, testMode, deleteOnUninstall}
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function update( $request ) {
		$patch = $request->get_json_params();
		if ( ! is_array( $patch ) ) {
			return new \WP_Error( 'formume_settings', __( 'Nothing to save.', 'formume' ), array( 'status' => 400 ) );
		}
		$keep  = array_flip( array( 'fromName', 'fromEmail', 'smtp', 'spam', 'marketing', 'team', 'testMode', 'deleteOnUninstall' ) );
		$patch = array_intersect_key( $patch, $keep );
		if ( isset( $patch['smtp'] ) ) {
			$patch['smtp'] = is_array( $patch['smtp'] ) ? array_intersect_key( $patch['smtp'], array_flip( array( 'on', 'host', 'port', 'secure', 'user', 'newPassword', 'forgetPassword' ) ) ) : array();
		}
		if ( isset( $patch['fromEmail'] ) && '' !== trim( (string) $patch['fromEmail'] ) && ! is_email( trim( (string) $patch['fromEmail'] ) ) ) {
			return new \WP_Error( 'formume_settings', __( 'Add a full email address for the sender, like hello@your-site.com.', 'formume' ), array( 'status' => 422 ) );
		}
		Settings::save( $patch );
		return rest_ensure_response( self::out() );
	}

	/**
	 * POST /settings/test-email {to?} — to the signed-in person unless another address is given.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function test_email( $request ) {
		$to = trim( (string) $request->get_param( 'to' ) );
		$to = '' !== $to ? $to : wp_get_current_user()->user_email;
		if ( ! is_email( $to ) ) {
			return new \WP_Error( 'formume_test', __( 'Add a full email address to send the test to.', 'formume' ), array( 'status' => 422 ) );
		}
		$error = Mailer::send_test( $to );
		return rest_ensure_response(
			array(
				'ok'    => '' === $error,
				'to'    => $to,
				'error' => $error,
				'log'   => self::rows( Log::latest( 'all', 100 ) ),
			)
		);
	}

	/**
	 * GET /mail-log ?status=all|sent|failed
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function log( $request ) {
		return rest_ensure_response(
			array(
				'rows'   => self::rows( Log::latest( sanitize_key( (string) $request->get_param( 'status' ) ), 100 ) ),
				'failed' => Log::failed_count(),
			)
		);
	}

	/**
	 * POST /mail-log/clear {which: all|sent|failed}
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function clear_log( $request ) {
		$which = (string) $request->get_param( 'which' );
		return rest_ensure_response(
			array(
				'removed' => Log::clear( '' !== $which ? $which : 'all' ),
				'rows'    => self::rows( Log::latest( 'all', 100 ) ),
				'failed'  => Log::failed_count(),
			)
		);
	}

	/**
	 * POST /mail-log/{id}/resend
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function resend( $request ) {
		$row = Log::find( (int) $request['id'] );
		if ( ! $row ) {
			return new \WP_Error( 'formume_missing', __( 'That email is no longer in the log.', 'formume' ), array( 'status' => 404 ) );
		}
		$error = Mailer::resend( $row );
		if ( null === $error ) {
			return new \WP_Error( 'formume_resend', __( 'This email can no longer be rebuilt: its entry or form was deleted or changed.', 'formume' ), array( 'status' => 409 ) );
		}
		return rest_ensure_response(
			array(
				'ok'    => '' === $error,
				'error' => $error,
			)
		);
	}

	/**
	 * Settings plus what the screen needs to explain them.
	 *
	 * @return array
	 */
	private static function out() {
		return array(
			'settings'   => Settings::public_view(),
			'userEmail'  => wp_get_current_user()->user_email,
			'adminEmail' => (string) get_option( 'admin_email' ),
			'canEncrypt' => function_exists( 'openssl_encrypt' ),
			'roles'      => self::roles(),
		);
	}

	/**
	 * Roles for Team access (administrators always have full access, so they are not listed).
	 *
	 * @return array id, name
	 */
	private static function roles() {
		$out = array();
		foreach ( wp_roles()->get_names() as $id => $name ) {
			if ( 'administrator' !== $id ) {
				$out[] = array(
					'id'   => $id,
					'name' => translate_user_role( $name ),
				);
			}
		}
		return $out;
	}

	/**
	 * Log rows for the screen.
	 *
	 * @param array $rows Rows.
	 * @return array
	 */
	private static function rows( array $rows ) {
		$titles = array();
		return array_map(
			static function ( $r ) use ( &$titles ) {
				$fid = (int) $r['form_id'];
				if ( $fid && ! isset( $titles[ $fid ] ) ) {
					$form           = FormRepository::find( $fid );
					$titles[ $fid ] = $form ? $form['title'] : '';
				}
				return array(
					'id'        => (int) $r['id'],
					'form'      => $fid ? $titles[ $fid ] : __( 'Test email', 'formume' ),
					'entry_id'  => (int) $r['entry_id'],
					'recipient' => $r['recipient'],
					'subject'   => $r['subject'],
					'status'    => $r['status'],
					'error'     => (string) $r['error_text'],
					'at'        => EntriesController::iso( $r['created_at'] ),
				);
			},
			$rows
		);
	}
}
