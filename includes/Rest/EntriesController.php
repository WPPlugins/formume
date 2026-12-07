<?php
/**
 * Admin REST routes for the entries inbox: list, read, change status / star / answers, notes, trash, bulk.
 *
 * @package Formume
 */

namespace Formume\Rest;

use Formume\Entries\EntryRepository;
use Formume\Entries\Format;
use Formume\Entries\NoteRepository;
use Formume\Fields\Countries;
use Formume\Fields\Types;
use Formume\Forms\FormRepository;
use Formume\Installer;
use Formume\Uploads\Download;

defined( 'ABSPATH' ) || exit;

/**
 * Every route needs formume_read_entries (and WordPress's REST nonce, checked by core for cookies).
 */
final class EntriesController {

	/**
	 * Forms read during this request.
	 *
	 * @var array
	 */
	private static $forms = array();

	/**
	 * Registers the routes.
	 */
	public static function register() {
		$can = array( __CLASS__, 'can_read' );
		$id  = array(
			'id' => array(
				'type'     => 'integer',
				'required' => true,
			),
		);
		$ns  = FormsController::NS;
		register_rest_route(
			$ns,
			'/entries',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'index' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			$ns,
			'/entries/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'show' ),
					'permission_callback' => $can,
					'args'                => $id,
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( __CLASS__, 'update' ),
					'permission_callback' => $can,
					'args'                => $id,
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( __CLASS__, 'destroy' ),
					'permission_callback' => $can,
					'args'                => $id,
				),
			)
		);
		register_rest_route(
			$ns,
			'/entries/(?P<id>\d+)/notes',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'add_note' ),
				'permission_callback' => $can,
				'args'                => $id,
			)
		);
		register_rest_route(
			$ns,
			'/notes/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( __CLASS__, 'delete_note' ),
				'permission_callback' => $can,
				'args'                => $id,
			)
		);
		register_rest_route(
			$ns,
			'/entries/bulk',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'bulk' ),
				'permission_callback' => $can,
			)
		);
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public static function can_read() {
		return current_user_can( Installer::CAP_ENTRY );
	}

	/**
	 * GET /entries ?form, status, search, days, page
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function index( $request ) {
		$args = array(
			'form'   => absint( $request->get_param( 'form' ) ),
			'status' => sanitize_key( (string) $request->get_param( 'status' ) ),
			'search' => sanitize_text_field( (string) $request->get_param( 'search' ) ),
			'days'   => absint( $request->get_param( 'days' ) ),
			'limit'  => 40,
		);
		$args['offset']         = max( 0, absint( $request->get_param( 'page' ) ) - 1 ) * $args['limit'];
		list( $rows, $total )   = EntryRepository::query( $args );
		return rest_ensure_response(
			array(
				'rows'   => array_map( array( __CLASS__, 'row' ), $rows ),
				'total'  => $total,
				'counts' => EntryRepository::counts( $args ),
				'unread' => EntryRepository::new_count(),
			)
		);
	}

	/**
	 * GET /entries/{id}
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function show( $request ) {
		$entry = EntryRepository::find( (int) $request['id'] );
		return $entry ? rest_ensure_response( self::detail( $entry ) ) : self::missing();
	}

	/**
	 * PATCH /entries/{id} {status?, starred?, data?} — data changes are checked like a visitor's answers
	 * (nothing is required here) and logged as a note.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function update( $request ) {
		$entry = EntryRepository::find( (int) $request['id'] );
		if ( ! $entry ) {
			return self::missing();
		}
		$changes = array();
		if ( $request->has_param( 'status' ) ) {
			$changes = self::status_change( $entry, sanitize_key( (string) $request->get_param( 'status' ) ) );
		}
		if ( $request->has_param( 'starred' ) ) {
			$changes['starred'] = (bool) $request->get_param( 'starred' );
		}
		$raw = $request->get_param( 'data' );
		if ( is_array( $raw ) && $raw ) {
			$form = self::form( $entry['form_id'] );
			if ( ! $form ) {
				return new \WP_Error( 'formume_form_gone', __( 'The form of this entry was deleted, so its answers can no longer be edited.', 'formume' ), array( 'status' => 409 ) );
			}
			list( $data, $errors, $changed ) = self::edit_answers( $form['config'], $entry['data'], $raw );
			if ( $errors ) {
				return new \WP_Error(
					'formume_invalid',
					__( 'Some answers need a fix.', 'formume' ),
					array(
						'status' => 422,
						'errors' => $errors,
					)
				);
			}
			if ( $changed ) {
				$changes['data'] = $data;
				/* translators: %s: list of field labels. */
				NoteRepository::add( $entry['id'], get_current_user_id(), sprintf( __( 'Changed answers: %s.', 'formume' ), implode( ', ', $changed ) ) );
			}
		}
		if ( $changes ) {
			EntryRepository::update( $entry['id'], $changes );
		}
		return rest_ensure_response( self::detail( EntryRepository::find( $entry['id'] ) ) );
	}

	/**
	 * DELETE /entries/{id} — to the trash; ?force=1 deletes it for good with its notes and files.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function destroy( $request ) {
		$entry = EntryRepository::find( (int) $request['id'] );
		if ( ! $entry ) {
			return self::missing();
		}
		if ( $request->get_param( 'force' ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return self::admins_only();
			}
			return rest_ensure_response( array( 'deleted' => EntryRepository::delete( $entry['id'] ) ) );
		}
		EntryRepository::update( $entry['id'], self::status_change( $entry, 'trash' ) );
		return rest_ensure_response( array( 'trashed' => true ) );
	}

	/**
	 * POST /entries/bulk {ids, action} — action: new | reviewed | done | spam | trash | restore | star | unstar | delete.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function bulk( $request ) {
		$action = sanitize_key( (string) $request->get_param( 'action' ) );
		$ids    = array_slice( array_unique( array_map( 'absint', (array) $request->get_param( 'ids' ) ) ), 0, 500 );
		$valid  = array( 'new', 'reviewed', 'done', 'spam', 'trash', 'restore', 'star', 'unstar', 'delete' );
		if ( ! in_array( $action, $valid, true ) ) {
			return new \WP_Error( 'formume_bulk', __( 'Unknown action.', 'formume' ), array( 'status' => 400 ) );
		}
		if ( 'delete' === $action && ! current_user_can( 'manage_options' ) ) {
			return self::admins_only();
		}
		$done = 0;
		foreach ( $ids as $id ) {
			$entry = $id ? EntryRepository::find( $id ) : null;
			if ( ! $entry ) {
				continue;
			}
			if ( 'delete' === $action ) {
				$ok = EntryRepository::delete( $id );
			} elseif ( 'star' === $action || 'unstar' === $action ) {
				$ok = EntryRepository::update( $id, array( 'starred' => 'star' === $action ) );
			} else {
				$ok = EntryRepository::update( $id, self::status_change( $entry, $action ) );
			}
			$done += $ok ? 1 : 0;
		}
		return rest_ensure_response( array( 'done' => $done ) );
	}

	/**
	 * POST /entries/{id}/notes {note}
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function add_note( $request ) {
		$entry = EntryRepository::find( (int) $request['id'] );
		if ( ! $entry ) {
			return self::missing();
		}
		$note = trim( sanitize_textarea_field( (string) $request->get_param( 'note' ) ) );
		if ( '' === $note ) {
			return new \WP_Error( 'formume_note', __( 'Write a note first.', 'formume' ), array( 'status' => 400 ) );
		}
		NoteRepository::add( $entry['id'], get_current_user_id(), function_exists( 'mb_substr' ) ? mb_substr( $note, 0, 2000 ) : substr( $note, 0, 2000 ) );
		return rest_ensure_response( self::notes( $entry['id'] ) );
	}

	/**
	 * DELETE /notes/{id} — your own notes; site managers can remove any.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function delete_note( $request ) {
		$note = NoteRepository::find( (int) $request['id'] );
		if ( ! $note ) {
			return self::missing();
		}
		if ( (int) $note['user_id'] !== get_current_user_id() && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'formume_note_owner', __( 'Only the person who wrote this note can remove it.', 'formume' ), array( 'status' => 403 ) );
		}
		NoteRepository::delete( $note['id'] );
		return rest_ensure_response( self::notes( (int) $note['entry_id'] ) );
	}

	/**
	 * Applies edited answers. Returns array( data, errors, changed labels ). Files and layout fields are not editable.
	 *
	 * @param array $config Form JSON.
	 * @param array $data   Current answers.
	 * @param array $raw    Field id => new answer.
	 * @return array
	 */
	public static function edit_answers( array $config, array $data, array $raw ) {
		$errors  = array();
		$changed = array();
		foreach ( Format::answer_fields( $config ) as $f ) {
			// Files, calculations and add-on fields (Formume Pro) are not edited in the inbox.
			if ( in_array( Types::kind( $f['type'] ), array( 'file', 'calc' ), true ) || ! isset( Types::FREE[ $f['type'] ] ) || ! array_key_exists( $f['id'], $raw ) ) {
				continue;
			}
			$f['required']         = false;
			list( $value, $error ) = Types::clean_value( $f, $raw[ $f['id'] ] );
			if ( '' !== $error ) {
				$errors[ $f['id'] ] = $error;
				continue;
			}
			$before = isset( $data[ $f['id'] ] ) ? $data[ $f['id'] ] : null;
			if ( $before === $value ) {
				continue;
			}
			if ( null === $value ) {
				unset( $data[ $f['id'] ] );
			} else {
				$data[ $f['id'] ] = $value;
			}
			$changed[] = '' !== $f['label'] ? $f['label'] : $f['id'];
		}
		if ( $changed ) {
			// Totals follow the edited answers.
			$data = \Formume\Fields\Calc::fill( $config['fields'], $data );
		}
		return array( $data, $errors, $changed );
	}

	/**
	 * Columns for a status change. Trashing remembers the status, so Restore puts it back.
	 *
	 * @param array  $entry  Entry.
	 * @param string $status New status or "restore".
	 * @return array
	 */
	private static function status_change( array $entry, $status ) {
		$meta = $entry['meta'];
		if ( 'restore' === $status ) {
			$status = isset( $meta['was'] ) && in_array( $meta['was'], EntryRepository::STATUSES, true ) && 'trash' !== $meta['was'] ? $meta['was'] : 'reviewed';
			unset( $meta['was'] );
			return array(
				'status' => $status,
				'meta'   => $meta,
			);
		}
		if ( ! in_array( $status, EntryRepository::STATUSES, true ) || 'partial' === $status ) {
			return array();
		}
		if ( 'trash' === $status && 'trash' !== $entry['status'] ) {
			$meta['was'] = $entry['status'];
			return array(
				'status' => 'trash',
				'meta'   => $meta,
			);
		}
		return array( 'status' => $status );
	}

	/**
	 * A list row.
	 *
	 * @param array $entry Entry.
	 * @return array
	 */
	private static function row( array $entry ) {
		$form   = self::form( $entry['form_id'] );
		$config = $form ? $form['config'] : array(
			'fields' => array(),
			'steps'  => array(),
		);
		list( $title, , $initials ) = Format::who( $config, $entry['data'], $entry['status'] );
		return array(
			'id'         => $entry['id'],
			'form_id'    => $entry['form_id'],
			'form'       => $form ? $form['title'] : __( 'Deleted form', 'formume' ),
			'status'     => $entry['status'],
			'starred'    => $entry['starred'],
			'created_at' => self::iso( $entry['created_at'] ),
			'title'      => $title,
			'initials'   => $initials,
			'snippet'    => Format::snippet( $config, $entry['data'], $entry['meta'], $entry['status'] ),
		);
	}

	/**
	 * Everything the detail pane shows.
	 *
	 * @param array $entry Entry.
	 * @return array
	 */
	private static function detail( array $entry ) {
		$form   = self::form( $entry['form_id'] );
		$config = $form ? $form['config'] : array(
			'fields' => array(),
			'steps'  => array(),
		);
		list( $title, $email, $initials ) = Format::who( $config, $entry['data'], $entry['status'] );

		$answers = array();
		$edit    = array();
		$known   = array();
		foreach ( Format::answer_fields( $config ) as $f ) {
			$known[] = $f['id'];
			$v       = isset( $entry['data'][ $f['id'] ] ) ? $entry['data'][ $f['id'] ] : null;
			$kind    = Types::kind( $f['type'] );
			$label   = '' !== $f['label'] ? $f['label'] : $f['id'];
			if ( null !== $v ) {
				$a = array(
					'id'    => $f['id'],
					'label' => $label,
					'type'  => $f['type'],
					'text'  => Format::text( $f, $v ),
					'wide'  => in_array( $kind, array( 'long', 'address', 'file', 'many' ), true ) || 12 === (int) $f['cols'],
				);
				if ( 'file' === $f['type'] ) {
					$a['files'] = array_map(
						static function ( $r ) use ( $entry ) {
							return array(
								'name' => (string) $r['name'],
								'size' => \Formume\Uploads\Service::human_size( (int) $r['size'] ),
								'url'  => Download::url( $entry['id'], (string) $r['id'] ),
							);
						},
						array_filter( (array) $v, 'is_array' )
					);
				}
				$answers[] = $a;
			}
			if ( ! in_array( $kind, array( 'file', 'calc' ), true ) && isset( Types::FREE[ $f['type'] ] ) ) {
				$edit[] = array(
					'id'      => $f['id'],
					'label'   => $label,
					'type'    => $f['type'],
					'kind'    => $kind,
					'value'   => $v,
					'options' => 'country' === $f['type'] ? self::country_options() : ( isset( $f['options'] ) ? array_map(
						static function ( $o ) {
							return array(
								'value' => (string) $o['value'],
								'label' => '' !== (string) $o['label'] ? (string) $o['label'] : (string) $o['value'],
							);
						},
						$f['options']
					) : array() ),
				);
			}
		}
		// Answers to fields that were removed from the form later are still shown.
		foreach ( $entry['data'] as $fid => $v ) {
			if ( ! in_array( $fid, $known, true ) && ( is_scalar( $v ) || is_array( $v ) ) && ! EntryRepository::file_ids( array( $v ) ) ) {
				$answers[] = array(
					'id'    => (string) $fid,
					'label' => (string) $fid,
					'type'  => 'text',
					'text'  => is_scalar( $v ) ? (string) $v : implode( ', ', array_filter( array_map( 'strval', array_filter( (array) $v, 'is_scalar' ) ) ) ),
					'wide'  => true,
				);
			}
		}

		$m    = $entry['meta'];
		$meta = array();
		if ( ! empty( $m['page'] ) ) {
			$meta['page'] = $m['page'];
		}
		if ( ! empty( $m['referrer'] ) ) {
			$meta['referrer'] = $m['referrer'];
		}
		if ( ! empty( $m['utm_campaign'] ) || ! empty( $m['utm_source'] ) ) {
			$meta['campaign'] = trim( ( isset( $m['utm_campaign'] ) ? $m['utm_campaign'] : '' ) . ( ! empty( $m['utm_source'] ) ? ' (' . $m['utm_source'] . ')' : '' ) );
		}
		if ( isset( $m['seconds'] ) ) {
			$meta['seconds'] = (int) $m['seconds'];
		}
		if ( ! empty( $m['device'] ) ) {
			$meta['device'] = $m['device'];
		}
		if ( ! empty( $m['spam'] ) ) {
			$meta['spam'] = \Formume\Spam\Gate::explain( $m['spam'] );
		}
		if ( 'partial' === $entry['status'] ) {
			$meta['stopped'] = Format::stopped_at( $config, $m );
			if ( ! empty( $m['resume'] ) ) {
				$meta['resume'] = true;
			}
		}
		if ( ! empty( $m['webhook'] ) ) {
			$meta['webhook'] = (string) $m['webhook'];
		}
		/**
		 * Extra lines for "Where they came from" in the entry (Formume Pro: payment). Each line: label, value, tone
		 * ('' | 'ok' | 'warn').
		 *
		 * @param array $lines Lines.
		 * @param array $entry Entry.
		 * @param array $form  Form or null.
		 */
		$lines = array();
		foreach ( (array) apply_filters( 'formume_entry_lines', array(), $entry, $form ) as $line ) {
			if ( is_array( $line ) && isset( $line['label'], $line['value'] ) ) {
				$lines[] = array(
					'label' => (string) $line['label'],
					'value' => (string) $line['value'],
					'tone'  => isset( $line['tone'] ) && in_array( $line['tone'], array( 'ok', 'warn' ), true ) ? $line['tone'] : '',
				);
			}
		}
		$meta['lines'] = $lines;

		return array(
			'id'         => $entry['id'],
			'form_id'    => $entry['form_id'],
			'form'       => $form ? $form['title'] : __( 'Deleted form', 'formume' ),
			'status'     => $entry['status'],
			'starred'    => $entry['starred'],
			'created_at' => self::iso( $entry['created_at'] ),
			'title'      => $title,
			'email'      => $email,
			'initials'   => $initials,
			'answers'    => $answers,
			'edit'       => $form ? $edit : array(),
			'meta'       => $meta,
			'notes'      => self::notes( $entry['id'] ),
		);
	}

	/**
	 * Notes as the detail pane shows them.
	 *
	 * @param int $entry_id Entry id.
	 * @return array
	 */
	private static function notes( $entry_id ) {
		$me = get_current_user_id();
		return array_map(
			static function ( $n ) use ( $me ) {
				$user = get_userdata( (int) $n['user_id'] );
				return array(
					'id'   => (int) $n['id'],
					'text' => $n['note'],
					'user' => $user ? $user->display_name : __( 'Someone', 'formume' ),
					'at'   => EntriesController::iso( $n['created_at'] ),
					'mine' => (int) $n['user_id'] === $me || current_user_can( 'manage_options' ),
				);
			},
			NoteRepository::for_entry( $entry_id )
		);
	}

	/**
	 * Countries for the edit form's list.
	 *
	 * @return array
	 */
	private static function country_options() {
		$out = array();
		foreach ( Countries::all() as $code => $name ) {
			$out[] = array(
				'value' => $code,
				'label' => $name,
			);
		}
		return $out;
	}

	/**
	 * A stored UTC time as ISO 8601, so the browser shows it in the reader's own time.
	 *
	 * @param string $mysql Y-m-d H:i:s in UTC.
	 * @return string
	 */
	public static function iso( $mysql ) {
		return str_replace( ' ', 'T', (string) $mysql ) . 'Z';
	}

	/**
	 * A form, read once per request.
	 *
	 * @param int $id Form id.
	 * @return array|null
	 */
	private static function form( $id ) {
		if ( ! array_key_exists( $id, self::$forms ) ) {
			self::$forms[ $id ] = FormRepository::find( $id );
		}
		return self::$forms[ $id ];
	}

	/**
	 * 403 for deleting for good without being a site administrator (Team access roles can move entries to the trash).
	 *
	 * @return \WP_Error
	 */
	private static function admins_only() {
		return new \WP_Error( 'formume_forbidden', __( 'Only site administrators can delete entries for good. Move them to the trash instead.', 'formume' ), array( 'status' => 403 ) );
	}

	/**
	 * 404.
	 *
	 * @return \WP_Error
	 */
	private static function missing() {
		return new \WP_Error( 'formume_missing', __( 'That entry does not exist.', 'formume' ), array( 'status' => 404 ) );
	}
}
