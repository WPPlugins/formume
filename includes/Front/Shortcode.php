<?php
/**
 * [formume id="slug"] and the visitor assets (loaded only where a form is shown).
 *
 * @package Formume
 */

namespace Formume\Front;

use Formume\Forms\FormRepository;
use Formume\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode and assets.
 */
final class Shortcode {

	/**
	 * Hooks.
	 */
	public static function register() {
		add_shortcode( 'formume', array( __CLASS__, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
	}

	/**
	 * Registers the visitor CSS and JS; they are enqueued only when a form renders.
	 */
	public static function register_assets() {
		$css = FORMUME_DIR . 'assets/form/form.css';
		$js  = FORMUME_DIR . 'assets/form/form.js';
		wp_register_style( 'formume-form', FORMUME_URL . 'assets/form/form.css', array(), file_exists( $css ) ? (string) filemtime( $css ) : FORMUME_VERSION );
		wp_style_add_data( 'formume-form', 'rtl', 'replace' ); // form-rtl.css for Arabic, Hebrew, Persian and other RTL sites.
		wp_register_script(
			'formume-form',
			FORMUME_URL . 'assets/form/form.js',
			array(),
			file_exists( $js ) ? (string) filemtime( $js ) : FORMUME_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'formume-form',
			'formumeForm',
			array(
				'required' => __( 'Fill in this field.', 'formume' ),
				'email'    => __( 'Add a full email address, like name@example.com.', 'formume' ),
				'choose'   => __( 'Choose one of the options.', 'formume' ),
				'consent'  => __( 'Tick the box to continue.', 'formume' ),
				'fix'      => __( 'Some answers need a fix:', 'formume' ),
				'network'  => __( 'Your answers could not be sent. Check your connection and try again.', 'formume' ),
				'sending'  => __( 'Sending…', 'formume' ),
				/* translators: 1: step number, 2: number of steps. */
				'stepOf'   => __( 'Step %1$d of %2$d', 'formume' ),
				'file'     => __( 'Add a file.', 'formume' ),
				'fileType' => __( 'This type of file is not accepted here. Use one of the types shown in the upload box.', 'formume' ),
				/* translators: %d: megabytes. */
				'fileBig'  => __( 'This file is too large. Choose one under %d MB.', 'formume' ),
				/* translators: %d: number of files. */
				'fileMany' => __( 'You can add up to %d files. Remove one first.', 'formume' ),
				'fileBlocked'    => __( 'This file was refused for safety. Choose a different file.', 'formume' ),
				'uploading'      => __( 'Wait until the files finish uploading.', 'formume' ),
				'uploadingShort' => __( 'uploading…', 'formume' ),
				'uploaded'       => __( 'uploaded', 'formume' ),
				/* translators: %s: file name. */
				'remove'   => __( 'Remove %s', 'formume' ),
				'captcha'  => __( 'Complete the check above the send button, then send again.', 'formume' ),
				'saving'   => __( 'Saving…', 'formume' ),
				'saved'    => __( 'Your answers are saved. Use this link to finish the form within 30 days:', 'formume' ),
				/* translators: %s: email address. */
				'mailed'   => __( 'We also sent the link to %s.', 'formume' ),
				'copy'     => __( 'Copy link', 'formume' ),
				'copied'   => __( 'Copied', 'formume' ),
				'resumed'  => __( 'Welcome back: your saved answers are filled in. Files need to be added again.', 'formume' ),
				'chooseDate' => __( 'Choose a date', 'formume' ),
				'chooseTime' => __( 'Choose a time', 'formume' ),
				'prevMonth'  => __( 'Previous month', 'formume' ),
				'nextMonth'  => __( 'Next month', 'formume' ),
				'today'      => __( 'Today', 'formume' ),
				'clear'      => __( 'Clear', 'formume' ),
			)
		);
	}

	/**
	 * Shortcode output.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'    => '',
				'popup' => '',
			),
			$atts,
			'formume'
		);
		$form = FormRepository::find_by_ref( (string) $atts['id'] );
		if ( ! $form || 'published' !== $form['status'] ) {
			// Only people who manage forms see why nothing shows.
			return current_user_can( Installer::CAP_FORMS ) ? '<p class="fm-admin-note">' . esc_html__( 'Formume: this form is not published yet, so visitors do not see it.', 'formume' ) . '</p>' : '';
		}
		if ( ! wp_style_is( 'formume-form', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'formume-form' );
		wp_enqueue_script( 'formume-form' );
		// The provider script only on pages whose form uses that check (see readme: External services).
		$captcha = \Formume\Spam\Captcha::active( $form['config'] );
		if ( '' !== $captcha ) {
			wp_enqueue_script( 'formume-captcha-' . $captcha, \Formume\Spam\Captcha::script( $captcha ), array(), null, array( 'strategy' => 'defer', 'in_footer' => true ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the provider serves its own current version.
		}
		/**
		 * A form is about to be shown on this page: add-ons enqueue their own visitor assets here.
		 *
		 * @param array $form Form.
		 */
		do_action( 'formume_form_assets', $form );
		/**
		 * Replaces the whole form, e.g. with a "this form is closed" message (Formume Pro: schedule, entry limits).
		 *
		 * @param string $html '' to show the form.
		 * @param array  $form Form.
		 */
		$closed = Renderer::kses( (string) apply_filters( 'formume_pre_render_form', '', $form ) );
		$html   = '' !== $closed ? $closed : Renderer::form( $form );
		return '' === trim( (string) $atts['popup'] ) ? $html : self::popup( $form, $html, (string) $atts['popup'] );
	}

	/**
	 * The form in a popup (a native dialog: focus stays inside, Esc closes). It opens from its own button and from any
	 * link to #formume-popup-<slug> on the page. popup="link" draws no button (links only). Pure apart from escaping.
	 *
	 * @param array  $form  Form.
	 * @param string $html  Rendered form.
	 * @param string $label Button text, or "link".
	 * @return string
	 */
	public static function popup( array $form, $html, $label ) {
		$slug   = sanitize_title( $form['slug'] );
		$button = 'link' === $label ? '' : '<button type="button" class="fm-launch" data-formume-popup="' . esc_attr( $slug ) . '" aria-haspopup="dialog">' . esc_html( $label ) . '</button>';
		return $button . '<dialog class="fm-popup" id="formume-popup-' . esc_attr( $slug ) . '" aria-label="' . esc_attr( $form['title'] ) . '">'
			. '<button type="button" class="fm-popup-x" aria-label="' . esc_attr__( 'Close', 'formume' ) . '">&times;</button>' . $html . '</dialog>';
	}
}
