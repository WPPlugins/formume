<?php
/**
 * Admin menu, the admin app container and its assets.
 *
 * @package Formume
 */

namespace Formume\Admin;

use Formume\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * One top-level menu with a submenu per screen. Every page renders the same React app on the matching screen.
 */
final class Menu {

	/**
	 * Hook suffixes of our pages, to load assets only there.
	 *
	 * @var string[]
	 */
	private $hooks = array();

	/**
	 * Registers the hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_pages' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
	}

	/**
	 * Screen id => [page slug, menu label, capability].
	 *
	 * @return array
	 */
	public static function screens() {
		return array(
			'forms'        => array( 'formume', __( 'Forms', 'formume' ), Installer::CAP_FORMS ),
			'entries'      => array( 'formume-entries', __( 'Entries', 'formume' ), Installer::CAP_ENTRY ),
			'insights'     => array( 'formume-insights', __( 'Insights', 'formume' ), Installer::CAP_ENTRY ),
			'templates'    => array( 'formume-templates', __( 'Templates', 'formume' ), Installer::CAP_FORMS ),
			'integrations' => array( 'formume-integrations', __( 'Integrations', 'formume' ), Installer::CAP_FORMS ),
			'settings'     => array( 'formume-settings', __( 'Settings', 'formume' ), 'manage_options' ),
		);
	}

	/**
	 * Adds the menu and submenus.
	 */
	public function add_pages() {
		$brand         = self::brand();
		$this->hooks[] = add_menu_page(
			$brand['name'],
			$brand['name'],
			Installer::CAP_FORMS,
			'formume',
			array( $this, 'render' ),
			$this->menu_icon(),
			30
		);
		foreach ( self::screens() as $def ) {
			/* translators: 1: screen name, for example Entries, 2: product name. */
			$title         = sprintf( __( '%1$s ‹ %2$s', 'formume' ), $def[1], $brand['name'] );
			$this->hooks[] = add_submenu_page( 'formume', $title, $def[1], $def[2], $def[0], array( $this, 'render' ) );
		}
	}

	/**
	 * Name and links shown in the admin. Add-ons can rename it for agencies (Formume Pro: white label).
	 *
	 * @return array name, hideHelp, hidePro
	 */
	public static function brand() {
		$default = array(
			'name'     => __( 'Formume', 'formume' ),
			'hideHelp' => false,
			'hidePro'  => false,
		);
		/**
		 * Changes how Formume names itself in the admin.
		 *
		 * @param array $brand name (menu and page titles), hideHelp (the Help link), hidePro (the Pro card).
		 */
		$b    = (array) apply_filters( 'formume_brand', $default );
		$name = isset( $b['name'] ) && is_scalar( $b['name'] ) ? trim( wp_strip_all_tags( (string) $b['name'] ) ) : '';
		return array(
			'name'     => '' !== $name ? substr( $name, 0, 40 ) : $default['name'],
			'hideHelp' => ! empty( $b['hideHelp'] ),
			'hidePro'  => ! empty( $b['hidePro'] ),
		);
	}

