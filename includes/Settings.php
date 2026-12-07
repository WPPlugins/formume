<?php
/**
 * Site-wide Formume settings (one option, not autoloaded).
 *
 * @package Formume
 */

namespace Formume;

defined( 'ABSPATH' ) || exit;

/**
 * formume_settings: sender, SMTP, test mode, delete-on-uninstall. The SMTP password is stored encrypted with a key
 * made from the site's secret keys, or read from FORMUME_SMTP_PASSWORD in wp-config.php. It is never sent to the browser.
 */
final class Settings {

	const OPTION   = 'formume_settings';
	const CONSTANT = 'FORMUME_SMTP_PASSWORD';

	/**
	 * Settings read during this request.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Every setting, with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$raw         = get_option( self::OPTION, array() );
			$raw         = is_array( $raw ) ? $raw : array();
			self::$cache = self::clean( $raw, $raw );
		}
		return self::$cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Saves changed settings. An empty SMTP password keeps the saved one; forgetPassword removes it.
	 *
	 * @param array $patch Changes from the Settings screen.
	 * @return array The settings as the browser may see them.
	 */
	public static function save( array $patch ) {
		$next = self::clean( array_replace_recursive( self::all(), $patch ), self::all() );
		update_option( self::OPTION, $next, false );
		self::$cache = $next;
		return self::public_view();
	}

	/**
	 * Settings for the browser: the password itself never leaves the server.
	 *
	 * @return array
	 */
	public static function public_view() {
		$s = self::all();
		$s['smtp']['passwordSet']      = '' !== $s['smtp']['password'];
		$s['smtp']['passwordConstant'] = self::password_from_config() !== null;
		unset( $s['smtp']['password'] );
		foreach ( array( 'turnstile', 'hcaptcha', 'recaptcha' ) as $kind ) {
			$s['spam'][ $kind ]['secretSet'] = '' !== $s['spam'][ $kind ]['secret'];
			unset( $s['spam'][ $kind ]['secret'] );
		}
		foreach ( array( 'mailchimp', 'brevo' ) as $p ) {
			$s['marketing'][ $p ] = array( 'keySet' => '' !== $s['marketing'][ $p ]['key'] );
		}
		$s['spam']['akismetReady'] = class_exists( '\Formume\Spam\Akismet' ) && function_exists( 'home_url' ) && \Formume\Spam\Akismet::ready();
		return $s;
	}

	/**
	 * The SMTP password in plain text ('' when there is none).
	 *
	 * @return string
	 */
	public static function smtp_password() {
		$from_config = self::password_from_config();
		return null !== $from_config ? $from_config : self::decrypt( self::all()['smtp']['password'] );
	}

	/**
	 * Cleans settings. Pure apart from encryption (covered by the self-checks).
	 *
	 * @param array $raw Settings to store.
	 * @param array $old Stored settings (for the password).
	 * @return array
	 */
	public static function clean( array $raw, array $old ) {
		$smtp   = isset( $raw['smtp'] ) && is_array( $raw['smtp'] ) ? $raw['smtp'] : array();
		$secure = isset( $smtp['secure'] ) ? (string) $smtp['secure'] : 'tls';
		$host   = isset( $smtp['host'] ) && is_string( $smtp['host'] ) ? trim( $smtp['host'] ) : '';
		$host   = preg_match( '/^[A-Za-z0-9.-]{1,190}$/', $host ) ? $host : '';
		$email  = isset( $raw['fromEmail'] ) && is_string( $raw['fromEmail'] ) ? trim( $raw['fromEmail'] ) : '';

		// The password: a new one is encrypted; "forget" clears it; otherwise the stored one stays.
		// The stored value is only ever taken from $old, never from what the browser sent.
		$stored = isset( $old['smtp']['password'] ) && is_string( $old['smtp']['password'] ) ? $old['smtp']['password'] : '';
		if ( ! empty( $smtp['forgetPassword'] ) ) {
			$stored = '';
		} elseif ( isset( $smtp['newPassword'] ) && is_string( $smtp['newPassword'] ) && '' !== $smtp['newPassword'] ) {
			$stored = self::encrypt( $smtp['newPassword'] );
		}

		return array(
			'fromName'          => isset( $raw['fromName'] ) && is_string( $raw['fromName'] ) ? substr( sanitize_text_field( $raw['fromName'] ), 0, 100 ) : '',
			'fromEmail'         => '' !== $email && is_email( $email ) ? $email : '',
			'smtp'              => array(
				'on'       => ! empty( $smtp['on'] ) && '' !== $host,
				'host'     => $host,
				'port'     => isset( $smtp['port'] ) ? max( 1, min( 65535, (int) $smtp['port'] ) ) : 587,
				'secure'   => in_array( $secure, array( 'tls', 'ssl', 'none' ), true ) ? $secure : 'tls',
				'user'     => isset( $smtp['user'] ) && is_string( $smtp['user'] ) ? substr( sanitize_text_field( $smtp['user'] ), 0, 190 ) : '',
				'password' => $stored,
			),
			'spam'              => self::spam( isset( $raw['spam'] ) && is_array( $raw['spam'] ) ? $raw['spam'] : array(), isset( $old['spam'] ) && is_array( $old['spam'] ) ? $old['spam'] : array() ),
			'marketing'         => self::marketing( isset( $raw['marketing'] ) && is_array( $raw['marketing'] ) ? $raw['marketing'] : array(), isset( $old['marketing'] ) && is_array( $old['marketing'] ) ? $old['marketing'] : array() ),
			'team'              => self::team( isset( $raw['team'] ) && is_array( $raw['team'] ) ? $raw['team'] : array() ),
			'testMode'          => ! empty( $raw['testMode'] ),
			'deleteOnUninstall' => ! empty( $raw['deleteOnUninstall'] ),
			'mailLog'           => self::mail_log( isset( $raw['mailLog'] ) && is_array( $raw['mailLog'] ) ? $raw['mailLog'] : array() ),
		);
	}

