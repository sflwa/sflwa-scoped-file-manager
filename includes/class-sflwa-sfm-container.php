<?php
/**
 * Container Boundary, Path Resolution & Upload Validation Helper
 *
 * @package    SFLWA_Scoped_File_Manager
 * @subpackage Includes
 * @version    0.1.0
 * @file-ver   0.1.1
 * @since      0.1.0
 * @author     SFLWA
 * @license    GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SFLWA_SFM_Container {

	/**
	 * Disallowed executable, script, and server-configuration extensions.
	 *
	 * @var array<int, string>
	 */
	private const BLOCKED_EXTENSIONS = [
		'php',
		'php3',
		'php4',
		'php5',
		'php7',
		'php8',
		'phtml',
		'phar',
		'cgi',
		'pl',
		'py',
		'rb',
		'sh',
		'bash',
		'exe',
		'com',
		'bat',
		'cmd',
		'htaccess',
		'htpasswd',
	];

	/**
	 * Normalize and validate a relative path inside a target root directory.
	 * Rejects null bytes, drive prefixes, backslashes/traversal segments, and symlink escapes.
	 *
	 * @param string $rel_path  Raw relative path.
	 * @param string $base_dir  Real path of the boundary root directory.
	 * @return string|\WP_Error Normalized relative path ('' for root) or WP_Error.
	 */
	public function sanitize_rel_path( string $rel_path, string $base_dir = '' ): string|\WP_Error {
		if ( str_contains( $rel_path, "\0" ) ) {
			return new \WP_Error(
				'sflwa_sfm_null_byte',
				__( 'Invalid path: null bytes are not allowed.', 'sflwa-scoped-file-manager' )
			);
		}

		$normalized = str_replace( '\\', '/', trim( $rel_path ) );
		$normalized = trim( $normalized, '/' );

		if ( '' === $normalized ) {
			return '';
		}

		if ( preg_match( '/^[A-Za-z]:/', $normalized ) ) {
			return new \WP_Error(
				'sflwa_sfm_drive_path',
				__( 'Invalid path: drive prefixes are not allowed.', 'sflwa-scoped-file-manager' )
			);
		}

		$parts       = explode( '/', $normalized );
		$clean_parts = [];

		foreach ( $parts as $part ) {
			if ( '' === $part || '.' === $part ) {
				continue;
			}
			if ( '..' === $part ) {
				return new \WP_Error(
					'sflwa_sfm_traversal',
					__( 'Invalid path: parent directory traversal (..) is not allowed.', 'sflwa-scoped-file-manager' )
				);
			}
			$clean_part = preg_replace( '/[\x00-\x1F\x7F]/', '', $part );
			if ( '' === $clean_part || '.' === $clean_part || '..' === $clean_part ) {
				continue;
			}
			$clean_parts[] = $clean_part;
		}

		$clean_rel = implode( '/', $clean_parts );

		if ( '' !== $base_dir ) {
			$real_base = realpath( $base_dir );
			if ( false === $real_base ) {
				return new \WP_Error(
					'sflwa_sfm_missing_base',
					__( 'Base directory does not exist or cannot be resolved.', 'sflwa-scoped-file-manager' )
				);
			}

			$candidate = $real_base . DIRECTORY_SEPARATOR . str_replace( '/', DIRECTORY_SEPARATOR, $clean_rel );
			if ( file_exists( $candidate ) || is_link( $candidate ) ) {
				if ( is_link( $candidate ) ) {
					return new \WP_Error(
						'sflwa_sfm_symlink_rejected',
						__( 'Symbolic links are not allowed.', 'sflwa-scoped-file-manager' )
					);
				}

				$real_candidate = realpath( $candidate );
				if ( false === $real_candidate || ! $this->is_path_within_root( $real_candidate, $real_base ) ) {
					return new \WP_Error(
						'sflwa_sfm_outside_base',
						__( 'Resolved path escapes the allowed directory boundary.', 'sflwa-scoped-file-manager' )
					);
				}
			}
		}

		return $clean_rel;
	}

	/**
	 * Check whether a resolved target path is equal to or inside a resolved root path.
	 *
	 * @param string $candidate_real Resolved candidate path.
	 * @param string $root_real      Resolved boundary root path.
	 * @return bool
	 */
	public function is_path_within_root( string $candidate_real, string $root_real ): bool {
		$norm_candidate = rtrim( str_replace( '\\', '/', $candidate_real ), '/' );
		$norm_root      = rtrim( str_replace( '\\', '/', $root_real ), '/' );

		if ( '' === $norm_candidate || '' === $norm_root ) {
			return false;
		}

		if ( $norm_candidate === $norm_root ) {
			return true;
		}

		return str_starts_with( $norm_candidate . '/', $norm_root . '/' );
	}

	/**
	 * Validate a candidate container root relative to WP_CONTENT_DIR.
	 *
	 * @param string $root_rel_path Relative path inside WP_CONTENT_DIR ('' = wp-content itself).
	 * @return array{wp_content_real: string, root_real: string, root_rel: string}|\WP_Error
	 */
	public function validate_container_root( string $root_rel_path ): array|\WP_Error {
		if ( ! defined( 'WP_CONTENT_DIR' ) ) {
			return new \WP_Error(
				'sflwa_sfm_no_wp_content',
				__( 'WP_CONTENT_DIR is not defined.', 'sflwa-scoped-file-manager' )
			);
		}

		$wp_content_real = realpath( WP_CONTENT_DIR );
		if ( false === $wp_content_real || ! is_dir( $wp_content_real ) ) {
			return new \WP_Error(
				'sflwa_sfm_invalid_wp_content',
				__( 'Unable to resolve WP_CONTENT_DIR.', 'sflwa-scoped-file-manager' )
			);
		}

		$clean_rel = $this->sanitize_rel_path( $root_rel_path, $wp_content_real );
		if ( is_wp_error( $clean_rel ) ) {
			return $clean_rel;
		}

		$target_path = '' === $clean_rel
			? $wp_content_real
			: $wp_content_real . DIRECTORY_SEPARATOR . str_replace( '/', DIRECTORY_SEPARATOR, $clean_rel );

		if ( is_link( $target_path ) ) {
			return new \WP_Error(
				'sflwa_sfm_root_symlink',
				__( 'Container root cannot be a symbolic link.', 'sflwa-scoped-file-manager' )
			);
		}

		if ( ! file_exists( $target_path ) || ! is_dir( $target_path ) ) {
			return new \WP_Error(
				'sflwa_sfm_root_not_dir',
				__( 'Selected container folder does not exist or is not a directory.', 'sflwa-scoped-file-manager' )
			);
		}

		$target_real = realpath( $target_path );
		if ( false === $target_real || ! $this->is_path_within_root( $target_real, $wp_content_real ) ) {
			return new \WP_Error(
				'sflwa_sfm_root_outside',
				__( 'Container root must remain inside wp-content.', 'sflwa-scoped-file-manager' )
			);
		}

		return [
			'wp_content_real' => $wp_content_real,
			'root_real'       => $target_real,
			'root_rel'        => $clean_rel,
		];
	}

	/**
	 * Retrieve the currently configured active container root.
	 *
	 * @return array{wp_content_real: string, root_real: string, root_rel: string}|\WP_Error
	 */
	public function get_active_root(): array|\WP_Error {
		$config   = get_option( SFLWA_SFM_OPTION_KEY, [] );
		$root_rel = is_array( $config ) ? (string) ( $config['root_rel_path'] ?? '' ) : '';

		return $this->validate_container_root( $root_rel );
	}

	/**
	 * Resolve a relative path inside the active container to a verified real filesystem path.
	 *
	 * @param string $rel_path       Relative path inside container.
	 * @param bool   $must_exist     Whether target must already exist.
	 * @param string $expected_type  'any', 'file', or 'dir' when $must_exist is true.
	 * @return array{root_real: string, target_real: string, rel_path: string}|\WP_Error
	 */
	public function resolve_in_container( string $rel_path, bool $must_exist = true, string $expected_type = 'any' ): array|\WP_Error {
		$active = $this->get_active_root();
		if ( is_wp_error( $active ) ) {
			return $active;
		}

		$root_real = $active['root_real'];
		$clean_rel = $this->sanitize_rel_path( $rel_path, $root_real );
		if ( is_wp_error( $clean_rel ) ) {
			return $clean_rel;
		}

		$candidate = '' === $clean_rel
			? $root_real
			: $root_real . DIRECTORY_SEPARATOR . str_replace( '/', DIRECTORY_SEPARATOR, $clean_rel );

		if ( is_link( $candidate ) ) {
			return new \WP_Error(
				'sflwa_sfm_target_symlink',
				__( 'Symbolic links are not permitted.', 'sflwa-scoped-file-manager' )
			);
		}

		if ( $must_exist ) {
			if ( ! file_exists( $candidate ) ) {
				return new \WP_Error(
					'sflwa_sfm_not_found',
					__( 'The requested file or folder does not exist.', 'sflwa-scoped-file-manager' )
				);
			}

			if ( 'file' === $expected_type && ! is_file( $candidate ) ) {
				return new \WP_Error(
					'sflwa_sfm_not_file',
					__( 'Target is not a valid file.', 'sflwa-scoped-file-manager' )
				);
			}

			if ( 'dir' === $expected_type && ! is_dir( $candidate ) ) {
				return new \WP_Error(
					'sflwa_sfm_not_dir',
					__( 'Target is not a valid directory.', 'sflwa-scoped-file-manager' )
				);
			}

			$target_real = realpath( $candidate );
			if ( false === $target_real || ! $this->is_path_within_root( $target_real, $root_real ) ) {
				return new \WP_Error(
					'sflwa_sfm_escape_attempt',
					__( 'Access denied: path is outside the allowed container.', 'sflwa-scoped-file-manager' )
				);
			}

			return [
				'root_real'   => $root_real,
				'target_real' => $target_real,
				'rel_path'    => $clean_rel,
			];
		}

		$parent_dir  = dirname( $candidate );
		$parent_real = realpath( $parent_dir );
		if ( false === $parent_real || ! $this->is_path_within_root( $parent_real, $root_real ) ) {
			return new \WP_Error(
				'sflwa_sfm_parent_outside',
				__( 'Target parent directory is outside the allowed container.', 'sflwa-scoped-file-manager' )
			);
		}

		$final_real = $parent_real . DIRECTORY_SEPARATOR . basename( $candidate );
		if ( ! $this->is_path_within_root( $final_real, $root_real ) ) {
			return new \WP_Error(
				'sflwa_sfm_final_outside',
				__( 'Target path escapes the allowed container.', 'sflwa-scoped-file-manager' )
			);
		}

		return [
			'root_real'   => $root_real,
			'target_real' => $final_real,
			'rel_path'    => $clean_rel,
		];
	}

	/**
	 * Validate an uploaded file name and extension against WordPress allowed types and blocked script extensions.
	 *
	 * @param string $filename Original uploaded filename.
	 * @return array{filename: string, ext: string, type: string}|\WP_Error
	 */
	public function validate_upload_filename( string $filename ): array|\WP_Error {
		$clean_name = sanitize_file_name( wp_basename( $filename ) );
		if ( '' === $clean_name || '.' === $clean_name || '..' === $clean_name ) {
			return new \WP_Error(
				'sflwa_sfm_bad_filename',
				sprintf(
					/* translators: %s: uploaded filename */
					__( '"%s" was rejected because the filename is invalid.', 'sflwa-scoped-file-manager' ),
					$filename
				)
			);
		}

		$ext = strtolower( pathinfo( $clean_name, PATHINFO_EXTENSION ) );
		if ( '' === $ext || in_array( $ext, self::BLOCKED_EXTENSIONS, true ) ) {
			return new \WP_Error(
				'sflwa_sfm_blocked_ext',
				sprintf(
					/* translators: 1: uploaded filename, 2: file extension */
					__( '"%1$s" was blocked for security reasons: executable, script, or server files (.%2$s) are not permitted.', 'sflwa-scoped-file-manager' ),
					$clean_name,
					'' !== $ext ? $ext : 'none'
				)
			);
		}

		$checked = wp_check_filetype_and_ext( $clean_name, $clean_name );
		if ( empty( $checked['ext'] ) || empty( $checked['type'] ) ) {
			return new \WP_Error(
				'sflwa_sfm_disallowed_type',
				sprintf(
					/* translators: 1: uploaded filename, 2: file extension */
					__( '"%1$s" was rejected because the file type (.%2$s) is not allowed by WordPress security rules.', 'sflwa-scoped-file-manager' ),
					$clean_name,
					$ext
				)
			);
		}

		return [
			'filename' => $clean_name,
			'ext'      => (string) $checked['ext'],
			'type'     => (string) $checked['type'],
		];
	}

	/**
	 * List immediate child folders inside WP_CONTENT_DIR for the settings folder picker.
	 *
	 * @param string $rel_path Relative path inside WP_CONTENT_DIR.
	 * @return array{current_rel: string, parent_rel: ?string, folders: array<int, array<string, mixed>>}|\WP_Error
	 */
	public function list_wp_content_subfolders( string $rel_path ): array|\WP_Error {
		if ( ! defined( 'WP_CONTENT_DIR' ) ) {
			return new \WP_Error(
				'sflwa_sfm_no_wp_content',
				__( 'WP_CONTENT_DIR is not defined.', 'sflwa-scoped-file-manager' )
			);
		}

		$wp_content_real = realpath( WP_CONTENT_DIR );
		if ( false === $wp_content_real || ! is_dir( $wp_content_real ) ) {
			return new \WP_Error(
				'sflwa_sfm_invalid_wp_content',
				__( 'Unable to resolve WP_CONTENT_DIR.', 'sflwa-scoped-file-manager' )
			);
		}

		$clean_rel = $this->sanitize_rel_path( $rel_path, $wp_content_real );
		if ( is_wp_error( $clean_rel ) ) {
			return $clean_rel;
		}

		$current_dir = '' === $clean_rel
			? $wp_content_real
			: $wp_content_real . DIRECTORY_SEPARATOR . str_replace( '/', DIRECTORY_SEPARATOR, $clean_rel );

		if ( is_link( $current_dir ) || ! is_dir( $current_dir ) ) {
			return new \WP_Error(
				'sflwa_sfm_invalid_folder',
				__( 'Folder does not exist or is a symbolic link.', 'sflwa-scoped-file-manager' )
			);
		}

		$current_real = realpath( $current_dir );
		if ( false === $current_real || ! $this->is_path_within_root( $current_real, $wp_content_real ) ) {
			return new \WP_Error(
				'sflwa_sfm_outside_wp_content',
				__( 'Folder is outside wp-content.', 'sflwa-scoped-file-manager' )
			);
		}

		$entries = scandir( $current_real );
		if ( false === $entries ) {
			return new \WP_Error(
				'sflwa_sfm_scan_failed',
				__( 'Unable to read directory contents.', 'sflwa-scoped-file-manager' )
			);
		}

		$folders = [];
		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}

			$full_entry = $current_real . DIRECTORY_SEPARATOR . $entry;
			if ( is_link( $full_entry ) || ! is_dir( $full_entry ) ) {
				continue;
			}

			$entry_real = realpath( $full_entry );
			if ( false === $entry_real || ! $this->is_path_within_root( $entry_real, $wp_content_real ) ) {
				continue;
			}

			$child_rel    = '' === $clean_rel ? $entry : $clean_rel . '/' . $entry;
			$has_children = false;
			$sub_entries  = scandir( $entry_real );
			if ( is_array( $sub_entries ) ) {
				foreach ( $sub_entries as $sub ) {
					if ( '.' === $sub || '..' === $sub ) {
						continue;
					}
					$sub_full = $entry_real . DIRECTORY_SEPARATOR . $sub;
					if ( ! is_link( $sub_full ) && is_dir( $sub_full ) ) {
						$has_children = true;
						break;
					}
				}
			}

			$folders[] = [
				'name'         => $entry,
				'rel_path'     => $child_rel,
				'has_children' => $has_children,
			];
		}

		$parent_rel = null;
		if ( '' !== $clean_rel ) {
			$parent_dir = dirname( $clean_rel );
			$parent_rel = '.' === $parent_dir ? '' : $parent_dir;
		}

		return [
			'current_rel' => $clean_rel,
			'parent_rel'  => $parent_rel,
			'folders'     => $folders,
		];
	}
}
