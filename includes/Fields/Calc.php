<?php
/**
 * Calculation field: a small, safe formula like "{f_qty} * 25 + {f_extras}".
 * Only numbers, field references, + - * / and brackets. Never eval(). Mirrors calc() in assets/form/form.js.
 *
 * @package Formume
 */

namespace Formume\Fields;

defined( 'ABSPATH' ) || exit;

/**
 * Pure logic (covered by the self-checks).
 */
final class Calc {

	const MAX_LENGTH = 500;

	/**
	 * Cleans a formula from the builder: allowed characters only, field references kept as {f_…}.
	 *
	 * @param mixed $raw Formula.
	 * @return string
	 */
	public static function clean_formula( $raw ) {
		$s = is_scalar( $raw ) ? (string) $raw : '';
		$s = preg_replace( '/[^0-9.+\-*\/()\s{}a-z_]/', '', strtolower( $s ) );
		return substr( trim( preg_replace( '/\s+/', ' ', $s ) ), 0, self::MAX_LENGTH );
	}

	/**
	 * The number an answer counts as: numbers as they are, a choice as the first number in its value
	 * ("Logo (50)" → 50), checkboxes as the sum of their choices, a ticked box as 1. Anything else is 0.
	 *
	 * @param mixed $v Cleaned answer.
	 * @return float
	 */
	public static function number_of( $v ) {
		if ( is_bool( $v ) ) {
			return $v ? 1.0 : 0.0;
		}
		if ( is_int( $v ) || is_float( $v ) ) {
			return (float) $v;
		}
		if ( is_array( $v ) ) {
			$sum = 0.0;
			foreach ( $v as $x ) {
				$sum += is_scalar( $x ) ? self::number_of( (string) $x ) : 0.0;
			}
			return $sum;
		}
		if ( ! is_string( $v ) ) {
			return 0.0;
		}
		// Thousands separators ("2,000") are dropped; a decimal comma ("4,5") counts as a point.
		$s = preg_replace( '/(\d),(\d{3})(?!\d)/', '$1$2', $v );
		return preg_match( '/-?\d+(?:[.,]\d+)?/', $s, $m ) ? (float) str_replace( ',', '.', $m[0] ) : 0.0;
	}

	/**
	 * Works out a formula. Returns null when the formula is broken (unknown character, unclosed bracket).
	 * Dividing by zero gives 0.
	 *
	 * @param string $formula Cleaned formula.
	 * @param array  $data    Field id => cleaned answer.
	 * @return float|null
	 */
	public static function evaluate( $formula, array $data ) {
		$tokens = self::tokens( (string) $formula, $data );
		if ( null === $tokens || ! $tokens ) {
			return null;
		}
		$pos    = 0;
		$result = self::sum( $tokens, $pos );
		return null !== $result && count( $tokens ) === $pos && is_finite( $result ) ? $result : null;
	}

	/**
	 * Rounds and labels a result, e.g. "£1,250.00".
	 *
	 * @param array $f Calculation field.
	 * @param mixed $v Stored number.
	 * @return string
	 */
	public static function display( array $f, $v ) {
		$dec = isset( $f['decimals'] ) ? (int) $f['decimals'] : 2;
		return ( isset( $f['prefix'] ) ? $f['prefix'] : '' ) . number_format( (float) $v, $dec, '.', ',' ) . ( isset( $f['suffix'] ) ? $f['suffix'] : '' );
	}

	/**
	 * Fills in every calculation field, in form order (a later one may use an earlier result).
	 *
	 * @param array $fields Form fields.
	 * @param array $data   Field id => answer; calculation results are added.
	 * @return array
	 */
	public static function fill( array $fields, array $data ) {
		foreach ( $fields as $f ) {
			if ( 'calculation' !== $f['type'] ) {
				continue;
			}
			unset( $data[ $f['id'] ] );
			$n = self::evaluate( $f['formula'], $data );
			if ( null !== $n ) {
				$data[ $f['id'] ] = round( $n, (int) $f['decimals'] );
			}
		}
		return $data;
	}

	/**
	 * Splits a formula into numbers and operators; field references become their numbers.
	 *
	 * @param string $s    Formula.
	 * @param array  $data Answers.
	 * @return array|null
	 */
	private static function tokens( $s, array $data ) {
		$out = array();
		$len = strlen( $s );
		for ( $i = 0; $i < $len; ) {
			$c = $s[ $i ];
			if ( ' ' === $c ) {
				++$i;
			} elseif ( false !== strpos( '+-*/()', $c ) ) {
				$out[] = $c;
				++$i;
			} elseif ( '{' === $c ) {
				$end = strpos( $s, '}', $i );
				if ( false === $end ) {
					return null;
				}
				$id    = substr( $s, $i + 1, $end - $i - 1 );
				$out[] = isset( $data[ $id ] ) ? self::number_of( $data[ $id ] ) : 0.0;
				$i     = $end + 1;
			} elseif ( preg_match( '/\G\d+(?:\.\d+)?|\G\.\d+/', $s, $m, 0, $i ) ) {
				$out[] = (float) $m[0];
				$i    += strlen( $m[0] );
			} else {
				return null;
			}
		}
		return $out;
	}

	/**
	 * Additions and subtractions.
	 *
	 * @param array $t   Tokens.
	 * @param int   $pos Position (moves forward).
	 * @return float|null
	 */
	private static function sum( array $t, &$pos ) {
		$left = self::product( $t, $pos );
		while ( null !== $left && isset( $t[ $pos ] ) && ( '+' === $t[ $pos ] || '-' === $t[ $pos ] ) ) {
			$op    = $t[ $pos++ ];
			$right = self::product( $t, $pos );
			if ( null === $right ) {
				return null;
			}
			$left = '+' === $op ? $left + $right : $left - $right;
		}
		return $left;
	}

	/**
	 * Multiplications and divisions.
	 *
	 * @param array $t   Tokens.
	 * @param int   $pos Position.
	 * @return float|null
	 */
	private static function product( array $t, &$pos ) {
		$left = self::unit( $t, $pos );
		while ( null !== $left && isset( $t[ $pos ] ) && ( '*' === $t[ $pos ] || '/' === $t[ $pos ] ) ) {
			$op    = $t[ $pos++ ];
			$right = self::unit( $t, $pos );
			if ( null === $right ) {
				return null;
			}
			$left = '*' === $op ? $left * $right : ( 0.0 === (float) $right ? 0.0 : $left / $right );
		}
		return $left;
	}

	/**
	 * A number, a minus sign before something, or a bracketed part.
	 *
	 * @param array $t   Tokens.
	 * @param int   $pos Position.
	 * @return float|null
	 */
	private static function unit( array $t, &$pos ) {
		if ( ! isset( $t[ $pos ] ) ) {
			return null;
		}
		$tok = $t[ $pos ];
		if ( is_float( $tok ) ) {
			++$pos;
			return $tok;
		}
		if ( '-' === $tok || '+' === $tok ) {
			++$pos;
			$v = self::unit( $t, $pos );
			return null === $v ? null : ( '-' === $tok ? -$v : $v );
		}
		if ( '(' === $tok ) {
			++$pos;
			$v = self::sum( $t, $pos );
			if ( null === $v || ! isset( $t[ $pos ] ) || ')' !== $t[ $pos ] ) {
				return null;
			}
			++$pos;
			return $v;
		}
		return null;
	}
}
