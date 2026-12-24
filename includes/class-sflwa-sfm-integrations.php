<?php
/**
 * Block Editor & Elementor Integrations for SFLWA Scoped File Manager
 *
 * @package    SFLWA_Scoped_File_Manager
 * @subpackage Includes
 * @version    1.0.0
 * @file-ver   0.1.1
 * @since      0.1.0
 * @author     SFLWA
 * @license    GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SFLWA_SFM_Integrations {

	/**
	 * Shared explorer renderer.
	 *
	 * @var SFLWA_SFM_Explorer
	 */
	private SFLWA_SFM_Explorer $explorer;

	/**
	 * Constructor.
	 *
	 * @param SFLWA_SFM_Explorer $explorer Shared explorer instance.
	 */
	public function __construct( SFLWA_SFM_Explorer $explorer ) {
		$this->explorer = $explorer;

		add_action( 'init', [ $this, 'register_block' ] );

		if ( did_action( 'elementor/loaded' ) ) {
			$this->init_elementor_hooks();
		} else {
			add_action( 'elementor/loaded', [ $this, 'init_elementor_hooks' ] );
		}
	}

	/**
	 * Register the dynamic WordPress block from block.json.
	 *
	 * @return void
	 */
	public function register_block(): void {
		$block_dir = SFLWA_SFM_PLUGIN_DIR . 'blocks/folder-explorer';
		if ( ! file_exists( $block_dir . '/block.json' ) ) {
			return;
		}

		$editor_js = SFLWA_SFM_PLUGIN_DIR . 'assets/js/sflwa-sfm-block.js';
		if ( file_exists( $editor_js ) ) {
			$ver = (string) filemtime( $editor_js );
			wp_register_script(
				'sflwa-sfm-block-editor',
				SFLWA_SFM_PLUGIN_URL . 'assets/js/sflwa-sfm-block.js',
				[
					'wp-blocks',
					'wp-element',
					'wp-block-editor',
					'wp-components',
					'wp-server-side-render',
				],
				SFLWA_SFM_VERSION . '-' . $ver,
				true
			);
		}

		register_block_type(
			$block_dir,
			[
				'render_callback' => [ $this, 'render_block' ],
			]
		);
	}

	/**
	 * Render callback for the SFM Folder Explorer block.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return string
	 */
	public function render_block( array $attributes ): string {
		return $this->explorer->render_shortcode(
			[
				'path'  => isset( $attributes['path'] ) ? (string) $attributes['path'] : '',
				'sort'  => isset( $attributes['sort'] ) ? (string) $attributes['sort'] : 'alpha',
				'order' => isset( $attributes['order'] ) ? (string) $attributes['order'] : '',
			]
		);
	}

	/**
	 * Register Elementor hooks once Elementor is loaded.
	 *
	 * @return void
	 */
	public function init_elementor_hooks(): void {
		if ( did_action( 'elementor/widgets/register' ) ) {
			if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->widgets_manager ) ) {
				$this->register_elementor_widget( \Elementor\Plugin::$instance->widgets_manager );
			}
			return;
		}

		add_action( 'elementor/widgets/register', [ $this, 'register_elementor_widget' ] );
	}

	/**
	 * Register the SFM Folder Explorer Elementor widget.
	 *
	 * @param object $widgets_manager Elementor widgets manager instance.
	 * @return void
	 */
	public function register_elementor_widget( object $widgets_manager ): void {
		if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
			return;
		}

		$widget_file = SFLWA_SFM_PLUGIN_DIR . 'includes/class-sflwa-sfm-elementor-widget.php';
		if ( ! file_exists( $widget_file ) ) {
			return;
		}

		require_once $widget_file;

		if ( class_exists( 'SFLWA_SFM_Folder_Widget' ) && method_exists( $widgets_manager, 'register' ) ) {
			$widgets_manager->register( new SFLWA_SFM_Folder_Widget( [], [ 'explorer' => $this->explorer ] ) );
		}
	}
}
