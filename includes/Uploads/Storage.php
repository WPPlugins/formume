<?php
/**
 * Where uploaded files live: a private folder under uploads that the web server refuses to serve.
 *
 * @package Formume
 */

namespace Formume\Uploads;

defined( 'ABSPATH' ) || exit;

/**
 * wp-content/uploads/formume-files/pending (chosen, not sent yet) and /files (part of an entry).
 * Files are stored under a random id with a .dat extension, so nothing uploaded can ever run as code.
 */
final class Storage {

	const DIR = 'formume-files';

	/**
	 * Base folder.
	 *
	 * @return string
	 */
	public static function base() {
		$uploads = wp_upload_dir( null, false );
		return rtrim( (string) $uploads['basedir'], '/\\' ) . '/' . self::DIR;
	}

	/**
	 * A sub folder, created and protected on first use. '' when it cannot be created.
	 *
	 * @param string $kind pending | files.
	 * @return string
	 */
	public static function dir( $kind ) {
		$path = self::base() . '/' . ( 'pending' === $kind ? 'pending' : 'files' );
		if ( ! is_dir( $path ) && ! wp_mkdir_p( $path ) ) {
			return '';
		}
		foreach ( array( self::base(), $path ) as $dir ) {
			self::protect( $dir );
		}
		return $path;
	}

	/**
	 * Deny-all rules for Apache and IIS, and an empty index (nginx needs no file: nothing links here and names are random).
	 *
	 * @param string $dir Folder.
	 */
	private static function protect( $dir ) {
		if ( file_exists( $dir . '/.htaccess' ) ) {
			return;
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- tiny guard files inside our own folder.
		file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
		file_put_contents( $dir . '/.htaccess', "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n" );
		file_put_contents( $dir . '/web.config', "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n" );
		// phpcs:enable
	}

	/**
	 * Path of a stored file.
	 *
	 * @param string $kind pending | files.
	 * @param string $id   File id (20 hex characters).
	 * @return string
	 */
	public static function path( $kind, $id ) {
		return self::base() . '/' . ( 'pending' === $kind ? 'pending' : 'files' ) . '/' . preg_replace( '/[^a-f0-9]/', '', (string) $id ) . '.dat';
	}

	/**
	 * Path of a pending file's small record (form, field, original name, size, type).
	 *
	 * @param string $id File id.
	 * @return string
	 */
	public static function meta_path( $id ) {
		return self::base() . '/pending/' . preg_replace( '/[^a-f0-9]/', '', (string) $id ) . '.json';
	}

	/**
	 * A new random file id.
	 *
	 * @return string
	 */
	public static function new_id() {
		return bin2hex( random_bytes( 10 ) );
	}

	/**
	 * Deletes a stored file.
	 *
	 * @param string $id File id.
	 */
	public static function delete( $id ) {
		$path = self::path( 'files', $id );
		if ( is_file( $path ) ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Total size of files waiting in the pending folder, in bytes.
	 *
	 * @return int
	 */
	public static function pending_bytes() {
		$total = 0;
		foreach ( (array) glob( self::base() . '/pending/*.dat' ) as $file ) {
			$total += is_file( $file ) ? (int) filesize( $file ) : 0;
		}
		return $total;
	}

	/**
	 * Deletes pending files nobody sent (older than $age seconds).
	 *
	 * @param int $age Seconds.
	 * @return int How many were removed.
	 */
	public static function purge_pending( $age ) {
		$dir = self::base() . '/pending';
		if ( ! is_dir( $dir ) ) {
			return 0;
		}
		$removed = 0;
		foreach ( array_merge( (array) glob( $dir . '/*.dat' ), (array) glob( $dir . '/*.json' ) ) as $file ) {
			if ( is_file( $file ) && filemtime( $file ) < time() - $age ) {
				wp_delete_file( $file );
				++$removed;
			}
		}
		return $removed;
	}

	/**
	 * Removes the whole folder (uninstall with "delete all data").
	 */
	public static function remove_all() {
		$base = self::base();
		if ( ! is_dir( $base ) ) {
			return;
		}
		$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $base, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $it as $item ) {
			if ( $item->isDir() ) {
				rmdir( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own folder.
			} else {
				wp_delete_file( $item->getPathname() );
			}
		}
		rmdir( $base ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- our own folder.
	}
}
