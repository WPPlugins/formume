<?php
/**
 * Smart rules on the server. The same logic runs in the browser (assets/form/form.js, `evaluate`); both are checked
 * against test/fixtures/rules.json, so change one, change the other.
 *
 * @package Formume
 */

namespace Formume\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * Works out which fields, steps and the send button are hidden for a set of answers.
 *
 * A target with "show" rules is shown when any of them is true; a target is hidden when any "hide" rule is true.
 * A field in a hidden step is hidden. A hidden field counts as unanswered in every other rule, so rules can chain;
 * the result is computed again until nothing changes.
 */
final class Evaluator {

	/**
	 * Hidden things for these answers.
	 *
	 * @param array $config Form JSON v2.
	 * @param array $values Field id => answer.
	 * @return array { fields: string[], steps: string[], submit: bool }
	 */
	public static function hidden( array $config, array $values ) {
		$rules  = isset( $config['rules'] ) ? $config['rules'] : array();
		$fields = isset( $config['fields'] ) ? $config['fields'] : array();
		$steps  = isset( $config['steps'] ) ? $config['steps'] : array();
		$state  = array(
			'fields' => array(),
			'steps'  => array(),
			'submit' => false,
		);
		for ( $pass = 0; $pass < 10; $pass++ ) {
			$seen = array();
			foreach ( $values as $id => $v ) {
				$seen[ $id ] = in_array( $id, $state['fields'], true ) ? '' : $v;
			}
			$next = array(
				'fields' => array(),
				'steps'  => array(),
				'submit' => self::is_hidden( $rules, 'submit', '', $seen ),
			);
			foreach ( $steps as $s ) {
				if ( self::is_hidden( $rules, 'step', $s['id'], $seen ) ) {
					$next['steps'][] = $s['id'];
				}
			}
			foreach ( $fields as $f ) {
				if ( in_array( $f['step'], $next['steps'], true ) || self::is_hidden( $rules, 'field', $f['id'], $seen ) ) {
					$next['fields'][] = $f['id'];
				}
			}
			if ( $next === $state ) {
				break;
			}
			$state = $next;
		}
		return $state;
	}

	/**
	 * Whether one target is hidden.
	 *
	 * @param array  $rules  Rules.
	 * @param string $kind   field | step | submit.
	 * @param string $id     Target id ('' for submit).
	 * @param array  $values Answers (hidden fields already blanked).
	 * @return bool
	 */
	private static function is_hidden( array $rules, $kind, $id, array $values ) {
		$has_show = false;
		$shown    = false;
		foreach ( $rules as $r ) {
			if ( $r['target']['kind'] !== $kind || ( 'submit' !== $kind && $r['target']['id'] !== $id ) ) {
				continue;
			}
			$true = self::group( $r['when'], $values );
			if ( 'hide' === $r['action'] && $true ) {
				return true;
			}
			if ( 'show' === $r['action'] ) {
				$has_show = true;
				$shown    = $shown || $true;
			}
		}
		return $has_show && ! $shown;
	}

	/**
	 * A group of conditions (all / any), items may be nested groups.
	 *
	 * @param array $g      Group.
	 * @param array $values Answers.
	 * @return bool
	 */
	private static function group( array $g, array $values ) {
		$any = 'any' === $g['match'];
		foreach ( $g['items'] as $item ) {
			$ok = isset( $item['items'] ) ? self::group( $item, $values ) : self::test( $item, $values );
			if ( $any && $ok ) {
				return true;
			}
			if ( ! $any && ! $ok ) {
				return false;
			}
		}
		return ! $any;
	}

	/**
	 * Whether answers match a condition group (email conditions use this).
	 *
	 * @param array $when   Group: match + items.
	 * @param array $values Answers.
	 * @return bool
	 */
	public static function matches( array $when, array $values ) {
		return isset( $when['items'] ) && $when['items'] ? self::group( $when, $values ) : true;
	}

	/**
	 * One condition.
	 *
	 * @param array $c      Condition: field, op, value.
	 * @param array $values Answers.
	 * @return bool
	 */
	public static function test( array $c, array $values ) {
		$raw   = isset( $values[ $c['field'] ] ) ? $values[ $c['field'] ] : '';
		$list  = self::as_list( $raw );
		$want  = self::lower( (string) $c['value'] );
		$empty = ! array_filter(
			$list,
			static function ( $s ) {
				return '' !== $s;
			}
		);
		switch ( $c['op'] ) {
			case 'empty':
				return $empty;
			case 'not_empty':
			case 'checked':
				return ! $empty;
			case 'is':
				return in_array( $want, $list, true );
			case 'is_not':
				return ! in_array( $want, $list, true );
			case 'contains':
				foreach ( $list as $s ) {
					if ( '' !== $want && false !== strpos( $s, $want ) ) {
						return true;
					}
				}
				return false;
			case 'starts_with':
				foreach ( $list as $s ) {
					if ( '' !== $want && 0 === strpos( $s, $want ) ) {
						return true;
					}
				}
				return false;
			case 'gt':
			case 'lt':
				$a = self::number( isset( $list[0] ) ? $list[0] : '' );
				$b = self::number( $want );
				if ( null === $a || null === $b ) {
					return false;
				}
				return 'gt' === $c['op'] ? $a > $b : $a < $b;
		}
		return false;
	}

	/**
	 * An answer as a list of lower-case strings (names and addresses become one line; choices stay a list).
	 *
	 * @param mixed $v Answer.
	 * @return string[]
	 */
	private static function as_list( $v ) {
		if ( true === $v ) {
			return array( '1' );
		}
		if ( null === $v || false === $v ) {
			return array( '' );
		}
		if ( is_array( $v ) ) {
			$is_list = array_keys( $v ) === range( 0, count( $v ) - 1 );
			if ( ! $is_list ) {
				return array( self::lower( trim( implode( ' ', array_filter( array_map( 'strval', array_filter( $v, 'is_scalar' ) ) ) ) ) ) );
			}
			return $v ? array_map(
				static function ( $s ) {
					return self::lower( trim( (string) $s ) );
				},
				array_filter( $v, 'is_scalar' )
			) : array( '' );
		}
		return array( self::lower( trim( (string) $v ) ) );
	}

	/**
	 * Lower case, multi-byte safe.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	private static function lower( $s ) {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
	}

	/**
	 * A number from text ("5000,5" → 5000.5), or null.
	 *
	 * @param string $s Text.
	 * @return float|null
	 */
	private static function number( $s ) {
		$s = str_replace( array( ' ', ',' ), array( '', '.' ), (string) $s );
		return '' !== $s && is_numeric( $s ) ? (float) $s : null;
	}
}
