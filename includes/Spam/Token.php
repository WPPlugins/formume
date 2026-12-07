<?php
/**
 * Signed time token: proves the answer came from the form, and how long the visitor took.
 *
 * @package Formume
 */

namespace Formume\Spam;

defined( 'ABSPATH' ) || exit;

/**
 * The form asks for a token when the visitor first touches it (an uncached request), so cached pages keep working.
 */
final class Token {

	const MAX_AGE = 7200;

	/**
	 * Makes a token: issue time + HMAC of form id and time.
	 *
	 * @param int    $form_id Form id.
	 * @param int    $now     Unix time.
	 * @param string $secret  Site secret.
	 * @return string
	 */
	public static function make( $form_id, $now, $secret ) {
		return $now . '.' . substr( hash_hmac( 'sha256', (int) $form_id . '|' . (int) $now, $secret ), 0, 20 );
	}

	/**
	 * Seconds since the token was issued, or null when it is missing, forged, from another form, from the future
	 * or older than two hours.
	 *
	 * @param mixed  $token   Token as posted.
	 * @param int    $form_id Form id.
	 * @param int    $now     Unix time.
	 * @param string $secret  Site secret.
	 * @return int|null
	 */
	public static function age( $token, $form_id, $now, $secret ) {
		if ( ! is_string( $token ) || 1 !== preg_match( '/^(\d{9,11})\.([a-f0-9]{20})$/', $token, $m ) ) {
			return null;
		}
		$issued = (int) $m[1];
		if ( ! hash_equals( self::make( $form_id, $issued, $secret ), $token ) || $issued > $now || $now - $issued > self::MAX_AGE ) {
			return null;
		}
		return $now - $issued;
	}
}
