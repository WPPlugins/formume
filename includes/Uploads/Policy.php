<?php
/**
 * Which files a File upload field accepts.
 *
 * @package Formume
 */

namespace Formume\Uploads;

defined( 'ABSPATH' ) || exit;

/**
 * Pure rules, tested without WordPress. Two layers: an allow-list by field setting, and a list of types that are never
 * accepted, whatever the setting says (anything a server or a browser could run).
 */
final class Policy {

	public const MODES = array( 'images', 'documents', 'both', 'any' );

	public const IMAGES = array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif' );

	public const DOCUMENTS = array( 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'txt', 'rtf', 'csv', 'zip' );

	/**
	 * Never accepted. Covers server scripts, programs, browser-run content (HTML, SVG, JS) and server config files.
	 */
	public const BLOCKED = array(
		'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phar', 'phps', 'inc',
		'pl', 'py', 'pyc', 'rb', 'cgi', 'asp', 'aspx', 'jsp', 'jspx', 'cfm', 'sh', 'bash', 'zsh', 'bat', 'cmd', 'com', 'exe', 'msi', 'dll', 'scr', 'vbs', 'vbe', 'ps1', 'psm1', 'wsf', 'lnk', 'app', 'dmg', 'apk', 'jar', 'bin', 'so',
		'js', 'mjs', 'html', 'htm', 'xhtml', 'shtml', 'svg', 'svgz', 'xml', 'xsl', 'swf', 'hta', 'htaccess', 'htpasswd', 'ini', 'user', 'config',
	);

	/**
	 * Sniffed content types that are never accepted.
	 */
	public const BLOCKED_MIME = array( 'text/html', 'application/xhtml+xml', 'image/svg+xml', 'text/x-php', 'application/x-httpd-php', 'application/x-dosexec', 'application/x-executable', 'application/x-sharedlib', 'application/x-sh', 'text/x-shellscript', 'application/javascript', 'text/javascript' );

	/**
	 * A valid mode.
	 *
	 * @param mixed $mode Stored value.
	 */
	public static function mode( $mode ): string {
		return in_array( $mode, self::MODES, true ) ? (string) $mode : 'both';
	}

	/**
	 * Lower-case extensions a mode allows. An empty list means "anything not blocked".
	 *
	 * @param string $mode Mode.
	 * @return string[]
	 */
	public static function allowed( string $mode ): array {
		switch ( self::mode( $mode ) ) {
			case 'images':
				return self::IMAGES;
			case 'documents':
				return self::DOCUMENTS;
			case 'any':
				return array();
			default:
				return array_merge( self::IMAGES, self::DOCUMENTS );
		}
	}

	/**
	 * The extension of a file name, lower-case, or '' when there is none.
	 *
	 * @param string $name File name.
	 */
	public static function extension( string $name ): string {
		$base = basename( str_replace( '\\', '/', $name ) );
		$pos  = strrpos( $base, '.' );
		return false === $pos ? '' : strtolower( substr( $base, $pos + 1 ) );
	}

	/**
	 * Judge a file by name and size only.
	 *
	 * @param string   $name    Original file name.
	 * @param int      $size    Bytes.
	 * @param string   $mode    Field setting.
	 * @param int      $max_mb  Field setting, megabytes.
	 * @param string[] $extra   Extra extensions an add-on allows (filter result), only used by "any" and the other modes alike.
	 * @return string|null An error code (empty, too_big, type) or null when the file may be taken.
	 */
	public static function judge( string $name, int $size, string $mode, int $max_mb, array $extra = array() ): ?string {
		if ( '' === trim( $name ) || false !== strpos( $name, "\0" ) || $size < 1 ) {
			return 'empty';
		}
		if ( $size > max( 1, $max_mb ) * 1048576 ) {
			return 'too_big';
		}
		$ext = self::extension( $name );
		if ( '' === $ext ) {
			return 'type';
		}
		// "shell.php.jpg" is refused too: any dotted part that is on the block list makes the whole name suspect.
		$parts = explode( '.', strtolower( basename( str_replace( '\\', '/', $name ) ) ) );
		array_shift( $parts );
		foreach ( $parts as $part ) {
			if ( in_array( $part, self::BLOCKED, true ) ) {
				return 'type';
			}
		}
		$allowed = array_merge( self::allowed( $mode ), array_map( 'strtolower', $extra ) );
		if ( 'any' !== self::mode( $mode ) && ! in_array( $ext, $allowed, true ) ) {
			return 'type';
		}
		return null;
	}

	/**
	 * Whether sniffed content is on the never list.
	 *
	 * @param string $mime Content type found by looking at the bytes.
	 */
	public static function mime_blocked( string $mime ): bool {
		return in_array( strtolower( trim( $mime ) ), self::BLOCKED_MIME, true );
	}

	/**
	 * A file name that is safe to show and to send in a download header: no path, no control characters, a sane length.
	 *
	 * @param string $name Original name.
	 */
	public static function clean_name( string $name ): string {
		$name = basename( str_replace( '\\', '/', $name ) );
		$name = (string) preg_replace( '/[\x00-\x1F\x7F"<>|:*?]+/', '', $name );
		$name = trim( $name );
		if ( '' === $name ) {
			return 'file';
		}
		return function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 120 ) : substr( $name, 0, 120 );
	}
}
