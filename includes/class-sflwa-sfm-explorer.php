<?php
/**
 * Frontend [sfm_folder] Shortcode & Scoped Directory Tree Explorer
 *
 * @package    SFLWA_Scoped_File_Manager
 * @subpackage Includes
 * @version    0.1.0
 * @file-ver   0.1.5
 * @since      0.1.0
 * @author     SFLWA
 * @license    GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SFLWA_SFM_Explorer {

	/**
	 * Shortcode tag.
	 *
	 * @var string
	 */
	public const SHORTCODE_TAG = 'sfm_folder';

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

		add_shortcode( self::SHORTCODE_TAG, [ $this, 'render_shortcode' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'register_assets' ] );
	}

	/**
	 * Register frontend explorer styles and scripts.
	 *
	 * @return void
	 */
	public function register_assets(): void {
		$css_file = SFLWA_SFM_PLUGIN_DIR . 'assets/css/sflwa-sfm-explorer.css';
		$js_file  = SFLWA_SFM_PLUGIN_DIR . 'assets/js/sflwa-sfm-explorer.js';
		$css_ver  = file_exists( $css_file ) ? (string) filemtime( $css_file ) : SFLWA_SFM_VERSION;
		$js_ver   = file_exists( $js_file ) ? (string) filemtime( $js_file ) : SFLWA_SFM_VERSION;

		wp_register_style(
			'sflwa-sfm-explorer',
			SFLWA_SFM_PLUGIN_URL . 'assets/css/sflwa-sfm-explorer.css',
			[ 'dashicons' ],
			SFLWA_SFM_VERSION . '-' . $css_ver
		);

		wp_register_script(
			'sflwa-sfm-explorer',
			SFLWA_SFM_PLUGIN_URL . 'assets/js/sflwa-sfm-explorer.js',
			[],
			SFLWA_SFM_VERSION . '-' . $js_ver,
			true
		);
	}

	/**
	 * Normalize sort mode.
	 *
	 * @param string $sort Raw sort attribute.
	 * @return string
	 */
	private function normalize_sort( string $sort ): string {
		$clean = strtolower( sanitize_key( $sort ) );
		return in_array( $clean, [ 'alpha', 'date' ], true ) ? $clean : 'alpha';
	}

	/**
	 * Normalize sort order.
	 *
	 * @param string $sort  Normalized sort mode.
	 * @param string $order Raw order attribute.
	 * @return string
	 */
	private function normalize_order( string $sort, string $order ): string {
		$clean = strtolower( sanitize_key( $order ) );
		if ( in_array( $clean, [ 'asc', 'desc' ], true ) ) {
			return $clean;
		}
		return 'date' === $sort ? 'desc' : 'asc';
	}

	/**
	 * Compare two tree nodes according to sort mode and direction.
	 *
	 * @param array<string, mixed> $a     Node A.
	 * @param array<string, mixed> $b     Node B.
	 * @param string               $sort  Sort mode (alpha|date).
	 * @param string               $order Sort direction (asc|desc).
	 * @return int
	 */
	private function compare_nodes( array $a, array $b, string $sort, string $order ): int {
		$dir = 'desc' === $order ? -1 : 1;

		if ( 'date' === $sort ) {
			$mtime_a = isset( $a['mtime'] ) ? (int) $a['mtime'] : 0;
			$mtime_b = isset( $b['mtime'] ) ? (int) $b['mtime'] : 0;
			if ( $mtime_a !== $mtime_b ) {
				return ( $mtime_a <=> $mtime_b ) * $dir;
			}
		}

		$name_a = isset( $a['name'] ) ? (string) $a['name'] : '';
		$name_b = isset( $b['name'] ) ? (string) $b['name'] : '';
		$cmp    = strnatcasecmp( $name_a, $name_b );

		if ( 0 !== $cmp ) {
			return $cmp * $dir;
		}

		return strcmp( $name_a, $name_b ) * $dir;
	}

	/**
	 * Render the [sfm_folder] shortcode output.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render_shortcode( array|string $atts = [] ): string {
		$atts = shortcode_atts(
			[
				'path'  => '',
				'sort'  => 'alpha',
				'order' => '',
			],
			is_array( $atts ) ? $atts : [],
			self::SHORTCODE_TAG
		);

		$raw_path = is_string( $atts['path'] ) ? trim( $atts['path'] ) : '';
		$sort     = $this->normalize_sort( is_string( $atts['sort'] ) ? $atts['sort'] : 'alpha' );
		$order    = $this->normalize_order( $sort, is_string( $atts['order'] ) ? $atts['order'] : '' );

		$resolved = $this->container->resolve_in_container( $raw_path, true, 'dir' );

		if ( is_wp_error( $resolved ) ) {
			return sprintf(
				'<div class="sfm-explorer-error">%s</div>',
				esc_html( $resolved->get_error_message() )
			);
		}

		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( 'sflwa-sfm-explorer' );
		wp_enqueue_script( 'sflwa-sfm-explorer' );

		$tree_data = $this->scan_directory_tree(
			$resolved['target_real'],
			$resolved['root_real'],
			$resolved['rel_path'],
			$sort,
			$order
		);

		$instance_id = 'sfm-explorer-' . wp_generate_uuid4();
		$root_label  = '' === $resolved['rel_path'] ? '/' : '/' . $resolved['rel_path'];

		$payload = [
			'instanceId' => $instance_id,
			'rootLabel'  => $root_label,
			'sort'       => $sort,
			'order'      => $order,
			'tree'       => $tree_data,
			'i18n'       => [
				'selectFolder' => __( 'Select a folder from the directory tree to view files.', 'sflwa-scoped-file-manager' ),
				'noFiles'      => __( 'No files found in this folder.', 'sflwa-scoped-file-manager' ),
				'noMatches'    => __( 'No matching files found.', 'sflwa-scoped-file-manager' ),
				'viewFile'     => __( 'View', 'sflwa-scoped-file-manager' ),
			],
		];

		$json_payload = wp_json_encode(
			$payload,
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
		);

		if ( false === $json_payload ) {
			return sprintf(
				'<div class="sfm-explorer-error">%s</div>',
				esc_html__( 'Unable to encode directory explorer data.', 'sflwa-scoped-file-manager' )
			);
		}

		ob_start();
		?>
		<div id="<?php echo esc_attr( $instance_id ); ?>"
			 class="sfm-explorer-root"
			 data-sfm-config="<?php echo esc_attr( $json_payload ); ?>">
			<div class="sfm-exp-topbar">
				<div class="sfm-exp-path-indicator">
					<span class="sfm-exp-dot" aria-hidden="true"></span>
					<span class="sfm-exp-path-label"><?php echo esc_html( $root_label ); ?></span>
				</div>
				<div class="sfm-exp-search-wrap">
					<div class="sfm-exp-search-box">
						<span class="dashicons dashicons-search sfm-search-icon" aria-hidden="true"></span>
						<input type="search"
							   class="sfm-exp-search-input"
							   placeholder="<?php esc_attr_e( 'Search files...', 'sflwa-scoped-file-manager' ); ?>"
							   aria-label="<?php esc_attr_e( 'Search files', 'sflwa-scoped-file-manager' ); ?>">
						<button type="button"
								class="sfm-exp-search-clear"
								aria-label="<?php esc_attr_e( 'Clear search', 'sflwa-scoped-file-manager' ); ?>"
								style="display:none;">&times;</button>
					</div>
					<div class="sfm-exp-scope-toggle">
						<button type="button" class="sfm-scope-btn">
							<?php esc_html_e( 'Search All Subfolders', 'sflwa-scoped-file-manager' ); ?>
						</button>
					</div>
				</div>
			</div>

			<div class="sfm-exp-layout">
				<aside class="sfm-exp-sidebar" aria-label="<?php esc_attr_e( 'Folder Navigation', 'sflwa-scoped-file-manager' ); ?>">
					<button type="button" class="sfm-exp-mobile-toggle" aria-expanded="false">
						<span class="sfm-mobile-toggle-text">
							<span class="dashicons dashicons-category" aria-hidden="true"></span>
							<span class="sfm-active-folder-name"><?php echo esc_html( $root_label ); ?></span>
						</span>
						<span class="dashicons dashicons-arrow-down-alt2 sfm-mobile-arrow" aria-hidden="true"></span>
					</button>
					<div class="sfm-exp-sidebar-head"><?php esc_html_e( 'Folders', 'sflwa-scoped-file-manager' ); ?></div>
					<nav class="sfm-exp-tree-nav"></nav>
				</aside>

				<section class="sfm-exp-content" aria-label="<?php esc_attr_e( 'Folder Contents', 'sflwa-scoped-file-manager' ); ?>">
					<div class="sfm-exp-content-head"><?php esc_html_e( 'Documents', 'sflwa-scoped-file-manager' ); ?></div>
					<div class="sfm-exp-files-container"></div>
				</section>
			</div>

			<div class="sfm-exp-statusbar" aria-live="polite">
				<span class="sfm-exp-status-count"></span>
				<span class="sfm-exp-status-sort"></span>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Recursively scan a scoped folder inside the active container to build the tree and file list.
	 *
	 * @param string $dir_real  Verified real path to scan.
	 * @param string $root_real Verified container root path.
	 * @param string $rel_path  Relative path from container root.
	 * @param string $sort      Sort mode (alpha|date).
	 * @param string $order     Sort direction (asc|desc).
	 * @return array<int, array<string, mixed>>
	 */
	private function scan_directory_tree(
		string $dir_real,
		string $root_real,
		string $rel_path,
		string $sort = 'alpha',
		string $order = 'asc'
	): array {
		if ( is_link( $dir_real ) || ! is_dir( $dir_real ) ) {
			return [];
		}

		$entries = scandir( $dir_real );
		if ( false === $entries ) {
			return [];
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
			if ( false === $real_entry || ! $this->container->is_path_within_root( $real_entry, $root_real ) ) {
				continue;
			}

			$entry_rel = '' === $rel_path ? $entry : $rel_path . '/' . $entry;

			if ( is_dir( $real_entry ) ) {
				$child_nodes = $this->scan_directory_tree( $real_entry, $root_real, $entry_rel, $sort, $order );
				$sub_folders = array_values(
					array_filter(
						$child_nodes,
						static fn( array $n ): bool => empty( $n['is_file'] )
					)
				);
				$sub_files   = array_values(
					array_filter(
						$child_nodes,
						static fn( array $n ): bool => ! empty( $n['is_file'] )
					)
				);

				$folders[] = [
					'name'     => $entry,
					'rel_path' => $entry_rel,
					'mtime'    => (int) @filemtime( $real_entry ),
					'files'    => $sub_files,
					'children' => $sub_folders,
					'is_file'  => false,
				];
			} elseif ( is_file( $real_entry ) ) {
				$size_bytes = filesize( $real_entry );
				$ext        = strtolower( (string) pathinfo( $entry, PATHINFO_EXTENSION ) );
				$view_url   = $this->build_view_url( $entry_rel );

				$files[] = [
					'name'     => $entry,
					'rel_path' => $entry_rel,
					'ext'      => $ext,
					'mtime'    => (int) @filemtime( $real_entry ),
					'size'     => size_format( false !== $size_bytes ? (int) $size_bytes : 0 ),
					'url'      => $view_url,
					'is_file'  => true,
				];
			}
		}

		usort(
			$folders,
			fn( array $a, array $b ): int => $this->compare_nodes( $a, $b, $sort, $order )
		);
		usort(
			$files,
			fn( array $a, array $b ): int => $this->compare_nodes( $a, $b, $sort, $order )
		);

		return array_merge( $folders, $files );
	}

	/**
	 * Build a PHP endpoint view URL for a file inside the scoped container.
	 *
	 * @param string $file_rel Relative path inside container.
	 * @return string
	 */
	private function build_view_url( string $file_rel ): string {
		$clean_rel = ltrim( str_replace( '\\', '/', $file_rel ), '/' );
		if ( '' === $clean_rel ) {
			return '';
		}

		return add_query_arg(
			[
				'action' => 'sflwa_sfm_view_doc',
				'file'   => rawurlencode( $clean_rel ),
			],
			admin_url( 'admin-ajax.php' )
		);
	}
}
