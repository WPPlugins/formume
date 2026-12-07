<?php
/**
 * Optional Akismet check of entries, through the Akismet plugin's own connection (its key, its terms).
 *
 * @package Formume
 */

namespace Formume\Spam;

use Formume\Mail\Tags;
use Formume\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Off unless switched on in Settings → Spam protection and the Akismet plugin is active with a key. The visitor's IP
 * address and browser are sent to Akismet for the check (Akismet needs them); Formume itself still never stores the IP.
 */
final class Akismet {

	/**
	 * Whether entries are checked.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return Settings::get( 'spam' )['akismet'] && self::ready();
	}

	/**
	 * Whether the Akismet plugin is active and has a key.
	 *
	 * @return bool
	 */
	public static function ready() {
		return class_exists( '\Akismet' ) && method_exists( '\Akismet', 'http_post' ) && method_exists( '\Akismet', 'get_api_key' ) && '' !== (string) \Akismet::get_api_key();
	}

	/**
	 * Asks Akismet. A failed connection lets the entry through.
	 *
	 * @param array $form Form.
	 * @param array $data Answers.
	 * @param array $meta Entry meta.
	 * @return bool
	 */
	public static function is_spam( array $form, array $data, array $meta ) {
		$params = self::params( $form, $data, $meta );
		$params['user_ip']    = RateLimiter::client_ip();
		$params['user_agent'] = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$response             = \Akismet::http_post( http_build_query( $params ), 'comment-check' );
		return is_array( $response ) && isset( $response[1] ) && 'true' === trim( (string) $response[1] );
	}

	/**
	 * What is sent about the entry (without IP and browser). Pure apart from site details (self-checks).
	 *
	 * @param array $form Form.
	 * @param array $data Answers.
	 * @param array $meta Entry meta.
	 * @return array
	 */
	public static function params( array $form, array $data, array $meta ) {
		$ctx    = array(
			'config'   => $form['config'],
			'data'     => $data,
			'meta'     => $meta,
			'entry_id' => 0,
			'title'    => $form['title'],
		);
		$tags   = Tags::values( $ctx );
		$name   = '';
		$email  = '';
		foreach ( $form['config']['fields'] as $f ) {
			if ( '' === $name && 'name' === $f['type'] ) {
				$name = $tags[ $f['id'] ];
			}
			if ( '' === $email && 'email' === $f['type'] ) {
				$email = $tags[ $f['id'] ];
			}
		}
		return array(
			'blog'                 => home_url( '/' ),
			'blog_charset'         => 'UTF-8',
			'blog_lang'            => function_exists( 'get_locale' ) ? get_locale() : 'en_US',
			'permalink'            => isset( $meta['page'] ) ? $meta['page'] : '',
			'comment_type'         => 'contact-form',
			'comment_author'       => $name,
			'comment_author_email' => $email,
			'comment_content'      => Tags::all_fields_text( $ctx ),
		);
	}
}
