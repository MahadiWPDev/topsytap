<?php
/**
 * Gutenberg blocks and block editor compatibility (1.0.5).
 *
 * Footer templates can be built with the block editor alongside
 * Elementor. The template post type is exposed to REST only so the
 * block editor can load it; every REST route for it is restricted
 * to administrators below, so published templates stay private.
 *
 * @package TopsyTap
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TopsyTap_Blocks {

	public static function init() {
		add_action( 'init', [ __CLASS__, 'register_blocks' ] );
		add_action( 'enqueue_block_editor_assets', [ __CLASS__, 'enqueue_editor_assets' ] );
		add_filter( 'rest_pre_dispatch', [ __CLASS__, 'guard_template_rest' ], 10, 3 );
		add_filter( 'block_categories_all', [ __CLASS__, 'block_category' ] );
	}

	public static function register_blocks() {
		wp_register_script(
			'topsytap-blocks-editor',
			TOPSYTAP_URL . 'assets/js/blocks-editor.js',
			[ 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-i18n' ],
			TOPSYTAP_VERSION,
			true
		);
		register_block_type( 'topsytap/header', [
			'api_version'     => 3,
			'title'           => __( 'TopsyTap Header', 'topsytap' ),
			'description'     => __( 'Shows the live TopsyTap header. It never creates a second header.', 'topsytap' ),
			'category'        => 'topsytap',
			'icon'            => 'menu',
			'editor_script'   => 'topsytap-blocks-editor',
			'render_callback' => [ __CLASS__, 'render_header_block' ],
		] );
		register_block_type( 'topsytap/footer', [
			'api_version'     => 3,
			'title'           => __( 'TopsyTap Footer', 'topsytap' ),
			'description'     => __( 'Shows the live TopsyTap footer. It never creates a second footer.', 'topsytap' ),
			'category'        => 'topsytap',
			'icon'            => 'layout',
			'editor_script'   => 'topsytap-blocks-editor',
			'render_callback' => [ __CLASS__, 'render_footer_block' ],
		] );
	}

	public static function enqueue_editor_assets() {
		wp_enqueue_script( 'topsytap-blocks-editor' );
		wp_enqueue_style( 'topsytap-frontend-header', TOPSYTAP_URL . 'assets/css/frontend-header.css', [], TOPSYTAP_VERSION );
		wp_enqueue_style( 'topsytap-frontend-footer', TOPSYTAP_URL . 'assets/css/frontend-footer.css', [], TOPSYTAP_VERSION );
		$dynamic = TopsyTap_Dynamic_CSS::generate();
		if ( '' !== $dynamic ) {
			wp_add_inline_style( 'topsytap-frontend-header', $dynamic );
		}
	}

	public static function block_category( $categories ) {
		$categories[] = [ 'slug' => 'topsytap', 'title' => 'TopsyTap' ];
		return $categories;
	}

	/**
	 * Template posts are administrator-only, including through REST.
	 * The block editor needs REST, so the post type is in REST and
	 * this guard keeps every non-administrator out with a plain 404.
	 */
	public static function guard_template_rest( $result, $server, $request ) {
		$route = $request->get_route();
		if ( 0 === strpos( $route, '/wp/v2/topsytap_template' ) && ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'rest_no_route', __( 'No route was found matching the URL and request method.', 'topsytap' ), [ 'status' => 404 ] );
		}
		return $result;
	}

	public static function render_header_block() {
		ob_start();
		TopsyTap_Header_Renderer::render_visual_header();
		return ob_get_clean();
	}

	public static function render_footer_block() {
		return TopsyTap_Theme_Compat::render_live_footer_html();
	}
}
