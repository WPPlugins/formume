<?php
/**
 * Partial entries: answers typed by someone who left before sending (opt-in per form).
 *
 * @package Formume
 */

namespace Formume\Entries;

use Formume\Fields\Types;
use Formume\Rules\Evaluator;
use Formume\Spam\RateLimiter;
use Formume\Spam\Token;
use Formume\Submit\Handler;

defined( 'ABSPATH' ) || exit;

/**
 * The form sends what was typed when the visitor leaves the page (one random key per visit, so later
 * sends update the same row). No IP, no cookie. Files are never kept. When the form has a consent box,
 * nothing is kept until it is ticked. Sending the form for real removes the partial row.
 */
final class Partial {

	const MAX_PER_DAY = 500;

	/**
	 * Saves or updates a partial entry. Quiet by design: the visitor is leaving and never sees the answer.
	 *
	 * @param array $form    Published form.
	 * @param array $payload t, hp, pk, values, at, page, ref.
	 * @return string saved | updated | removed | skipped
	 */
	public static function save( array $form, array $payload ) {
		$config = $form['config'];
		$key    = self::key( $payload );
		if ( empty( $config['options']['partials'] ) || '' === $key || \Formume\Settings::get( 'testMode' ) ) {
			return 'skipped';
		}
		$hp = isset( $payload['hp'] ) && is_scalar( $payload['hp'] ) ? trim( (string) $payload['hp'] ) : '';
		if ( '' !== $hp || null === Token::age( isset( $payload['t'] ) ? $payload['t'] : null, $form['id'], time(), wp_salt( 'auth' ) ) ) {
			return 'skipped';
		}
		if ( RateLimiter::exceeded( $form['id'], 'partial', 30 ) ) {
			return 'skipped';
		}

		$values = isset( $payload['values'] ) && is_array( $payload['values'] ) ? $payload['values'] : array();
		$data   = self::answers( $config, $values, $form['id'] );
		$found  = EntryRepository::find_partial( $form['id'], $key );
		if ( ! $data ) {
			// Consent taken back, or everything cleared: keep nothing.
			if ( $found ) {
				EntryRepository::delete( $found['id'] );
				return 'removed';
			}
			return 'skipped';
		}

		if ( $found && ! empty( $found['meta']['resume'] ) ) {
			// Saved with "finish later": only that button changes it, so leaving the page never empties the link.
			return 'skipped';
		}

		$meta       = Handler::meta( $payload, $form['id'] );
		$meta['pk'] = $key;
		$at         = isset( $payload['at'] ) && is_string( $payload['at'] ) ? $payload['at'] : '';
		if ( in_array( $at, array_column( $config['fields'], 'id' ), true ) ) {
			$meta['stopped'] = $at;
		}
		if ( $found ) {
			EntryRepository::update(
				$found['id'],
				array(
					'data' => $data,
					'meta' => $meta,
				)
			);
			return 'updated';
		}
		// At most MAX_PER_DAY new partial entries per form and day, so beacons cannot flood the table.
		$today = \Formume\Stats\Counter::days( $form['id'], current_time( 'Y-m-d' ), current_time( 'Y-m-d' ) );
		if ( $today && (int) $today[0]['partials'] >= self::MAX_PER_DAY ) {
			return 'skipped';
		}
		EntryRepository::insert( $form['id'], 'partial', $data, $meta );
		\Formume\Stats\Counter::bump( $form['id'], 'partials' );
		return 'saved';
	}

	/**
	 * "Save and finish later": keeps the answers as a partial entry under a secret key and returns a link that
	 * fills the form in again. The link also goes to the email address in the answers, if there is one.
	 * The visitor pressed the button, so a consent box does not have to be ticked yet. Files are never kept.
	 *
	 * @param array $form    Published form.
	 * @param array $payload t, hp, rk (key of an earlier save), values, page.
	 * @return array array( HTTP status, body )
	 */
	public static function save_for_later( array $form, array $payload ) {
		$config = $form['config'];
		$fail   = static function ( $status, $message ) {
			return array(
				$status,
				array(
					'ok'      => false,
					'message' => $message,
				),
			);
		};
		if ( empty( $config['options']['saveResume'] ) ) {
			return $fail( 404, __( 'This form cannot be saved for later.', 'formume' ) );
		}
		$hp = isset( $payload['hp'] ) && is_scalar( $payload['hp'] ) ? trim( (string) $payload['hp'] ) : '';
		if ( '' !== $hp || null === Token::age( isset( $payload['t'] ) ? $payload['t'] : null, $form['id'], time(), wp_salt( 'auth' ) ) ) {
			return $fail( 403, __( 'Please reload the page and try again.', 'formume' ) );
		}
		if ( RateLimiter::exceeded( $form['id'], 'resume', 10 ) ) {
			return $fail( 429, __( 'You saved this form several times in a few minutes. Wait a little and try again.', 'formume' ) );
		}
		if ( \Formume\Settings::get( 'testMode' ) ) {
			return $fail( 409, __( 'Test mode is on, so nothing is saved.', 'formume' ) );
		}
		$values = isset( $payload['values'] ) && is_array( $payload['values'] ) ? $payload['values'] : array();
		$data   = self::answers( $config, $values, $form['id'], false );
		if ( ! $data ) {
			return $fail( 422, __( 'Answer at least one question first.', 'formume' ) );
		}

		$meta           = Handler::meta( $payload, $form['id'] );
		$meta['resume'] = true;
		$old            = isset( $payload['rk'] ) && is_string( $payload['rk'] ) && preg_match( '/^[a-f0-9]{32}$/', $payload['rk'] ) ? EntryRepository::find_partial( $form['id'], $payload['rk'] ) : null;
		if ( $old && ! empty( $old['meta']['resume'] ) ) {
			$key        = $payload['rk'];
			$meta['pk'] = $key;
			EntryRepository::update(
				$old['id'],
				array(
					'data' => $data,
					'meta' => $meta,
				)
			);
			$id = (int) $old['id'];
		} else {
			$today = \Formume\Stats\Counter::days( $form['id'], current_time( 'Y-m-d' ), current_time( 'Y-m-d' ) );
			if ( $today && (int) $today[0]['partials'] >= self::MAX_PER_DAY ) {
				return $fail( 429, __( 'This form cannot be saved right now. Please try again tomorrow.', 'formume' ) );
			}
			$key        = bin2hex( random_bytes( 16 ) );
			$meta['pk'] = $key;
			$id         = EntryRepository::insert( $form['id'], 'partial', $data, $meta );
			\Formume\Stats\Counter::bump( $form['id'], 'partials' );
		}
		if ( ! $id ) {
			return $fail( 500, __( 'Your answers could not be saved. Please try again in a minute.', 'formume' ) );
		}

		$link   = add_query_arg( 'fmu_resume', $key, isset( $meta['page'] ) ? remove_query_arg( 'fmu_resume', $meta['page'] ) : home_url( '/' ) );
		$mailed = '';
		foreach ( $config['fields'] as $f ) {
			if ( '' === $mailed && 'email' === $f['type'] && ! empty( $data[ $f['id'] ] ) ) {
				$mailed = (string) $data[ $f['id'] ];
			}
		}
		if ( '' !== $mailed ) {
			$sent = \Formume\Mail\Mailer::send_resume( $form, $id, $mailed, $link );
			$mailed = '' === $sent ? $mailed : '';
		}
		return array(
			200,
			array(
				'ok'     => true,
				'key'    => $key,
				'link'   => $link,
				'mailed' => $mailed,
			),
		);
	}

