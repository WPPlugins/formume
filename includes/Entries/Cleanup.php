<?php
/**
 * Daily clean-up of entries: each form's own keep-for setting, and old partials, spam and trash.
 *
 * @package Formume
 */

namespace Formume\Entries;

use Formume\Forms\FormRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Runs on formume_daily_cleanup. Deleting removes the entry's notes and files too.
 */
final class Cleanup {

	/**
	 * Partials, spam and trashed entries are kept this many days (after their last change).
	 */
	const SHORT_DAYS = 30;

	/**
	 * Runs the clean-up.
	 */
	public static function run() {
		foreach ( array_merge( FormRepository::all(), FormRepository::all( true ) ) as $row ) {
			$form = FormRepository::find( $row['id'] );
			$days = $form ? (int) $form['config']['options']['retentionDays'] : 0;
			if ( $days > 0 ) {
				self::delete_all( $form['id'], EntryRepository::STATUSES, $days, 'created_at' );
			}
		}
		self::delete_all( null, array( 'partial', 'spam', 'trash' ), self::SHORT_DAYS, 'updated_at' );
		\Formume\Mail\Log::purge();
	}

	/**
	 * Deletes in batches (each call returns at most 500 ids).
	 *
	 * @param int|null $form_id  Form id or null.
	 * @param string[] $statuses Statuses.
	 * @param int      $days     Age.
	 * @param string   $column   Date column.
	 */
	private static function delete_all( $form_id, array $statuses, $days, $column ) {
		for ( $round = 0; $round < 20; $round++ ) {
			$ids = EntryRepository::older_than( $form_id, $statuses, $days, $column );
			foreach ( $ids as $id ) {
				EntryRepository::delete( $id );
			}
			if ( count( $ids ) < 500 ) {
				return;
			}
		}
	}
}
