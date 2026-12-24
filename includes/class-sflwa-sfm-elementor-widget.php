<?php
/**
 * Elementor Widget for SFLWA Scoped File Manager
 *
 * @package    SFLWA_Scoped_File_Manager
 * @subpackage Includes
 * @version    1.0.0
 * @file-ver   0.1.2
 * @since      0.1.0
 * @author     SFLWA
 * @license    GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
	return;
}

class SFLWA_SFM_Folder_Widget extends \Elementor\Widget_Base {

	/**
	 * Shared explorer renderer.
	 *
	 * @var ?SFLWA_SFM_Explorer
	 */
	private ?SFLWA_SFM_Explorer $explorer = null;

	/**
	 * Widget constructor.
	 *
	 * @param array<int|string, mixed> $data Widget data.
	 * @param ?array<string, mixed>    $args Widget arguments.
	 */
	public function __construct( $data = [], $args = null ) {
		if ( is_array( $args ) && isset( $args['explorer'] ) && $args['explorer'] instanceof SFLWA_SFM_Explorer ) {
			$this->explorer = $args['explorer'];
		}

		parent::__construct( $data, $args );
	}

	/**
	 * Get widget slug.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sflwa_sfm_folder_explorer';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'SFM Folder Explorer', 'sflwa-scoped-file-manager' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-folder';
	}

	/**
	 * Get widget categories.
	 *
	 * @return array<int, string>
	 */
	public function get_categories(): array {
		return [ 'general' ];
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<int, string>
	 */
	public function get_keywords(): array {
		return [ 'files', 'folders', 'documents', 'explorer', 'sfm' ];
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->start_controls_section(
			'section_content',
			[
				'label' => esc_html__( 'Explorer Settings', 'sflwa-scoped-file-manager' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			]
		);

		$this->add_control(
			'path',
			[
				'label'       => esc_html__( 'Relative Path', 'sflwa-scoped-file-manager' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => 'Sort',
				'description' => esc_html__( 'Relative to the active container root. Leave blank for the root.', 'sflwa-scoped-file-manager' ),
			]
		);

		$this->add_control(
			'sort',
			[
				'label'   => esc_html__( 'Sort By', 'sflwa-scoped-file-manager' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'alpha',
				'options' => [
					'alpha' => esc_html__( 'Alphabetical', 'sflwa-scoped-file-manager' ),
					'date'  => esc_html__( 'Date Modified', 'sflwa-scoped-file-manager' ),
				],
			]
		);

		$this->add_control(
			'order',
			[
				'label'   => esc_html__( 'Sort Order', 'sflwa-scoped-file-manager' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '',
				'options' => [
					''     => esc_html__( 'Default', 'sflwa-scoped-file-manager' ),
					'asc'  => esc_html__( 'Ascending', 'sflwa-scoped-file-manager' ),
					'desc' => esc_html__( 'Descending', 'sflwa-scoped-file-manager' ),
				],
			]
		);

		$this->end_controls_section();
	}

	/**
	 * Render widget output on the frontend and editor preview.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$explorer = $this->explorer instanceof SFLWA_SFM_Explorer
			? $this->explorer
			: new SFLWA_SFM_Explorer();

		$path  = isset( $settings['path'] ) && is_string( $settings['path'] ) ? sanitize_text_field( $settings['path'] ) : '';
		$sort  = isset( $settings['sort'] ) && is_string( $settings['sort'] ) ? sanitize_key( $settings['sort'] ) : 'alpha';
		$order = isset( $settings['order'] ) && is_string( $settings['order'] ) ? sanitize_key( $settings['order'] ) : '';

		$atts = [
			'path'  => $path,
			'sort'  => $sort,
			'order' => $order,
		];

		$html = $explorer->render_shortcode( $atts );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_shortcode() escapes all dynamic output and JSON payload.
		echo $html;
	}
}
