<?php
/**
 * Field type registry: what each field type is, how its builder settings are cleaned, and how a visitor's answer
 * is cleaned and checked. Pure logic (no database), so the self-checks can cover it without WordPress.
 *
 * @package Formume
 */

namespace Formume\Fields;

use Formume\Spam\Disposable;

defined( 'ABSPATH' ) || exit;

/**
 * The 26 free field types. Formume Pro adds its own through the `formume_field_types` filter.
 */
final class Types {

	/**
	 * Type id => kind. The kind decides the settings and the answer format:
	 * text (one line of text, with a format), long (paragraph), name, address, one (one choice), many (several choices),
	 * rating, number, consent, file, layout (no answer).
	 */
	const FREE = array(
		'text'        => 'text',
		'textarea'    => 'long',
		'email'       => 'text',
		'phone'       => 'text',
		'number'      => 'number',
		'url'         => 'text',
		'name'        => 'name',
		'address'     => 'address',
		'date'        => 'text',
		'time'        => 'text',
		'select'      => 'one',
		'multiselect' => 'many',
		'radio'       => 'one',
		'checkbox'    => 'many',
		'country'     => 'one',
		'imagechoice' => 'one',
		'rating'      => 'rating',
		'slider'      => 'number',
		'color'       => 'text',
		'consent'     => 'consent',
		'file'        => 'file',
		'hidden'      => 'text',
		'calculation' => 'calc',
		'heading'     => 'layout',
		'content'     => 'layout',
		'divider'     => 'layout',
	);

	const MAX_OPTIONS = 100;

