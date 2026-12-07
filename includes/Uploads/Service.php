<?php
/**
 * File upload: take a file into the private pending folder, check the tickets on submit, and move files into an entry.
 *
 * @package Formume
 */

namespace Formume\Uploads;

defined( 'ABSPATH' ) || exit;

/**
 * Two-step transfer: each file is sent on its own as soon as it is chosen (POST /upload/{form}) and comes back as a
 * signed ticket; the form's submit carries tickets, never files. Pending files nobody sends are deleted after a day.
 */
final class Service {

	const MAX_FILES = 5;

	/**
	 * Most bytes that may wait in the pending folder at once (500 MB).
	 */
	const PENDING_CAP = 524288000;

	/**
	 * The server's own upload limit in MB (php.ini / WordPress).
	 *
	 * @return int
	 */
	public static function server_cap_mb() {
		$bytes = function_exists( 'wp_max_upload_size' ) ? (int) wp_max_upload_size() : 8 * 1048576;
		return max( 1, (int) floor( $bytes / 1048576 ) );
	}

	/**
	 * Takes one uploaded file for a field. Returns array( id, ticket, name, size ) or a WP_Error that says how to fix it.
	 *
	 * @param array $form  Published form.
	 * @param array $field The file field.
	 * @param array $file  One entry of $_FILES.
	 * @return array|\WP_Error
	 */
	public static function take( array $form, array $field, array $file ) {
		if ( ! empty( $file['error'] ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( (string) $file['tmp_name'] ) ) {
			return new \WP_Error( 'formume_upload_failed', __( 'The file could not be uploaded. Please try again.', 'formume' ), array( 'status' => 400 ) );
		}
		$name  = Policy::clean_name( isset( $file['name'] ) ? (string) $file['name'] : '' );
		$size  = isset( $file['size'] ) ? (int) $file['size'] : 0;
		$mode  = Policy::mode( isset( $field['accept'] ) ? $field['accept'] : 'documents' );
		$max   = min( self::server_cap_mb(), max( 1, isset( $field['maxMb'] ) ? (int) $field['maxMb'] : 5 ) );
		$extra = array_map( 'strval', (array) apply_filters( 'formume_upload_allowed_extensions', array(), $field, $form ) );
		$extra = array_values( array_diff( array_map( 'strtolower', $extra ), Policy::BLOCKED ) );

		$problem = Policy::judge( $name, $size, $mode, $max, $extra );
		if ( null !== $problem ) {
			return self::refuse( $problem, $max );
		}

		// The file's real contents decide, not its name or what the browser says.
		$sniffed = '';
		if ( function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			if ( $finfo ) {
				$sniffed = (string) finfo_file( $finfo, (string) $file['tmp_name'] );
				finfo_close( $finfo );
			}
		}
		$is_image = in_array( Policy::extension( $name ), Policy::IMAGES, true );
		if ( Policy::mime_blocked( $sniffed ) || ( $is_image && 0 !== strpos( $sniffed, 'image/' ) ) || ( $is_image && false === @getimagesize( (string) $file['tmp_name'] ) ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- getimagesize() warns on files that are not images, which is the answer we want.
			return self::refuse( 'type', $max );
		}
		$check = wp_check_filetype_and_ext( (string) $file['tmp_name'], $name );
		if ( 'any' !== $mode && empty( $check['ext'] ) && ! in_array( Policy::extension( $name ), $extra, true ) ) {
			return self::refuse( 'type', $max );
		}

		// Files nobody has sent yet are capped in total, so uploads alone cannot fill the disk.
		if ( Storage::pending_bytes() + $size > self::PENDING_CAP ) {
			return new \WP_Error( 'formume_upload_busy', __( 'Uploads are busy right now. Please try again in a few minutes.', 'formume' ), array( 'status' => 503 ) );
		}
		$dir = Storage::dir( 'pending' );
		if ( '' === $dir ) {
			return new \WP_Error( 'formume_upload_failed', __( 'The file could not be saved on this site.', 'formume' ), array( 'status' => 500 ) );
		}
		$id = Storage::new_id();
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		// WordPress moves the file (move_uploaded_file is not allowed in plugins). The folder and the random name are ours.
		$base     = Storage::base(); // Read before the filter is added: wp_upload_dir() runs the filter itself.
		$redirect = static function ( $dirs ) use ( $dir, $base ) {
			$dirs['path']    = $dir;
			$dirs['basedir'] = $base;
			$dirs['subdir']  = '/pending';
			$dirs['url']     = '';
			$dirs['baseurl'] = '';
			return $dirs;
		};
		add_filter( 'upload_dir', $redirect );
		$moved = wp_handle_upload(
			$file,
			array(
				'test_form'                => false,
				'test_type'                => false,
				'unique_filename_callback' => static function () use ( $id ) {
					return $id . '.dat';
				},
			)
		);
		remove_filter( 'upload_dir', $redirect );
		if ( ! is_array( $moved ) || ! empty( $moved['error'] ) || ! is_file( Storage::path( 'pending', $id ) ) ) {
			return new \WP_Error( 'formume_upload_failed', __( 'The file could not be saved on this site.', 'formume' ), array( 'status' => 500 ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a small record next to our own file.
		file_put_contents(
			Storage::meta_path( $id ),
			wp_json_encode(
				array(
					'form'  => (int) $form['id'],
					'field' => (string) $field['id'],
					'name'  => $name,
					'size'  => $size,
					'mime'  => $sniffed,
				)
			)
		);
		return array(
			'ticket' => Token::make( (int) $form['id'], $id, time() + Token::LIFETIME, wp_salt( 'auth' ) ),
			'name'   => $name,
			'size'   => $size,
		);
	}

	/**
	 * Checks the tickets posted for one file field. Returns array( records, error ).
	 * Nothing is moved here: the files join the entry only once everything else is fine (see commit()).
	 *
	 * @param int   $form_id Form id.
	 * @param array $field   File field.
	 * @param mixed $tickets Posted tickets.
	 * @return array
	 */
	public static function verify( $form_id, array $field, $tickets ) {
		$tickets = is_array( $tickets ) ? array_values( array_filter( $tickets, 'is_string' ) ) : array();
		$records = array();
		$max     = isset( $field['max'] ) ? max( 1, min( self::MAX_FILES, (int) $field['max'] ) ) : 1;
		if ( count( $tickets ) > $max ) {
			/* translators: %d: number of files allowed. */
			return array( array(), sprintf( _n( 'Add at most %d file.', 'Add at most %d files.', $max, 'formume' ), $max ) );
		}
		foreach ( $tickets as $ticket ) {
			$file_id = Token::file_id( $ticket, (int) $form_id, time(), wp_salt( 'auth' ) );
			$meta    = null === $file_id ? null : json_decode( (string) @file_get_contents( Storage::meta_path( $file_id ) ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the record may be gone; a local file in our folder.
			if ( null === $file_id || ! is_array( $meta ) || (int) $meta['form'] !== (int) $form_id || (string) $meta['field'] !== (string) $field['id'] || ! is_file( Storage::path( 'pending', $file_id ) ) ) {
				return array( array(), __( 'A file was lost before the form was sent. Please add it again.', 'formume' ) );
			}
			$records[] = array(
				'id'   => $file_id,
				'name' => (string) $meta['name'],
				'size' => (int) $meta['size'],
				'mime' => (string) $meta['mime'],
			);
		}
		if ( ! $records && ! empty( $field['required'] ) ) {
			return array( array(), __( 'Add a file.', 'formume' ) );
		}
		return array( $records, '' );
	}

	/**
	 * Moves the verified files of an entry from pending into the files folder (the moment they become part of it).
	 *
	 * @param array $config Form JSON.
	 * @param array $data   Entry answers (file fields hold records from verify()).
	 * @return bool False when a file could not be moved.
	 */
	public static function commit( array $config, array $data ) {
		$ids = self::ids_in( $config, $data );
		if ( ! $ids ) {
			return true;
		}
		if ( '' === Storage::dir( 'files' ) ) {
			return false;
		}
		foreach ( $ids as $id ) {
			// A file joins one entry only: if another send already took it, this one fails cleanly.
			if ( ! @rename( Storage::path( 'pending', $id ), Storage::path( 'files', $id ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged -- inside our own private folder; a failed move is reported by the return value.
				return false;
			}
			wp_delete_file( Storage::meta_path( $id ) );
			/**
			 * Fires after a file joined an entry.
			 *
			 * @param string $id File id.
			 */
			do_action( 'formume_file_saved', $id );
		}
		return true;
	}

	/**
	 * File ids held by an entry's answers.
	 *
	 * @param array $config Form JSON.
	 * @param array $data   Entry answers.
	 * @return string[]
	 */
	public static function ids_in( array $config, array $data ) {
		$ids = array();
		foreach ( $config['fields'] as $f ) {
			if ( 'file' !== $f['type'] || empty( $data[ $f['id'] ] ) || ! is_array( $data[ $f['id'] ] ) ) {
				continue;
			}
			foreach ( $data[ $f['id'] ] as $rec ) {
				if ( is_array( $rec ) && isset( $rec['id'] ) && preg_match( '/^[a-f0-9]{20}$/', (string) $rec['id'] ) ) {
					$ids[] = (string) $rec['id'];
				}
			}
		}
		return $ids;
	}

	/**
	 * Daily clean-up: pending files older than a day.
	 */
	public static function cleanup() {
		Storage::purge_pending( Token::LIFETIME );
	}

	/**
	 * "1.8 MB" / "320 KB".
	 *
	 * @param int $bytes Size.
	 * @return string
	 */
	public static function human_size( $bytes ) {
		return $bytes >= 1048576 ? round( $bytes / 1048576, 1 ) . ' MB' : max( 1, (int) round( $bytes / 1024 ) ) . ' KB';
	}

	/**
	 * A refusal that says how to fix it.
	 *
	 * @param string $problem empty | too_big | type.
	 * @param int    $max     Size limit in MB.
	 * @return \WP_Error
	 */
	private static function refuse( $problem, $max ) {
		$messages = array(
			'empty'   => __( 'That file is empty. Choose another one.', 'formume' ),
			/* translators: %d: megabytes. */
			'too_big' => sprintf( __( 'That file is too large. Choose one under %d MB.', 'formume' ), $max ),
			'type'    => __( 'This type of file is not accepted here. Use one of the types shown in the upload box.', 'formume' ),
		);
		return new \WP_Error( 'formume_upload_' . $problem, $messages[ $problem ], array( 'status' => 'too_big' === $problem ? 413 : 422 ) );
	}
}
