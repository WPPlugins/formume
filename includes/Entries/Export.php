<?php
/**
 * CSV export of a form's entries (admin-post, for people who can read entries).
 *
 * @package Formume
 */

namespace Formume\Entries;

use Formume\Forms\FormRepository;
use Formume\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * admin-post.php?action=formume_export&form=ID&status=…&from=Y-m-d&to=Y-m-d&search=…&_wpnonce=…
 * One row per entry, one column per answer, in form order. Opens cleanly in Excel (UTF-8 mark) and cells
 * that start like a formula are made plain text.
 */
final class Export {

	const ACTION = 'formume_export';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'serve' ) );
	}

	/**
	 * Streams the file.
	 */
	public static function serve() {
		if ( ! current_user_can( Installer::CAP_ENTRY ) || ! check_admin_referer( self::ACTION ) ) {
			wp_die( esc_html__( 'You are not allowed to export entries.', 'formume' ), 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- checked above.
		$form = FormRepository::find( isset( $_GET['form'] ) ? absint( wp_unslash( $_GET['form'] ) ) : 0 );
		if ( ! $form ) {
			wp_die( esc_html__( 'Choose a form to export.', 'formume' ), 404 );
		}
		$args = array(
			'form'   => $form['id'],
			'status' => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all',
			'from'   => isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '',
			'to'     => isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '',
			'search' => isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '',
			'limit'  => 1000,
		);
		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : 'csv';
		// phpcs:enable

		if ( 'csv' !== $format && has_action( 'formume_export_format' ) ) {
			nocache_headers();
			/**
			 * Streams an export in another format (Formume Pro: xlsx, json). Rows come from Export::each().
			 *
			 * @param string $format Format key.
			 * @param array  $form   Form.
			 * @param array  $args   Query (form, status, from, to, search, limit).
			 */
			do_action( 'formume_export_format', $format, $form, $args );
			exit;
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $form['slug'] . '-entries-' . wp_date( 'Y-m-d' ) . '.csv' ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming the download.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 mark so Excel reads accents right.
		$fields = Format::answer_fields( $form['config'] );
		fputcsv( $out, self::row( self::head( $fields ) ), ',', '"', '' );
		for ( $offset = 0; ; $offset += $args['limit'] ) {
			list( $rows ) = EntryRepository::query( $args + array( 'offset' => $offset ) );
			foreach ( $rows as $entry ) {
				fputcsv( $out, self::row( self::line( $fields, $entry ) ), ',', '"', '' );
			}
			if ( count( $rows ) < $args['limit'] ) {
				break;
			}
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming the download.
		exit;
	}

	/**
	 * Calls $cb with the column titles, then once per entry with its cells (plain text, not made formula-safe:
	 * each format does that its own way). Reads 1,000 entries at a time.
	 *
	 * @param array    $form Form.
	 * @param array    $args Query (see serve()).
	 * @param callable $cb   function ( string[] $cells, bool $is_head, array|null $entry ).
	 */
	public static function each( array $form, array $args, callable $cb ) {
		$fields = Format::answer_fields( $form['config'] );
		$cb( self::head( $fields ), true, null );
		$args['limit'] = 1000;
		for ( $offset = 0; ; $offset += $args['limit'] ) {
			list( $rows ) = EntryRepository::query( $args + array( 'offset' => $offset ) );
			foreach ( $rows as $entry ) {
				$cb( self::line( $fields, $entry ), false, $entry );
			}
			if ( count( $rows ) < $args['limit'] ) {
				break;
			}
		}
	}

	/**
	 * Column titles.
	 *
	 * @param array $fields Answer fields.
	 * @return string[]
	 */
	public static function head( array $fields ) {
		$head = array( __( 'Entry', 'formume' ), __( 'Sent', 'formume' ), __( 'Status', 'formume' ), __( 'Starred', 'formume' ) );
		foreach ( $fields as $f ) {
			$head[] = '' !== $f['label'] ? $f['label'] : $f['id'];
		}
		return array_merge( $head, array( __( 'Page', 'formume' ), __( 'Referrer', 'formume' ), __( 'Campaign', 'formume' ), __( 'Device', 'formume' ), __( 'Seconds to finish', 'formume' ) ) );
	}

	/**
	 * One entry as a CSV line. Pure logic (self-checks).
	 *
	 * @param array $fields Answer fields.
	 * @param array $entry  Entry.
	 * @return string[]
	 */
	public static function line( array $fields, array $entry ) {
		$m    = $entry['meta'];
		$line = array(
			(string) $entry['id'],
			get_date_from_gmt( $entry['created_at'], 'Y-m-d H:i' ),
			self::status_label( $entry['status'] ),
			$entry['starred'] ? __( 'Yes', 'formume' ) : '',
		);
		foreach ( $fields as $f ) {
			$line[] = isset( $entry['data'][ $f['id'] ] ) ? Format::text( $f, $entry['data'][ $f['id'] ] ) : '';
		}
		return array_merge(
			$line,
			array(
				isset( $m['page'] ) ? $m['page'] : '',
				isset( $m['referrer'] ) ? $m['referrer'] : '',
				isset( $m['utm_campaign'] ) ? $m['utm_campaign'] : '',
				isset( $m['device'] ) ? $m['device'] : '',
				isset( $m['seconds'] ) ? (string) $m['seconds'] : '',
			)
		);
	}

	/**
	 * Status names people read.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'new'      => __( 'New', 'formume' ),
			'reviewed' => __( 'Reviewed', 'formume' ),
			'done'     => __( 'Done', 'formume' ),
			'partial'  => __( 'Partial', 'formume' ),
			'spam'     => __( 'Spam', 'formume' ),
			'trash'    => __( 'Trash', 'formume' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * Formula-safe cells.
	 *
	 * @param string[] $cells Cells.
	 * @return string[]
	 */
	private static function row( array $cells ) {
		return array_map( array( Format::class, 'csv_cell' ), $cells );
	}
}
