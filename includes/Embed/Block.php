<?php
/**
 * The formume/form block.
 *
 * @package Formume
 */

namespace Formume\Embed;

use Formume\Front\Shortcode;

defined( 'ABSPATH' ) || exit;

/**
 * Server-rendered: the page stores the form slug (and popup text), the form is drawn on each view.
 */
final class Block {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Registers the editor script, the form styles (used in the editor preview) and the block.
	 */
	public static function register() {
		$js = FORMUME_DIR . 'assets/block/editor.js';
		wp_register_script(
			'formume-block',
			FORMUME_URL . 'assets/block/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n', 'wp-api-fetch' ),
			file_exists( $js ) ? (string) filemtime( $js ) : FORMUME_VERSION,
			true
		);
		wp_set_script_translations( 'formume-block', 'formume' );
		Shortcode::register_assets();
		register_block_type(
			FORMUME_DIR . 'blocks/form',
			array( 'render_callback' => array( __CLASS__, 'render' ) )
		);
	}

	/**
	 * Front end and editor preview.
	 *
	 * @param array $attributes formId, popup.
	 * @return string
	 */
	public static function render( $attributes ) {
		$html = Shortcode::render(
			array(
				'id'    => isset( $attributes['formId'] ) ? (string) $attributes['formId'] : '',
				'popup' => isset( $attributes['popup'] ) ? (string) $attributes['popup'] : '',
			)
		);
		return '' === $html ? '' : '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shortcode::render escapes its output (wp_kses for HTML from filters); the wrapper attributes come from core.
	}
}
