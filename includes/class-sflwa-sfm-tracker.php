<?php
/**
 * Frontend Document View Tracker, Access Logger & Admin Log Viewer
 *
 * @package    SFLWA_Scoped_File_Manager
 * @subpackage Includes
 * @version    0.1.0
 * @file-ver   0.1.2
 * @since      0.1.0
 * @author     SFLWA
 * @license    GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SFLWA_SFM_Tracker {

	/**
	 * Admin submenu slug for access logs.
	 *
	 * @var string
	 */
	public const ADMIN_PAGE_SLUG = 'sflwa-sfm-access-logs';

	/**
	 * Option name storing logged document accesses.
	 *
	 * @var string
	 */
	public const LOG_OPTION_KEY = 'sflwa_sfm_access_logs';

	/**
	 * Maximum stored log rows to keep memory and options lightweight.
	 *
	 * @var int
	 */
	private const MAX_LOG_ENTRIES = 1000;

	/**
	 * Container boundary helper.
	 *
	 * @var SFLWA_SFM_Container
	 */
	private SFLWA_SFM_Container $container;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->container = new SFLWA_SFM_Container();

		add_action( 'wp_ajax_sflwa_sfm_view_doc', [ $this, 'handle_view_doc' ] );
		add_action( 'wp_ajax_nopriv_sflwa_sfm_view_doc', [ $this, 'handle_view_doc' ] );
		add_action( 'admin_init', [ $this, 'maybe_export_csv' ] );
	}

	/**
	 * Validate requested file against real container files, log access if enabled, and open the file.
	 *
	 * @return void
	 */
	public function handle_view_doc(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public/logged-out document view endpoint validated against real container files.
		$raw_file = isset( $_GET['file'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['file'] ) ) : '';
		$rel_file = rawurldecode( $raw_file );

		if ( '' === $rel_file ) {
			wp_die(
				esc_html__( 'No file was specified.', 'sflwa-scoped-file-manager' ),
				esc_html__( 'File Not Found', 'sflwa-scoped-file-manager' ),
				[ 'response' => 400 ]
			);
		}

		$resolved = $this->container->resolve_in_container( $rel_file, true, 'file' );
		if ( is_wp_error( $resolved ) ) {
			wp_die(
				esc_html( $resolved->get_error_message() ),
				esc_html__( 'Invalid or Blocked File Request', 'sflwa-scoped-file-manager' ),
				[ 'response' => 403 ]
			);
		}

		$active = $this->container->get_active_root();
		if ( is_wp_error( $active ) ) {
			wp_die(
				esc_html( $active->get_error_message() ),
				esc_html__( 'Container Unavailable', 'sflwa-scoped-file-manager' ),
				[ 'response' => 500 ]
			);
		}

		$config         = get_option( SFLWA_SFM_OPTION_KEY, [] );
		$enable_logging = is_array( $config ) ? ! empty( $config['enable_logging'] ) : true;

		if ( $enable_logging ) {
			$this->record_access_log( $resolved['rel_path'] );
		}

		$prefix   = '' !== $active['root_rel'] ? $active['root_rel'] . '/' : '';
		$encoded  = implode( '/', array_map( 'rawurlencode', explode( '/', $prefix . $resolved['rel_path'] ) ) );
		$file_url = trailingslashit( content_url() ) . $encoded;

		$allow_content_host = static function ( array $hosts ) use ( $file_url ): array {
			$host = wp_parse_url( $file_url, PHP_URL_HOST );
			if ( is_string( $host ) && '' !== $host && ! in_array( $host, $hosts, true ) ) {
				$hosts[] = $host;
			}
			return $hosts;
		};

		add_filter( 'allowed_redirect_hosts', $allow_content_host );
		wp_safe_redirect( esc_url_raw( $file_url ) );
		remove_filter( 'allowed_redirect_hosts', $allow_content_host );
		exit;
	}

	/**
	 * Append a document access record to options.
	 *
	 * @param string $rel_file Verified relative file path inside container.
	 * @return void
	 */
	private function record_access_log( string $rel_file ): void {
		$user       = wp_get_current_user();
		$user_label = ( $user instanceof \WP_User && $user->exists() )
			? sprintf( '%s (%s)', $user->user_login, $user->user_email )
			: __( 'Guest', 'sflwa-scoped-file-manager' );

		$ip_raw = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip_val = filter_var( $ip_raw, FILTER_VALIDATE_IP ) ? $ip_raw : '';

		$logs = get_option( self::LOG_OPTION_KEY, [] );
		if ( ! is_array( $logs ) ) {
			$logs = [];
		}

		array_unshift(
			$logs,
			[
				'time' => current_time( 'mysql' ),
				'file' => $rel_file,
				'user' => $user_label,
				'ip'   => $ip_val,
			]
		);

		if ( count( $logs ) > self::MAX_LOG_ENTRIES ) {
			$logs = array_slice( $logs, 0, self::MAX_LOG_ENTRIES );
		}

		update_option( self::LOG_OPTION_KEY, $logs, false );
	}

	/**
	 * Export access logs to CSV when requested from the Access Logs admin page.
	 *
	 * @return void
	 */
	public function maybe_export_csv(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checked below with check_admin_referer().
		if ( ! isset( $_GET['sfm_export_csv'] ) ) {
			return;
		}

		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'sflwa-scoped-file-manager' ) );
		}

		check_admin_referer( 'sflwa_sfm_export_logs_nonce' );

		$logs = get_option( self::LOG_OPTION_KEY, [] );
		if ( ! is_array( $logs ) ) {
			$logs = [];
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="sflwa-sfm-access-logs-' . gmdate( 'Y-m-d' ) . '.csv"' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Writing direct CSV download stream to php://output.
		$out = fopen( 'php://output', 'w' );
		if ( false === $out ) {
			exit;
		}

		fputcsv( $out, [ 'Time', 'File', 'User', 'IP Address' ] );
		foreach ( $logs as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			fputcsv(
				$out,
				[
					(string) ( $row['time'] ?? '' ),
					(string) ( $row['file'] ?? '' ),
					(string) ( $row['user'] ?? '' ),
					(string) ( $row['ip'] ?? '' ),
				]
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing php://output stream.
		fclose( $out );
		exit;
	}

	/**
	 * Render the Access Logs admin page.
	 *
	 * @return void
	 */
	public static function render_admin_page(): void {
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized', 'sflwa-scoped-file-manager' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search filter on admin log view.
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) : '';
		$logs   = get_option( self::LOG_OPTION_KEY, [] );
		if ( ! is_array( $logs ) ) {
			$logs = [];
		}

		if ( '' !== $search ) {
			$needle = strtolower( $search );
			$logs   = array_values(
				array_filter(
					$logs,
					static function ( $row ) use ( $needle ): bool {
						if ( ! is_array( $row ) ) {
							return false;
						}
						$haystack = strtolower(
							(string) ( $row['file'] ?? '' ) . ' ' .
							(string) ( $row['user'] ?? '' ) . ' ' .
							(string) ( $row['ip'] ?? '' )
						);
						return str_contains( $haystack, $needle );
					}
				)
			);
		}

		$export_url = wp_nonce_url(
			add_query_arg(
				[
					'page'           => self::ADMIN_PAGE_SLUG,
					'sfm_export_csv' => '1',
				],
				admin_url( 'admin.php' )
			),
			'sflwa_sfm_export_logs_nonce'
		);
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Access Logs', 'sflwa-scoped-file-manager' ); ?></h1>
			<a href="<?php echo esc_url( $export_url ); ?>" class="page-title-action">
				<?php esc_html_e( 'Export CSV', 'sflwa-scoped-file-manager' ); ?>
			</a>
			<hr class="wp-header-end">

			<form method="get" class="sfm-log-search-form">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::ADMIN_PAGE_SLUG ); ?>">
				<label class="screen-reader-text" for="sfm-log-search-input">
					<?php esc_html_e( 'Search logs', 'sflwa-scoped-file-manager' ); ?>
				</label>
				<input type="search" id="sfm-log-search-input" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search file, user, or IP...', 'sflwa-scoped-file-manager' ); ?>">
				<?php submit_button( __( 'Filter', 'sflwa-scoped-file-manager' ), 'secondary', '', false ); ?>
			</form>

			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Date / Time', 'sflwa-scoped-file-manager' ); ?></th>
						<th><?php esc_html_e( 'File', 'sflwa-scoped-file-manager' ); ?></th>
						<th><?php esc_html_e( 'User', 'sflwa-scoped-file-manager' ); ?></th>
						<th><?php esc_html_e( 'IP Address', 'sflwa-scoped-file-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $logs ) ) : ?>
						<tr>
							<td colspan="4"><?php esc_html_e( 'No access log entries found.', 'sflwa-scoped-file-manager' ); ?></td>
						</tr>
					<?php else : ?>
						<?php foreach ( $logs as $row ) : ?>
							<?php if ( ! is_array( $row ) ) { continue; } ?>
							<tr>
								<td><?php echo esc_html( (string) ( $row['time'] ?? '' ) ); ?></td>
								<td><code><?php echo esc_html( (string) ( $row['file'] ?? '' ) ); ?></code></td>
								<td><?php echo esc_html( (string) ( $row['user'] ?? '' ) ); ?></td>
								<td><?php echo esc_html( (string) ( $row['ip'] ?? '' ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