	/**
	 * Delivery log: on/off and how many days rows are kept (failed rows can be kept longer).
	 *
	 * @param array $raw Settings.
	 * @return array
	 */
	private static function mail_log( array $raw ) {
		$days   = array( 7, 14, 30, 90, 180, 365 );
		$keep   = isset( $raw['days'] ) ? (int) $raw['days'] : 30;
		$failed = isset( $raw['failedDays'] ) ? (int) $raw['failedDays'] : 0;
		return array(
			'on'         => ! isset( $raw['on'] ) || ! empty( $raw['on'] ),
			'days'       => in_array( $keep, $days, true ) ? $keep : 30,
			// 0 = the same as the rest.
			'failedDays' => in_array( $failed, $days, true ) ? $failed : 0,
		);
	}

	/**
	 * Spam protection keys. Secret keys are stored encrypted, taken only from the stored value or a new one
	 * (newSecret), and removed with forgetSecret, like the SMTP password.
	 *
	 * @param array $raw Settings to store.
	 * @param array $old Stored settings.
	 * @return array
	 */
	private static function spam( array $raw, array $old ) {
		$out = array( 'akismet' => ! empty( $raw['akismet'] ) );
		foreach ( array( 'turnstile', 'hcaptcha', 'recaptcha' ) as $kind ) {
			$r      = isset( $raw[ $kind ] ) && is_array( $raw[ $kind ] ) ? $raw[ $kind ] : array();
			$secret = isset( $old[ $kind ]['secret'] ) && is_string( $old[ $kind ]['secret'] ) ? $old[ $kind ]['secret'] : '';
			if ( ! empty( $r['forgetSecret'] ) ) {
				$secret = '';
			} elseif ( isset( $r['newSecret'] ) && is_string( $r['newSecret'] ) && '' !== trim( $r['newSecret'] ) ) {
				$secret = self::encrypt( trim( $r['newSecret'] ) );
			}
			$site         = isset( $r['site'] ) && is_string( $r['site'] ) ? trim( $r['site'] ) : '';
			$out[ $kind ] = array(
				'site'   => preg_match( '/^[A-Za-z0-9_\-]{6,100}$/', $site ) ? $site : '',
				'secret' => $secret,
			);
			if ( 'recaptcha' === $kind ) {
				$out[ $kind ]['threshold'] = isset( $r['threshold'] ) && is_numeric( $r['threshold'] ) ? max( 0.1, min( 0.9, round( (float) $r['threshold'], 1 ) ) ) : 0.5;
			}
		}
		return $out;
	}

