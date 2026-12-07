<?php
/**
 * Throw-away email domains.
 *
 * @package Formume
 */

namespace Formume\Spam;

defined( 'ABSPATH' ) || exit;

/**
 * Pure. A short built-in list of common disposable-mail domains; sites extend it with the formume_disposable_domains
 * filter. Only used when a form turns "Block disposable email addresses" on.
 */
final class Disposable {

	private const DOMAINS = array(
		'mailinator.com', 'guerrillamail.com', 'guerrillamail.net', 'guerrillamail.org', 'sharklasers.com', '10minutemail.com',
		'10minutemail.net', 'tempmail.com', 'temp-mail.org', 'temp-mail.io', 'throwawaymail.com', 'yopmail.com', 'yopmail.net',
		'trashmail.com', 'trashmail.net', 'getnada.com', 'maildrop.cc', 'dispostable.com', 'fakeinbox.com', 'mailnesia.com',
		'mintemail.com', 'mohmal.com', 'emailondeck.com', 'burnermail.io', 'moakt.com', 'tempail.com', 'spam4.me', 'mytemp.email',
		'inboxkitten.com', 'discard.email', 'tmpmail.org', 'tmpmail.net', 'mailcatch.com', 'spambox.us',
	);

	/**
	 * Whether the address uses a listed domain (or a subdomain of one).
	 *
	 * @param string   $email Email address.
	 * @param string[] $extra Extra domains to treat as disposable.
	 */
	public static function is_disposable( string $email, array $extra = array() ): bool {
		$at = strrpos( $email, '@' );
		if ( false === $at ) {
			return false;
		}
		$domain = strtolower( trim( substr( $email, $at + 1 ) ) );
		foreach ( array_merge( self::DOMAINS, array_map( 'strtolower', $extra ) ) as $bad ) {
			if ( $domain === $bad || ( strlen( $domain ) > strlen( $bad ) && '.' . $bad === substr( $domain, -strlen( $bad ) - 1 ) ) ) {
				return true;
			}
		}
		return false;
	}
}
