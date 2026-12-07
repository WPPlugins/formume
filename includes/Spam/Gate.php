<?php
/**
 * Spam checks that need no outside service: the hidden decoy field and the signed time token.
 *
 * @package Formume
 */

namespace Formume\Spam;

defined( 'ABSPATH' ) || exit;

/**
 * Returns why an answer looks automated, or null when it looks human.
 */
final class Gate {

	const MIN_SECONDS = 2;

	/**
	 * Judges one posted answer.
	 *
	 * @param array  $payload Posted body (hp = decoy field, t = token).
	 * @param int    $form_id Form id.
	 * @param int    $now     Unix time.
	 * @param string $secret  Site secret.
	 * @param int    $min_age Seconds a person needs at least, from first touching the form.
	 * @return string|null honeypot | no_token | too_fast | null
	 */
	public static function judge( array $payload, $form_id, $now, $secret, $min_age ) {
		if ( isset( $payload['hp'] ) && '' !== trim( is_scalar( $payload['hp'] ) ? (string) $payload['hp'] : 'x' ) ) {
			return 'honeypot';
		}
		$age = Token::age( isset( $payload['t'] ) ? $payload['t'] : null, $form_id, $now, $secret );
		if ( null === $age ) {
			return 'no_token';
		}
		return $age < $min_age ? 'too_fast' : null;
	}

	/**
	 * Words for the Spam view: why this entry was held.
	 *
	 * @param string $reason Reason code.
	 * @return string
	 */
	public static function explain( $reason ) {
		switch ( $reason ) {
			case 'honeypot':
				return __( 'A hidden field that people never see was filled in.', 'formume' );
			case 'no_token':
				return __( 'It was sent without the form\'s own security code, so not from the form on your site.', 'formume' );
			case 'too_fast':
				return __( 'It was sent faster than a person can fill in the form.', 'formume' );
			case 'captcha':
				return __( 'It did not pass the human check (Turnstile, hCaptcha or reCAPTCHA).', 'formume' );
			case 'akismet':
				return __( 'Akismet marked it as spam.', 'formume' );
		}
		return __( 'It looked automated.', 'formume' );
	}
}
