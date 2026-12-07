<?php
/**
 * Private notes on an entry, only seen by people who can read entries.
 *
 * @package Formume
 */

namespace Formume\Entries;

use Formume\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Rows in {prefix}fmu_notes.
 */
final class NoteRepository {

	/**
	 * Adds a note.
	 *
	 * @param int    $entry_id Entry id.
	 * @param int    $user_id  Author.
	 * @param string $note     Text (already cleaned).
	 * @return int New id, 0 on failure.
	 */
	public static function add( $entry_id, $user_id, $note ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
		$ok = $wpdb->insert(
			Installer::table( 'notes' ),
			array(
				'entry_id'   => (int) $entry_id,
				'user_id'    => (int) $user_id,
				'note'       => $note,
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%s', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Notes of an entry, oldest first.
	 *
	 * @param int $entry_id Entry id.
	 * @return array
	 */
	public static function for_entry( $entry_id ) {
		global $wpdb;
		$table = Installer::table( 'notes' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE entry_id = %d ORDER BY created_at ASC, id ASC', $table, (int) $entry_id ), ARRAY_A );
		return $rows ? $rows : array();
	}

	/**
	 * One note, or null.
	 *
	 * @param int $id Note id.
	 * @return array|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$table = Installer::table( 'notes' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, (int) $id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Deletes one note.
	 *
	 * @param int $id Note id.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return (bool) $wpdb->delete( Installer::table( 'notes' ), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/**
	 * Deletes every note of an entry.
	 *
	 * @param int $entry_id Entry id.
	 */
	public static function delete_for_entry( $entry_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		$wpdb->delete( Installer::table( 'notes' ), array( 'entry_id' => (int) $entry_id ), array( '%d' ) );
	}
}
