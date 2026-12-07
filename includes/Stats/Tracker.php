<?php
/**
 * Counts what the form on a page reports (seen, started, left at a field) and what the server knows (sent, partial, spam).
 *
 * @package Formume
 */

namespace Formume\Stats;

use Formume\Fields\Types;
use Formume\Rules\Evaluator;
use Formume\Spam\RateLimiter;
use Formume\Spam\Token;

defined( 'ABSPATH' ) || exit;

/**
 * No cookie, no IP, no visitor id: a beacon only says "seen", "started" or "left at field X after steps A, B".
 * Starts and leaves need the form's own security code, so only a page that really showed the form can count them.
 */
final class Tracker {

	const EVENTS = array( 'view', 'start', 'leave' );

	/**
	 * Reduces a beacon to what may be counted, or null. Pure.
	 *
	 * @param array    $payload   e (event), l (last field), s (steps reached), p (page).
	 * @param string[] $field_ids Answer field ids of the form.
	 * @param string[] $step_ids  Step ids of the form.
	 * @return array|null event, last, steps, page
	 */
	public static function clean( array $payload, array $field_ids, array $step_ids ) {
		$event = isset( $payload['e'] ) && is_string( $payload['e'] ) ? $payload['e'] : '';
		if ( ! in_array( $event, self::EVENTS, true ) ) {
			return null;
		}
		$steps = array();
		foreach ( array_slice( isset( $payload['s'] ) && is_array( $payload['s'] ) ? $payload['s'] : array(), 0, 50 ) as $sid ) {
			// The first step is reached by everyone who started: only later steps are counted.
			if ( is_string( $sid ) && in_array( $sid, $step_ids, true ) && $sid !== $step_ids[0] && ! in_array( $sid, $steps, true ) ) {
				$steps[] = $sid;
			}
		}
		$last = isset( $payload['l'] ) && is_string( $payload['l'] ) && in_array( $payload['l'], $field_ids, true ) ? $payload['l'] : '';
		return array(
			'event' => $event,
			'last'  => $last,
			'steps' => $steps,
			'page'  => isset( $payload['p'] ) && is_string( $payload['p'] ) ? $payload['p'] : '',
		);
	}

	/**
	 * Counts a beacon.
	 *
	 * @param array $form    Published form.
	 * @param array $payload Posted beacon.
	 * @return bool Counted.
	 */
	public static function record( array $form, array $payload ) {
		$config = $form['config'];
		$fields = array();
		foreach ( $config['fields'] as $f ) {
			if ( 'layout' !== Types::kind( $f['type'] ) ) {
				$fields[] = $f['id'];
			}
		}
		$b = self::clean( $payload, $fields, array_column( $config['steps'], 'id' ) );
		if ( null === $b || \Formume\Settings::get( 'testMode' ) || RateLimiter::exceeded( $form['id'], 'track-' . $b['event'], 'view' === $b['event'] ? 120 : 60 ) ) {
			return false;
		}
		if ( 'view' === $b['event'] ) {
			// Views come before any typing, so before the security code: counted on their own, rate-limited.
			Counter::bump( $form['id'], 'views' );
			$path = Counter::page_path( $b['page'], home_url( '/' ) );
			// Per-page rows only for real pages of this site, so made-up paths cannot add rows.
			if ( '' !== $path && ( '/' === $path || url_to_postid( home_url( $path ) ) ) ) {
				Counter::bump_key( $form['id'], 'pv:' . $path, 'reached' );
			}
			return true;
		}
		if ( null === Token::age( isset( $payload['t'] ) ? $payload['t'] : null, $form['id'], time(), wp_salt( 'auth' ) ) ) {
			return false;
		}
		if ( 'start' === $b['event'] ) {
			Counter::bump( $form['id'], 'starts' );
			return true;
		}
		if ( '' !== $b['last'] ) {
			Counter::bump_key( $form['id'], $b['last'], 'abandoned' );
		}
		foreach ( $b['steps'] as $sid ) {
			Counter::bump_key( $form['id'], 'step:' . $sid, 'reached' );
		}
		return true;
	}

	/**
	 * A real entry was saved: count it, the steps its sender went through and the page it came from.
	 *
	 * @param array  $form Form.
	 * @param array  $data Answers.
	 * @param string $page Page address from the entry.
	 */
	public static function completed( array $form, array $data, $page ) {
		$config = $form['config'];
		Counter::bump( $form['id'], 'completes' );
		$hidden = Evaluator::hidden( $config, $data );
		foreach ( array_slice( array_column( $config['steps'], 'id' ), 1 ) as $sid ) {
			if ( ! in_array( $sid, $hidden['steps'], true ) ) {
				Counter::bump_key( $form['id'], 'step:' . $sid, 'reached' );
			}
		}
		$path = Counter::page_path( $page, home_url( '/' ) );
		if ( '' !== $path ) {
			Counter::bump_key( $form['id'], 'pc:' . $path, 'reached' );
		}
	}
}
