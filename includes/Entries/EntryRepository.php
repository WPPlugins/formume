<?php
/**
 * Database access for entries.
 *
 * @package Formume
 */

namespace Formume\Entries;

use Formume\Installer;
use Formume\Uploads\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Entries are rows in {prefix}fmu_entries. No IP address is ever stored.
 */
final class EntryRepository {

	const STATUSES = array( 'new', 'reviewed', 'done', 'partial', 'spam', 'trash' );

	/**
	 * What the inbox's "All" view shows (spam and the trash have their own views).
	 */
	const INBOX = array( 'new', 'reviewed', 'done', 'partial' );

	/**
	 * Saves an entry.
	 *
	 * @param int    $form_id Form id.
	 * @param string $status  Status.
	 * @param array  $data    Field id => answer.
	 * @param array  $meta    Page, referrer, campaign, device, seconds, spam reason.
	 * @return int New id, 0 on failure.
	 */
	public static function insert( $form_id, $status, array $data, array $meta ) {
		global $wpdb;
		$now = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
		$ok = $wpdb->insert(
			Installer::table( 'entries' ),
			array(
				'form_id'     => (int) $form_id,
				'status'      => in_array( $status, self::STATUSES, true ) ? $status : 'new',
				'starred'     => 0,
				'data'        => wp_json_encode( $data ),
				'meta'        => wp_json_encode( $meta ),
				'search_text' => self::search_text( $data ),
				'created_at'  => $now,
				'updated_at'  => $now,
			),
			array( '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Changes an entry. Accepts status, starred, data and meta.
	 *
	 * @param int   $id      Entry id.
	 * @param array $changes Column => value.
	 * @return bool
	 */
	public static function update( $id, array $changes ) {
		global $wpdb;
		$set = array( 'updated_at' => current_time( 'mysql', true ) );
		if ( isset( $changes['status'] ) && in_array( $changes['status'], self::STATUSES, true ) ) {
			$set['status'] = $changes['status'];
		}
		if ( isset( $changes['starred'] ) ) {
			$set['starred'] = $changes['starred'] ? 1 : 0;
		}
		if ( isset( $changes['data'] ) && is_array( $changes['data'] ) ) {
			$set['data']        = wp_json_encode( $changes['data'] );
			$set['search_text'] = self::search_text( $changes['data'] );
		}
		if ( isset( $changes['meta'] ) && is_array( $changes['meta'] ) ) {
			$set['meta'] = wp_json_encode( $changes['meta'] );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return false !== $wpdb->update( Installer::table( 'entries' ), $set, array( 'id' => (int) $id ) );
	}

	/**
	 * One entry, or null.
	 *
	 * @param int $id Entry id.
	 * @return array|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$table = Installer::table( 'entries' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, (int) $id ), ARRAY_A );
		return $row ? self::decode( $row ) : null;
	}

	/**
	 * Entries for the inbox or the export.
	 *
	 * @param array $args form (id, 0 = all), status (all|new|…|starred), search, days (0 = any time), from / to (Y-m-d),
	 *                    limit, offset.
	 * @return array array( rows, total )
	 */
	public static function query( array $args ) {
		global $wpdb;
		$table = Installer::table( 'entries' );
		list( $where, $params ) = self::where( $args );
		$limit  = isset( $args['limit'] ) ? max( 1, min( 5000, (int) $args['limit'] ) ) : 40;
		$offset = isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- own table; $where is built from fixed SQL pieces with placeholders only, values passed as one array.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", array_merge( array( $table ), $params ) ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$where} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", array_merge( array( $table ), $params, array( $limit, $offset ) ) ), ARRAY_A );
		// phpcs:enable
		return array( array_map( array( __CLASS__, 'decode' ), $rows ? $rows : array() ), $total );
	}

	/**
	 * How many entries each status holds (for the inbox's filter buttons), within the form, search and date filters.
	 *
	 * @param array $args Same as query(), status ignored.
	 * @return array status => count, plus all and starred.
	 */
	public static function counts( array $args ) {
		global $wpdb;
		$table         = Installer::table( 'entries' );
		$args['status'] = 'any';
		list( $where, $params ) = self::where( $args );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- own table; fixed SQL pieces.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS n, SUM(starred) AS s FROM %i WHERE {$where} GROUP BY status", array_merge( array( $table ), $params ) ), ARRAY_A );
		$out  = array_fill_keys( self::STATUSES, 0 );
		$out += array(
			'all'     => 0,
			'starred' => 0,
		);
		foreach ( $rows ? $rows : array() as $r ) {
			if ( isset( $out[ $r['status'] ] ) ) {
				$out[ $r['status'] ] = (int) $r['n'];
			}
			if ( in_array( $r['status'], self::INBOX, true ) ) {
				$out['all']     += (int) $r['n'];
				$out['starred'] += (int) $r['s'];
			}
		}
		return $out;
	}

	/**
	 * New (unread) entries on the whole site, for the menu badge.
	 *
	 * @return int
	 */
	public static function new_count() {
		global $wpdb;
		$table = Installer::table( 'entries' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', $table, 'new' ) );
	}

	/**
	 * Entries per form (inbox statuses only), for the forms list.
	 *
	 * @return array form id => count
	 */
	public static function per_form() {
		global $wpdb;
		$table = Installer::table( 'entries' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT form_id, COUNT(*) AS n FROM %i WHERE status IN (%s, %s, %s) GROUP BY form_id', $table, 'new', 'reviewed', 'done' ), ARRAY_A );
		$out  = array();
		foreach ( $rows ? $rows : array() as $r ) {
			$out[ (int) $r['form_id'] ] = (int) $r['n'];
		}
		return $out;
	}

	/**
	 * The partial entry a visitor's browser is filling in (matched by the random key the form made for this visit).
	 *
	 * @param int    $form_id Form id.
	 * @param string $key     Visit key (hex).
	 * @return array|null
	 */
	public static function find_partial( $form_id, $key ) {
		global $wpdb;
		$table = Installer::table( 'entries' );
		$like  = '%' . $wpdb->esc_like( '"pk":"' . $key . '"' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE form_id = %d AND status = %s AND meta LIKE %s LIMIT 1', $table, (int) $form_id, 'partial', $like ), ARRAY_A );
		return $row ? self::decode( $row ) : null;
	}

	/**
	 * Ids of entries older than a number of days, in some statuses (for the daily clean-up).
	 *
	 * @param int|null $form_id  Form id, or null for every form.
	 * @param string[] $statuses Statuses.
	 * @param int      $days     Age in days.
	 * @param string   $column   created_at or updated_at.
	 * @return int[]
	 */
	public static function older_than( $form_id, array $statuses, $days, $column = 'created_at' ) {
		global $wpdb;
		$table    = Installer::table( 'entries' );
		$column   = 'updated_at' === $column ? 'updated_at' : 'created_at';
		$statuses = array_values( array_intersect( $statuses, self::STATUSES ) );
		if ( ! $statuses ) {
			return array();
		}
		$cut    = gmdate( 'Y-m-d H:i:s', time() - (int) $days * DAY_IN_SECONDS );
		$in     = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		$params = array_merge( array( $table ), $statuses, array( $column, $cut ) );
		$form   = '';
		if ( null !== $form_id ) {
			$form     = ' AND form_id = %d';
			$params[] = (int) $form_id;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- own table; one placeholder per status, all values passed as one array.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status IN ({$in}) AND %i < %s{$form} LIMIT 500", $params ) ) );
	}

	/**
	 * Ids of every entry of a form (when the form is deleted for good).
	 *
	 * @param int $form_id Form id.
	 * @return int[]
	 */
	public static function ids_for_form( $form_id ) {
		global $wpdb;
		$table = Installer::table( 'entries' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id = %d', $table, (int) $form_id ) ) );
	}

	/**
	 * Deletes an entry for good, with its notes and its files.
	 *
	 * @param int $id Entry id.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;
		$entry = self::find( $id );
		if ( ! $entry ) {
			return false;
		}
		foreach ( self::file_ids( $entry['data'] ) as $file_id ) {
			Storage::delete( $file_id );
		}
		NoteRepository::delete_for_entry( $entry['id'] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return (bool) $wpdb->delete( Installer::table( 'entries' ), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/**
	 * File ids held in an entry's answers. Works without the form (it may be gone): a file answer is a list of
	 * records that each have a 20-character id, a name and a size.
	 *
	 * @param array $data Answers.
	 * @return string[]
	 */
	public static function file_ids( array $data ) {
		$ids = array();
		foreach ( $data as $v ) {
			if ( ! is_array( $v ) || ! isset( $v[0] ) ) {
				continue;
			}
			foreach ( $v as $r ) {
				if ( is_array( $r ) && isset( $r['id'], $r['name'], $r['size'] ) && preg_match( '/^[a-f0-9]{20}$/', (string) $r['id'] ) ) {
					$ids[] = (string) $r['id'];
				}
			}
		}
		return $ids;
	}

	/**
	 * Lower-case text of every answer, for search (accents and non-Latin scripts kept).
	 *
	 * @param array $data Field id => answer.
	 * @return string
	 */
	public static function search_text( array $data ) {
		$parts = array();
		array_walk_recursive(
			$data,
			static function ( $v, $k ) use ( &$parts ) {
				// File records: search their names, not their random ids.
				if ( is_scalar( $v ) && ! is_bool( $v ) && 'id' !== $k && 'mime' !== $k && 'size' !== $k ) {
					$parts[] = (string) $v;
				}
			}
		);
		$text = implode( ' ', $parts );
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 20000 ) : substr( $text, 0, 20000 );
	}

	/**
	 * WHERE clause and its values for query() and counts().
	 *
	 * @param array $args Filters.
	 * @return array array( sql, params )
	 */
	private static function where( array $args ) {
		global $wpdb;
		// Always one placeholder, so prepare() never runs without one (WordPress warns about that).
		$sql    = array( '1 = %d' );
		$params = array( 1 );
		if ( ! empty( $args['form'] ) ) {
			$sql[]    = 'form_id = %d';
			$params[] = (int) $args['form'];
		}
		$status = isset( $args['status'] ) ? (string) $args['status'] : 'all';
		if ( in_array( $status, self::STATUSES, true ) ) {
			$sql[]    = 'status = %s';
			$params[] = $status;
		} elseif ( 'any' !== $status ) {
			// "all" and "starred" both show the inbox statuses.
			$sql[]  = 'status IN (' . implode( ', ', array_fill( 0, count( self::INBOX ), '%s' ) ) . ')';
			$params = array_merge( $params, self::INBOX );
			if ( 'starred' === $status ) {
				$sql[] = 'starred = 1';
			}
		}
		if ( ! empty( $args['search'] ) ) {
			$term     = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $args['search'], 'UTF-8' ) : strtolower( (string) $args['search'] );
			$sql[]    = 'search_text LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $term ) . '%';
		}
		if ( ! empty( $args['days'] ) ) {
			$sql[]    = 'created_at >= %s';
			$params[] = gmdate( 'Y-m-d H:i:s', time() - (int) $args['days'] * DAY_IN_SECONDS );
		}
		foreach ( array( 'from' => '>=', 'to' => '<' ) as $key => $op ) {
			if ( ! empty( $args[ $key ] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $args[ $key ] ) ) {
				// Dates are the site's own days; stored times are UTC.
				$day      = 'to' === $key ? gmdate( 'Y-m-d', strtotime( $args[ $key ] . ' +1 day' ) ) : $args[ $key ];
				$sql[]    = "created_at {$op} %s";
				$params[] = get_gmt_from_date( $day . ' 00:00:00' );
			}
		}
		return array( implode( ' AND ', $sql ), $params );
	}

	/**
	 * Row with decoded columns.
	 *
	 * @param array $row Database row.
	 * @return array
	 */
	private static function decode( array $row ) {
		$row['id']      = (int) $row['id'];
		$row['form_id'] = (int) $row['form_id'];
		$row['starred'] = (bool) $row['starred'];
		$data           = json_decode( (string) $row['data'], true );
		$meta           = json_decode( (string) $row['meta'], true );
		$row['data']    = is_array( $data ) ? $data : array();
		$row['meta']    = is_array( $meta ) ? $meta : array();
		unset( $row['search_text'] );
		return $row;
	}
}
