<?php
/**
 * Database access for forms.
 *
 * @package Formume
 */

namespace Formume\Forms;

use Formume\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Forms are rows in {prefix}fmu_forms. `config` is the live form; `draft` holds builder changes until Publish.
 * Every save bumps `revision`; a save that starts from an older revision is refused (another tab or person saved first).
 */
final class FormRepository {

	/**
	 * One form as an array, with decoded config/draft, or null.
	 *
	 * @param int $id Form id.
	 * @return array|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$table = Installer::table( 'forms' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table; table name from our prefix.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, (int) $id ), ARRAY_A );
		return $row ? self::decode( $row ) : null;
	}

	/**
	 * A form by slug or numeric id (what the shortcode and block store).
	 *
	 * @param string $ref Slug or id.
	 * @return array|null
	 */
	public static function find_by_ref( $ref ) {
		global $wpdb;
		$ref = trim( (string) $ref );
		if ( ctype_digit( $ref ) ) {
			return self::find( (int) $ref );
		}
		$table = Installer::table( 'forms' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE slug = %s', $table, sanitize_title( $ref ) ), ARRAY_A );
		return $row ? self::decode( $row ) : null;
	}

	/**
	 * All forms except trashed ones (or only trashed ones), newest first, without their config.
	 *
	 * @param bool $trash List the trash instead.
	 * @return array
	 */
	public static function all( $trash = false ) {
		global $wpdb;
		$table = Installer::table( 'forms' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; 1 = only the trash, 0 = everything else.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, title, slug, status, revision, (draft IS NOT NULL) AS has_draft, updated_at FROM %i WHERE (status = %s) = %d ORDER BY updated_at DESC', $table, 'trash', $trash ? 1 : 0 ), ARRAY_A );
		return array_map(
			static function ( $r ) {
				$r['id']        = (int) $r['id'];
				$r['revision']  = (int) $r['revision'];
				$r['has_draft'] = (bool) $r['has_draft'];
				return $r;
			},
			$rows ? $rows : array()
		);
	}

	/**
	 * Creates a draft form. Its config stays empty until the first Publish.
	 *
	 * @param string $title  Title.
	 * @param array  $config Cleaned form JSON (the first draft).
	 * @return int New id, 0 on failure.
	 */
	public static function create( $title, array $config ) {
		global $wpdb;
		$title = '' !== trim( $title ) ? $title : __( 'Untitled form', 'formume' );
		$now   = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- own table.
		$ok = $wpdb->insert(
			Installer::table( 'forms' ),
			array(
				'title'      => $title,
				'slug'       => self::unique_slug( $title ),
				'status'     => 'draft',
				'config'     => wp_json_encode( Schema::blank() ),
				'draft'      => wp_json_encode( $config ),
				'revision'   => 1,
				'author_id'  => get_current_user_id(),
				'created_at' => $now,
				'updated_at' => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Saves builder changes to the draft (and the title). The live form does not change.
	 *
	 * @param int        $id       Form id.
	 * @param int        $revision Revision the builder started from.
	 * @param array|null $config   Cleaned draft, or null to keep it.
	 * @param string     $title    New title, or '' to keep it.
	 * @return string ok | stale | missing
	 */
	public static function save_draft( $id, $revision, $config, $title = '' ) {
		$data = array();
		if ( null !== $config ) {
			$data['draft'] = wp_json_encode( $config );
		}
		if ( '' !== trim( $title ) ) {
			$data['title'] = $title;
		}
		return self::update( $id, $revision, $data );
	}

	/**
	 * Publishes: the draft becomes the live form.
	 *
	 * @param int $id       Form id.
	 * @param int $revision Revision the builder started from.
	 * @return string ok | stale | missing
	 */
	public static function publish( $id, $revision ) {
		$form = self::find( $id );
		if ( ! $form ) {
			return 'missing';
		}
		$data = array( 'status' => 'published' );
		if ( null !== $form['draft'] ) {
			$data['config'] = wp_json_encode( $form['draft'] );
			$data['draft']  = null;
		}
		return self::update( $id, $revision, $data );
	}

	/**
	 * Sets the status (draft, published, trash).
	 *
	 * @param int    $id     Form id.
	 * @param string $status New status.
	 * @return bool
	 */
	public static function set_status( $id, $status ) {
		$form = self::find( $id );
		return $form && 'ok' === self::update( $id, $form['revision'], array( 'status' => $status ) );
	}

	/**
	 * Deletes a form for good.
	 *
	 * @param int $id Form id.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table.
		return (bool) $wpdb->delete( Installer::table( 'forms' ), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/**
	 * Guarded update: only applies when the stored revision is still the one the caller saw.
	 *
	 * @param int   $id       Form id.
	 * @param int   $revision Expected revision.
	 * @param array $data     Columns to set (null = SQL NULL).
	 * @return string ok | stale | missing
	 */
	private static function update( $id, $revision, array $data ) {
		global $wpdb;
		$table  = Installer::table( 'forms' );
		$sets   = array( 'revision = revision + 1', 'updated_at = %s' );
		$values = array( $table, current_time( 'mysql', true ) );
		foreach ( $data as $col => $val ) {
			if ( ! in_array( $col, array( 'title', 'status', 'config', 'draft' ), true ) ) {
				continue;
			}
			$values[] = $col;
			if ( null === $val ) {
				$sets[] = '%i = NULL';
			} else {
				$sets[]   = '%i = %s';
				$values[] = $val;
			}
		}
		$values[] = (int) $id;
		$values[] = (int) $revision;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- own table; column names come from the allow-list above, values are placeholders passed as one array.
		$changed = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET ' . implode( ', ', $sets ) . ' WHERE id = %d AND revision = %d', $values ) );
		if ( $changed ) {
			return 'ok';
		}
		return self::find( $id ) ? 'stale' : 'missing';
	}

	/**
	 * A slug from the title that no other form uses.
	 *
	 * @param string $title Title.
	 * @return string
	 */
	private static function unique_slug( $title ) {
		global $wpdb;
		$table = Installer::table( 'forms' );
		$base  = sanitize_title( $title );
		$base  = '' !== $base ? substr( $base, 0, 80 ) : 'form';
		$slug  = $base;
		for ( $n = 2; $n < 1000; $n++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table.
			if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE slug = %s', $table, $slug ) ) ) {
				return $slug;
			}
			$slug = $base . '-' . $n;
		}
		return $base . '-' . wp_rand( 1000, 999999 );
	}

	/**
	 * Row → array with typed values.
	 *
	 * @param array $row Database row.
	 * @return array
	 */
	private static function decode( array $row ) {
		$config = json_decode( (string) $row['config'], true );
		$draft  = null !== $row['draft'] ? json_decode( (string) $row['draft'], true ) : null;
		return array(
			'id'         => (int) $row['id'],
			'title'      => (string) $row['title'],
			'slug'       => (string) $row['slug'],
			'status'     => (string) $row['status'],
			'config'     => is_array( $config ) ? $config : Schema::blank(),
			'draft'      => is_array( $draft ) ? $draft : null,
			'revision'   => (int) $row['revision'],
			'author_id'  => (int) $row['author_id'],
			'created_at' => (string) $row['created_at'],
			'updated_at' => (string) $row['updated_at'],
		);
	}
}
