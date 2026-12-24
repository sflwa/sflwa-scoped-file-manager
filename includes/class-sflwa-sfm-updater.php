<?php
/**
 * GitHub Releases updater and details modal integration for SFLWA Scoped File Manager.
 *
 * @package SFLWA_Scoped_File_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'SFLWA_SFM_Updater' ) ) {

	class SFLWA_SFM_Updater {

		private const GITHUB_REPO = 'sflwa/sflwa-scoped-file-manager';
		private const PLUGIN_SLUG = 'sflwa-scoped-file-manager';
		private const CACHE_KEY   = 'sflwa_sfm_github_release';

		/**
		 * Register WordPress update, details, and row-meta hooks.
		 */
		public function __construct() {
			add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'check_for_update' ) );
			add_filter( 'plugins_api', array( $this, 'plugins_api_details' ), 10, 3 );
			add_filter( 'upgrader_source_selection', array( $this, 'fix_source_directory' ), 10, 4 );
			add_filter( 'plugin_row_meta', array( $this, 'add_details_row_meta' ), 10, 2 );
		}

		/**
		 * Return public icon and banner URLs for the WordPress plugin details modal.
		 *
		 * @return array{icons: array<string, string>, banners: array<string, string>}
		 */
		private function get_modal_media(): array {
			$icon_url   = 'https://southfloridawebadvisors.com/plugin-resources/sflwa-scoped-file-manager-icon-128x128.png';
			$banner_url = 'https://southfloridawebadvisors.com/plugin-resources/sflwa-scoped-file-manager-banner-772x250.png';

			return array(
				'icons'   => array(
					'1x' => $icon_url,
					'2x' => $icon_url,
				),
				'banners' => array(
					'low'  => $banner_url,
					'high' => $banner_url,
				),
			);
		}

		/**
		 * Fetch and cache the latest GitHub Release metadata.
		 *
		 * @return array|WP_Error
		 */
		private function get_latest_release() {
			$cached = get_transient( self::CACHE_KEY );
			if ( is_array( $cached ) ) {
				return $cached;
			}

			$response = wp_remote_get(
				'https://api.github.com/repos/' . self::GITHUB_REPO . '/releases/latest',
				array(
					'timeout' => 15,
					'headers' => array(
						'Accept'     => 'application/vnd.github+json',
						'User-Agent' => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url(),
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$code = wp_remote_retrieve_response_code( $response );
			if ( 200 !== $code ) {
				return new WP_Error( 'sflwa_sfm_gh_http', 'GitHub release check returned HTTP ' . $code );
			}

			$data = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( ! is_array( $data ) || empty( $data['tag_name'] ) ) {
				return new WP_Error( 'sflwa_sfm_gh_parse', 'Invalid GitHub release payload.' );
			}

			$version = ltrim( (string) $data['tag_name'], "vV \t\n\r\0\x0B" );
			$package = '';

			if ( ! empty( $data['assets'] ) && is_array( $data['assets'] ) ) {
				foreach ( $data['assets'] as $asset ) {
					if ( ! empty( $asset['browser_download_url'] ) && str_ends_with( (string) $asset['name'], '.zip' ) ) {
						$package = (string) $asset['browser_download_url'];
						break;
					}
				}
			}

			if ( '' === $package && ! empty( $data['zipball_url'] ) ) {
				$package = (string) $data['zipball_url'];
			}

			$release = array(
				'version'      => $version,
				'url'          => ! empty( $data['html_url'] ) ? (string) $data['html_url'] : 'https://github.com/' . self::GITHUB_REPO . '/releases',
				'package'      => $package,
				'body'         => ! empty( $data['body'] ) ? (string) $data['body'] : '',
				'published_at' => ! empty( $data['published_at'] ) ? (string) $data['published_at'] : '',
			);

			set_transient( self::CACHE_KEY, $release, 6 * HOUR_IN_SECONDS );
			return $release;
		}

		/**
		 * Inject GitHub release updates into WordPress's plugin update transient.
		 *
		 * @param object $transient Update transient object.
		 * @return object
		 */
		public function check_for_update( $transient ) {
			if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
				return $transient;
			}

			$release = $this->get_latest_release();
			if ( is_wp_error( $release ) || empty( $release['package'] ) ) {
				return $transient;
			}

			$plugin_basename = plugin_basename( SFLWA_SFM_PLUGIN_FILE );
			$current_version = $transient->checked[ $plugin_basename ] ?? SFLWA_SFM_VERSION;

			if ( version_compare( $release['version'], $current_version, '>' ) ) {
				$media = $this->get_modal_media();

				$transient->response[ $plugin_basename ] = (object) array(
					'slug'         => self::PLUGIN_SLUG,
					'plugin'       => $plugin_basename,
					'new_version'  => $release['version'],
					'url'          => $release['url'],
					'package'      => $release['package'],
					'icons'        => $media['icons'],
					'banners'      => $media['banners'],
					'tested'       => '7.2',
					'requires'     => '7.2',
					'requires_php' => '8.0',
				);
			}

			return $transient;
		}

		/**
		 * Populate the "View details" modal from the GitHub release and media URLs.
		 *
		 * @param false|object|array $result Result object.
		 * @param string             $action API action.
		 * @param object             $args   Request args.
		 * @return false|object|array
		 */
		public function plugins_api_details( $result, $action, $args ) {
			if ( 'plugin_information' !== $action || empty( $args->slug ) || self::PLUGIN_SLUG !== $args->slug ) {
				return $result;
			}

			$release = $this->get_latest_release();
			if ( is_wp_error( $release ) ) {
				return $result;
			}

			$media = $this->get_modal_media();

			return (object) array(
				'name'          => 'SFLWA Scoped File Manager',
				'slug'          => self::PLUGIN_SLUG,
				'version'       => $release['version'],
				'author'        => '<a href="https://southfloridawebadvisors.com/">SFLWA</a>',
				'homepage'      => 'https://github.com/' . self::GITHUB_REPO,
				'tested'        => '7.2',
				'requires'      => '7.2',
				'requires_php'  => '8.0',
				'last_updated'  => $release['published_at'],
				'download_link' => $release['package'],
				'sections'      => array(
					'description' => 'Scoped file and folder manager confined within wp-content, with [sfm_folder] explorer, block and Elementor integrations, and access logging.',
					'changelog'   => nl2br( esc_html( $release['body'] ) ),
				),
				'icons'         => $media['icons'],
				'banners'       => $media['banners'],
			);
		}

		/**
		 * Normalize the extracted zip folder name so WordPress upgrades in place cleanly.
		 *
		 * @param string       $source        Extracted source path.
		 * @param string       $remote_source Remote source path.
		 * @param WP_Upgrader  $upgrader      Upgrader instance.
		 * @param array        $hook_extra    Extra hook args.
		 * @return string
		 */
		public function fix_source_directory( $source, $remote_source, $upgrader, $hook_extra ) {
			if ( empty( $hook_extra['plugin'] ) || plugin_basename( SFLWA_SFM_PLUGIN_FILE ) !== $hook_extra['plugin'] ) {
				return $source;
			}

			$desired = trailingslashit( $remote_source ) . self::PLUGIN_SLUG . '/';
			if ( trailingslashit( $source ) === $desired ) {
				return $source;
			}

			global $wp_filesystem;
			if ( ! function_exists( 'WP_Filesystem' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}

			if ( ! $wp_filesystem && function_exists( 'WP_Filesystem' ) ) {
				WP_Filesystem();
			}

			if ( $wp_filesystem && $wp_filesystem->move( $source, $desired, true ) ) {
				return $desired;
			}

			return $source;
		}

		/**
		 * Add a "View details" modal link on the Plugins list table.
		 *
		 * @param array<int, string> $links Existing row meta links.
		 * @param string             $file  Plugin basename.
		 * @return array<int, string>
		 */
		public function add_details_row_meta( array $links, string $file ): array {
			if ( plugin_basename( SFLWA_SFM_PLUGIN_FILE ) !== $file ) {
				return $links;
			}

			$url = add_query_arg(
				array(
					'tab'       => 'plugin-information',
					'plugin'    => self::PLUGIN_SLUG,
					'TB_iframe' => 'true',
					'width'     => '772',
					'height'    => '600',
				),
				self_admin_url( 'plugin-install.php' )
			);

			$links[] = sprintf(
				'<a href="%s" class="thickbox open-plugin-details-modal" aria-label="%s">%s</a>',
				esc_url( $url ),
				esc_attr__( 'More information about SFLWA Scoped File Manager', 'sflwa-scoped-file-manager' ),
				esc_html__( 'View details', 'sflwa-scoped-file-manager' )
			);

			return $links;
		}
	}
}

new SFLWA_SFM_Updater();
