<?php
/**
 * Turns a form's JSON into accessible HTML (the look of the approved mockup, class prefix fm-).
 *
 * @package Formume
 */

namespace Formume\Front;

use Formume\Fields\Countries;
use Formume\Fields\Types;
use Formume\Rules\Evaluator;
use Formume\Uploads\Policy;
use Formume\Uploads\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Real labels, fieldsets for groups, help and error text tied to inputs with aria-describedby.
 */
final class Renderer {

	/**
	 * Render count on this page, so the same form can appear twice with unique ids.
	 *
	 * @var int
	 */
	private static $count = 0;

	/**
	 * Escapes form HTML that comes from a filter (add-on fields, a closed form, a payment page): only the tags and
	 * attributes a Formume form uses are kept.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function kses( $html ) {
		return '' === (string) $html ? '' : wp_kses( (string) $html, self::allowed_html() );
	}

	/**
	 * Tags and attributes of a Formume form, for wp_kses().
	 *
	 * @return array
	 */
	public static function allowed_html() {
		$common = array_fill_keys( array( 'class', 'id', 'hidden', 'role', 'tabindex', 'title', 'style', 'aria-label', 'aria-labelledby', 'aria-describedby', 'aria-hidden', 'aria-live', 'aria-required', 'aria-invalid', 'aria-expanded', 'aria-controls', 'aria-current', 'aria-checked', 'aria-selected', 'aria-valuemin', 'aria-valuemax', 'aria-valuenow', 'aria-valuetext', 'aria-haspopup', 'aria-modal', 'aria-pressed', 'aria-disabled', 'data-*' ), true );
		$tags   = array(
			'a'        => array( 'href', 'target', 'rel' ),
			'b'        => array(),
			'br'       => array(),
			'button'   => array( 'type', 'name', 'value', 'disabled' ),
			'circle'   => array( 'cx', 'cy', 'r', 'fill', 'stroke', 'stroke-width' ),
			'dialog'   => array( 'open' ),
			'div'      => array(),
			'em'       => array(),
			'fieldset' => array( 'disabled' ),
			'form'     => array( 'action', 'method', 'novalidate', 'autocomplete', 'name' ),
			'h2'       => array(),
			'h3'       => array(),
			'h4'       => array(),
			'hr'       => array(),
			'i'        => array(),
			'img'      => array( 'src', 'alt', 'width', 'height', 'loading', 'decoding' ),
			'input'    => array( 'type', 'name', 'value', 'checked', 'disabled', 'readonly', 'required', 'placeholder', 'min', 'max', 'step', 'minlength', 'maxlength', 'pattern', 'accept', 'multiple', 'autocomplete', 'inputmode', 'size', 'list', 'form' ),
			'label'    => array( 'for' ),
			'legend'   => array(),
			'li'       => array( 'draggable', 'value' ),
			'noscript' => array(),
			'ol'       => array( 'start' ),
			'optgroup' => array( 'label', 'disabled' ),
			'option'   => array( 'value', 'selected', 'disabled', 'label' ),
			'output'   => array( 'for', 'name' ),
			'p'        => array(),
			'path'     => array( 'd', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin' ),
			'select'   => array( 'name', 'required', 'multiple', 'disabled', 'size', 'autocomplete' ),
			'small'    => array(),
			'span'     => array(),
			'strong'   => array(),
			'svg'      => array( 'viewbox', 'width', 'height', 'fill', 'xmlns', 'focusable' ),
			'table'    => array(),
			'tbody'    => array(),
			'td'       => array( 'colspan', 'rowspan' ),
			'template' => array(),
			'textarea' => array( 'name', 'rows', 'cols', 'required', 'placeholder', 'disabled', 'readonly', 'minlength', 'maxlength', 'autocomplete' ),
			'th'       => array( 'scope', 'colspan', 'rowspan' ),
			'thead'    => array(),
			'tr'       => array(),
			'u'        => array(),
			'ul'       => array(),
		);
		$out = array();
		foreach ( $tags as $tag => $attrs ) {
			$out[ $tag ] = $common + array_fill_keys( $attrs, true );
		}
		/**
		 * Changes the tags and attributes allowed in form HTML that add-ons give through Formume's filters.
		 *
		 * @param array $out Allowed HTML for wp_kses().
		 */
		return (array) apply_filters( 'formume_allowed_form_html', $out );
	}

	/**
	 * The whole form.
	 *
	 * @param array $form Published form from FormRepository.
	 * @return string
	 */
	public static function form( array $form ) {
		++self::$count;
		$uid    = 'fm' . (int) $form['id'] . '-' . self::$count;
		$config = $form['config'];
		$d      = $config['design'];
		$style  = '--fm-radius:' . (int) $d['radius'] . 'px;';
		if ( '' !== $d['accent'] ) {
			// Button text stays readable whatever accent is picked (white or near-black, by contrast).
			$style .= '--fm-accent:' . $d['accent'] . ';--fm-accent-tx:' . Design::text_on( $d['accent'] ) . ';';
		}
		$classes = array( 'fm', 'fm-' . $d['spacing'], 'fm-theme-' . $d['theme'] );
		if ( $d['fullButton'] ) {
			$classes[] = 'fm-full';
		}
		if ( ! $d['themeFont'] ) {
			$classes[] = 'fm-ownfont';
		}

		// Smart rules: the first view already hides what the starting values hide (the browser takes over from there).
		$rules  = '';
		$hidden = array(
			'fields' => array(),
			'submit' => false,
		);
		if ( ! empty( $config['rules'] ) ) {
			$start = array();
			foreach ( $config['fields'] as $f ) {
				if ( isset( $f['default'] ) && '' !== $f['default'] ) {
					$start[ $f['id'] ] = $f['default'];
				}
			}
			$hidden = Evaluator::hidden( $config, $start );
			$rules  = wp_json_encode(
				array(
					'rules'  => $config['rules'],
					'steps'  => array_column( $config['steps'], 'id' ),
					'fields' => array_map(
						static function ( $f ) {
							return array(
								'id'   => $f['id'],
								'step' => $f['step'],
							);
						},
						$config['fields']
					),
				)
			);
		}

		$html  = '<form class="' . esc_attr( implode( ' ', $classes ) ) . '" style="' . esc_attr( $style ) . '" id="' . esc_attr( $uid ) . '"';
		$html .= ' data-fm="' . (int) $form['id'] . '" data-endpoint="' . esc_url( rest_url( 'formume/v1/' ) ) . '" novalidate';
		$html .= '' !== $rules ? ' data-rules="' . esc_attr( $rules ) . '"' : '';
		$html .= ! empty( $config['options']['partials'] ) ? ' data-partials' : '';
		// Insights counting; people who manage forms are not counted (their own testing would skew the numbers).
		$html .= ! empty( $form['id'] ) && ! ( function_exists( 'current_user_can' ) && current_user_can( \Formume\Installer::CAP_FORMS ) ) ? ' data-track' : '';
		// GA4 / Meta Pixel events on send, only when those tags are already on the site (Settings → Integrations).
		$html     .= ! empty( $form['id'] ) && \Formume\Settings::get( 'marketing' )['events'] ? ' data-events' : '';
		$recaptcha = \Formume\Spam\Captcha::active( $config );
		$html     .= 'recaptcha' === $recaptcha ? ' data-recaptcha="' . esc_attr( \Formume\Spam\Captcha::site_key( 'recaptcha' ) ) . '"' : '';
		$html .= ' aria-label="' . esc_attr( $form['title'] ) . '">';
		if ( function_exists( 'current_user_can' ) && current_user_can( \Formume\Installer::CAP_FORMS ) && \Formume\Settings::get( 'testMode' ) ) {
			// Only people who manage forms see this; visitors never do.
			$html .= '<p class="fm-admin-note fm-test-note">' . esc_html__( 'Test mode is on: answers sent here are checked but not saved, and no emails are sent. Turn it off in Formume → Settings → Emails.', 'formume' ) . '</p>';
		}
		$html .= '<div class="fm-sum" role="alert" tabindex="-1" hidden></div>';
		$html .= '<div class="fm-hp" aria-hidden="true"><label for="' . esc_attr( $uid ) . '-hp">' . esc_html__( 'Leave this field empty', 'formume' ) . '</label><input type="text" id="' . esc_attr( $uid ) . '-hp" name="fm_hp" tabindex="-1" autocomplete="off"></div>';
		$steps = $config['steps'];
		$multi = count( $steps ) > 1;
		if ( $multi && 'none' !== $config['options']['progress'] ) {
			// Filled in by the script; without JavaScript every step shows as one long form and this stays hidden.
			$html .= '<div class="fm-prog fm-prog-' . esc_attr( $config['options']['progress'] ) . '" aria-hidden="true" hidden><div class="fm-prog-top"><b class="fm-prog-title"></b><span class="fm-prog-count"></span></div><div class="fm-bar"><i></i></div></div>';
		}
		foreach ( $steps as $n => $s ) {
			$fields = array_filter(
				$config['fields'],
				static function ( $f ) use ( $s ) {
					return $f['step'] === $s['id'];
				}
			);
			if ( $multi ) {
				$title = '' !== $s['title'] ? $s['title'] : sprintf( /* translators: %d: step number. */ __( 'Step %d', 'formume' ), $n + 1 );
				$html .= '<fieldset class="fm-step" data-sid="' . esc_attr( $s['id'] ) . '"' . ( in_array( $s['id'], isset( $hidden['steps'] ) ? $hidden['steps'] : array(), true ) ? ' hidden' : '' ) . '>';
				$html .= '<legend class="fm-step-title" tabindex="-1">' . esc_html( $title ) . '</legend>';
			}
			$html .= '<div class="fm-grid">';
			foreach ( $fields as $f ) {
				$html .= self::field( $f, $uid, in_array( $f['id'], $hidden['fields'], true ) );
			}
			$html .= '</div>';
			$html .= $multi ? '</fieldset>' : '';
		}
		$captcha = \Formume\Spam\Captcha::active( $config );
		if ( '' !== $captcha && 'recaptcha' !== $captcha ) {
			// Turnstile / hCaptcha draw their box here; reCAPTCHA v3 has no box (it runs on Send).
			$html .= '<div class="fm-captcha" data-kind="' . esc_attr( $captcha ) . '" data-sitekey="' . esc_attr( \Formume\Spam\Captcha::site_key( $captcha ) ) . '"></div>';
		}
		$html .= '<div class="fm-actions">';
		if ( $multi ) {
			$html .= '<button type="button" class="fm-btn fm-ghost fm-back" hidden>' . esc_html( $config['options']['backLabel'] ) . '</button>';
			$html .= '<button type="button" class="fm-btn fm-next" hidden>' . esc_html( $config['options']['nextLabel'] ) . '</button>';
		}
		$html .= '<button type="submit" class="fm-btn fm-send"' . ( $hidden['submit'] ? ' hidden' : '' ) . '>' . esc_html( $config['options']['submitLabel'] ) . '</button>';
		$html .= '</div>';
		if ( ! empty( $config['options']['saveResume'] ) ) {
			// Shown by the script (it needs JavaScript to work).
			$html .= '<p class="fm-later-row" hidden><button type="button" class="fm-later">' . esc_html__( 'Save and finish later', 'formume' ) . '</button></p>';
		}
		$html .= '<p class="fm-live fm-sr" aria-live="polite"></p>';
		$html .= '<noscript><p class="fm-h">' . esc_html__( 'Please turn on JavaScript in your browser to send this form.', 'formume' ) . '</p></noscript>';
		$html .= '</form>';
		return $html;
	}

	/**
	 * One field, wrapped in its grid cell.
	 *
	 * @param array  $f      Field.
	 * @param string $uid    Form instance id.
	 * @param bool   $hidden Hidden by a smart rule at first view.
	 * @return string
	 */
	public static function field( array $f, $uid, $hidden = false ) {
		$kind = Types::kind( $f['type'] );
		if ( '' === $kind ) {
			return '';
		}
		if ( ! isset( Types::FREE[ $f['type'] ] ) && function_exists( 'apply_filters' ) ) {
			/**
			 * HTML of an add-on field type ('' = draw it like a built-in field of the same kind).
			 *
			 * @param string $html   ''.
			 * @param array  $f      Field.
			 * @param string $uid    Form instance id (prefix for element ids).
			 * @param bool   $hidden Hidden by a smart rule at first view.
			 */
			$own = self::kses( (string) apply_filters( 'formume_render_field', '', $f, $uid, $hidden ) );
			if ( '' !== $own ) {
				return $own;
			}
		}
		$id    = $uid . '-' . $f['id'];
		$class = 'fm-f fm-c' . (int) $f['cols'] . ( ! empty( $f['mobileHalf'] ) ? ' fm-mhalf' : '' ) . ' fm-t-' . $f['type'] . ( ! empty( $f['cssClass'] ) ? ' ' . $f['cssClass'] : '' );
		$wrap  = '<div class="' . esc_attr( $class ) . '" data-fid="' . esc_attr( $f['id'] ) . '" data-type="' . esc_attr( $f['type'] ) . '" data-step="' . esc_attr( $f['step'] ) . '"' . ( $hidden ? ' hidden' : '' );
		if ( in_array( $f['type'], array( 'slider', 'color' ), true ) && '' !== $f['default'] ) {
			$wrap .= ' data-touched'; // A starting value set in the builder counts as an answer.
		}

		if ( 'layout' === $kind ) {
			return $wrap . '>' . self::layout( $f ) . '</div>';
		}
		if ( 'hidden' === $f['type'] ) {
			return '<input type="hidden" name="' . esc_attr( $f['id'] ) . '" value="' . esc_attr( $f['default'] ) . '" data-fid="' . esc_attr( $f['id'] ) . '" data-type="hidden" data-step="' . esc_attr( $f['step'] ) . '" data-source="' . esc_attr( $f['source'] ) . '" data-key="' . esc_attr( $f['key'] ) . '"' . ( $hidden ? ' disabled' : '' ) . '>';
		}

		$req  = ! empty( $f['required'] );
		$star = $req ? ' <span class="fm-req" aria-hidden="true">*</span>' : '';
		$help = '' !== $f['help'] ? '<span class="fm-h" id="' . esc_attr( $id ) . '-h">' . esc_html( $f['help'] ) . '</span>' : '';

		if ( 'calc' === $kind ) {
			// The browser keeps the result up to date; the server works it out again on send.
			$wrap .= ' data-formula="' . esc_attr( $f['formula'] ) . '" data-decimals="' . (int) $f['decimals'] . '" data-prefix="' . esc_attr( $f['prefix'] ) . '" data-suffix="' . esc_attr( $f['suffix'] ) . '"';
			$zero  = \Formume\Fields\Calc::display( $f, 0 );
			return $wrap . '><span class="fm-l" id="' . esc_attr( $id ) . '-l">' . esc_html( $f['label'] ) . '</span><output class="fm-calc" id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $id ) . '-l"' . ( '' !== $f['help'] ? ' aria-describedby="' . esc_attr( $id ) . '-h"' : '' ) . '>' . esc_html( $zero ) . '</output>' . $help . '</div>';
		}
		$err  = '<span class="fm-e" id="' . esc_attr( $id ) . '-e" hidden></span>';
		$desc = trim( ( '' !== $f['help'] ? $id . '-h ' : '' ) . $id . '-e' );

		if ( 'file' === $kind ) {
			return $wrap . self::file_attrs( $f ) . '>' . self::file_input( $f, $id, $req, $star, $help, $err, $desc ) . '</div>';
		}

		$group = in_array( $kind, array( 'name', 'address', 'many', 'rating' ), true ) || in_array( $f['type'], array( 'radio', 'imagechoice' ), true );
		if ( 'multiselect' === $f['type'] ) {
			$group = false;
		}
		if ( $group ) {
			// Radio groups are radiogroups (which may carry aria-required); other groups say "required" in their legend.
			$radio = in_array( $f['type'], array( 'radio', 'imagechoice' ), true ) || 'rating' === $kind;
			$out   = $wrap . '><fieldset class="fm-fs" aria-describedby="' . esc_attr( $desc ) . '"' . ( $radio ? ' role="radiogroup"' . ( $req ? ' aria-required="true"' : '' ) : '' ) . '>';
			$out  .= '<legend class="fm-l">' . esc_html( $f['label'] ) . $star . ( $req && ! $radio ? '<span class="fm-sr"> ' . esc_html__( '(required)', 'formume' ) . '</span>' : '' ) . '</legend>' . $help;
			$out .= self::group_input( $f, $id, $req ) . $err . '</fieldset></div>';
			return $out;
		}
		if ( 'consent' === $kind ) {
			$out  = $wrap . '><div class="fm-consent"><input class="fm-check" type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $f['id'] ) . '" value="1"' . ( $req ? ' required aria-required="true"' : '' ) . ' aria-describedby="' . esc_attr( $desc ) . '">';
			$out .= '<label for="' . esc_attr( $id ) . '">' . esc_html( $f['label'] ) . $star . '</label></div>' . $help . $err . '</div>';
			return $out;
		}
		$out  = $wrap . '><label class="fm-l" for="' . esc_attr( $id ) . '">' . esc_html( $f['label'] ) . $star . '</label>';
		$out .= self::single_input( $f, $id, $req, $desc ) . $help . $err . '</div>';
		return $out;
	}

	/**
	 * Inputs that have one control.
	 *
	 * @param array  $f    Field.
	 * @param string $id   Element id.
	 * @param bool   $req  Required.
	 * @param string $desc aria-describedby ids.
	 * @return string
	 */
	private static function single_input( array $f, $id, $req, $desc ) {
		$common = ' id="' . esc_attr( $id ) . '" name="' . esc_attr( $f['id'] ) . '" aria-describedby="' . esc_attr( $desc ) . '"' . ( $req ? ' required aria-required="true"' : '' );
		$type   = $f['type'];

		if ( 'select' === $type || 'country' === $type || 'multiselect' === $type ) {
			$multi = 'multiselect' === $type;
			$out   = '<select class="fm-i' . ( $multi ? ' fm-multi' : '' ) . '"' . $common . ( $multi ? ' multiple' : '' ) . '>';
			if ( ! $multi ) {
				$out .= '<option value="">' . esc_html( ! empty( $f['placeholder'] ) ? $f['placeholder'] : __( 'Choose…', 'formume' ) ) . '</option>';
			}
			$opts = 'country' === $type ? Countries::all() : array_column( $f['options'], 'label', 'value' );
			foreach ( $opts as $value => $label ) {
				$out .= '<option value="' . esc_attr( $value ) . '">' . esc_html( $label ) . '</option>';
			}
			return $out . '</select>';
		}

		$attrs = ' placeholder="' . esc_attr( isset( $f['placeholder'] ) ? $f['placeholder'] : '' ) . '"';
		if ( ! empty( $f['readonly'] ) ) {
			$attrs .= ' readonly';
		}
		if ( ! empty( $f['maxLength'] ) ) {
			$attrs .= ' maxlength="' . (int) $f['maxLength'] . '"';
		}
		$value = isset( $f['default'] ) ? $f['default'] : '';

		if ( 'textarea' === $type ) {
			return '<textarea class="fm-i" rows="4"' . $common . $attrs . '>' . esc_textarea( $value ) . '</textarea>';
		}
		if ( 'slider' === $type ) {
			$min = null !== $f['min'] ? $f['min'] : 0;
			$max = null !== $f['max'] ? $f['max'] : 100;
			$val = '' !== $value ? $value : $min;
			return '<div class="fm-slider"><input class="fm-range" type="range" min="' . esc_attr( $min ) . '" max="' . esc_attr( $max ) . '" step="' . esc_attr( $f['stepBy'] ) . '" value="' . esc_attr( $val ) . '"' . $common . '><output class="fm-out" for="' . esc_attr( $id ) . '">' . esc_html( $val ) . '</output></div>';
		}
		$map  = array(
			'email'  => array( 'email', 'email' ),
			'phone'  => array( 'tel', 'tel' ),
			'number' => array( 'number', 'off' ),
			'url'    => array( 'url', 'url' ),
			'date'   => array( 'date', 'off' ),
			'time'   => array( 'time', 'off' ),
			'color'  => array( 'color', 'off' ),
		);
		$html = isset( $map[ $type ] ) ? $map[ $type ] : array( 'text', 'on' );
		if ( 'number' === $type ) {
			$attrs .= ( null !== $f['min'] ? ' min="' . esc_attr( $f['min'] ) . '"' : '' ) . ( null !== $f['max'] ? ' max="' . esc_attr( $f['max'] ) . '"' : '' ) . ' step="' . esc_attr( $f['stepBy'] ) . '" inputmode="decimal"';
		}
		if ( 'color' === $type && '' === $value ) {
			$value = '#4f46e5';
		}
		return '<input class="fm-i" type="' . $html[0] . '" autocomplete="' . $html[1] . '" value="' . esc_attr( $value ) . '"' . $common . $attrs . '>';
	}

	/**
	 * Data the upload script needs: allowed extensions, limits.
	 *
	 * @param array $f File field.
	 * @return string
	 */
	private static function file_attrs( array $f ) {
		$exts = Policy::allowed( $f['accept'] );
		return ' data-accept="' . esc_attr( implode( ',', $exts ) ) . '" data-max="' . (int) $f['max'] . '" data-maxmb="' . (int) min( $f['maxMb'], Service::server_cap_mb() ) . '"';
	}

	/**
	 * File upload: a real file input (keyboard and screen readers) dressed as a drop area, and the list of chosen files.
	 *
	 * @param array  $f    File field.
	 * @param string $id   Element id.
	 * @param bool   $req  Required.
	 * @param string $star Required mark.
	 * @param string $help Help markup.
	 * @param string $err  Error markup.
	 * @param string $desc aria-describedby ids.
	 * @return string
	 */
	private static function file_input( array $f, $id, $req, $star, $help, $err, $desc ) {
		$max   = (int) $f['max'];
		$mb    = (int) min( $f['maxMb'], Service::server_cap_mb() );
		$kinds = array(
			'images'    => __( 'Images (JPG, PNG, GIF, WebP)', 'formume' ),
			'documents' => __( 'PDF, Word, Excel, PowerPoint or text', 'formume' ),
			'both'      => __( 'Images or documents (PDF, Word, Excel…)', 'formume' ),
			'any'       => __( 'Most file types (no programs or scripts)', 'formume' ),
		);
		/* translators: 1: allowed file types, 2: number of files, 3: size limit in MB. */
		$hint   = sprintf( _n( '%1$s · up to %2$d file · %3$d MB each', '%1$s · up to %2$d files · %3$d MB each', $max, 'formume' ), $kinds[ $f['accept'] ], $max, $mb );
		$accept = $f['accept'] === 'any' ? '' : ' accept="' . esc_attr( '.' . implode( ',.', Policy::allowed( $f['accept'] ) ) ) . '"';
		$icon   = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z M14 3v5h5 M12 17v-6 M9.5 13.5L12 11l2.5 2.5"/></svg>';

		$out  = '<span class="fm-l" id="' . esc_attr( $id ) . '-l">' . esc_html( $f['label'] ) . $star . '</span>' . $help;
		$out .= '<label class="fm-drop" for="' . esc_attr( $id ) . '"><span class="fm-drop-ic">' . $icon . '</span>';
		$out .= '<span><b>' . esc_html__( 'Drop files here', 'formume' ) . '</b> ' . esc_html__( 'or', 'formume' ) . ' <u>' . esc_html( _n( 'choose a file', 'choose files', $max, 'formume' ) ) . '</u></span>';
		$out .= '<span class="fm-drop-hint" id="' . esc_attr( $id ) . '-hint">' . esc_html( $hint ) . '</span></label>';
		$out .= '<input class="fm-file-in" type="file" id="' . esc_attr( $id ) . '" name="' . esc_attr( $f['id'] ) . '"' . ( $max > 1 ? ' multiple' : '' ) . $accept;
		$out .= ' aria-labelledby="' . esc_attr( $id ) . '-l"';
		$out .= ' aria-describedby="' . esc_attr( $id . '-hint ' . $desc ) . '"' . ( $req ? ' aria-required="true" data-required' : '' ) . '>';
		$out .= '<ul class="fm-files" aria-live="polite"></ul>' . $err;
		return $out;
	}

	/**
	 * Inputs that are a group of controls (fieldset).
	 *
	 * @param array  $f   Field.
	 * @param string $id  Element id prefix.
	 * @param bool   $req Required.
	 * @return string
	 */
	private static function group_input( array $f, $id, $req ) {
		$name = $f['id'];
		if ( 'name' === $f['type'] ) {
			return '<div class="fm-row">' .
				self::part( $id . '-first', $name . '[first]', __( 'First name', 'formume' ), 'given-name', $req ) .
				self::part( $id . '-last', $name . '[last]', __( 'Last name', 'formume' ), 'family-name', false ) .
				'</div>';
		}
		if ( 'address' === $f['type'] ) {
			$out  = self::part( $id . '-line1', $name . '[line1]', __( 'Street and number', 'formume' ), 'address-line1', $req );
			$out .= self::part( $id . '-line2', $name . '[line2]', __( 'Apartment, suite (optional)', 'formume' ), 'address-line2', false );
			$out .= '<div class="fm-row">' . self::part( $id . '-city', $name . '[city]', __( 'Town or city', 'formume' ), 'address-level2', $req ) . self::part( $id . '-region', $name . '[region]', __( 'County, state or region', 'formume' ), 'address-level1', false ) . '</div>';
			$out .= '<div class="fm-row">' . self::part( $id . '-postcode', $name . '[postcode]', __( 'Postcode', 'formume' ), 'postal-code', false ) . self::part( $id . '-country', $name . '[country]', __( 'Country', 'formume' ), 'country-name', false ) . '</div>';
			return $out;
		}
		if ( 'rating' === $f['type'] ) {
			$out = '<div class="fm-rating">';
			for ( $i = (int) $f['max']; $i >= 1; $i-- ) { // Reversed in the DOM so CSS can light up the stars before the chosen one.
				/* translators: %d: number of stars. */
				$label = sprintf( _n( '%d star', '%d stars', $i, 'formume' ), $i );
				$out  .= '<input type="radio" class="fm-star" id="' . esc_attr( $id . '-' . $i ) . '" name="' . esc_attr( $name ) . '" value="' . $i . '"' . ( $req && 1 === $i ? ' required' : '' ) . '><label for="' . esc_attr( $id . '-' . $i ) . '" title="' . esc_attr( $label ) . '"><span class="fm-sr">' . esc_html( $label ) . '</span></label>';
			}
			return $out . '</div>';
		}
		$multi = 'many' === Types::kind( $f['type'] );
		$out   = '<div class="fm-choices' . ( 'imagechoice' === $f['type'] ? ' fm-images' : '' ) . '">';
		foreach ( $f['options'] as $n => $o ) {
			$oid  = $id . '-' . $n;
			$out .= '<label class="fm-ch" for="' . esc_attr( $oid ) . '"><input type="' . ( $multi ? 'checkbox' : 'radio' ) . '"' . ( $multi ? ' class="fm-check"' : '' ) . ' id="' . esc_attr( $oid ) . '" name="' . esc_attr( $name . ( $multi ? '[]' : '' ) ) . '" value="' . esc_attr( $o['value'] ) . '"' . ( $req && ! $multi && 0 === $n ? ' required' : '' ) . '>';
			if ( ! empty( $o['image'] ) ) {
				$out .= '<img src="' . esc_url( $o['image'] ) . '" alt="" loading="lazy" decoding="async">';
			}
			$out .= '<span>' . esc_html( $o['label'] ) . '</span></label>';
		}
		return $out . '</div>';
	}

	/**
	 * One labelled part of a name or address.
	 *
	 * @param string $id           Element id.
	 * @param string $name         Input name.
	 * @param string $label        Label.
	 * @param string $autocomplete Autocomplete token.
	 * @param bool   $req          Required.
	 * @return string
	 */
	private static function part( $id, $name, $label, $autocomplete, $req ) {
		return '<div class="fm-part"><label class="fm-sub" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><input class="fm-i" type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" autocomplete="' . esc_attr( $autocomplete ) . '"' . ( $req ? ' required aria-required="true"' : '' ) . '></div>';
	}

	/**
	 * Heading, content block or divider.
	 *
	 * @param array $f Field.
	 * @return string
	 */
	private static function layout( array $f ) {
		if ( 'heading' === $f['type'] ) {
			$tag = 'h' . (int) $f['level'];
			return '<' . $tag . ' class="fm-heading">' . esc_html( $f['label'] ) . '</' . $tag . '>';
		}
		if ( 'content' === $f['type'] ) {
			return '<div class="fm-content">' . wp_kses_post( $f['html'] ) . '</div>';
		}
		return '<hr class="fm-divider">';
	}
}
