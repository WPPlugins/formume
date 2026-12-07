<?php
/**
 * Mailchimp and Brevo: add the person who sent a form to a list (opt-in per form, optionally only with consent).
 *
 * @package Formume
 */

namespace Formume\Marketing;

use Formume\Entries\NoteRepository;
use Formume\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * API keys live in Settings (encrypted). Each form picks a provider and a list in options.marketing. The result is
 * written as a private note on the entry, so a failed sign-up is never silent.
 */
final class Lists {

	const PROVIDERS = array( 'mailchimp', 'brevo' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'formume_after_save_entry', array( __CLASS__, 'on_entry' ), 20, 3 );
	}

	/**
	 * Lists of a provider: array of id, name — or a WP_Error that says what is wrong.
	 *
	 * @param string $provider mailchimp | brevo.
	 * @return array|\WP_Error
	 */
	public static function lists( $provider ) {
		$key = Settings::marketing_key( $provider );
		if ( '' === $key ) {
			return new \WP_Error( 'formume_no_key', __( 'Add the API key first.', 'formume' ) );
		}
		if ( 'mailchimp' === $provider ) {
			$res = self::call( 'GET', self::mailchimp_base( $key ) . '/lists?count=100&fields=lists.id,lists.name', $provider, $key );
			return is_wp_error( $res ) ? $res : array_map(
				static function ( $l ) {
					return array(
						'id'   => (string) $l['id'],
						'name' => (string) $l['name'],
					);
				},
				isset( $res['lists'] ) ? $res['lists'] : array()
			);
		}
		$res = self::call( 'GET', 'https://api.brevo.com/v3/contacts/lists?limit=50', $provider, $key );
		return is_wp_error( $res ) ? $res : array_map(
			static function ( $l ) {
				return array(
					'id'   => (string) $l['id'],
					'name' => (string) $l['name'],
				);
			},
			isset( $res['lists'] ) ? $res['lists'] : array()
		);
	}

	/**
	 * After a real entry: subscribe when the form asks for it.
	 *
	 * @param int   $id    Entry id.
	 * @param array $entry Entry.
	 * @param array $form  Form.
	 */
	public static function on_entry( $id, $entry, $form ) {
		if ( 'new' !== $entry['status'] ) {
			return;
		}
		$person = self::person( $form['config'], $entry['data'] );
		if ( null === $person ) {
			return;
		}
		$m     = $form['config']['options']['marketing'];
		$error = self::subscribe( $m['provider'], $m['list'], $person, ! empty( $m['doubleOptIn'] ) );
		$name  = 'mailchimp' === $m['provider'] ? 'Mailchimp' : 'Brevo';
		NoteRepository::add(
			(int) $id,
			0,
			'' === $error
				/* translators: %s: Mailchimp or Brevo. */
				? sprintf( __( 'Added to the %s list.', 'formume' ), $name )
				/* translators: 1: Mailchimp or Brevo, 2: reason. */
				: sprintf( __( 'Could not add to %1$s: %2$s', 'formume' ), $name, $error )
		);
	}

	/**
	 * Who to add, or null (no list chosen, no valid email, or consent not given). Pure (self-checks).
	 *
	 * @param array $config Form JSON.
	 * @param array $data   Answers.
	 * @return array|null email, first, last
	 */
	public static function person( array $config, array $data ) {
		$m = isset( $config['options']['marketing'] ) ? $config['options']['marketing'] : array();
		if ( empty( $m['provider'] ) || ! in_array( $m['provider'], self::PROVIDERS, true ) || empty( $m['list'] ) ) {
			return null;
		}
		if ( ! empty( $m['consent'] ) && empty( $data[ $m['consent'] ] ) ) {
			return null;
		}
		$email = '';
		$first = '';
		$last  = '';
		foreach ( $config['fields'] as $f ) {
			$v = isset( $data[ $f['id'] ] ) ? $data[ $f['id'] ] : null;
			if ( '' === $email && 'email' === $f['type'] && is_string( $v ) && is_email( $v ) ) {
				$email = $v;
			}
			if ( '' === $first && 'name' === $f['type'] && is_array( $v ) ) {
				$first = isset( $v['first'] ) ? (string) $v['first'] : '';
				$last  = isset( $v['last'] ) ? (string) $v['last'] : '';
			}
		}
		return '' === $email ? null : array(
			'email' => $email,
			'first' => $first,
			'last'  => $last,
		);
	}

	/**
	 * Adds or updates the contact. Returns '' or the reason it failed.
	 *
	 * @param string $provider mailchimp | brevo.
	 * @param string $list     List id.
	 * @param array  $person   email, first, last.
	 * @param bool   $double   Mailchimp: ask the person to confirm by email first.
	 * @return string
	 */
	public static function subscribe( $provider, $list, array $person, $double ) {
		$key = Settings::marketing_key( $provider );
		if ( '' === $key ) {
			return __( 'the API key is missing in Formume → Integrations.', 'formume' );
		}
		if ( 'mailchimp' === $provider ) {
			$res = self::call(
				'PUT',
				self::mailchimp_base( $key ) . '/lists/' . rawurlencode( $list ) . '/members/' . md5( strtolower( $person['email'] ) ),
				$provider,
				$key,
				array(
					'email_address' => $person['email'],
					'status_if_new' => $double ? 'pending' : 'subscribed',
					'merge_fields'  => array_filter(
						array(
							'FNAME' => $person['first'],
							'LNAME' => $person['last'],
						)
					),
				)
			);
		} else {
			$res = self::call(
				'POST',
				'https://api.brevo.com/v3/contacts',
				$provider,
				$key,
				array(
					'email'         => $person['email'],
					'listIds'       => array( (int) $list ),
					'updateEnabled' => true,
					'attributes'    => (object) array_filter(
						array(
							'FIRSTNAME' => $person['first'],
							'LASTNAME'  => $person['last'],
						)
					),
				)
			);
		}
		return is_wp_error( $res ) ? $res->get_error_message() : '';
	}

	/**
	 * Mailchimp's API address for a key ("…-us21" → us21).
	 *
	 * @param string $key API key.
	 * @return string
	 */
	public static function mailchimp_base( $key ) {
		$dc = substr( (string) strrchr( $key, '-' ), 1 );
		return 'https://' . ( preg_match( '/^[a-z]{2}\d{1,3}$/', $dc ) ? $dc : 'us1' ) . '.api.mailchimp.com/3.0';
	}

	/**
	 * One API call. Returns the decoded answer or a WP_Error with the provider's own words.
	 *
	 * @param string $method   GET | POST | PUT.
	 * @param string $url      Address.
	 * @param string $provider mailchimp | brevo.
	 * @param string $key      API key.
	 * @param array  $body     JSON body.
	 * @return array|\WP_Error
	 */
	private static function call( $method, $url, $provider, $key, $body = null ) {
		$headers = array(
			'Accept'       => 'application/json',
			'Content-Type' => 'application/json',
		);
		if ( 'mailchimp' === $provider ) {
			$headers['Authorization'] = 'Basic ' . base64_encode( 'formume:' . $key ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth that Mailchimp asks for.
		} else {
			$headers['api-key'] = $key;
		}
		$res = wp_remote_request(
			$url,
			array(
				'method'  => $method,
				'timeout' => 8,
				'headers' => $headers,
				'body'    => null === $body ? null : wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code >= 200 && $code < 300 ) {
			return is_array( $json ) ? $json : array();
		}
		$msg = is_array( $json ) ? ( isset( $json['detail'] ) ? $json['detail'] : ( isset( $json['message'] ) ? $json['message'] : '' ) ) : '';
		/* translators: %d: HTTP status. */
		return new \WP_Error( 'formume_marketing', '' !== (string) $msg ? (string) $msg : sprintf( __( 'the service answered with error %d.', 'formume' ), $code ) );
	}
}
