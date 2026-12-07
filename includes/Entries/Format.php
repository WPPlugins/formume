<?php
/**
 * Answers as readable text: for the inbox, the CSV export and (later) emails. Pure logic, covered by the self-checks.
 *
 * @package Formume
 */

namespace Formume\Entries;

use Formume\Fields\Countries;
use Formume\Fields\Types;

defined( 'ABSPATH' ) || exit;

/**
 * One place that turns a stored answer into the words a person reads.
 */
final class Format {

	/**
	 * One answer as text ('' when there is none).
	 *
	 * @param array $f Field settings.
	 * @param mixed $v Stored answer.
	 * @return string
	 */
	public static function text( array $f, $v ) {
		if ( null === $v || '' === $v || array() === $v ) {
			return '';
		}
		if ( ! isset( Types::FREE[ $f['type'] ] ) && function_exists( 'apply_filters' ) ) {
			/**
			 * An add-on field's answer as text (emails, CSV, the inbox). null = the built-in rules of its kind.
			 *
			 * @param string|null $text null.
			 * @param array       $f    Field.
			 * @param mixed       $v    Stored answer.
			 */
			$own = apply_filters( 'formume_format_answer', null, $f, $v );
			if ( is_string( $own ) ) {
				return $own;
			}
		}
		switch ( Types::kind( $f['type'] ) ) {
			case 'name':
				return trim( ( isset( $v['first'] ) ? $v['first'] : '' ) . ' ' . ( isset( $v['last'] ) ? $v['last'] : '' ) );
			case 'address':
				$parts = array();
				foreach ( array( 'line1', 'line2', 'city', 'region', 'postcode', 'country' ) as $k ) {
					if ( ! empty( $v[ $k ] ) ) {
						$parts[] = 'country' === $k ? self::country( $v[ $k ] ) : $v[ $k ];
					}
				}
				return implode( ', ', $parts );
			case 'one':
				return 'country' === $f['type'] ? self::country( $v ) : self::label( $f, $v );
			case 'many':
				return implode( ', ', array_map( static function ( $x ) use ( $f ) {
					return Format::label( $f, $x );
				}, (array) $v ) );
			case 'consent':
				return $v ? __( 'Yes', 'formume' ) : '';
			case 'rating':
				return (int) $v . ' / ' . ( isset( $f['max'] ) ? (int) $f['max'] : 5 );
			case 'calc':
				return is_numeric( $v ) ? \Formume\Fields\Calc::display( $f, $v ) : '';
			case 'file':
				return implode( ', ', array_map( static function ( $r ) {
					return is_array( $r ) && isset( $r['name'] ) ? (string) $r['name'] : '';
				}, (array) $v ) );
		}
		return is_scalar( $v ) ? (string) $v : '';
	}

	/**
	 * The label people chose for an option value.
	 *
	 * @param array  $f Field.
	 * @param string $v Value.
	 * @return string
	 */
	public static function label( array $f, $v ) {
		foreach ( isset( $f['options'] ) ? $f['options'] : array() as $o ) {
			if ( (string) $o['value'] === (string) $v ) {
				return '' !== (string) $o['label'] ? (string) $o['label'] : (string) $v;
			}
		}
		return (string) $v;
	}

	/**
	 * Country name from its code.
	 *
	 * @param string $code ISO code.
	 * @return string
	 */
	private static function country( $code ) {
		$all = Countries::all();
		return isset( $all[ $code ] ) ? $all[ $code ] : (string) $code;
	}

	/**
	 * Fields that hold answers (not headings, text blocks or dividers), in form order.
	 *
	 * @param array $config Form JSON.
	 * @return array
	 */
	public static function answer_fields( array $config ) {
		return array_values(
			array_filter(
				isset( $config['fields'] ) ? $config['fields'] : array(),
				static function ( $f ) {
					return 'layout' !== Types::kind( $f['type'] );
				}
			)
		);
	}

