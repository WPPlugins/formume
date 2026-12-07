<?php
/**
 * Plugin boot.
 *
 * @package Formume
 */

namespace Formume;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the services together. Services are added step by step (see BUILD.md).
 */
final class Plugin {

	/**
	 * Whether boot() already ran.
	 *
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * Boot once, on plugins_loaded.
	 */
	public static function boot() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Installer::maybe_upgrade();
		add_filter( 'user_has_cap', array( Installer::class, 'grant_caps' ), 10, 4 );

		Front\Shortcode::register();
		Embed\Block::init();
		Embed\Elementor::init();
		Uploads\Download::init();
		Entries\Export::init();
		Mail\Mailer::init();
		Marketing\Lists::init();
		Marketing\Webhook::init();
		add_action( 'formume_daily_cleanup', array( Uploads\Service::class, 'cleanup' ) );
		add_action( 'formume_daily_cleanup', array( Entries\Cleanup::class, 'run' ) );
		add_action( 'rest_api_init', array( Rest\FormsController::class, 'register' ) );
		add_action( 'rest_api_init', array( Rest\VisitorController::class, 'register' ) );
		add_action( 'rest_api_init', array( Rest\EntriesController::class, 'register' ) );
		add_action( 'rest_api_init', array( Rest\SettingsController::class, 'register' ) );
		add_action( 'rest_api_init', array( Rest\InsightsController::class, 'register' ) );
		add_action( 'rest_api_init', array( Rest\LibraryController::class, 'register' ) );

		if ( is_admin() ) {
			( new Admin\Menu() )->register();
		}

		/**
		 * Fires when Formume has booted. Formume Pro and other add-ons hook in here.
		 */
		do_action( 'formume_loaded' );
	}
}
