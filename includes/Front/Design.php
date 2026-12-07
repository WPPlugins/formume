<?php
/**
 * Form look: colour contrast and "Match my site" (theme.json or the Elementor kit).
 *
 * @package Formume
 */

namespace Formume\Front;

defined( 'ABSPATH' ) || exit;

/**
 * Pure colour maths plus a reader for the active theme's colours and button corners.
 */
final class Design {

	const DARK_TEXT = '#0b1020';

	/**
	 * WCAG contrast ratio of two #rrggbb colours (1–21). Pure.
	 *
	 * @param string $a Colour.
	 * @param string $b Colour.
	 * @return float
	 */
	public static function contrast( $a, $b ) {
		$la = self::luminance( $a );
		$lb = self::luminance( $b );
		return round( ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 ), 2 );
	}

	/**
	 * Button text colour for an accent: white when it reads well (4.5 : 1), otherwise near-black. Pure.
	 *
	 * @param string $accent Colour.
	 * @return string
	 */
	public static function text_on( $accent ) {
		return self::contrast( $accent, '#ffffff' ) >= 4.5 ? '#ffffff' : self::DARK_TEXT;
	}

	/**
	 * #abc / #aabbcc / rgb(…) → #aabbcc, or ''. Pure.
	 *
	 * @param string $c Colour.
	 * @return string
	 */
	public static function hex( $c ) {
		$c = strtolower( trim( (string) $c ) );
		if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $c, $m ) ) {
			return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
		}
		if ( preg_match( '/^#[0-9a-f]{6}$/', $c ) ) {
			return $c;
		}
		if ( preg_match( '/^rgba?\(\s*(\d{1,3})[\s,]+(\d{1,3})[\s,]+(\d{1,3})/', $c, $m ) ) {
			return sprintf( '#%02x%02x%02x', min( 255, (int) $m[1] ), min( 255, (int) $m[2] ), min( 255, (int) $m[3] ) );
		}
		return '';
	}

	/**
	 * The site's own accent colour and button corners: Elementor kit first (when Elementor is active), then theme.json.
	 *
	 * @return array accent, radius (int|null), source ('' when nothing was found)
	 */
	public static function site() {
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			$kit = (int) get_option( 'elementor_active_kit' );
			$set = $kit ? get_post_meta( $kit, '_elementor_page_settings', true ) : array();
			if ( is_array( $set ) ) {
				$found = self::from_kit( $set );
				if ( '' !== $found['accent'] ) {
					return $found + array( 'source' => 'Elementor' );
				}
			}
		}
		if ( function_exists( 'wp_get_global_settings' ) && function_exists( 'wp_get_global_styles' ) ) {
			$palette = (array) wp_get_global_settings( array( 'color', 'palette' ) );
			$button  = (array) wp_get_global_styles( array( 'elements', 'button' ) );
			$found   = self::from_theme_json( $palette, $button );
			if ( '' !== $found['accent'] ) {
				return $found + array( 'source' => wp_get_theme()->get( 'Name' ) );
			}
		}
		return array(
			'accent' => '',
			'radius' => null,
			'source' => '',
		);
	}

	/**
	 * Reads an Elementor kit's settings. Pure.
	 *
	 * @param array $set _elementor_page_settings of the kit.
	 * @return array accent, radius
	 */
	public static function from_kit( array $set ) {
		$colors = array();
		foreach ( isset( $set['system_colors'] ) && is_array( $set['system_colors'] ) ? $set['system_colors'] : array() as $c ) {
			if ( isset( $c['_id'], $c['color'] ) ) {
				$colors[ $c['_id'] ] = self::hex( $c['color'] );
			}
		}
		$accent = ! empty( $colors['accent'] ) ? $colors['accent'] : ( ! empty( $colors['primary'] ) ? $colors['primary'] : '' );
		$radius = isset( $set['button_border_radius']['top'] ) && '' !== $set['button_border_radius']['top'] ? (int) $set['button_border_radius']['top'] : null;
		return array(
			'accent' => $accent,
			'radius' => null === $radius ? null : max( 0, min( 24, $radius ) ),
		);
	}

	/**
	 * Reads theme.json data: the button background (a colour or a palette variable), else a "primary"/"accent"-like
	 * palette colour; the button's corner radius. Pure.
	 *
	 * @param array $palette Palette by origin (theme, custom, default) or a flat list.
	 * @param array $button  Global styles of elements.button.
	 * @return array accent, radius
	 */
	public static function from_theme_json( array $palette, array $button ) {
		$all = array();
		foreach ( array( 'custom', 'theme', 'default' ) as $origin ) {
			foreach ( isset( $palette[ $origin ] ) && is_array( $palette[ $origin ] ) ? $palette[ $origin ] : array() as $c ) {
				if ( isset( $c['slug'], $c['color'] ) && ! isset( $all[ $c['slug'] ] ) ) {
					$all[ $c['slug'] ] = self::hex( $c['color'] );
				}
			}
		}
		// The theme's own button colour comes first: a black button is a real choice, a white one is not usable.
		$accent = '';
		$bg     = isset( $button['color']['background'] ) ? (string) $button['color']['background'] : '';
		if ( preg_match( '/--wp--preset--color--([a-z0-9-]+)/', $bg, $m ) || preg_match( '/^var:preset\|color\|([a-z0-9-]+)$/', $bg, $m ) ) {
			$accent = isset( $all[ $m[1] ] ) ? $all[ $m[1] ] : '';
		} elseif ( '' !== $bg ) {
			$accent = self::hex( $bg );
		}
		if ( '' !== $accent && self::contrast( $accent, '#ffffff' ) < 1.3 ) {
			$accent = '';
		}
		// Otherwise a palette colour named like a brand colour; near-white or near-black ones are text colours.
		if ( '' === $accent ) {
			foreach ( array( 'primary', 'accent', 'accent-1', 'vivid-cyan-blue', 'secondary' ) as $slug ) {
				if ( ! empty( $all[ $slug ] ) && self::contrast( $all[ $slug ], '#ffffff' ) >= 1.3 && self::contrast( $all[ $slug ], '#000000' ) >= 1.3 ) {
					$accent = $all[ $slug ];
					break;
				}
			}
		}
		$radius = isset( $button['border']['radius'] ) && preg_match( '/^(\d+(?:\.\d+)?)px$/', (string) $button['border']['radius'], $m ) ? (int) round( (float) $m[1] ) : null;
		return array(
			'accent' => $accent,
			'radius' => null === $radius ? null : max( 0, min( 24, $radius ) ),
		);
	}

	/**
	 * Relative luminance.
	 *
	 * @param string $hex #rrggbb.
	 * @return float
	 */
	private static function luminance( $hex ) {
		$hex = self::hex( $hex );
		if ( '' === $hex ) {
			return 1.0;
		}
		$rgb = array();
		foreach ( array( 1, 3, 5 ) as $i ) {
			$c     = hexdec( substr( $hex, $i, 2 ) ) / 255;
			$rgb[] = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		}
		return 0.2126 * $rgb[0] + 0.7152 * $rgb[1] + 0.0722 * $rgb[2];
	}
}
