<?php
/**
 * Elementor: a "Formume form" widget, only when Elementor is active.
 *
 * @package Formume
 */

namespace Formume\Embed;

defined( 'ABSPATH' ) || exit;

/**
 * The widget class extends Elementor's base class, so its file is loaded only from Elementor's own hook.
 */
final class Elementor {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register' ) );
	}

	/**
	 * Registers the widget.
	 *
	 * @param object $widgets Elementor widgets manager.
	 */
	public static function register( $widgets ) {
		require_once __DIR__ . '/ElementorWidget.php';
		$widgets->register( new ElementorWidget() );
	}
}
