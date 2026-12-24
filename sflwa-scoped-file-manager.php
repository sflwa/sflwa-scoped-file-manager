<?php
/**
 * Plugin Name:       SFLWA Scoped File Manager
 * Plugin URI:        https://github.com/sflwa/sflwa-scoped-file-manager
 * Description:       Scoped file manager for WordPress restricted to wp-content or deeper.
 * Version:           1.1.2
 * Requires at least: 7.2
 * Requires PHP:      8.0
 * Author:            South Florida Web Advisors
 * Author URI:        https://southfloridawebadvisors.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sflwa-scoped-file-manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SFLWA_SFM_VERSION', '1.1.1' );
define( 'SFLWA_SFM_PLUGIN_FILE', __FILE__ );
define( 'SFLWA_SFM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SFLWA_SFM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SFLWA_SFM_OPTION_KEY', 'sflwa_sfm_settings' );

require_once SFLWA_SFM_PLUGIN_DIR . 'includes/class-sflwa-sfm-container.php';
require_once SFLWA_SFM_PLUGIN_DIR . 'includes/class-sflwa-sfm-manager.php';
require_once SFLWA_SFM_PLUGIN_DIR . 'includes/class-sflwa-sfm-tracker.php';
require_once SFLWA_SFM_PLUGIN_DIR . 'includes/class-sflwa-sfm-explorer.php';
require_once SFLWA_SFM_PLUGIN_DIR . 'includes/class-sflwa-sfm-admin.php';
require_once SFLWA_SFM_PLUGIN_DIR . 'includes/class-sflwa-sfm-integrations.php';

$sflwa_sfm_updater = SFLWA_SFM_PLUGIN_DIR . 'includes/class-sflwa-sfm-updater.php';
if ( file_exists( $sflwa_sfm_updater ) ) {
	require_once $sflwa_sfm_updater;
}

// Include the shared support handler from the plugin root.
$sflwa_support_handler = SFLWA_SFM_PLUGIN_DIR . 'sflwa-support-handler.php';
if ( file_exists( $sflwa_support_handler ) ) {
	require_once $sflwa_support_handler;
}

// Register this plugin into the SFLWA Support Hub.
if ( function_exists( 'sflwa_register_support_page' ) ) {
	sflwa_register_support_page(
		array(
			'plugin_name'   => 'SFLWA Scoped File Manager',
			'plugin_slug'   => 'sflwa-scoped-file-manager',
			'text_domain'   => 'sflwa-scoped-file-manager',
			'plugin_file'   => __FILE__,
			'submenu_title' => 'Scoped File Manager',
			'description'   => 'Scoped file and folder manager confined within wp-content, with [sfm_folder] explorer, block and Elementor integrations, and access logging.',
			'version'       => SFLWA_SFM_VERSION,
			'issues_url'    => 'https://github.com/sflwa/sflwa-scoped-file-manager/issues',
		)
	);
}

/**
 * Bootstrap SFLWA Scoped File Manager components.
 *
 * @return void
 */
function sflwa_sfm_init(): void {
	new SFLWA_SFM_Manager();
	new SFLWA_SFM_Tracker();
	$explorer = new SFLWA_SFM_Explorer();
	new SFLWA_SFM_Integrations( $explorer );

	if ( is_admin() ) {
		new SFLWA_SFM_Admin();
	}
}
add_action( 'plugins_loaded', 'sflwa_sfm_init' );
