<?php
/**
 * Admin REST route for the Insights screen.
 *
 * @package Formume
 */

namespace Formume\Rest;

use Formume\Forms\FormRepository;
use Formume\Installer;
use Formume\Stats\Insights;

defined( 'ABSPATH' ) || exit;

/**
 * GET /insights?form=ID&days=7|30|90 — for people who can read entries.
 */
final class InsightsController {

	/**
	 * Registers the route.
	 */
	public static function register() {
		register_rest_route(
			FormsController::NS,
			'/insights',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'show' ),
				'permission_callback' => static function () {
					return current_user_can( Installer::CAP_ENTRY );
				},
			)
		);
	}

	/**
	 * The numbers for one form.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function show( $request ) {
		$form = FormRepository::find( absint( $request->get_param( 'form' ) ) );
		if ( ! $form ) {
			return new \WP_Error( 'formume_missing', __( 'That form does not exist.', 'formume' ), array( 'status' => 404 ) );
		}
		$out          = Insights::build( $form, absint( $request->get_param( 'days' ) ) );
		$out['form']  = array(
			'id'    => $form['id'],
			'title' => $form['title'],
			'live'  => 'published' === $form['status'],
		);
		$out['fields'] = array_values(
			array_map(
				static function ( $f ) {
					return array(
						'id'   => $f['id'],
						'type' => $f['type'],
					);
				},
				$form['config']['fields']
			)
		);
		return rest_ensure_response( $out );
	}
}