	/**
	 * The brand mark as a fill-only icon, so WordPress can recolour it for the admin colour scheme.
	 *
	 * @return string
	 */
	private function menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><g fill="#a7aaad"><rect x="2" y="3" width="16" height="3" rx="1.5"/><rect x="2" y="8.5" width="11" height="3" rx="1.5"/><rect x="2" y="14" width="5" height="3" rx="1.5"/><circle cx="14.5" cy="15.5" r="3.8"/></g></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- WordPress menu icons are passed as a base64 data URI.
	}

	/**
	 * Screen for the current admin page.
	 *
	 * @return string
	 */
	public static function current_screen_id() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page routing.
		foreach ( self::screens() as $id => $def ) {
			if ( $def[0] === $page ) {
				return $id;
			}
		}
		return 'forms';
	}

	/**
	 * Admin page: an empty container the React app fills.
	 */
	public function render() {
		$id = self::current_screen_id();
		if ( ! current_user_can( self::screens()[ $id ][2] ) ) {
			return;
		}
		// .wp-header-end keeps other plugins' notices above the app instead of inside it.
		echo '<div class="wrap fmu-wrap"><hr class="wp-header-end"><div id="formume-admin" data-screen="' . esc_attr( $id ) . '"><noscript>' . esc_html__( 'This page needs JavaScript.', 'formume' ) . '</noscript></div></div>';
	}

	/**
	 * Lets the stylesheet give our pages the full content area.
	 *
	 * @param string $classes Space-separated body classes.
	 * @return string
	 */
	public function body_class( $classes ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && in_array( $screen->id, $this->hooks, true ) ) {
			$classes .= ' fmu-screen' . ( self::builder_form_id() || self::is_wizard() ? ' fmu-builder-screen' : '' );
		}
		return $classes;
	}

	/**
	 * The setup wizard (admin.php?page=formume&wizard=1).
	 *
	 * @return bool
	 */
	public static function is_wizard() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page routing.
		return 'formume' === $page && ! empty( $_GET['wizard'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page routing.
	}

	/**
	 * Form open in the full-screen builder (admin.php?page=formume&form=ID), or 0.
	 *
	 * @return int
	 */
	public static function builder_form_id() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page routing.
		$form = isset( $_GET['form'] ) ? absint( wp_unslash( $_GET['form'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page routing.
		return 'formume' === $page ? $form : 0;
	}

	/**
	 * Loads the admin app on our pages only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue( $hook ) {
		if ( ! in_array( $hook, $this->hooks, true ) ) {
			return;
		}
		$asset_file = FORMUME_DIR . 'assets/admin/index.asset.php';
		$asset      = is_readable( $asset_file ) ? require $asset_file : array(
			'dependencies' => array( 'wp-element', 'wp-i18n', 'wp-api-fetch' ),
			'version'      => FORMUME_VERSION,
		);

		wp_enqueue_style( 'formume-fonts', FORMUME_URL . 'assets/fonts/fonts.css', array(), FORMUME_VERSION );
		wp_enqueue_style( 'formume-admin', FORMUME_URL . 'assets/admin/index.css', array( 'formume-fonts' ), $asset['version'] );
		wp_style_add_data( 'formume-admin', 'rtl', 'replace' );
		/**
		 * Scripts that must run before the admin app (add-ons register fields and panels through
		 * window.formumeExtensions, see admin-src/extensions.js).
		 *
		 * @param string[] $deps Script handles.
		 */
		$deps = (array) apply_filters( 'formume_admin_script_deps', $asset['dependencies'] );
		wp_enqueue_script( 'formume-admin', FORMUME_URL . 'assets/admin/index.js', $deps, $asset['version'], true );
		wp_set_script_translations( 'formume-admin', 'formume' );

		$screens = array();
		foreach ( self::screens() as $id => $def ) {
			if ( current_user_can( $def[2] ) ) {
				$screens[] = array(
					'id'    => $id,
					'label' => $def[1],
					'url'   => admin_url( 'admin.php?page=' . $def[0] ),
				);
			}
		}
		$form_id = self::builder_form_id();
		if ( $form_id ) {
			// The builder previews the draft with the real visitor stylesheet (scoped under .fm).
			// filemtime, not the plugin version: CDNs (Hostinger's hcdn) keep a file for 30 days per URL.
			wp_enqueue_media(); // Image choice options can pick from the Media Library.
			$css = FORMUME_DIR . 'assets/form/form.css';
			wp_enqueue_style( 'formume-form', FORMUME_URL . 'assets/form/form.css', array(), file_exists( $css ) ? (string) filemtime( $css ) : FORMUME_VERSION );
			// The visitor script too, but the preview only uses its date and time pickers (enhancePickers):
			// forms are set up on page load, and the preview is drawn later, so nothing can be sent from it.
			\Formume\Front\Shortcode::register_assets();
			wp_enqueue_script( 'formume-form' );
		}
		$user = wp_get_current_user();
		$data = array(
			'screen'   => self::current_screen_id(),
			'screens'  => $screens,
			'formId'   => $form_id,
			'wizard'   => ! $form_id && self::is_wizard() && current_user_can( Installer::CAP_FORMS ),
			'adminEmail' => (string) get_option( 'admin_email' ),
			'formsUrl' => admin_url( 'admin.php?page=formume' ),
			'siteUrl'  => home_url( '/' ),
			'version'  => FORMUME_VERSION,
			'user'     => array( 'name' => $user->display_name ),
			'proUrl'   => 'https://formume.com/pricing/',
			'brand'    => self::brand(),
			'uploadCapMb' => \Formume\Uploads\Service::server_cap_mb(),
			'newCount'    => current_user_can( Installer::CAP_ENTRY ) ? \Formume\Entries\EntryRepository::new_count() : 0,
		);
		if ( 'entries' === $data['screen'] ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only page routing (open a form's entries or one entry).
			$data['entryForm'] = isset( $_GET['form'] ) ? absint( wp_unslash( $_GET['form'] ) ) : 0;
			$data['entryId']   = isset( $_GET['entry'] ) ? absint( wp_unslash( $_GET['entry'] ) ) : 0;
			// phpcs:enable
			// add_query_arg, not wp_nonce_url: that one returns &amp; for HTML, and this goes to JavaScript.
			$data['exportUrl']  = add_query_arg(
				array(
					'action'   => \Formume\Entries\Export::ACTION,
					'_wpnonce' => wp_create_nonce( \Formume\Entries\Export::ACTION ),
				),
				admin_url( 'admin-post.php' )
			);
			$data['entriesUrl'] = admin_url( 'admin.php?page=formume-entries' );
		}
		wp_add_inline_script( 'formume-admin', 'window.formumeAdmin = ' . wp_json_encode( $data ) . ';', 'before' );
	}
}