	/**
	 * Who sent it, for the inbox: array( title, email, initials ).
	 *
	 * @param array  $config Form JSON.
	 * @param array  $data   Answers.
	 * @param string $status Entry status.
	 * @return array
	 */
	public static function who( array $config, array $data, $status ) {
		$name  = '';
		$email = '';
		foreach ( self::answer_fields( $config ) as $f ) {
			if ( ! isset( $data[ $f['id'] ] ) ) {
				continue;
			}
			if ( '' === $name && 'name' === Types::kind( $f['type'] ) ) {
				$name = self::text( $f, $data[ $f['id'] ] );
			}
			if ( '' === $email && 'email' === $f['type'] ) {
				$email = (string) $data[ $f['id'] ];
			}
		}
		$title = $name;
		if ( '' === $title && '' !== $email ) {
			// Someone who left before giving a name is known by their email's site, like the mockup's "Someone at studio-lumen.nl".
			$title = 'partial' === $status ? sprintf( /* translators: %s: email domain. */ __( 'Someone at %s', 'formume' ), substr( strrchr( $email, '@' ), 1 ) ) : $email;
		}
		if ( '' === $title ) {
			$title = 'partial' === $status ? __( 'Someone who left', 'formume' ) : __( 'No name given', 'formume' );
		}
		return array( $title, $email, self::initials( '' !== $name ? $name : $email ) );
	}

	/**
	 * Two letters for the avatar ("?" when there is no name or email).
	 *
	 * @param string $s Name or email.
	 * @return string
	 */
	public static function initials( $s ) {
		$s = trim( preg_replace( '/@.*$/', '', (string) $s ) );
		if ( '' === $s ) {
			return '?';
		}
		$words = preg_split( '/[\s._\-]+/u', $s, -1, PREG_SPLIT_NO_EMPTY );
		$first = function_exists( 'mb_substr' ) ? 'mb_substr' : 'substr';
		$out   = $first( $words[0], 0, 1 ) . ( count( $words ) > 1 ? $first( end( $words ), 0, 1 ) : '' );
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $out, 'UTF-8' ) : strtoupper( $out );
	}

	/**
	 * One line under the name in the list: the first answers that are not the name or email,
	 * where a partial entry stopped, or why it was taken for spam.
	 *
	 * @param array $config Form JSON.
	 * @param array $data   Answers.
	 * @param array $meta   Entry meta.
	 * @param string $status Status.
	 * @return string
	 */
	public static function snippet( array $config, array $data, array $meta, $status ) {
		if ( 'spam' === $status && ! empty( $meta['spam'] ) ) {
			return \Formume\Spam\Gate::explain( $meta['spam'] );
		}
		if ( 'partial' === $status ) {
			$where = self::stopped_at( $config, $meta );
			if ( '' !== $where ) {
				/* translators: %s: field label, maybe with its step. */
				return sprintf( __( 'stopped at %s', 'formume' ), $where );
			}
		}
		$parts = array();
		foreach ( self::answer_fields( $config ) as $f ) {
			$kind = Types::kind( $f['type'] );
			if ( 'name' === $kind || in_array( $f['type'], array( 'email', 'phone', 'hidden' ), true ) || 'consent' === $kind || ! isset( $data[ $f['id'] ] ) ) {
				continue;
			}
			$t = self::text( $f, $data[ $f['id'] ] );
			if ( '' !== $t ) {
				$parts[] = $t;
			}
			if ( count( $parts ) >= 2 ) {
				break;
			}
		}
		$line = preg_replace( '/\s+/u', ' ', implode( ', ', $parts ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $line, 0, 120 ) : substr( $line, 0, 120 );
	}

	/**
	 * "Budget (step 2)" for a partial entry, or ''.
	 *
	 * @param array $config Form JSON.
	 * @param array $meta   Entry meta.
	 * @return string
	 */
	public static function stopped_at( array $config, array $meta ) {
		if ( empty( $meta['stopped'] ) ) {
			return '';
		}
		foreach ( $config['fields'] as $f ) {
			if ( $f['id'] === $meta['stopped'] ) {
				$label = '' !== $f['label'] ? $f['label'] : $f['id'];
				$n     = array_search( $f['step'], array_column( $config['steps'], 'id' ), true );
				/* translators: 1: field label, 2: step number. */
				return count( $config['steps'] ) > 1 && false !== $n ? sprintf( __( '%1$s (step %2$d)', 'formume' ), $label, $n + 1 ) : $label;
			}
		}
		return '';
	}

	/**
	 * A spreadsheet cell that cannot run as a formula when opened in Excel or Sheets.
	 *
	 * @param string $s Text.
	 * @return string
	 */
	public static function csv_cell( $s ) {
		$s = (string) $s;
		return '' !== $s && false !== strpos( "=+-@\t\r", $s[0] ) ? "'" . $s : $s;
	}
}
