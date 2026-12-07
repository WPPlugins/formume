<?php
/**
 * Daily counters for Insights. Totals per day only: nothing about a single visitor is stored.
 *
 * @package Formume
 */

namespace Formume\Stats;

use Formume\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * fmu_stats: views, starts, completes, partials, blocked per form and day.
 * fmu_field_stats rows, by key: a field id (abandoned = people who left there), "step:<id>" (reached = people who got
 * to that step), "pv:<path>" (reached = views on that page) and "pc:<path>" (reached = entries sent from that page).
 */
final class Counter {

	const COLUMNS   = array( 'views', 'starts', 'completes', 'partials', 'blocked' );
	const KEY_COLS  = array( 'reached', 'abandoned' );
	const KEY_LIMIT = 64;

	/**
	 * Adds to a form's counter for today (the site's own date).
	 *
	 * @param int    $form_id Form id.
	 * @param string $column  One of COLUMNS.
	 * @param int    $n       Amount.
	 */
	public static function bump( $form_id, $column, $n = 1 ) {
		global $wpdb;
		if ( ! in_array( $column, self::COLUMNS, true ) || $n < 1 || ! $form_id ) {
			return;
		}
		$table = Installer::table( 'stats' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table; $column is one of COLUMNS.
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (form_id, stat_day, %i) VALUES (%d, %s, %d) ON DUPLICATE KEY UPDATE %i = %i + VALUES(%i)', $table, $column, (int) $form_id, self::today(), (int) $n, $column, $column, $column ) );
	}

	/**
	 * Adds to a keyed counter (field, step or page) for today.
	 *
	 * @param int    $form_id Form id.
	 * @param string $key     Field id, step:<id>, pv:<path> or pc:<path>.
	 * @param string $column  reached | abandoned.
	 * @param int    $n       Amount.
	 */
	public static function bump_key( $form_id, $key, $column, $n = 1 ) {
		global $wpdb;
		$key = substr( (string) $key, 0, self::KEY_LIMIT );
		if ( ! in_array( $column, self::KEY_COLS, true ) || '' === $key || $n < 1 || ! $form_id ) {
			return;
		}
		$table = Installer::table( 'field_stats' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table; $column is one of KEY_COLS.
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (form_id, field_id, stat_day, %i) VALUES (%d, %s, %s, %d) ON DUPLICATE KEY UPDATE %i = %i + VALUES(%i)', $table, $column, (int) $form_id, $key, self::today(), (int) $n, $column, $column, $column ) );
	}

	/**
	 * Daily rows of a form between two days (inclusive).
	 *
	 * @param int    $form_id Form id.
	 * @param string $from    Y-m-d.
	 * @param string $to      Y-m-d.
	 * @return array
	 */
	public static function days( $form_id, $from, $to ) {
		global $wpdb;
		$table = Installer::table( 'stats' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT stat_day, views, starts, completes, partials, blocked FROM %i WHERE form_id = %d AND stat_day BETWEEN %s AND %s ORDER BY stat_day', $table, (int) $form_id, $from, $to ), ARRAY_A );
		return $rows ? $rows : array();
	}

	/**
	 * Keyed totals of a form between two days: key => array( reached, abandoned ).
	 *
	 * @param int    $form_id Form id.
	 * @param string $from    Y-m-d.
	 * @param string $to      Y-m-d.
	 * @return array
	 */
	public static function keys( $form_id, $from, $to ) {
		global $wpdb;
		$table = Installer::table( 'field_stats' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT field_id, SUM(reached) AS r, SUM(abandoned) AS a FROM %i WHERE form_id = %d AND stat_day BETWEEN %s AND %s GROUP BY field_id', $table, (int) $form_id, $from, $to ), ARRAY_A );
		$out  = array();
		foreach ( $rows ? $rows : array() as $r ) {
			$out[ $r['field_id'] ] = array( (int) $r['r'], (int) $r['a'] );
		}
		return $out;
	}

	/**
	 * A page address reduced to its path, short enough for a key ('' when it is not on this site).
	 *
	 * @param string $url  Address or path.
	 * @param string $home This site's address.
	 * @return string
	 */
	public static function page_path( $url, $home ) {
		$url = (string) $url;
		if ( '' === $url ) {
			return '';
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( $host && strtolower( $host ) !== strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) ) ) {
			return '';
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$path = '/' . ltrim( preg_replace( '#[^A-Za-z0-9/_\-.~%]#', '', $path ), '/' );
		return substr( $path, 0, self::KEY_LIMIT - 3 );
	}

	/**
	 * Today in the site's time zone.
	 *
	 * @return string
	 */
	private static function today() {
		return current_time( 'Y-m-d' );
	}
}