	/**
	 * Gives an existing partial entry a secret "finish later" key (used by Formume Pro's follow-up email) and returns
	 * the link to the page it was left on. Leaving the page again never changes it afterwards.
	 *
	 * @param array $entry Partial entry (EntryRepository::find()).
	 * @return string Link, or '' when the entry is not a partial.
	 */
	public static function resume_link( array $entry ) {
		if ( 'partial' !== $entry['status'] ) {
			return '';
		}
		$meta = $entry['meta'];
		if ( empty( $meta['resume'] ) || ! isset( $meta['pk'] ) || ! preg_match( '/^[a-f0-9]{32}$/', (string) $meta['pk'] ) ) {
			$meta['pk']     = bin2hex( random_bytes( 16 ) );
			$meta['resume'] = true;
			EntryRepository::update( $entry['id'], array( 'meta' => $meta ) );
		}
		$page = isset( $meta['page'] ) ? remove_query_arg( 'fmu_resume', $meta['page'] ) : home_url( '/' );
		return add_query_arg( 'fmu_resume', $meta['pk'], $page );
	}

	/**
	 * The saved answers behind a "finish later" link, or null (wrong key, already sent, or older than 30 days).
	 *
	 * @param array  $form Published form.
	 * @param string $key  Key from the link.
	 * @return array|null
	 */
	public static function resume( array $form, $key ) {
		// A link exists only for a row made resumable (finish-later button or Formume Pro's follow-up email).
		if ( ! is_string( $key ) || ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
			return null;
		}
		$row = EntryRepository::find_partial( $form['id'], $key );
		return $row && ! empty( $row['meta']['resume'] ) ? $row['data'] : null;
	}

	/**
	 * Removes the partial row of a visit once the form was sent for real.
	 *
	 * @param int   $form_id Form id.
	 * @param array $payload Submit payload (pk).
	 */
	public static function forget( $form_id, array $payload ) {
		$key = self::key( $payload );
		$row = '' !== $key ? EntryRepository::find_partial( $form_id, $key ) : null;
		if ( $row ) {
			EntryRepository::delete( $row['id'] );
		}
	}

	/**
	 * The answers worth keeping: valid ones only, no files, nothing from hidden fields,
	 * and nothing at all while a consent box on the form is not ticked. Pure logic (self-checks).
	 *
	 * @param array $config       Form JSON.
	 * @param array $values       Posted answers.
	 * @param int   $form_id      Form id.
	 * @param bool  $need_consent Keep nothing while a consent box is unticked (false for "finish later").
	 * @return array
	 */
	public static function answers( array $config, array $values, $form_id = 0, $need_consent = true ) {
		foreach ( $config['fields'] as $f ) {
			if ( 'file' === $f['type'] ) {
				unset( $values[ $f['id'] ] );
			}
		}
		list( $data ) = Handler::clean( $config, $values, $form_id );
		foreach ( $config['fields'] as $f ) {
			if ( 'file' === $f['type'] ) {
				unset( $data[ $f['id'] ] );
			}
		}
		$hidden = Evaluator::hidden( $config, $data );
		foreach ( $need_consent ? $config['fields'] : array() as $f ) {
			if ( 'consent' === Types::kind( $f['type'] ) && ! in_array( $f['id'], $hidden['fields'], true ) && empty( $data[ $f['id'] ] ) ) {
				return array();
			}
		}
		return $data;
	}

	/**
	 * The visit key the form made ('' when missing or malformed).
	 *
	 * @param array $payload Posted body.
	 * @return string
	 */
	private static function key( array $payload ) {
		$key = isset( $payload['pk'] ) && is_string( $payload['pk'] ) ? $payload['pk'] : '';
		return preg_match( '/^[a-f0-9]{16,40}$/', $key ) ? $key : '';
	}
}
