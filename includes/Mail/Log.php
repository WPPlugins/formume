<?php
/**
 * Delivery log: one row per email sent (or refused), kept 30 days.
 *
 * @package Formume
 */

namespace Formume\Mail;

use Formume\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Rows in {prefix}fmu_mail_log.
 */
final class Log {

	const KEEP_DAYS = 30;

	/**
	 * Adds a row.
	 *
	 * @param int    $form_id   Form id (0 for a test email).
	 * @param int    $entry_id  Entry id (0 for a test email).
	 * @param string $recipient Address.
	 * @param string $subject   Subject.
	 * @param string $error     '' when the mail server took it.
	 * @return int Row id.
	 */
	public static function add( $form_id, $entry_id, $recipient, $subject, $error ) {
		global $wpdb;
		$s = \Formume\Settings::get( 'mailLog' );
		if ( is_array( $s ) && empty( $s['on'] ) ) {
			return 0; // Log switched off in Settings → Emails (failure alerts still work).
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
		$wpdb->insert(
			Installer::table( 'mail_log' ),
			array(
				'form_id'    => (int) $form_id,
				'entry_id'   => (int) $entry_id,
				'recipient'  => substr( (string) $recipient, 0, 255 ),
				'subject'    => substr( (string) $subject, 0, 255 ),
				'status'     => '' === $error ? 'sent' : 'failed',
				'error_text' => '' === $error ? null : substr( (string) $error, 0, 1000 ),
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Latest rows, newest first.
	 *
	 * @param string $status all | sent | failed.
	 * @param int    $limit  Rows.
	 * @return array
	 */
	public static function latest( $status = 'all', $limit = 100 ) {
		global $wpdb;
		$table = Installer::table( 'mail_log' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		if ( in_array( $status, array( 'sent', 'failed' ), true ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY id DESC LIMIT %d', $table, $status, (int) $limit ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', $table, (int) $limit ), ARRAY_A );
		}
		// phpcs:enable
		return $rows ? $rows : array();
	}

	/**
	 * Failed rows in the last 30 days (for the filter button).
	 *
	 * @return int
	 */
	public static function failed_count() {
		global $wpdb;
		$table = Installer::table( 'mail_log' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', $table, 'failed' ) );
	}

	/**
	 * One row, or null.
	 *
	 * @param int $id Row id.
	 * @return array|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$table = Installer::table( 'mail_log' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, (int) $id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Removes rows older than the days set in Settings → Emails (daily clean-up). Failed rows may be kept longer.
	 */
	public static function purge() {
		global $wpdb;
		$table  = Installer::table( 'mail_log' );
		$s      = \Formume\Settings::get( 'mailLog' );
		$days   = is_array( $s ) ? (int) $s['days'] : self::KEEP_DAYS;
		$failed = is_array( $s ) && $s['failedDays'] ? (int) $s['failedDays'] : $days;
		$before = static function ( $d ) {
			return gmdate( 'Y-m-d H:i:s', time() - $d * DAY_IN_SECONDS );
		};
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE status = %s AND created_at < %s', $table,'sent', $before( $days ) ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE status = %s AND created_at < %s', $table,'failed', $before( $failed ) ) );
		// phpcs:enable
	}

	/**
	 * Clears the log now: every row, or only sent or only failed ones. Returns how many were removed.
	 *
	 * @param string $which all | sent | failed.
	 * @return int
	 */
	public static function clear( $which = 'all' ) {
		global $wpdb;
		$table = Installer::table( 'mail_log' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		if ( in_array( $which, array( 'sent', 'failed' ), true ) ) {
			$n = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE status = %s', $table, $which ) );
		} else {
			$n = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id > %d', $table, 0 ) );
		}
		// phpcs:enable
		if ( 'sent' !== $which ) {
			delete_option( 'formume_mail_failed' ); // Nothing failed left to point at.
		}
		return (int) $n;
	}
}
