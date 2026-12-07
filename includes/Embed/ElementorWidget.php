<?php
/**
 * The Formume form widget for Elementor (loaded only by Elementor's widget hook).
 *
 * @package Formume
 */

namespace Formume\Embed;

use Formume\Forms\FormRepository;
use Formume\Front\Shortcode;

defined( 'ABSPATH' ) || exit;

/**
 * Pick a form, optionally show it as a popup. The form is drawn by Formume itself, so it looks the same everywhere.
 */
class ElementorWidget extends \Elementor\Widget_Base {

	/**
	 * Widget id.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'formume-form';
	}

	/**
	 * Widget title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Formume form', 'formume' );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-form-horizontal';
	}

	/**
	 * Panel categories.
	 *
	 * @return string[]
	 */
	public function get_categories() {
		return array( 'general' );
	}

	/**
	 * Search words.
	 *
	 * @return string[]
	 */
	public function get_keywords() {
		return array( 'form', 'formume', 'contact', 'quote', 'popup' );
	}

	/**
	 * Controls.
	 */
	protected function register_controls() {
		$options = array( '' => __( 'Choose a form', 'formume' ) );
		foreach ( FormRepository::all() as $f ) {
			$options[ $f['slug'] ] = $f['title'] . ( 'published' === $f['status'] ? '' : ' (' . __( 'draft', 'formume' ) . ')' );
		}
		$this->start_controls_section( 'formume', array( 'label' => __( 'Form', 'formume' ) ) );
		$this->add_control(
			'form',
			array(
				'label'   => __( 'Form', 'formume' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'options' => $options,
				'default' => '',
			)
		);
		$this->add_control(
			'popup',
			array(
				'label'       => __( 'Open in a popup with this button', 'formume' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'description' => __( 'Leave empty to show the form on the page. Type "link" for no button: any link to #formume-popup-<slug> opens it.', 'formume' ),
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Output.
	 */
	protected function render() {
		$s = $this->get_settings_for_display();
		if ( empty( $s['form'] ) ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<p class="fm-admin-note">' . esc_html__( 'Pick a form in the widget settings.', 'formume' ) . '</p>';
			}
			return;
		}
		$html = Shortcode::render(
			array(
				'id'    => sanitize_title( (string) $s['form'] ),
				'popup' => isset( $s['popup'] ) ? sanitize_text_field( (string) $s['popup'] ) : '',
			)
		);
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Formume's renderer escapes every part of the form itself.
	}
}
