<?php
/**
 * Webhook: each new entry is posted as JSON to an https address set per form (Form settings → Connect).
 * Works with a Google Sheets script (no Google sign-in needed), Zapier, Make, n8n and similar.
 *
 * @package Formume
 */

namespace Formume\Marketing;

use Formume\Entries\EntryRepository;
use Formume\Entries\Format;
use Formume\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * One flat object per entry: "Entry", "Date", "Form", "Page", then one key per question label.
 * A failure is noted on the entry (the entry itself is always saved first).
 */
final class Webhook {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'formume_after_save_entry', array( __CLASS__, 'on_entry' ), 30, 3 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Sends a new entry.
	 *
	 * @param int   $id    Entry id.
	 * @param array $entry Entry (form_id, status, data, meta).
	 * @param array $form  Form.
	 */
	public static function on_entry( $id, $entry, $form ) {
		$url = isset( $form['config']['options']['webhook'] ) ? (string) $form['config']['options']['webhook'] : '';
		if ( 'new' !== $entry['status'] || '' === $url ) {
			return;
		}
		$error = self::post( $url, self::payload( $form, (int) $id, $entry['data'], $entry['meta'], current_time( 'mysql' ) ) );
		if ( '' !== $error ) {
			$meta            = $entry['meta'];
			$meta['webhook'] = $error;
			EntryRepository::update( (int) $id, array( 'meta' => $meta ) );
		}
	}

	/**
	 * The JSON body. Pure logic (self-checks).
	 *
	 * @param array  $form     Form.
	 * @param int    $entry_id Entry id.
	 * @param array  $data     Answers.
	 * @param array  $meta     Entry meta.
	 * @param string $date     Local date and time.
	 * @return array
	 */
	public static function payload( array $form, $entry_id, array $data, array $meta, $date ) {
		$out = array(
			'Entry' => (int) $entry_id,
			'Date'  => (string) $date,
			'Form'  => (string) $form['title'],
			'Page'  => isset( $meta['page'] ) ? (string) $meta['page'] : '',
		);
		foreach ( Format::answer_fields( $form['config'] ) as $f ) {
			$key = '' !== trim( $f['label'] ) ? trim( $f['label'] ) : $f['id'];
			if ( isset( $out[ $key ] ) ) {
				$key .= ' (' . $f['id'] . ')'; // Two questions with the same label stay two columns.
			}
			$out[ $key ] = isset( $data[ $f['id'] ] ) ? Format::text( $f, $data[ $f['id'] ] ) : '';
		}
		/**
		 * Changes what is sent to the webhook.
		 *
		 * @param array $out      Body.
		 * @param array $form     Form.
		 * @param int   $entry_id Entry id.
		 */
		return (array) apply_filters( 'formume_webhook_body', $out, $form, $entry_id );
	}

	/**
	 * Posts JSON. Returns '' on a 2xx answer, otherwise the reason.
	 * wp_safe_remote_post refuses addresses inside the server's own network.
	 *
	 * @param string $url  Address.
	 * @param array  $body Body.
	 * @return string
	 */
	public static function post( $url, array $body ) {
		$res = wp_safe_remote_post(
			$url,
			array(
				'timeout'     => 8,
				'redirection' => 3,
				'headers'     => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'        => wp_json_encode( $body ),
				'user-agent'  => 'Formume/' . FORMUME_VERSION . '; ' . home_url( '/' ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res->get_error_message();
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		/* translators: %d: HTTP status code, like 404. */
		return $code >= 200 && $code < 300 ? '' : sprintf( __( 'The address answered with error %d.', 'formume' ), $code );
	}

	/**
	 * POST /webhook-test {url} — sends a sample row from the builder (people who can read entries).
	 */
	public static function routes() {
		register_rest_route(
			\Formume\Rest\FormsController::NS,
			'/webhook-test',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'test' ),
				'permission_callback' => static function () {
					return current_user_can( Installer::CAP_FORMS ) && current_user_can( Installer::CAP_ENTRY );
				},
				'args'                => array(
					'url' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Sends the sample row.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function test( $request ) {
		$url = \Formume\Forms\Schema::clean( array( 'options' => array( 'webhook' => $request->get_param( 'url' ) ) ) )['options']['webhook'];
		if ( '' === $url ) {
			return new \WP_Error( 'formume_webhook_url', __( 'Use a full address that starts with https://', 'formume' ), array( 'status' => 400 ) );
		}
		$error = self::post(
			$url,
			array(
				'Entry' => 0,
				'Date'  => current_time( 'mysql' ),
				'Form'  => __( 'Test from Formume', 'formume' ),
				'Page'  => home_url( '/' ),
				'Name'  => 'Maya Brennan',
				'Email' => 'maya@example.com',
			)
		);
		if ( '' !== $error ) {
			return new \WP_Error( 'formume_webhook_failed', $error, array( 'status' => 502 ) );
		}
		return rest_ensure_response( array( 'ok' => true ) );
	}
}
