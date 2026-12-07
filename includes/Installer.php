<?php
/**
 * Activation, upgrades, tables and capabilities.
 *
 * @package Formume
 */

namespace Formume;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the tables, the stored schema version and the Formume capabilities in place.
 */
final class Installer {

	const DB_VERSION = 3;
	const OPTION     = 'formume_db_version';
	const CAP_FORMS  = 'formume_manage_forms';
	const CAP_ENTRY  = 'formume_read_entries';
	const TABLES     = array( 'forms', 'entries', 'notes', 'stats', 'field_stats', 'mail_log' );

	/**
	 * Activation hook.
	 *
	 * @param bool $network_wide Activated for the whole network (multisite).
	 */
	public static function activate( $network_wide = false ) {
		// Network-activated on a multisite: set up every site now (new sites are set up on their first load).
		if ( $network_wide && function_exists( 'is_multisite' ) && is_multisite() ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 1000,
				)
			) as $site_id ) {
				switch_to_blog( $site_id );
				self::install();
				restore_current_blog();
			}
			return;
		}
		self::install();
	}

	/**
	 * Runs the installer when the stored version is behind (plugin updates do not fire the activation hook).
	 */
	public static function maybe_upgrade() {
		if ( (int) get_option( self::OPTION, 0 ) < self::DB_VERSION ) {
			// After a failed try, wait an hour instead of trying on every page load.
			if ( ! get_transient( 'formume_db_retry' ) ) {
				self::install();
			}
			add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		}
	}

	/**
	 * Tells the site's admins which tables the database did not create.
	 */
	public static function notice() {
		if ( (int) get_option( self::OPTION, 0 ) >= self::DB_VERSION || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$missing = self::missing_tables();
		if ( $missing ) {
			/* translators: %s: table names. */
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Formume:', 'formume' ) . '</strong> ' . esc_html( sprintf( __( 'The database did not create these tables: %s. Ask your host whether the database user may create tables. Formume tries again every hour.', 'formume' ), implode( ', ', $missing ) ) ) . '</p></div>';
		}
	}

	/**
	 * Formume tables that do not exist.
	 *
	 * @return string[] Full table names.
	 */
	private static function missing_tables() {
		global $wpdb;
		$want  = array_map( array( __CLASS__, 'table' ), self::TABLES );
		$found = array();
		foreach ( $want as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- checks our own tables.
			$found[] = (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		}
		return self::absent( $want, $found );
	}

	/**
	 * Names that are not in the found list. Some servers store table names in lower case, so case is ignored. Pure.
	 *
	 * @param string[] $want  Names needed.
	 * @param string[] $found Names the database returned.
	 * @return string[]
	 */
	public static function absent( array $want, array $found ) {
		$found = array_map( 'strtolower', $found );
		return array_values(
			array_filter(
				$want,
				static function ( $name ) use ( $found ) {
					return ! in_array( strtolower( $name ), $found, true );
				}
			)
		);
	}

	/**
	 * Full table name.
	 *
	 * @param string $name Short name, for example "forms".
	 * @return string
	 */
	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'fmu_' . $name;
	}

	/**
	 * Creates or updates everything Formume stores. Safe to run more than once.
	 */
	private static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		foreach ( self::sql( $wpdb->prefix, $wpdb->get_charset_collate() ) as $sql ) {
			dbDelta( $sql );
		}
		self::schedule();
		// The version is saved only when every table really exists.
		if ( self::missing_tables() ) {
			set_transient( 'formume_db_retry', 1, HOUR_IN_SECONDS );
			return;
		}
		delete_transient( 'formume_db_retry' );
		update_option( self::OPTION, self::DB_VERSION, false );
	}

	/**
	 * The daily clean-up (pending uploads nobody sent; later spam and retention).
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( 'formume_daily_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'formume_daily_cleanup' );
		}
	}

	/**
	 * Deactivation: stop the daily job.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'formume_daily_cleanup' );
	}

	/**
	 * CREATE TABLE statements in dbDelta's format (two spaces after PRIMARY KEY, one column per line).
	 * Column names avoid MySQL reserved words (a reserved name makes dbDelta fail silently).
	 *
	 * @param string $prefix  Table prefix.
	 * @param string $collate Charset and collation clause.
	 * @return string[]
	 */
	public static function sql( $prefix, $collate ) {
		$p = $prefix . 'fmu_';
		return array(
			"CREATE TABLE {$p}forms (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  title varchar(190) NOT NULL DEFAULT '',
  slug varchar(100) NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'draft',
  config longtext NOT NULL,
  draft longtext NULL,
  revision int(10) unsigned NOT NULL DEFAULT 1,
  author_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY slug (slug),
  KEY status (status)
) {$collate};",
			"CREATE TABLE {$p}entries (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'new',
  starred tinyint(1) unsigned NOT NULL DEFAULT 0,
  data longtext NOT NULL,
  meta longtext NOT NULL,
  search_text text NOT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY form_status (form_id,status,created_at),
  KEY created_at (created_at)
) {$collate};",
			"CREATE TABLE {$p}notes (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  entry_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  note text NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY entry_id (entry_id)
) {$collate};",
			"CREATE TABLE {$p}stats (
  form_id bigint(20) unsigned NOT NULL,
  stat_day date NOT NULL,
  views int(10) unsigned NOT NULL DEFAULT 0,
  starts int(10) unsigned NOT NULL DEFAULT 0,
  completes int(10) unsigned NOT NULL DEFAULT 0,
  partials int(10) unsigned NOT NULL DEFAULT 0,
  blocked int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (form_id,stat_day)
) {$collate};",
			"CREATE TABLE {$p}field_stats (
  form_id bigint(20) unsigned NOT NULL,
  field_id varchar(64) NOT NULL,
  stat_day date NOT NULL,
  reached int(10) unsigned NOT NULL DEFAULT 0,
  abandoned int(10) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (form_id,field_id,stat_day)
) {$collate};",
			"CREATE TABLE {$p}mail_log (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id bigint(20) unsigned NOT NULL DEFAULT 0,
  entry_id bigint(20) unsigned NOT NULL DEFAULT 0,
  recipient varchar(255) NOT NULL DEFAULT '',
  subject varchar(255) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'sent',
  error_text text NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY created_at (created_at)
) {$collate};",
		);
	}

	/**
	 * People who can manage the site can always use Formume, so nobody is locked out
	 * (Team access in Settings adds other roles later).
	 *
	 * @param array  $allcaps Capabilities of the user.
	 * @param array  $caps    Capabilities asked for (unused).
	 * @param array  $args    Arguments (unused).
	 * @param object $user    The user.
	 * @return array
	 */
	public static function grant_caps( $allcaps, $caps = array(), $args = array(), $user = null ) {
		if ( ! empty( $allcaps['manage_options'] ) ) {
			$allcaps[ self::CAP_FORMS ] = true;
			$allcaps[ self::CAP_ENTRY ] = true;
			return $allcaps;
		}
		// Team access (Settings): other roles get what the site manager switched on for them.
		$roles = is_object( $user ) && isset( $user->roles ) ? (array) $user->roles : array();
		if ( $roles && class_exists( Settings::class ) && function_exists( 'get_option' ) ) {
			$team = Settings::get( 'team' );
			foreach ( $roles as $role ) {
				if ( ! empty( $team[ $role ]['forms'] ) ) {
					$allcaps[ self::CAP_FORMS ] = true;
				}
				if ( ! empty( $team[ $role ]['entries'] ) ) {
					$allcaps[ self::CAP_ENTRY ] = true;
				}
			}
		}
		return $allcaps;
	}
}
