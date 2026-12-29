<?php
/**
 * Admin Menu, Container Root Settings & File Manager UI
 *
 * @package    SFLWA_Scoped_File_Manager
 * @subpackage Includes
 * @version    0.1.0
 * @file-ver   0.1.6
 * @since      0.1.0
 * @author     SFLWA
 * @license    GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SFLWA_SFM_Admin {

	/**
	 * Top-level admin menu slug for the file manager.
	 *
	 * @var string
	 */
	public const MENU_SLUG = 'sflwa-sfm-manager';

	/**
	 * Settings submenu slug.
	 *
	 * @var string
	 */
	public const SETTINGS_SLUG = 'sflwa-sfm-settings';

	/**
	 * Nonce action for saving settings.
	 *
	 * @var string
	 */
	public const SETTINGS_NONCE_ACTION = 'sflwa_sfm_save_settings_nonce';

	/**
	 * Nonce action for AJAX folder picker.
	 *
	 * @var string
	 */
	public const PICKER_NONCE_ACTION = 'sflwa_sfm_picker_nonce';

	/**
	 * Nonce action for admin file downloads.
	 *
	 * @var string
	 */
	public const DOWNLOAD_NONCE_ACTION = 'sflwa_sfm_admin_download_nonce';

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

		add_action( 'admin_menu', [ $this, 'register_menus' ] );
		add_action( 'admin_init', [ $this, 'handle_settings_save' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
		add_action( 'wp_ajax_sflwa_sfm_browse_wp_content', [ $this, 'ajax_browse_wp_content' ] );
		add_action( 'wp_ajax_sflwa_sfm_admin_download', [ $this, 'ajax_download_file' ] );
	}

	/**
	 * Register top-level and submenu pages under wp-admin.
	 *
	 * @return void
	 */
	public function register_menus(): void {
		add_menu_page(
			__( 'File Manager', 'sflwa-scoped-file-manager' ),
			__( 'File Manager', 'sflwa-scoped-file-manager' ),
			'manage_options',
			self::MENU_SLUG,
			[ $this, 'render_manager_page' ],
			'dashicons-portfolio',
			26
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'File Manager', 'sflwa-scoped-file-manager' ),
			__( 'File Manager', 'sflwa-scoped-file-manager' ),
			'manage_options',
			self::MENU_SLUG,
			[ $this, 'render_manager_page' ]
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Access Logs', 'sflwa-scoped-file-manager' ),
			__( 'Access Logs', 'sflwa-scoped-file-manager' ),
			'manage_options',
			SFLWA_SFM_Tracker::ADMIN_PAGE_SLUG,
			[ SFLWA_SFM_Tracker::class, 'render_admin_page' ]
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Container Settings', 'sflwa-scoped-file-manager' ),
			__( 'Settings', 'sflwa-scoped-file-manager' ),
			'manage_options',
			self::SETTINGS_SLUG,
			[ $this, 'render_settings_page' ]
		);
	}

	/**
	 * Handle saving container root and logging settings on the Settings page.
	 *
	 * @return void
	 */
	public function handle_settings_save(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked immediately below via check_admin_referer().
		if ( ! isset( $_POST['sflwa_sfm_save_settings'] ) ) {
			return;
		}

		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'sflwa-scoped-file-manager' ) );
		}

		check_admin_referer( self::SETTINGS_NONCE_ACTION );

		$raw_root       = isset( $_POST['root_rel_path'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['root_rel_path'] ) ) : '';
		$enable_logging = isset( $_POST['enable_logging'] ) ? 1 : 0;

		$validated_root = $this->container->validate_container_root( $raw_root );
		if ( is_wp_error( $validated_root ) ) {
			add_settings_error(
				SFLWA_SFM_OPTION_KEY,
				'sflwa_sfm_invalid_root',
				$validated_root->get_error_message(),
				'error'
			);
			return;
		}

		$clean_rel = $this->container->sanitize_rel_path( $raw_root );
		if ( is_wp_error( $clean_rel ) ) {
			add_settings_error(
				SFLWA_SFM_OPTION_KEY,
				'sflwa_sfm_invalid_rel',
				$clean_rel->get_error_message(),
				'error'
			);
			return;
		}

		update_option(
			SFLWA_SFM_OPTION_KEY,
			[
				'root_rel_path'  => $clean_rel,
				'enable_logging' => $enable_logging,
			],
			false
		);

		add_settings_error(
			SFLWA_SFM_OPTION_KEY,
			'sflwa_sfm_settings_saved',
			__( 'Container settings saved.', 'sflwa-scoped-file-manager' ),
			'updated'
		);
	}

	/**
	 * AJAX handler for browsing subdirectories inside WP_CONTENT_DIR for the folder picker.
	 *
	 * @return void
	 */
	public function ajax_browse_wp_content(): void {
		check_ajax_referer( self::PICKER_NONCE_ACTION, 'nonce' );

		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				[ 'message' => __( 'Unauthorized.', 'sflwa-scoped-file-manager' ) ],
				403
			);
		}

		$rel_path = isset( $_POST['rel_path'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['rel_path'] ) ) : '';
		$result   = $this->container->list_wp_content_subfolders( $rel_path );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => $result->get_error_message() ], 400 );
		}

		wp_send_json_success( $result );
	}

	/**
	 * AJAX/GET handler for downloading a single scoped file from the admin workspace.
	 *
	 * @return void
	 */
	public function ajax_download_file(): void {
		check_ajax_referer( self::DOWNLOAD_NONCE_ACTION, 'nonce' );

		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'sflwa-scoped-file-manager' ), 403 );
		}

		$rel_path = isset( $_REQUEST['rel_path'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['rel_path'] ) ) : '';
		if ( '' === $rel_path ) {
			wp_die( esc_html__( 'Missing file path.', 'sflwa-scoped-file-manager' ), 400 );
		}

		$resolved = $this->container->resolve_in_container( $rel_path, true, 'file' );
		if ( is_wp_error( $resolved ) ) {
			wp_die( esc_html( $resolved->get_error_message() ), 403 );
		}

		$file_path = $resolved['target_real'];
		if ( ! is_readable( $file_path ) ) {
			wp_die( esc_html__( 'File is not readable.', 'sflwa-scoped-file-manager' ), 404 );
		}

		$filename = wp_basename( $file_path );
		$filetype = wp_check_filetype_and_ext( $file_path, $filename );
		$mime     = ! empty( $filetype['type'] ) ? (string) $filetype['type'] : 'application/octet-stream';
		$size     = filesize( $file_path );

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'Content-Disposition: attachment; filename="' . rawurlencode( $filename ) . '"; filename*=UTF-8\'\'' . rawurlencode( $filename ) );
		header( 'X-Content-Type-Options: nosniff' );
		if ( false !== $size ) {
			header( 'Content-Length: ' . (string) $size );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		readfile( $file_path );
		exit;
	}

	/**
	 * Enqueue admin scripts and styles on plugin admin pages.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_admin_assets( string $hook_suffix ): void {
		$is_manager_page  = str_contains( $hook_suffix, self::MENU_SLUG ) && ! str_contains( $hook_suffix, self::SETTINGS_SLUG ) && ! str_contains( $hook_suffix, SFLWA_SFM_Tracker::ADMIN_PAGE_SLUG );
		$is_settings_page = str_contains( $hook_suffix, self::SETTINGS_SLUG );

		if ( ! $is_manager_page && ! $is_settings_page ) {
			return;
		}

		$css_file = SFLWA_SFM_PLUGIN_DIR . 'assets/css/sflwa-sfm-admin.css';
		$js_file  = SFLWA_SFM_PLUGIN_DIR . 'assets/js/sflwa-sfm-admin.js';
		$css_ver  = file_exists( $css_file ) ? (string) filemtime( $css_file ) : SFLWA_SFM_VERSION;
		$js_ver   = file_exists( $js_file ) ? (string) filemtime( $js_file ) : SFLWA_SFM_VERSION;

		wp_enqueue_style( 'dashicons' );

		wp_enqueue_style(
			'sflwa-sfm-admin',
			SFLWA_SFM_PLUGIN_URL . 'assets/css/sflwa-sfm-admin.css',
			[ 'dashicons' ],
			SFLWA_SFM_VERSION . '-' . $css_ver
		);

		wp_enqueue_script(
			'sflwa-sfm-admin',
			SFLWA_SFM_PLUGIN_URL . 'assets/js/sflwa-sfm-admin.js',
			[],
			SFLWA_SFM_VERSION . '-' . $js_ver,
			true
		);

		wp_localize_script(
			'sflwa-sfm-admin',
			'sflwaSfmAdmin',
			[
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'manageNonce'   => wp_create_nonce( SFLWA_SFM_Manager::NONCE_ACTION ),
				'pickerNonce'   => wp_create_nonce( self::PICKER_NONCE_ACTION ),
				'downloadNonce' => wp_create_nonce( self::DOWNLOAD_NONCE_ACTION ),
				'isManager'     => $is_manager_page ? 1 : 0,
				'isSettings'    => $is_settings_page ? 1 : 0,
				'wpContentLbl'  => __( 'wp-content (Root)', 'sflwa-scoped-file-manager' ),
				'i18n'          => [
					'loading'        => __( 'Loading...', 'sflwa-scoped-file-manager' ),
					'emptyFolder'    => __( 'This folder is empty.', 'sflwa-scoped-file-manager' ),
					'promptFolder'   => __( 'Enter new folder name:', 'sflwa-scoped-file-manager' ),
					'promptRename'   => __( 'Enter new name:', 'sflwa-scoped-file-manager' ),
					'confirmDelete'  => __( 'Are you sure you want to delete this item? Folders will be deleted along with their contents.', 'sflwa-scoped-file-manager' ),
					'selectFolder'   => __( 'Select This Folder', 'sflwa-scoped-file-manager' ),
					'browseSub'      => __( 'Open', 'sflwa-scoped-file-manager' ),
					'upLevel'        => __( 'Up One Level', 'sflwa-scoped-file-manager' ),
					'uploadComplete' => __( 'Upload complete.', 'sflwa-scoped-file-manager' ),
					'uploadError'    => __( 'Upload failed.', 'sflwa-scoped-file-manager' ),
				],
			]
		);
	}

	/**
	 * Render a reusable shortcode usage notice relative to the active container root.
	 *
	 * @return void
	 */
	private function render_shortcode_note(): void {
		?>
		<div class="sfm-fyi-bar sfm-shortcode-note">
			<span>
				<strong><?php esc_html_e( 'Shortcode:', 'sflwa-scoped-file-manager' ); ?></strong>
				<code>[sfm_folder]</code>
				<?php esc_html_e( 'or', 'sflwa-scoped-file-manager' ); ?>
				<code>[sfm_folder path="Sort" sort="date" order="desc"]</code>
			</span>
			<span>
				<?php esc_html_e( 'path is relative to the active container root (defaults to root when omitted). sort accepts alpha or date; order accepts asc or desc.', 'sflwa-scoped-file-manager' ); ?>
			</span>
		</div>
		<?php
	}

	/**
	 * Render the admin file manager workspace page.
	 *
	 * @return void
	 */
	public function render_manager_page(): void {
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'sflwa-scoped-file-manager' ) );
		}
		?>
		<div class="wrap sfm-admin-wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'File Manager', 'sflwa-scoped-file-manager' ); ?></h1>
			<hr class="wp-header-end">

			<div id="sfm-manager-notices" class="sfm-notices" aria-live="polite"></div>

			<div id="sfm-manager-workspace" class="sfm-manager-workspace" tabindex="0">
				<div id="sfm-manager-list" class="sfm-manager-list">
					<p class="sfm-loading-msg"><?php esc_html_e( 'Loading directory...', 'sflwa-scoped-file-manager' ); ?></p>
				</div>
				<input type="file" id="sfm-file-input" multiple class="sfm-hidden-file-input">
			</div>
		</div>
		<?php
	}

	/**
	 * Render the Container Settings page with AJAX wp-content folder picker.
	 *
	 * @return void
	 */
	public function render_settings_page(): void {
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'sflwa-scoped-file-manager' ) );
		}

		$active         = $this->container->get_active_root();
		$active_label   = is_wp_error( $active )
			? __( 'Unavailable', 'sflwa-scoped-file-manager' )
			: ( '' === $active['root_rel'] ? 'wp-content' : 'wp-content/' . $active['root_rel'] );
		$max_upload     = wp_max_upload_size();
		$post_max       = ini_get( 'post_max_size' );
		$upload_max     = ini_get( 'upload_max_filesize' );
		$config         = get_option( SFLWA_SFM_OPTION_KEY, [] );
		$current_rel    = is_array( $config ) ? (string) ( $config['root_rel_path'] ?? '' ) : '';
		$enable_logging = is_array( $config ) ? ! empty( $config['enable_logging'] ) : true;
		$display_path   = '' === $current_rel ? 'wp-content' : 'wp-content/' . $current_rel;

		settings_errors( SFLWA_SFM_OPTION_KEY );
		?>
		<div class="wrap sfm-settings-wrap">
			<h1><?php esc_html_e( 'Scoped File Manager Settings', 'sflwa-scoped-file-manager' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'All file operations and [sfm_folder] shortcodes are strictly confined within wp-content. Storing a relative path from wp-content keeps configurations portable across hosting migrations.', 'sflwa-scoped-file-manager' ); ?>
			</p>

			<div class="sfm-fyi-bar">
				<span><strong><?php esc_html_e( 'Active Container:', 'sflwa-scoped-file-manager' ); ?></strong> <code><?php echo esc_html( $active_label ); ?></code></span>
				<span><strong><?php esc_html_e( 'Server Upload Limits:', 'sflwa-scoped-file-manager' ); ?></strong>
					<?php
					printf(
						/* translators: 1: WP/server upload limit, 2: upload_max_filesize, 3: post_max_size */
						esc_html__( 'Effective max %1$s (upload_max_filesize: %2$s, post_max_size: %3$s)', 'sflwa-scoped-file-manager' ),
						esc_html( size_format( is_int( $max_upload ) ? $max_upload : 0 ) ),
						esc_html( is_string( $upload_max ) && '' !== $upload_max ? $upload_max : 'N/A' ),
						esc_html( is_string( $post_max ) && '' !== $post_max ? $post_max : 'N/A' )
					);
					?>
				</span>
			</div>

			<?php $this->render_shortcode_note(); ?>

			<form method="post" action="">
				<?php wp_nonce_field( self::SETTINGS_NONCE_ACTION ); ?>

				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row">
								<label for="sfm-root-rel-path"><?php esc_html_e( 'Container Root Folder', 'sflwa-scoped-file-manager' ); ?></label>
							</th>
							<td>
								<input type="text"
									   id="sfm-root-rel-path"
									   name="root_rel_path"
									   value="<?php echo esc_attr( $current_rel ); ?>"
									   class="regular-text"
									   readonly>
								<button type="button" id="sfm-open-folder-picker" class="button button-secondary">
									<?php esc_html_e( 'Select Folder...', 'sflwa-scoped-file-manager' ); ?>
								</button>
								<button type="button" id="sfm-reset-wp-content" class="button">
									<?php esc_html_e( 'Reset to wp-content', 'sflwa-scoped-file-manager' ); ?>
								</button>
								<p class="description">
									<?php
									printf(
										/* translators: %s: active display path under wp-content */
										esc_html__( 'Current target: %s (leave empty for wp-content root).', 'sflwa-scoped-file-manager' ),
										'<code id="sfm-root-preview">' . esc_html( $display_path ) . '</code>'
									);
									?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Frontend Access Logging', 'sflwa-scoped-file-manager' ); ?></th>
							<td>
								<label for="sfm-enable-logging">
									<input type="checkbox"
										   id="sfm-enable-logging"
										   name="enable_logging"
										   value="1"
										   <?php checked( $enable_logging ); ?>>
									<?php esc_html_e( 'Log document views/downloads triggered through the [sfm_folder] explorer.', 'sflwa-scoped-file-manager' ); ?>
								</label>
							</td>
						</tr>
					</tbody>
				</table>

				<?php submit_button( __( 'Save Settings', 'sflwa-scoped-file-manager' ), 'primary', 'sflwa_sfm_save_settings' ); ?>
			</form>

			<!-- AJAX Folder Picker Modal -->
			<div id="sfm-folder-picker-modal" class="sfm-modal-backdrop" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="sfm-picker-title">
				<div class="sfm-modal-card">
					<div class="sfm-modal-header">
						<h2 id="sfm-picker-title"><?php esc_html_e( 'Select Container Folder inside wp-content', 'sflwa-scoped-file-manager' ); ?></h2>
						<button type="button" id="sfm-picker-close" class="sfm-modal-close" aria-label="<?php esc_attr_e( 'Close modal', 'sflwa-scoped-file-manager' ); ?>">&times;</button>
					</div>
					<div class="sfm-modal-toolbar">
						<button type="button" id="sfm-picker-up" class="button button-small" disabled><?php esc_html_e( 'Up', 'sflwa-scoped-file-manager' ); ?></button>
						<span id="sfm-picker-current-path" class="sfm-path-pill">wp-content</span>
					</div>
					<div id="sfm-picker-list" class="sfm-picker-list"></div>
					<div class="sfm-modal-footer">
						<button type="button" id="sfm-picker-select-current" class="button button-primary">
							<?php esc_html_e( 'Use Current Folder', 'sflwa-scoped-file-manager' ); ?>
						</button>
						<button type="button" id="sfm-picker-cancel" class="button">
							<?php esc_html_e( 'Cancel', 'sflwa-scoped-file-manager' ); ?>
						</button>
					</div>
				</div>
			</div>
		</div>
		<?php
	}
}
