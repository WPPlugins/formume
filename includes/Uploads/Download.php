<?php
/**
 * Private downloads of uploaded files, for people who can read entries.
 *
 * @package Formume
 */

namespace Formume\Uploads;

use Formume\Entries\EntryRepository;
use Formume\Forms\FormRepository;
use Formume\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * admin-post.php?action=formume_download&entry=ID&file=FILEID&_wpnonce=… streams the file as an attachment.
 * Files are never linked directly; the folder refuses web access.
 */
final class Download {

	const ACTION = 'formume_download';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'serve' ) );
	}

	/**
	 * A download link for one file of an entry.
	 *
	 * @param int    $entry_id Entry id.
	 * @param string $file_id  File id.
	 * @return string
	 */
	public static function url( $entry_id, $file_id ) {
		// Plain & (not wp_nonce_url's &amp;): the link travels as JSON to the inbox.
		return add_query_arg(
			array(
				'action'   => self::ACTION,
				'entry'    => (int) $entry_id,
				'file'     => rawurlencode( $file_id ),
				'_wpnonce' => wp_create_nonce( self::ACTION . '_' . (int) $entry_id . '_' . $file_id ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Streams the file.
	 */
	public static function serve() {
		$entry_id = isset( $_GET['entry'] ) ? absint( wp_unslash( $_GET['entry'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked below with the entry and file in the action.
		$file_id  = isset( $_GET['file'] ) ? preg_replace( '/[^a-f0-9]/', '', sanitize_text_field( wp_unslash( $_GET['file'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked below.
		if ( ! current_user_can( Installer::CAP_ENTRY ) || ! check_admin_referer( self::ACTION . '_' . $entry_id . '_' . $file_id ) ) {
			wp_die( esc_html__( 'You are not allowed to download this file.', 'formume' ), 403 );
		}
		$entry = EntryRepository::find( $entry_id );
		$form  = $entry ? FormRepository::find( $entry['form_id'] ) : null;
		$rec   = null;
		if ( $entry && $form ) {
			foreach ( $form['config']['fields'] as $f ) {
				if ( 'file' === $f['type'] && ! empty( $entry['data'][ $f['id'] ] ) && is_array( $entry['data'][ $f['id'] ] ) ) {
					foreach ( $entry['data'][ $f['id'] ] as $r ) {
						if ( is_array( $r ) && isset( $r['id'] ) && $r['id'] === $file_id ) {
							$rec = $r;
						}
					}
				}
			}
		}
		$path = Storage::path( 'files', $file_id );
		if ( ! $rec || ! is_file( $path ) ) {
			wp_die( esc_html__( 'That file is no longer here.', 'formume' ), 404 );
		}
		$name = str_replace( array( '"', "\r", "\n" ), '', $rec['name'] );
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"; filename*=UTF-8\'\'' . rawurlencode( $name ) );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streams a private file to someone allowed to read entries.
		exit;
	}
}