	/**
	 * Team access: role => array( forms, entries ). Administrators always have both, so they are not stored.
	 *
	 * @param array $raw Roles.
	 * @return array
	 */
	private static function team( array $raw ) {
		$out = array();
		foreach ( $raw as $role => $r ) {
			$role = preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $role ) );
			if ( '' === $role || 'administrator' === $role || ! is_array( $r ) || count( $out ) >= 50 ) {
				continue;
			}
			if ( ! empty( $r['forms'] ) || ! empty( $r['entries'] ) ) {
				$out[ $role ] = array(
					'forms'   => ! empty( $r['forms'] ),
					'entries' => ! empty( $r['entries'] ),
				);
			}
		}
		return $out;
	}

	/**
	 * Mailchimp / Brevo API keys (encrypted; newKey replaces, forgetKey removes) and the analytics events switch.
	 *
	 * @param array $raw Settings to store.
	 * @param array $old Stored settings.
	 * @return array
	 */
	private static function marketing( array $raw, array $old ) {
		// Off until the site owner switches it on (WordPress.org guidelines 7 and 9: no tracking without opt-in).
		$out = array( 'events' => ! empty( $raw['events'] ) );
		foreach ( array( 'mailchimp', 'brevo' ) as $p ) {
			$r   = isset( $raw[ $p ] ) && is_array( $raw[ $p ] ) ? $raw[ $p ] : array();
			$key = isset( $old[ $p ]['key'] ) && is_string( $old[ $p ]['key'] ) ? $old[ $p ]['key'] : '';
			if ( ! empty( $r['forgetKey'] ) ) {
				$key = '';
			} elseif ( isset( $r['newKey'] ) && is_string( $r['newKey'] ) && '' !== trim( $r['newKey'] ) ) {
				$key = self::encrypt( trim( $r['newKey'] ) );
			}
			$out[ $p ] = array( 'key' => $key );
		}
		return $out;
	}

	/**
	 * A Mailchimp / Brevo API key in plain text ('' when there is none).
	 *
	 * @param string $provider mailchimp | brevo.
	 * @return string
	 */
	public static function marketing_key( $provider ) {
		$m = self::all()['marketing'];
		return isset( $m[ $provider ] ) ? self::decrypt( $m[ $provider ]['key'] ) : '';
	}

	/**
	 * A captcha secret key in plain text ('' when there is none).
	 *
	 * @param string $kind turnstile | hcaptcha | recaptcha.
	 * @return string
	 */
	public static function secret( $kind ) {
		$spam = self::all()['spam'];
		return isset( $spam[ $kind ] ) ? self::decrypt( $spam[ $kind ]['secret'] ) : '';
	}

	/**
	 * Encrypts with AES-256-GCM and a key from the site's secret keys. '' stays ''.
	 *
	 * @param string $plain Text.
	 * @return string
	 */
	public static function encrypt( $plain ) {
		if ( '' === (string) $plain || ! function_exists( 'openssl_encrypt' ) ) {
			return '';
		}
		$nonce  = random_bytes( 12 );
		$tag    = '';
		$sealed = openssl_encrypt( (string) $plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $nonce, $tag );
		return false === $sealed ? '' : 'v1:' . base64_encode( $nonce . $tag . $sealed ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- encrypted bytes stored as text.
	}

	/**
	 * Opens what encrypt() made ('' when the site keys changed or the text was altered).
	 *
	 * @param string $stored Stored text.
	 * @return string
	 */
	public static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( 0 !== strpos( $stored, 'v1:' ) || ! function_exists( 'openssl_decrypt' ) ) {
			return '';
		}
		$raw = base64_decode( substr( $stored, 3 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- see encrypt().
		if ( false === $raw || strlen( $raw ) < 29 ) {
			return '';
		}
		$plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
		return false === $plain ? '' : $plain;
	}

	/**
	 * Forgets settings read earlier in this request (tests and saves).
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * FORMUME_SMTP_PASSWORD from wp-config.php, or null.
	 *
	 * @return string|null
	 */
	private static function password_from_config() {
		return defined( self::CONSTANT ) && is_string( constant( self::CONSTANT ) ) && '' !== constant( self::CONSTANT ) ? (string) constant( self::CONSTANT ) : null;
	}

	/**
	 * The encryption key.
	 *
	 * @return string
	 */
	private static function key() {
		return hash( 'sha256', wp_salt( 'secure_auth' ) . '|formume-smtp', true );
	}
}
