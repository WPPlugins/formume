<?php
/**
 * Optional human checks: Cloudflare Turnstile, hCaptcha, Google reCAPTCHA v3. Off unless a form picks one and its keys
 * are saved in Settings → Spam protection (listed under External services in the readme).
 *
 * @package Formume
 */

namespace Formume\Spam;

use Formume\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The browser gets a token from the provider; the server asks the provider whether it is good.
 */
final class Captcha {

	const KINDS = array( 'turnstile', 'hcaptcha', 'recaptcha' );

	const VERIFY = array(
		'turnstile' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- a server-side API call (wp_remote_post), not a loaded asset.
		'hcaptcha'  => 'https://api.hcaptcha.com/siteverify',
		'recaptcha' => 'https://www.google.com/recaptcha/api/siteverify',
	);

	// The providers' own scripts: each check only works with the script its service serves (it cannot be bundled).
	// Loaded only on pages whose form uses that check, after the site owner added keys; listed in the readme.
	const SCRIPT = array(
		'turnstile' => 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- service script, see above.
		'hcaptcha'  => 'https://js.hcaptcha.com/1/api.js?render=explicit&recaptchacompat=off', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- service script, see above.
		'recaptcha' => 'https://www.google.com/recaptcha/api.js?render=', // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- service script, see above.
	);

	/**
	 * reCAPTCHA v3 action name the form uses (checked on the server).
	 */
	const ACTION = 'formume_submit';

	/**
	 * The check a form uses, or '' (none chosen, or its keys are missing).
	 *
	 * @param array $config Form JSON.
	 * @return string
	 */
	public static function active( array $config ) {
		$kind = isset( $config['options']['captcha'] ) ? $config['options']['captcha'] : 'none';
		if ( ! in_array( $kind, self::KINDS, true ) ) {
			return '';
		}
		$keys = Settings::get( 'spam' )[ $kind ];
		return '' !== $keys['site'] && '' !== $keys['secret'] ? $kind : '';
	}

	/**
	 * The provider script for a check.
	 *
	 * @param string $kind Check.
	 * @return string
	 */
	public static function script( $kind ) {
		return 'recaptcha' === $kind ? self::SCRIPT['recaptcha'] . rawurlencode( self::site_key( $kind ) ) : self::SCRIPT[ $kind ];
	}

	/**
	 * Public site key of a check.
	 *
	 * @param string $kind Check.
	 * @return string
	 */
	public static function site_key( $kind ) {
		return Settings::get( 'spam' )[ $kind ]['site'];
	}

	/**
	 * Asks the provider about a token: ok | missing | failed | unreachable.
	 *
	 * @param string $kind  Check.
	 * @param mixed  $token Token from the browser.
	 * @return string
	 */
	public static function check( $kind, $token ) {
		$token = is_string( $token ) ? trim( $token ) : '';
		if ( '' === $token || strlen( $token ) > 4096 ) {
			return 'missing';
		}
		$response = wp_remote_post(
			self::VERIFY[ $kind ],
			array(
				'timeout' => 8,
				'body'    => array(
					'secret'   => Settings::secret( $kind ),
					'response' => $token,
				),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return 'unreachable';
		}
		$json = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return self::judge( $kind, is_array( $json ) ? $json : array(), (float) Settings::get( 'spam' )['recaptcha']['threshold'] );
	}

	/**
	 * Reads the provider's answer. Pure (self-checks).
	 *
	 * @param string $kind      Check.
	 * @param array  $json      Provider answer.
	 * @param float  $threshold reCAPTCHA v3 lowest score that counts as a person.
	 * @return string ok | failed
	 */
	public static function judge( $kind, array $json, $threshold ) {
		if ( empty( $json['success'] ) ) {
			return 'failed';
		}
		if ( 'recaptcha' === $kind ) {
			$score  = isset( $json['score'] ) ? (float) $json['score'] : 0.0;
			$action = isset( $json['action'] ) ? (string) $json['action'] : '';
			return $score >= $threshold && self::ACTION === $action ? 'ok' : 'failed';
		}
		return 'ok';
	}
}
