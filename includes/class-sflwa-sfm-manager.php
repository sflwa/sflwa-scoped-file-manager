<?php
/**
 * Scoped File & Folder Operations Manager (AJAX + Core Helpers)
 *
 * @package    SFLWA_Scoped_File_Manager
 * @subpackage Includes
 * @version    0.1.0
 * @file-ver   0.1.4
 * @since      0.1.0
 * @author     SFLWA
 * @license    GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SFLWA_SFM_Manager {

	/**
	 * Nonce action for admin file manager AJAX operations.
	 *
	 * @var string
	 */
	public const NONCE_ACTION = 'sflwa_sfm_manage_nonce';

	/**
	 * Container security/path helper.
	 *
	 * @var SFLWA_SFM_Container
	 */
	private SFLWA_SFM_Container $container;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->container = new SFLWA_SFM_Container();

		add_action( 'wp_ajax_sflwa_sfm_list_dir', [ $this, 'ajax_list_dir' ] );
		add_action( 'wp_ajax_sflwa_sfm_create_folder', [ $this, 'ajax_create_folder' ] );
		add_action( 'wp_ajax_sflwa_sfm_rename_item', [ $this, 'ajax_rename_item' ] );
		add_action( 'wp_ajax_sflwa_sfm_move_item', [ $this, 'ajax_move_item' ] );
		add_action( 'wp_ajax_sflwa_sfm_delete_item', [ $this, 'ajax_delete_item' ] );
		add_action( 'wp_ajax_sflwa_sfm_upload_files', [ $this, 'ajax_upload_files' ] );
	}

	/**
	 * Verify current request has valid nonce and administrator capability.
	 *
	 * @return bool
	 */
	private function verify_admin_request(): bool {
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce passed in AJAX payload and verified here.
		return false !== check_ajax_referer( self::NONCE_ACTION, 'nonce', false );
	}

	/**
	 * Initialize and return WP_Filesystem instance.
	 *
	 * @return \WP_Filesystem_Base|\WP_Error
	 */
	private function get_filesystem(): \WP_Filesystem_Base|\WP_Error {
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		global $wp_filesystem;
		if ( ! $wp_filesystem instanceof \WP_Filesystem_Base ) {
			WP_Filesystem();
		}

		if ( ! $wp_filesystem instanceof \WP_Filesystem_Base ) {
			return new \WP_Error(
				'sflwa_sfm_fs_unavailable',
				__( 'Unable to initialize WordPress filesystem.', 'sflwa-scoped-file-manager' )
			);
		}

		return $wp_filesystem;
	}

	/**
	 * Format a filesystem timestamp using the site's date and time format.
	 *
	 * @param int|false $timestamp Unix timestamp.
	 * @return string
	 */
	private function format_item_date( int|false $timestamp ): string {
		if ( false === $timestamp || $timestamp <= 0 ) {
			return '';
		}

		$date_format = (string) get_option( 'date_format', 'Y-m-d' );
		$time_format = (string) get_option( 'time_format', 'g:i a' );

		return wp_date( $date_format . ' ' . $time_format, $timestamp );
	}

	/**
	 * AJAX: List folders and files inside a relative path of the active container.
	 *
	 * @return void
	 */
	public function ajax_list_dir(): void {
		if ( ! $this->verify_admin_request() ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized request.', 'sflwa-scoped-file-manager' ) ], 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified via verify_admin_request() above.
		$rel_path = isset( $_POST['rel_path'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['rel_path'] ) ) : '';
		$resolved = $this->container->resolve_in_container( $rel_path, true, 'dir' );

		if ( is_wp_error( $resolved ) ) {
			wp_send_json_error( [ 'message' => $resolved->get_error_message() ], 400 );
		}

		$dir_real = $resolved['target_real'];
		$curr_rel = $resolved['rel_path'];
		$entries  = scandir( $dir_real );

		if ( false === $entries ) {
			wp_send_json_error( [ 'message' => __( 'Unable to read directory.', 'sflwa-scoped-file-manager' ) ], 500 );
		}

		$folders = [];
		$files   = [];

		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}

			$full_path = $dir_real . DIRECTORY_SEPARATOR . $entry;
			if ( is_link( $full_path ) ) {
				continue;
			}

			$real_entry = realpath( $full_path );
			if ( false === $real_entry || ! $this->container->is_path_within_root( $real_entry, $resolved['root_real'] ) ) {
				continue;
			}

			$item_rel  = '' === $curr_rel ? $entry : $curr_rel . '/' . $entry;
			$item_date = $this->format_item_date( filemtime( $real_entry ) );

			if ( is_dir( $real_entry ) ) {
				$folders[] = [
					'name'     => $entry,
					'rel_path' => $item_rel,
					'date'     => $item_date,
				];
			} elseif ( is_file( $real_entry ) ) {
				$size_bytes = filesize( $real_entry );
				$ext        = strtoupper( (string) pathinfo( $entry, PATHINFO_EXTENSION ) );
				$files[]    = [
					'name'     => $entry,
					'rel_path' => $item_rel,
					'ext'      => '' !== $ext ? $ext : 'FILE',
					'size'     => size_format( false !== $size_bytes ? (int) $size_bytes : 0 ),
					'date'     => $item_date,
				];
			}
		}

		usort(
			$folders,
			static fn( array $a, array $b ): int => strnatcasecmp( (string) $a['name'], (string) $b['name'] )
		);
		usort(
			$files,
			static fn( array $a, array $b ): int => strnatcasecmp( (string) $a['name'], (string) $b['name'] )
		);

		$parent_rel = null;
		if ( '' !== $curr_rel ) {
			$parts      = explode( '/', $curr_rel );
			array_pop( $parts );
			$parent_rel = implode( '/', $parts );
		}

		wp_send_json_success(
			[
				'current_rel' => $curr_rel,
				'parent_rel'  => $parent_rel,
				'folders'     => $folders,
				'files'       => $files,
			]
		);
	}

	/**
	 * AJAX: Create a new subfolder inside the active container.
	 *
	 * @return void
	 */
	public function ajax_create_folder(): void {
		if ( ! $this->verify_admin_request() ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized request.', 'sflwa-scoped-file-manager' ) ], 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified via verify_admin_request() above.
		$parent_rel = isset( $_POST['parent_rel'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['parent_rel'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified via verify_admin_request() above.
		$folder_name = isset( $_POST['folder_name'] ) ? sanitize_file_name( wp_unslash( (string) $_POST['folder_name'] ) ) : '';

		if ( '' === $folder_name || '.' === $folder_name || '..' === $folder_name ) {
			wp_send_json_error( [ 'message' => __( 'Please provide a valid folder name.', 'sflwa-scoped-file-manager' ) ], 400 );
		}

		$parent_resolved = $this->container->resolve_in_container( $parent_rel, true, 'dir' );
		if ( is_wp_error( $parent_resolved ) ) {
			wp_send_json_error( [ 'message' => $parent_resolved->get_error_message() ], 400 );
		}

		$new_rel      = '' === $parent_resolved['rel_path'] ? $folder_name : $parent_resolved['rel_path'] . '/' . $folder_name;
		$new_resolved = $this->container->resolve_in_container( $new_rel, false, 'dir' );
		if ( is_wp_error( $new_resolved ) ) {
			wp_send_json_error( [ 'message' => $new_resolved->get_error_message() ], 400 );
		}

		if ( file_exists( $new_resolved['target_real'] ) || is_link( $new_resolved['target_real'] ) ) {
			wp_send_json_error( [ 'message' => __( 'A file or folder with that name already exists.', 'sflwa-scoped-file-manager' ) ], 409 );
		}

		if ( ! wp_mkdir_p( $new_resolved['target_real'] ) ) {
			wp_send_json_error( [ 'message' => __( 'Failed to create folder.', 'sflwa-scoped-file-manager' ) ], 500 );
		}

		wp_send_json_success( [ 'message' => __( 'Folder created.', 'sflwa-scoped-file-manager' ) ] );
	}

	/**
	 * AJAX: Rename a file or folder inside the active container.
	 *
	 * @return void
	 */
	public function ajax_rename_item(): void {
		if ( ! $this->verify_admin_request() ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized request.', 'sflwa-scoped-file-manager' ) ], 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified via verify_admin_request() above.
		$item_rel = isset( $_POST['item_rel'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['item_rel'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified via verify_admin_request() above.
		$new_name = isset( $_POST['new_name'] ) ? sanitize_file_name( wp_unslash( (string) $_POST['new_name'] ) ) : '';

		if ( '' === $item_rel || '' === $new_name || '.' === $new_name || '..' === $new_name ) {
			wp_send_json_error( [ 'message' => __( 'Invalid item or target name.', 'sflwa-scoped-file-manager' ) ], 400 );
		}

		$source_resolved = $this->container->resolve_in_container( $item_rel, true, 'any' );
		if ( is_wp_error( $source_resolved ) ) {
			wp_send_json_error( [ 'message' => $source_resolved->get_error_message() ], 400 );
		}

		if ( $source_resolved['target_real'] === $source_resolved['root_real'] ) {
			wp_send_json_error( [ 'message' => __( 'Cannot rename the container root.', 'sflwa-scoped-file-manager' ) ], 400 );
		}

		if ( is_file( $source_resolved['target_real'] ) ) {
			$checked_file = $this->container->validate_upload_filename( $new_name );
			if ( is_wp_error( $checked_file ) ) {
				wp_send_json_error( [ 'message' => $checked_file->get_error_message() ], 400 );
			}
			$new_name = $checked_file['filename'];
		}

		$parent_rel = str_contains( $source_resolved['rel_path'], '/' )
			? dirname( $source_resolved['rel_path'] )
			: '';
		$dest_rel   = '' === $parent_rel ? $new_name : $parent_rel . '/' . $new_name;

		$dest_resolved = $this->container->resolve_in_container( $dest_rel, false, 'any' );
		if ( is_wp_error( $dest_resolved ) ) {
			wp_send_json_error( [ 'message' => $dest_resolved->get_error_message() ], 400 );
		}

		if ( file_exists( $dest_resolved['target_real'] ) || is_link( $dest_resolved['target_real'] ) ) {
			wp_send_json_error( [ 'message' => __( 'An item with that name already exists.', 'sflwa-scoped-file-manager' ) ], 409 );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Paths are verified inside realpath() container boundary.
		if ( ! rename( $source_resolved['target_real'], $dest_resolved['target_real'] ) ) {
			wp_send_json_error( [ 'message' => __( 'Unable to rename item.', 'sflwa-scoped-file-manager' ) ], 500 );
		}

		wp_send_json_success( [ 'message' => __( 'Item renamed.', 'sflwa-scoped-file-manager' ) ] );
	}

	/**
	 * AJAX: Move a file or folder to another folder inside the active container.
	 *
	 * @return void
	 */
	public function ajax_move_item(): void {
		if ( ! $this->verify_admin_request() ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized request.', 'sflwa-scoped-file-manager' ) ], 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified via verify_admin_request() above.
		$item_rel = isset( $_POST['item_rel'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['item_rel'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified via verify_admin_request() above.
		$dest_rel = isset( $_POST['dest_folder_rel'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['dest_folder_rel'] ) ) : '';

		if ( '' === $item_rel ) {
			wp_send_json_error( [ 'message' => __( 'Source item is required.', 'sflwa-scoped-file-manager' ) ], 400 );
		}

		$source_resolved = $this->container->resolve_in_container( $item_rel, true, 'any' );
		if ( is_wp_error( $source_resolved ) ) {
			wp_send_json_error( [ 'message' => $source_resolved->get_error_message() ], 400 );
		}

		if ( $source_resolved['target_real'] === $source_resolved['root_real'] ) {
			wp_send_json_error( [ 'message' => __( 'Cannot move the container root.', 'sflwa-scoped-file-manager' ) ], 400 );
		}

		$dest_dir_resolved = $this->container->resolve_in_container( $dest_rel, true, 'dir' );
		if ( is_wp_error( $dest_dir_resolved ) ) {
			wp_send_json_error( [ 'message' => $dest_dir_resolved->get_error_message() ], 400 );
		}

		$base_name   = basename( $source_resolved['target_real'] );
		$target_path = $dest_dir_resolved['target_real'] . DIRECTORY_SEPARATOR . $base_name;

		if ( is_dir( $source_resolved['target_real'] ) ) {
			$src_slash = rtrim( str_replace( '\\', '/', $source_resolved['target_real'] ), '/' ) . '/';
			$dst_slash = rtrim( str_replace( '\\', '/', $dest_dir_resolved['target_real'] ), '/' ) . '/';
			if ( $source_resolved['target_real'] === $dest_dir_resolved['target_real'] || str_starts_with( $dst_slash, $src_slash ) ) {
				wp_send_json_error( [ 'message' => __( 'Cannot move a folder into itself or its own subfolder.', 'sflwa-scoped-file-manager' ) ], 400 );
			}
		}

		if ( ! $this->container->is_path_within_root( $target_path, $source_resolved['root_real'] ) ) {
			wp_send_json_error( [ 'message' => __( 'Destination path escapes container boundary.', 'sflwa-scoped-file-manager' ) ], 403 );
		}

		if ( $source_resolved['target_real'] === $target_path ) {
			wp_send_json_success( [ 'message' => __( 'Item is already in that folder.', 'sflwa-scoped-file-manager' ) ] );
		}

		if ( file_exists( $target_path ) || is_link( $target_path ) ) {
			wp_send_json_error( [ 'message' => __( 'An item with that name already exists in the destination folder.', 'sflwa-scoped-file-manager' ) ], 409 );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Paths are verified inside realpath() container boundary.
		if ( ! rename( $source_resolved['target_real'], $target_path ) ) {
			wp_send_json_error( [ 'message' => __( 'Unable to move item.', 'sflwa-scoped-file-manager' ) ], 500 );
		}

		wp_send_json_success( [ 'message' => __( 'Item moved.', 'sflwa-scoped-file-manager' ) ] );
	}

	/**
	 * AJAX: Delete a file or recursively delete a directory inside the active container.
	 *
	 * @return void
	 */
	public function ajax_delete_item(): void {
		if ( ! $this->verify_admin_request() ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized request.', 'sflwa-scoped-file-manager' ) ], 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified via verify_admin_request() above.
		$item_rel = isset( $_POST['item_rel'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['item_rel'] ) ) : '';
		if ( '' === $item_rel ) {
			wp_send_json_error( [ 'message' => __( 'Item path is required.', 'sflwa-scoped-file-manager' ) ], 400 );
		}

		$resolved = $this->container->resolve_in_container( $item_rel, true, 'any' );
		if ( is_wp_error( $resolved ) ) {
			wp_send_json_error( [ 'message' => $resolved->get_error_message() ], 400 );
		}

		if ( $resolved['target_real'] === $resolved['root_real'] ) {
			wp_send_json_error( [ 'message' => __( 'Cannot delete the container root.', 'sflwa-scoped-file-manager' ) ], 400 );
		}

		$deleted = $this->delete_path_recursively( $resolved['target_real'], $resolved['root_real'] );
		if ( is_wp_error( $deleted ) ) {
			wp_send_json_error( [ 'message' => $deleted->get_error_message() ], 500 );
		}

		wp_send_json_success( [ 'message' => __( 'Item deleted.', 'sflwa-scoped-file-manager' ) ] );
	}

	/**
	 * Recursively remove a verified file or directory inside the container boundary.
	 *
	 * @param string $target_real Verified target path.
	 * @param string $root_real   Verified container root path.
	 * @return true|\WP_Error
	 */
	private function delete_path_recursively( string $target_real, string $root_real ): true|\WP_Error {
		if ( $target_real === $root_real || ! $this->container->is_path_within_root( $target_real, $root_real ) ) {
			return new \WP_Error( 'sflwa_sfm_delete_boundary', __( 'Refusing to delete outside container boundary.', 'sflwa-scoped-file-manager' ) );
		}

		if ( is_link( $target_real ) ) {
			return new \WP_Error( 'sflwa_sfm_delete_symlink', __( 'Refusing to follow or delete symbolic link.', 'sflwa-scoped-file-manager' ) );
		}

		$fs = $this->get_filesystem();
		if ( is_wp_error( $fs ) ) {
			return $fs;
		}

		if ( is_file( $target_real ) ) {
			if ( ! $fs->delete( $target_real, false, 'f' ) ) {
				return new \WP_Error( 'sflwa_sfm_unlink_failed', __( 'Failed to delete file.', 'sflwa-scoped-file-manager' ) );
			}
			return true;
		}

		if ( is_dir( $target_real ) ) {
			$items = scandir( $target_real );
			if ( false === $items ) {
				return new \WP_Error( 'sflwa_sfm_rmdir_scan', __( 'Failed to read directory before deletion.', 'sflwa-scoped-file-manager' ) );
			}

			foreach ( $items as $item ) {
				if ( '.' === $item || '..' === $item ) {
					continue;
				}
				$child_path = $target_real . DIRECTORY_SEPARATOR . $item;
				if ( is_link( $child_path ) ) {
					return new \WP_Error( 'sflwa_sfm_child_symlink', __( 'Symbolic link encountered inside directory.', 'sflwa-scoped-file-manager' ) );
				}
				$child_real = realpath( $child_path );
				if ( false === $child_real ) {
					return new \WP_Error( 'sflwa_sfm_child_resolve', __( 'Unable to resolve child path.', 'sflwa-scoped-file-manager' ) );
				}
				$res = $this->delete_path_recursively( $child_real, $root_real );
				if ( is_wp_error( $res ) ) {
					return $res;
				}
			}

			if ( ! $fs->rmdir( $target_real, false ) ) {
				return new \WP_Error( 'sflwa_sfm_rmdir_failed', __( 'Failed to remove directory.', 'sflwa-scoped-file-manager' ) );
			}
		}

		return true;
	}

	/**
	 * AJAX: Handle drag-and-drop or multi-file upload into a target folder inside the container.
	 *
	 * @return void
	 */
	public function ajax_upload_files(): void {
		if ( ! $this->verify_admin_request() ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized request.', 'sflwa-scoped-file-manager' ) ], 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified via verify_admin_request() above.
		$target_rel = isset( $_POST['target_rel'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['target_rel'] ) ) : '';
		$resolved   = $this->container->resolve_in_container( $target_rel, true, 'dir' );

		if ( is_wp_error( $resolved ) ) {
			wp_send_json_error( [ 'message' => $resolved->get_error_message() ], 400 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- Verified via verify_admin_request(); validated per item below.
		if ( empty( $_FILES['files'] ) || ! is_array( $_FILES['files'] ) ) {
			wp_send_json_error( [ 'message' => __( 'No files were uploaded.', 'sflwa-scoped-file-manager' ) ], 400 );
		}

		$fs = $this->get_filesystem();
		if ( is_wp_error( $fs ) ) {
			wp_send_json_error( [ 'message' => $fs->get_error_message() ], 500 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- Verified via verify_admin_request(); individual elements validated below.
		$raw_files = $_FILES['files'];
		$uploaded  = [];
		$errors    = [];

		$names     = isset( $raw_files['name'] ) && is_array( $raw_files['name'] ) ? $raw_files['name'] : [ $raw_files['name'] ?? '' ];
		$tmp_list  = isset( $raw_files['tmp_name'] ) && is_array( $raw_files['tmp_name'] ) ? $raw_files['tmp_name'] : [ $raw_files['tmp_name'] ?? '' ];
		$err_list  = isset( $raw_files['error'] ) && is_array( $raw_files['error'] ) ? $raw_files['error'] : [ $raw_files['error'] ?? UPLOAD_ERR_NO_FILE ];
		$size_list = isset( $raw_files['size'] ) && is_array( $raw_files['size'] ) ? $raw_files['size'] : [ $raw_files['size'] ?? 0 ];

		$max_bytes = (int) wp_max_upload_size();
		$count     = count( $names );

		for ( $i = 0; $i < $count; $i++ ) {
			$orig_name = (string) ( $names[ $i ] ?? '' );
			$tmp_name  = (string) ( $tmp_list[ $i ] ?? '' );
			$err_code  = (int) ( $err_list[ $i ] ?? UPLOAD_ERR_NO_FILE );
			$size_val  = (int) ( $size_list[ $i ] ?? 0 );

			if ( UPLOAD_ERR_OK !== $err_code ) {
				$errors[] = sprintf(
					/* translators: 1: filename, 2: PHP upload error code */
					__( '"%1$s" failed to upload (error code %2$d).', 'sflwa-scoped-file-manager' ),
					$orig_name,
					$err_code
				);
				continue;
			}

			if ( $max_bytes > 0 && $size_val > $max_bytes ) {
				$errors[] = sprintf(
					/* translators: 1: filename, 2: max upload size */
					__( '"%1$s" exceeds the maximum allowed upload size (%2$s).', 'sflwa-scoped-file-manager' ),
					$orig_name,
					size_format( $max_bytes )
				);
				continue;
			}

			$checked = $this->container->validate_upload_filename( $orig_name );
			if ( is_wp_error( $checked ) ) {
				$errors[] = $checked->get_error_message();
				continue;
			}

			$dest_file = $resolved['target_real'] . DIRECTORY_SEPARATOR . $checked['filename'];
			if ( ! $this->container->is_path_within_root( $dest_file, $resolved['root_real'] ) ) {
				$errors[] = sprintf(
					/* translators: %s: filename */
					__( '"%s" rejected: destination path is outside the allowed container.', 'sflwa-scoped-file-manager' ),
					$checked['filename']
				);
				continue;
			}

			if ( file_exists( $dest_file ) || is_link( $dest_file ) ) {
				$errors[] = sprintf(
					/* translators: %s: filename */
					__( '"%s" already exists in this folder.', 'sflwa-scoped-file-manager' ),
					$checked['filename']
				);
				continue;
			}

			if ( ! is_uploaded_file( $tmp_name ) || ! $fs->move( $tmp_name, $dest_file, true ) ) {
				$errors[] = sprintf(
					/* translators: %s: filename */
					__( 'Failed to save uploaded file "%s".', 'sflwa-scoped-file-manager' ),
					$checked['filename']
				);
				continue;
			}

			$uploaded[] = $checked['filename'];
		}

		if ( empty( $uploaded ) && ! empty( $errors ) ) {
			wp_send_json_error(
				[
					'message' => implode( ' ', $errors ),
					'errors'  => $errors,
				],
				400
			);
		}

		wp_send_json_success(
			[
				'uploaded' => $uploaded,
				'errors'   => $errors,
			]
		);
	}
}
