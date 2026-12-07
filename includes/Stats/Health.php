<?php
/**
 * Form health check: plain-language tips from the form itself and its numbers. Pure logic (self-checks).
 *
 * @package Formume
 */

namespace Formume\Stats;

use Formume\Fields\Types;

defined( 'ABSPATH' ) || exit;

/**
 * Each tip: level (bad | warn | ok), title, text, and the field it is about (the builder opens it).
 */
final class Health {

	const MIN_STARTS = 20;

	/**
	 * Tips and a score out of 100.
	 *
	 * @param array $config Form JSON.
	 * @param array $totals views, starts, completes.
	 * @param array $drop   Fields people left at: id, label, type, share (percent of starters).
	 * @return array score, tips
	 */
	public static function check( array $config, array $totals, array $drop ) {
		$tips   = array();
		$fields = array();
		foreach ( $config['fields'] as $f ) {
			if ( 'layout' !== Types::kind( $f['type'] ) && 'hidden' !== $f['type'] ) {
				$fields[ $f['id'] ] = $f;
			}
		}
		$starts = (int) $totals['starts'];

		// Where people give up (needs enough starters to mean something).
		if ( $starts >= self::MIN_STARTS ) {
			foreach ( array_slice( $drop, 0, 3 ) as $d ) {
				if ( $d['share'] < 10 || ! isset( $fields[ $d['id'] ] ) ) {
					continue;
				}
				$f      = $fields[ $d['id'] ];
				$tips[] = array(
					'level' => 'bad',
					/* translators: 1: field label, 2: percent. */
					'title' => sprintf( __( '%1$s loses %2$s%% of starters.', 'formume' ), self::label( $f ), self::num( $d['share'] ) ),
					'text'  => self::advice( $f ),
					'field' => $f['id'],
				);
			}
			$rate = $starts ? 100 * $totals['completes'] / $starts : 0;
			if ( $rate < 20 ) {
				$tips[] = array(
					'level' => 'warn',
					/* translators: %s: percent. */
					'title' => sprintf( __( 'Only %s%% of people who start finish.', 'formume' ), self::num( $rate ) ),
					'text'  => __( 'Fix the fields where most people stop first.', 'formume' ),
				);
			}
		}
		if ( $totals['views'] >= 50 && $totals['starts'] / $totals['views'] < 0.1 ) {
			$tips[] = array(
				'level' => 'warn',
				/* translators: %s: percent. */
				'title' => sprintf( __( 'Only %s%% of visitors start the form.', 'formume' ), self::num( 100 * $totals['starts'] / $totals['views'] ) ),
				'text'  => __( 'Put it higher on the page, or begin with an easy question.', 'formume' ),
			);
		}

		// From the form itself, data or not.
		$required = count(
			array_filter(
				$fields,
				static function ( $f ) {
					return ! empty( $f['required'] );
				}
			)
		);
		if ( $required > 6 ) {
			$tips[] = array(
				'level' => 'warn',
				/* translators: %d: number of fields. */
				'title' => sprintf( __( '%d required fields.', 'formume' ), $required ),
				'text'  => __( 'Forms people finish usually ask for 5 or fewer. Make the nice-to-haves optional.', 'formume' ),
			);
		}
		$steps = $config['steps'];
		if ( count( $steps ) < 2 && count( $fields ) > 10 ) {
			$tips[] = array(
				'level' => 'warn',
				/* translators: %d: number of questions. */
				'title' => sprintf( __( '%d questions on one page.', 'formume' ), count( $fields ) ),
				'text'  => __( 'Split them into 2 or 3 steps with a progress bar.', 'formume' ),
			);
		} elseif ( count( $steps ) > 1 ) {
			foreach ( $steps as $i => $s ) {
				$n = count(
					array_filter(
						$fields,
						static function ( $f ) use ( $s ) {
							return $f['step'] === $s['id'];
						}
					)
				);
				if ( $n > 8 ) {
					$tips[] = array(
						'level' => 'warn',
						/* translators: 1: step number, 2: number of questions. */
						'title' => sprintf( __( 'Step %1$d has %2$d questions.', 'formume' ), $i + 1, $n ),
						'text'  => __( 'Move some to another step: shorter steps feel quicker.', 'formume' ),
					);
				}
			}
		}

		$levels = array_count_values( array_column( $tips, 'level' ) );
		$bad    = isset( $levels['bad'] ) ? $levels['bad'] : 0;
		$warn   = isset( $levels['warn'] ) ? $levels['warn'] : 0;
		if ( ! $tips ) {
			$tips[] = array(
				'level' => 'ok',
				'title' => __( 'No problems found.', 'formume' ),
				'text'  => $starts >= self::MIN_STARTS ? __( 'People who start this form mostly finish it.', 'formume' ) : __( 'Tips get sharper once about 20 people have started the form.', 'formume' ),
			);
		}
		return array(
			'score' => max( 0, 100 - 15 * $bad - 8 * $warn ),
			'tips'  => $tips,
		);
	}

	/**
	 * What to do about a field people leave at.
	 *
	 * @param array $f Field.
	 * @return string
	 */
	private static function advice( array $f ) {
		if ( 'phone' === $f['type'] ) {
			return __( 'Make it optional, or ask for it after the email.', 'formume' );
		}
		if ( 'file' === $f['type'] ) {
			return __( 'Make the upload optional, or let people send it later by email.', 'formume' );
		}
		return ! empty( $f['required'] ) ? __( 'Make it optional, or ask for it later in the form.', 'formume' ) : __( 'Make it shorter or clearer, or move it later in the form.', 'formume' );
	}

	/**
	 * Field label for a sentence.
	 *
	 * @param array $f Field.
	 * @return string
	 */
	private static function label( array $f ) {
		return '' !== $f['label'] ? $f['label'] : $f['id'];
	}

	/**
	 * 23 or 23.5.
	 *
	 * @param float $n Number.
	 * @return string
	 */
	private static function num( $n ) {
		$r = round( $n, 1 );
		return (string) ( floor( $r ) == $r ? (int) $r : $r ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- comparing a float to its floor.
	}
}
