<?php
/**
 * Per-visitor limit on answers, without storing the visitor's IP address.
 *
 * @package Formume
 */

namespace Formume\Spam;

defined( 'ABSPATH' ) || exit;

/**
 * Counts answers per form and visitor in a short-lived transient keyed by a salted hash of the IP address.
 */
final class RateLimiter {

	/**
	 * Transient key for a form and visitor. The IP address itself is never stored.
	 *
	 * @param int    $form_id Form id.
	 * @param string $ip      Visitor IP.
	 * @param string $secret  Site secret.
	 * @return string
	 */
	public static function key( $form_id, $ip, $secret ) {
		return 'formume_rl_' . substr( hash_hmac( 'sha256', (int) $form_id . '|' . $ip, $secret ), 0, 24 );
	}

	/**
	 * Cloudflare's published address ranges (https://www.cloudflare.com/ips/).
	 */
	const CLOUDFLARE = array(
		'173.245.48.0/20',
		'103.21.244.0/22',
		'103.22.200.0/22',
		'103.31.4.0/22',
		'141.101.64.0/18',
		'108.162.192.0/18',
		'190.93.240.0/20',
		'188.114.96.0/20',
		'197.234.240.0/22',
		'198.41.128.0/17',
		'162.158.0.0/15',
		'104.16.0.0/13',
		'104.24.0.0/14',
		'172.64.0.0/13',
		'131.0.72.0/22',
		'2400:cb00::/32',
		'2606:4700::/32',
		'2803:f800::/32',
		'2405:b500::/32',
		'2405:8100::/32',
		'2a06:98c0::/29',
		'2c0f:f248::/32',
	);

	/**
	 * The visitor's IP address. The connecting address (REMOTE_ADDR) is used, except when the request really comes from
	 * Cloudflare: only then is Cloudflare's CF-Connecting-IP header trusted (anyone can send that header). Sites behind
	 * another proxy can set the address with the `formume_client_ip` filter.
	 *
	 * @return string
	 */
	public static function client_ip() {
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotValidated -- isset() checked inline.
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$cf     = isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : '';
		// phpcs:enable
		return (string) apply_filters( 'formume_client_ip', self::pick( $remote, $cf ) );
	}

	/**
	 * Which address to use. Pure (self-checks).
	 *
	 * @param string $remote REMOTE_ADDR.
	 * @param string $cf     CF-Connecting-IP header ('' when absent).
	 * @return string
	 */
	public static function pick( $remote, $cf ) {
		if ( '' !== $cf && false !== filter_var( $cf, FILTER_VALIDATE_IP ) && self::from_cloudflare( $remote ) ) {
			return $cf;
		}
		return false !== filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '';
	}

	/**
	 * Whether an address is inside Cloudflare's ranges.
	 *
	 * @param string $ip Address.
	 * @return bool
	 */
	public static function from_cloudflare( $ip ) {
		$bin = @inet_pton( (string) $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- inet_pton warns on bad input; false is the answer.
		if ( false === $bin ) {
			return false;
		}
		foreach ( self::CLOUDFLARE as $range ) {
			list( $net, $bits ) = explode( '/', $range );
			$net = inet_pton( $net );
			if ( strlen( $net ) !== strlen( $bin ) ) {
				continue;
			}
			$bytes = intdiv( (int) $bits, 8 );
			$rest  = (int) $bits % 8;
			if ( substr( $bin, 0, $bytes ) !== substr( $net, 0, $bytes ) ) {
				continue;
			}
			if ( 0 === $rest || ( ( ord( $bin[ $bytes ] ) ^ ord( $net[ $bytes ] ) ) & ( 0xFF << ( 8 - $rest ) ) & 0xFF ) === 0 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Counts one answer; true when the visitor went over the limit (10 per form in 10 minutes by default).
	 *
	 * @param int    $form_id       Form id.
	 * @param string $bucket        Separate count, for example 'upload'.
	 * @param int    $default_limit Allowed per 10 minutes.
	 * @return bool
	 */
	public static function exceeded( $form_id, $bucket = '', $default_limit = 10 ) {
		$ip = self::client_ip();
		if ( '' === $ip ) {
			return false;
		}
		$limit = (int) apply_filters( 'formume_rate_limit', $default_limit, $form_id, $bucket );
		if ( $limit < 1 ) {
			return false;
		}
		$key   = self::key( $form_id, '' === $bucket ? $ip : $ip . '|' . $bucket, wp_salt( 'auth' ) );
		$count = (int) get_transient( $key ) + 1;
		set_transient( $key, $count, 10 * MINUTE_IN_SECONDS );
		return $count > $limit;
	}
}
