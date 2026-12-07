<?php
/**
 * The form plugins Formume can import from, in one list.
 *
 * @package Formume
 */

namespace Formume\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Every importer is a class in this folder with three static methods:
 *
 * - forms(): array of array( 'id' => int|string, 'title' => string ) — that plugin's forms on this site
 *   ([] when the plugin or its data is not there). At most 200.
 * - read( $id ): null | array(
 *       'title'  => string,
 *       'config' => Formume form JSON (steps, fields, emails, after, options; cleaned by Schema afterwards),
 *       'report' => string[] (what did not come over, in plain words),
 *       'map'    => array( source field key => Formume field id ) (Formume Pro uses it to bring old entries over),
 *   )
 * - convert( … ): the pure part of read(), tested in test/import-*.php.
 *
 * Nothing in the other plugin is ever changed.
 */
final class Sources {

	/**
	 * Source id => [class, plugin name]. Order = the order on the Import screen.
	 *
	 * @return array
	 */
	public static function all() {
		$list = array(
			'cf7'            => array( Cf7::class, 'Contact Form 7' ),
			'wpforms'        => array( WpForms::class, 'WPForms' ),
			'gravity'        => array( __NAMESPACE__ . '\Gravity', 'Gravity Forms' ),
			'fluent'         => array( __NAMESPACE__ . '\Fluent', 'Fluent Forms' ),
			'ninja'          => array( __NAMESPACE__ . '\Ninja', 'Ninja Forms' ),
			'forminator'     => array( __NAMESPACE__ . '\Forminator', 'Forminator' ),
			'formidable'     => array( __NAMESPACE__ . '\Formidable', 'Formidable Forms' ),
			'everest'        => array( __NAMESPACE__ . '\Everest', 'Everest Forms' ),
			'sureforms'      => array( __NAMESPACE__ . '\SureForms', 'SureForms' ),
			'jetformbuilder' => array( __NAMESPACE__ . '\JetFormBuilder', 'JetFormBuilder' ),
			'wsform'         => array( __NAMESPACE__ . '\WsForm', 'WS Form' ),
			'happyforms'     => array( __NAMESPACE__ . '\HappyForms', 'HappyForms' ),
		);
		// Importers still being written are skipped (the autoloader finds no file).
		return array_filter(
			$list,
			static function ( $s ) {
				return class_exists( $s[0] );
			}
		);
	}

	/**
	 * Import screen: every source with its forms on this site.
	 *
	 * @return array id => array( label, forms )
	 */
	public static function overview() {
		$out = array();
		foreach ( self::all() as $id => $s ) {
			$forms = call_user_func( array( $s[0], 'forms' ) );
			$out[ $id ] = array(
				'label' => $s[1],
				'forms' => is_array( $forms ) ? array_values( array_slice( $forms, 0, 200 ) ) : array(),
			);
		}
		return $out;
	}

	/**
	 * Reads one form of a source.
	 *
	 * @param string     $source Source id.
	 * @param int|string $id     Form id in that plugin.
	 * @return array|null
	 */
	public static function read( $source, $id ) {
		$all = self::all();
		if ( ! isset( $all[ $source ] ) ) {
			return null;
		}
		$read = call_user_func( array( $all[ $source ][0], 'read' ), $id );
		if ( ! is_array( $read ) || ! isset( $read['config'] ) ) {
			return null;
		}
		return $read + array(
			'title'  => '',
			'report' => array(),
			'map'    => array(),
		);
	}

	/**
	 * A form id as sent by the browser: digits, or a short key (some plugins use text ids).
	 *
	 * @param mixed $id Id.
	 * @return int|string|null
	 */
	public static function clean_id( $id ) {
		if ( is_int( $id ) || ( is_string( $id ) && ctype_digit( $id ) ) ) {
			return (int) $id;
		}
		return is_string( $id ) && preg_match( '/^[A-Za-z0-9_:.-]{1,80}$/', $id ) ? $id : null;
	}
}
