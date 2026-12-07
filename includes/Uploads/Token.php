<?php
/**
 * The ticket an uploaded file gets until the form is sent.
 *
 * @package Formume
 */

namespace Formume\Uploads;

defined( 'ABSPATH' ) || exit;

/**
 * "<file id>.<expires>.<signature>". The signature ties the file to one form, so a ticket from another form (or a made-up
 * one) is refused. Pure.
 */
final class Token {

	public const LIFETIME = DAY_IN_SECONDS;

	/**
	 * Make a ticket.
	 *
	 * @param int    $form_id Form id.
	 * @param string $file_id 20 hex characters.
	 * @param int    $expires Unix time.
	 * @param string $secret  Site secret.
	 */
	public static function make( int $form_id, string $file_id, int $expires, string $secret ): string {
		return $file_id . '.' . $expires . '.' . substr( hash_hmac( 'sha256', 'upload|' . $form_id . '|' . $file_id . '|' . $expires, $secret ), 0, 20 );
	}

	/**
	 * The file id inside a valid, unexpired ticket, or null.
	 *
	 * @param mixed  $token   Posted ticket.
	 * @param int    $form_id Form id.
	 * @param int    $now     Unix time.
	 * @param string $secret  Site secret.
	 */
	public static function file_id( $token, int $form_id, int $now, string $secret ): ?string {
		if ( ! is_string( $token ) || 1 !== preg_match( '/^([a-f0-9]{20})\.(\d{9,11})\.([a-f0-9]{20})$/', $token, $m ) ) {
			return null;
		}
		if ( (int) $m[2] < $now || ! hash_equals( self::make( $form_id, $m[1], (int) $m[2], $secret ), $token ) ) {
			return null;
		}
		return $m[1];
	}

	/**
	 * Whether a string looks like a ticket (shape only).
	 *
	 * @param mixed $token Posted value.
	 */
	public static function looks_valid( $token ): bool {
		return is_string( $token ) && 1 === preg_match( '/^[a-f0-9]{20}\.\d{9,11}\.[a-f0-9]{20}$/', $token );
	}
}