	/**
	 * All registered types (free + add-ons): id => kind.
	 *
	 * @return array
	 */
	public static function all() {
		$types = self::FREE;
		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Lets add-ons register field types: id => kind (one of the kinds above).
			 *
			 * @param array $types Type id => kind.
			 */
			$types = (array) apply_filters( 'formume_field_types', $types );
		}
		return $types;
	}

	/**
	 * Kind of a type, or '' when the type is unknown.
	 *
	 * @param string $type Type id.
	 * @return string
	 */
	public static function kind( $type ) {
		$all = self::all();
		return isset( $all[ $type ] ) ? (string) $all[ $type ] : '';
	}

	/**
	 * Cleans one field's builder settings. Returns null when the field cannot be kept (unknown type, bad id).
	 *
	 * @param mixed $raw Field settings from the builder.
	 * @return array|null
	 */
	public static function clean_field( $raw ) {
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$id   = isset( $raw['id'] ) ? (string) $raw['id'] : '';
		$type = isset( $raw['type'] ) ? (string) $raw['type'] : '';
		$kind = self::kind( $type );
		if ( '' === $kind || ! preg_match( '/^f_[a-z0-9_]{1,40}$/', $id ) ) {
			return null;
		}
		$f = array(
			'id'    => $id,
			'type'  => $type,
			'label' => self::text( $raw, 'label', 200 ),
			'step'  => isset( $raw['step'] ) && preg_match( '/^s_[a-z0-9_]{1,40}$/', (string) $raw['step'] ) ? (string) $raw['step'] : '',
			'cols'  => self::int( $raw, 'cols', 1, 12, 12 ),
		);
		if ( ! empty( $raw['mobileHalf'] ) ) {
			$f['mobileHalf'] = true;
		}
		if ( 'layout' !== $kind ) {
			$f['required'] = ! empty( $raw['required'] );
			$f['help']     = self::text( $raw, 'help', 300 );
		}
		if ( in_array( $kind, array( 'text', 'long', 'number' ), true ) ) {
			$f['placeholder'] = self::text( $raw, 'placeholder', 120 );
			$f['default']     = self::text( $raw, 'default', 500 );
			$f['readonly']    = ! empty( $raw['readonly'] );
		}
		if ( in_array( $kind, array( 'text', 'long' ), true ) && in_array( $type, array( 'text', 'textarea' ), true ) ) {
			$f['maxLength'] = self::int( $raw, 'maxLength', 0, 10000, 0 );
		}
		if ( 'number' === $kind ) {
			$f['min']  = self::num( $raw, 'min', 'slider' === $type ? 0 : null );
			$f['max']    = self::num( $raw, 'max', 'slider' === $type ? 100 : null );
			$f['stepBy'] = self::num( $raw, 'stepBy', 1 );
		}
		if ( in_array( $kind, array( 'one', 'many' ), true ) && 'country' !== $type ) {
			$f['options'] = self::options( isset( $raw['options'] ) ? $raw['options'] : array(), 'imagechoice' === $type );
		}
		if ( 'rating' === $kind ) {
			$f['max'] = self::int( $raw, 'max', 3, 10, 5 );
		}
		if ( 'hidden' === $type ) {
			$src         = isset( $raw['source'] ) ? (string) $raw['source'] : 'static';
			$f['source'] = in_array( $src, array( 'static', 'url', 'page', 'user' ), true ) ? $src : 'static';
			$f['key']    = isset( $raw['key'] ) ? substr( preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $raw['key'] ), 0, 60 ) : '';
		}
		if ( 'calc' === $kind ) {
			// Worked out from other answers (in the browser for show, again on the server for what is saved).
			$f['required'] = false;
			$f['formula']  = Calc::clean_formula( isset( $raw['formula'] ) ? $raw['formula'] : '' );
			$f['decimals'] = self::int( $raw, 'decimals', 0, 4, 2 );
			$f['prefix']   = self::text( $raw, 'prefix', 10 );
			$f['suffix']   = self::text( $raw, 'suffix', 10 );
		}
		if ( 'heading' === $type ) {
			$f['level'] = self::int( $raw, 'level', 2, 4, 3 );
		}
		if ( 'content' === $type ) {
			$f['html'] = isset( $raw['html'] ) && function_exists( 'wp_kses_post' ) ? wp_kses_post( (string) $raw['html'] ) : '';
		}
		if ( 'file' === $type ) {
			$accept      = isset( $raw['accept'] ) ? (string) $raw['accept'] : 'documents';
			$f['accept'] = in_array( $accept, array( 'images', 'documents', 'both', 'any' ), true ) ? $accept : 'documents';
			$f['maxMb']  = self::int( $raw, 'maxMb', 1, 50, 5 );
			$f['max']    = self::int( $raw, 'max', 1, 5, 1 );
		}
		if ( function_exists( 'apply_filters' ) && ! isset( self::FREE[ $type ] ) ) {
			/**
			 * Cleans the settings of an add-on field type (the common keys above are already clean).
			 *
			 * @param array $f   Field so far.
			 * @param array $raw Settings as sent by the builder.
			 */
			$f = (array) apply_filters( 'formume_clean_field', $f, $raw );
			$f['id']   = $id; // Never changed by an add-on.
			$f['type'] = $type;
		}
		if ( isset( $raw['cssClass'] ) ) {
			$classes = preg_split( '/\s+/', (string) $raw['cssClass'] );
			$classes = array_filter( array_map( array( __CLASS__, 'html_class' ), $classes ) );
			if ( $classes ) {
				$f['cssClass'] = substr( implode( ' ', $classes ), 0, 120 );
			}
		}
		return $f;
	}

	/**
	 * Cleans a visitor's answer for one field.
	 * Returns array( value, error ): error is '' when the answer is fine; value is null when nothing was given.
	 *
	 * @param array $f   Field settings (already cleaned).
	 * @param mixed $raw Answer as posted.
	 * @return array
	 */
	public static function clean_value( array $f, $raw ) {
		$kind = self::kind( $f['type'] );
		$req  = ! empty( $f['required'] );
		if ( function_exists( 'apply_filters' ) && ! isset( self::FREE[ $f['type'] ] ) ) {
			/**
			 * Cleans and checks a visitor's answer for an add-on field type.
			 *
			 * @param array|null $result null to use the built-in rules of the field's kind, or array( value, error ).
			 * @param array      $f      Field settings.
			 * @param mixed      $raw    Answer as posted.
			 */
			$pre = apply_filters( 'formume_clean_value', null, $f, $raw );
			if ( is_array( $pre ) && 2 === count( $pre ) ) {
				return array_values( $pre );
			}
		}
		switch ( $kind ) {
			case 'layout':
			case 'calc': // Never taken from the visitor: Submit\Handler works it out.
			case 'file': // Files arrive in D4 through their own upload route.
				return array( null, '' );

			case 'name':
				$v = array(
					'first' => self::scalar_text( is_array( $raw ) && isset( $raw['first'] ) ? $raw['first'] : '', 100 ),
					'last'  => self::scalar_text( is_array( $raw ) && isset( $raw['last'] ) ? $raw['last'] : '', 100 ),
				);
				if ( '' === $v['first'] && '' === $v['last'] ) {
					return array( null, $req ? self::msg( 'required' ) : '' );
				}
				return array( $v, $req && '' === $v['first'] ? self::msg( 'first' ) : '' );

			case 'address':
				$v = array();
				foreach ( array( 'line1', 'line2', 'city', 'region', 'postcode', 'country' ) as $part ) {
					$v[ $part ] = self::scalar_text( is_array( $raw ) && isset( $raw[ $part ] ) ? $raw[ $part ] : '', 150 );
				}
				if ( '' === implode( '', $v ) ) {
					return array( null, $req ? self::msg( 'required' ) : '' );
				}
				return array( $v, $req && ( '' === $v['line1'] || '' === $v['city'] ) ? self::msg( 'address' ) : '' );

			case 'one':
				$v = is_scalar( $raw ) ? trim( (string) $raw ) : '';
				if ( '' === $v ) {
					return array( null, $req ? self::msg( 'choose' ) : '' );
				}
				return in_array( $v, self::values( $f ), true ) ? array( $v, '' ) : array( null, self::msg( 'choose' ) );

			case 'many':
				$list   = is_array( $raw ) ? $raw : ( is_scalar( $raw ) && '' !== (string) $raw ? array( $raw ) : array() );
				$allow  = self::values( $f );
				$picked = array();
				foreach ( $list as $item ) {
					if ( is_scalar( $item ) && in_array( (string) $item, $allow, true ) && ! in_array( (string) $item, $picked, true ) ) {
						$picked[] = (string) $item;
					}
				}
				if ( ! $picked ) {
					return array( null, $req ? self::msg( 'choose' ) : '' );
				}
				return array( $picked, '' );

			case 'rating':
				$n = is_scalar( $raw ) ? (int) $raw : 0;
				if ( $n < 1 ) {
					return array( null, $req ? self::msg( 'rate' ) : '' );
				}
				return $n <= (int) $f['max'] ? array( $n, '' ) : array( null, self::msg( 'rate' ) );

			case 'number':
				$s = is_scalar( $raw ) ? trim( str_replace( ',', '.', (string) $raw ) ) : '';
				if ( '' === $s ) {
					return array( null, $req ? self::msg( 'required' ) : '' );
				}
				if ( ! is_numeric( $s ) ) {
					return array( null, self::msg( 'number' ) );
				}
				$n = $s + 0;
				if ( ( null !== $f['min'] && $n < $f['min'] ) || ( null !== $f['max'] && $n > $f['max'] ) ) {
					return array( null, self::msg( 'range', $f ) );
				}
				return array( $n, '' );

			case 'consent':
				$ok = is_scalar( $raw ) && in_array( (string) $raw, array( '1', 'true', 'on', 'yes' ), true );
				return array( $ok ? true : null, $req && ! $ok ? self::msg( 'consent' ) : '' );

			case 'long':
				$v = is_scalar( $raw ) ? self::long_text( (string) $raw ) : '';
				break;

			default: // text kinds.
				$v = is_scalar( $raw ) ? self::scalar_text( $raw, 1000 ) : '';
		}

		if ( '' === $v ) {
			return array( null, $req ? self::msg( 'required' ) : '' );
		}
		if ( ! empty( $f['maxLength'] ) && self::length( $v ) > $f['maxLength'] ) {
			return array( null, self::msg( 'long', $f ) );
		}
		return self::format( $f['type'], $v );
	}

	/**
	 * Checks the format of one-line text types.
	 *
	 * @param string $type Type id.
	 * @param string $v    Cleaned text.
	 * @return array
	 */
	private static function format( $type, $v ) {
		switch ( $type ) {
			case 'email':
				$v = strtolower( $v );
				if ( ! preg_match( '/^[^@\s]+@[^@\s]+\.[a-z]{2,}$/i', $v ) || false === filter_var( $v, FILTER_VALIDATE_EMAIL ) ) {
					return array( null, self::msg( 'email' ) );
				}
				return array( $v, '' );
			case 'phone':
				$digits = preg_replace( '/\D/', '', $v );
				if ( ! preg_match( '/^\+?[0-9\s().\-\/]+$/', $v ) || strlen( $digits ) < 6 || strlen( $digits ) > 20 ) {
					return array( null, self::msg( 'phone' ) );
				}
				return array( $v, '' );
			case 'url':
				if ( ! preg_match( '#^https?://#i', $v ) ) {
					$v = 'https://' . $v;
				}
				$host = self::host( $v );
				if ( '' === $host || false === strpos( $host, '.' ) || false === filter_var( $v, FILTER_VALIDATE_URL ) ) {
					return array( null, self::msg( 'url' ) );
				}
				return array( $v, '' );
			case 'date':
				$d = \DateTime::createFromFormat( '!Y-m-d', $v );
				return $d && $d->format( 'Y-m-d' ) === $v ? array( $v, '' ) : array( null, self::msg( 'date' ) );
			case 'time':
				return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $v ) ? array( $v, '' ) : array( null, self::msg( 'time' ) );
			case 'color':
				return preg_match( '/^#[0-9a-f]{6}$/i', $v ) ? array( strtolower( $v ), '' ) : array( null, self::msg( 'color' ) );
		}
		return array( $v, '' );
	}

	/**
	 * Whether an email address uses a throwaway mail service.
	 *
	 * @param string $email Address.
	 * @return bool
	 */
	public static function disposable( $email ) {
		return Disposable::is_disposable( (string) $email );
	}

	/**
	 * Allowed answer values for a choice field.
	 *
	 * @param array $f Field settings.
	 * @return string[]
	 */
	public static function values( array $f ) {
		if ( 'country' === $f['type'] ) {
			return array_keys( Countries::all() );
		}
		return array_map(
			static function ( $o ) {
				return (string) $o['value'];
			},
			isset( $f['options'] ) ? $f['options'] : array()
		);
	}

	/**
	 * Error messages that say how to fix the answer.
	 *
	 * @param string $key Message key.
	 * @param array  $f   Field settings, for limits.
	 * @return string
	 */
	public static function msg( $key, array $f = array() ) {
		switch ( $key ) {
			case 'first':
				return __( 'Add your first name.', 'formume' );
			case 'address':
				return __( 'Add the street and the town or city.', 'formume' );
			case 'choose':
				return __( 'Choose one of the options.', 'formume' );
			case 'rate':
				return __( 'Pick a rating.', 'formume' );
			case 'number':
				return __( 'Use numbers only, like 25 or 4.5.', 'formume' );
			case 'range':
				/* translators: 1: lowest allowed number, 2: highest allowed number. */
				return sprintf( __( 'Use a number from %1$s to %2$s.', 'formume' ), null !== $f['min'] ? $f['min'] : '…', null !== $f['max'] ? $f['max'] : '…' );
			case 'consent':
				return __( 'Tick the box to continue.', 'formume' );
			case 'long':
				/* translators: %d: maximum number of characters. */
				return sprintf( __( 'Keep it under %d characters.', 'formume' ), (int) $f['maxLength'] );
			case 'email':
				return __( 'Add a full email address, like name@example.com.', 'formume' );
			case 'disposable':
				return __( 'Use an email address you check often. Throwaway addresses are not accepted.', 'formume' );
			case 'phone':
				return __( 'Add a phone number with digits only, like +44 20 7946 0000.', 'formume' );
			case 'url':
				return __( 'Add a web address, like example.com.', 'formume' );
			case 'date':
				return __( 'Pick a date from the calendar.', 'formume' );
			case 'time':
				return __( 'Pick a time, like 14:30.', 'formume' );
			case 'color':
				return __( 'Pick a colour.', 'formume' );
		}
		return __( 'Fill in this field.', 'formume' );
	}

	/**
	 * Cleans choice options. Each option has a value (stable, saved in entries) and a label (what people see).
	 *
	 * @param mixed $raw        Options from the builder.
	 * @param bool  $with_image Keep an image URL per option.
	 * @return array
	 */
	private static function options( $raw, $with_image ) {
		$out  = array();
		$seen = array();
		foreach ( is_array( $raw ) ? $raw : array() as $o ) {
			if ( count( $out ) >= self::MAX_OPTIONS ) {
				break;
			}
			if ( is_scalar( $o ) ) {
				$o = array( 'label' => (string) $o );
			}
			if ( ! is_array( $o ) ) {
				continue;
			}
			$label = self::text( $o, 'label', 200 );
			$value = isset( $o['value'] ) && '' !== trim( (string) $o['value'] ) ? self::scalar_text( $o['value'], 100 ) : self::scalar_text( $label, 100 );
			if ( '' === $value || isset( $seen[ $value ] ) ) {
				continue;
			}
			$seen[ $value ] = true;
			$opt            = array(
				'value' => $value,
				'label' => '' !== $label ? $label : $value,
			);
			if ( $with_image && ! empty( $o['image'] ) && preg_match( '#^https?://#i', (string) $o['image'] ) ) {
				$opt['image'] = esc_url_raw( (string) $o['image'] );
			}
			$out[] = $opt;
		}
		return $out;
	}

	/**
	 * One line of plain text from a settings array.
	 *
	 * @param array  $a   Source.
	 * @param string $key Key.
	 * @param int    $max Maximum characters.
	 * @return string
	 */
	public static function text( array $a, $key, $max ) {
		return isset( $a[ $key ] ) && is_scalar( $a[ $key ] ) ? self::scalar_text( $a[ $key ], $max ) : '';
	}

	/**
	 * One line of plain text.
	 *
	 * @param mixed $v   Value.
	 * @param int   $max Maximum characters.
	 * @return string
	 */
	public static function scalar_text( $v, $max ) {
		$v = is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '';
		return self::cut( $v, $max );
	}

	/**
	 * Several lines of plain text (paragraph answers), at most 10,000 characters.
	 *
	 * @param string $v Value.
	 * @return string
	 */
	private static function long_text( $v ) {
		return self::cut( sanitize_textarea_field( $v ), 10000 );
	}

	/**
	 * Cuts a string to a number of characters without breaking a multi-byte character.
	 *
	 * @param string $v   Text.
	 * @param int    $max Characters.
	 * @return string
	 */
	private static function cut( $v, $max ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $v, 0, $max ) : substr( $v, 0, $max );
	}

	/**
	 * Character count.
	 *
	 * @param string $v Text.
	 * @return int
	 */
	private static function length( $v ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $v ) : strlen( $v );
	}

	/**
	 * Whole number within limits.
	 *
	 * @param array  $a       Source.
	 * @param string $key     Key.
	 * @param int    $min     Lowest.
	 * @param int    $max     Highest.
	 * @param int    $fallback Default.
	 * @return int
	 */
	private static function int( array $a, $key, $min, $max, $fallback ) {
		if ( ! isset( $a[ $key ] ) || ! is_numeric( $a[ $key ] ) ) {
			return $fallback;
		}
		return max( $min, min( $max, (int) $a[ $key ] ) );
	}

	/**
	 * Optional number.
	 *
	 * @param array      $a        Source.
	 * @param string     $key      Key.
	 * @param float|null $fallback Default.
	 * @return float|int|null
	 */
	private static function num( array $a, $key, $fallback ) {
		if ( ! isset( $a[ $key ] ) || '' === $a[ $key ] || ! is_numeric( $a[ $key ] ) ) {
			return $fallback;
		}
		return $a[ $key ] + 0;
	}

	/**
	 * One CSS class name (letters, digits, - and _).
	 *
	 * @param string $c Class.
	 * @return string
	 */
	private static function html_class( $c ) {
		return substr( preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $c ), 0, 40 );
	}

	/**
	 * Host part of a URL, or ''.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function host( $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return is_string( $host ) ? strtolower( $host ) : '';
	}
}
