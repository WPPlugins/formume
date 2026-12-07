<?php
/**
 * The Insights screen's numbers for one form and period.
 *
 * @package Formume
 */

namespace Formume\Stats;

use Formume\Entries\Format;

defined( 'ABSPATH' ) || exit;

/**
 * Totals and change against the period before, completed per day, the funnel (with steps), where people stop,
 * the health check and how each page converts.
 */
final class Insights {

	/**
	 * Reads the counters and builds the answer.
	 *
	 * @param array $form Form.
	 * @param int   $days 7, 30 or 90.
	 * @return array
	 */
	public static function build( array $form, $days ) {
		$days  = in_array( (int) $days, array( 7, 30, 90 ), true ) ? (int) $days : 30;
		$today = current_time( 'Y-m-d' );
		$from  = gmdate( 'Y-m-d', strtotime( $today . ' -' . ( $days - 1 ) . ' days' ) );
		$pto   = gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) );
		$pfrom = gmdate( 'Y-m-d', strtotime( $pto . ' -' . ( $days - 1 ) . ' days' ) );
		$out   = self::compose(
			$form['config'],
			$from,
			$days,
			Counter::days( $form['id'], $from, $today ),
			Counter::days( $form['id'], $pfrom, $pto ),
			Counter::keys( $form['id'], $from, $today )
		);
		/**
		 * Changes the Insights numbers before they are shown (Formume Pro adds to them).
		 *
		 * @param array $out  Response.
		 * @param array $form Form.
		 * @param int   $days Period.
		 */
		return (array) apply_filters( 'formume_insights_response', $out, $form, $days );
	}

	/**
	 * Builds the answer from counter rows. Pure (self-checks).
	 *
	 * @param array  $config Form JSON.
	 * @param string $from   First day (Y-m-d).
	 * @param int    $days   Number of days.
	 * @param array  $rows   Daily rows of the period.
	 * @param array  $prev   Daily rows of the period before.
	 * @param array  $keys   key => array( reached, abandoned ).
	 * @return array
	 */
	public static function compose( array $config, $from, $days, array $rows, array $prev, array $keys ) {
		$t = self::sum( $rows );
		$p = self::sum( $prev );

		$by_day = array_column( $rows, 'completes', 'stat_day' );
		$daily  = array();
		for ( $i = 0; $i < $days; $i++ ) {
			$day     = gmdate( 'Y-m-d', strtotime( $from . ' +' . $i . ' days' ) );
			$daily[] = array(
				'day' => $day,
				'n'   => isset( $by_day[ $day ] ) ? (int) $by_day[ $day ] : 0,
			);
		}

		$funnel = array(
			array(
				'label' => __( 'Viewed', 'formume' ),
				'n'     => $t['views'],
			),
			array(
				'label' => __( 'Started', 'formume' ),
				'n'     => $t['starts'],
			),
		);
		foreach ( array_slice( $config['steps'], 1, null, true ) as $i => $s ) {
			$funnel[] = array(
				/* translators: %d: step number. */
				'label' => '' !== $s['title'] ? $s['title'] : sprintf( __( 'Step %d', 'formume' ), $i + 1 ),
				'n'     => isset( $keys[ 'step:' . $s['id'] ] ) ? $keys[ 'step:' . $s['id'] ][0] : 0,
				'step'  => $i + 1,
			);
		}
		$funnel[] = array(
			'label' => __( 'Completed', 'formume' ),
			'n'     => $t['completes'],
		);

		$drop = array();
		foreach ( Format::answer_fields( $config ) as $f ) {
			$n = isset( $keys[ $f['id'] ] ) ? $keys[ $f['id'] ][1] : 0;
			if ( $n > 0 ) {
				$drop[] = array(
					'id'    => $f['id'],
					'label' => '' !== $f['label'] ? $f['label'] : $f['id'],
					'type'  => $f['type'],
					'n'     => $n,
					'share' => $t['starts'] ? round( 100 * $n / $t['starts'], 1 ) : 0,
				);
			}
		}
		usort(
			$drop,
			static function ( $a, $b ) {
				return $b['n'] - $a['n'];
			}
		);

		$pages = array();
		foreach ( $keys as $key => $v ) {
			if ( 0 === strpos( $key, 'pv:' ) || 0 === strpos( $key, 'pc:' ) ) {
				$path = substr( $key, 3 );
				if ( ! isset( $pages[ $path ] ) ) {
					$pages[ $path ] = array(
						'path'      => $path,
						'views'     => 0,
						'completes' => 0,
					);
				}
				$pages[ $path ][ 0 === strpos( $key, 'pv:' ) ? 'views' : 'completes' ] += $v[0];
			}
		}
		foreach ( $pages as &$pg ) {
			$pg['rate'] = $pg['views'] ? round( 100 * $pg['completes'] / $pg['views'], 1 ) : null;
		}
		unset( $pg );
		usort(
			$pages,
			static function ( $a, $b ) {
				return $b['views'] - $a['views'];
			}
		);

		$rate  = $t['starts'] ? round( 100 * $t['completes'] / $t['starts'], 1 ) : null;
		$prate = $p['starts'] ? round( 100 * $p['completes'] / $p['starts'], 1 ) : null;
		return array(
			'days'    => $days,
			'totals'  => $t + array( 'rate' => $rate ),
			'change'  => array(
				'views'     => self::change( $t['views'], $p['views'] ),
				'starts'    => self::change( $t['starts'], $p['starts'] ),
				'completes' => self::change( $t['completes'], $p['completes'] ),
				'rate'      => null !== $rate && null !== $prate ? round( $rate - $prate, 1 ) : null,
			),
			'daily'   => $daily,
			'funnel'  => $funnel,
			'drop'    => array_slice( $drop, 0, 8 ),
			'pages'   => array_slice( $pages, 0, 10 ),
			'health'  => Health::check( $config, $t, $drop ),
			'hasData' => $t['views'] > 0 || $t['completes'] > 0,
		);
	}

	/**
	 * Percent change, or null when there is nothing to compare with.
	 *
	 * @param int $now    This period.
	 * @param int $before The period before.
	 * @return float|null
	 */
	private static function change( $now, $before ) {
		return $before > 0 ? round( 100 * ( $now - $before ) / $before, 1 ) : null;
	}

	/**
	 * Adds daily rows up.
	 *
	 * @param array $rows Rows.
	 * @return array
	 */
	private static function sum( array $rows ) {
		$t = array_fill_keys( Counter::COLUMNS, 0 );
		foreach ( $rows as $r ) {
			foreach ( Counter::COLUMNS as $c ) {
				$t[ $c ] += isset( $r[ $c ] ) ? (int) $r[ $c ] : 0;
			}
		}
		return $t;
	}
}
