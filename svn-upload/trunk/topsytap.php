<?php
/**
 * Plugin Name:       TopsyTap
 * Description:       Visual header, footer, mega menu and layout builder. Ready-made designs, separate desktop, tablet and mobile layouts, and one click to go live, no coding needed.
 * Version:           1.0.5
 * Author:            MD. HASAN MAHADI
 * Author URI:        https://github.com/MahadiWPDev
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       topsytap
 * Requires at least: 6.0
 * Requires PHP:      7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TOPSYTAP_VERSION', '1.0.5' );
define( 'TOPSYTAP_FILE', __FILE__ );
define( 'TOPSYTAP_PATH', plugin_dir_path( __FILE__ ) );
define( 'TOPSYTAP_URL', plugin_dir_url( __FILE__ ) );

// Load Core Modules
require_once TOPSYTAP_PATH . 'includes/class-security.php';
require_once TOPSYTAP_PATH . 'includes/class-social-networks.php';
require_once TOPSYTAP_PATH . 'includes/class-cpt-manager.php';
require_once TOPSYTAP_PATH . 'includes/class-mega-menu-walker.php';
require_once TOPSYTAP_PATH . 'includes/class-header-presets.php';
require_once TOPSYTAP_PATH . 'includes/class-footer-presets.php';
require_once TOPSYTAP_PATH . 'includes/class-header-builder-admin.php';
require_once TOPSYTAP_PATH . 'includes/class-dynamic-css.php';
require_once TOPSYTAP_PATH . 'includes/class-header-renderer.php';
require_once TOPSYTAP_PATH . 'includes/class-theme-compat.php';
require_once TOPSYTAP_PATH . 'includes/class-blocks.php';
require_once TOPSYTAP_PATH . 'includes/class-widgets-loader.php';

final class TopsyTap_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var TopsyTap_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Retrieve singleton instance.
	 *
	 * @return TopsyTap_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'plugins_loaded', [ $this, 'init_components' ] );
		register_activation_hook( __FILE__, [ $this, 'on_activate' ] );
	}

	/**
	 * Initialize all plugin subsystems.
	 */
	public function init_components() {
		$this->maybe_migrate_legacy_data();
		new TopsyTap_CPT_Manager();
		new TopsyTap_Mega_Menu_Admin();
		new TopsyTap_Header_Builder_Admin();
		new TopsyTap_Header_Renderer();
		new TopsyTap_Theme_Compat();
		TopsyTap_Blocks::init();

		if ( did_action( 'elementor/loaded' ) ) {
			new TopsyTap_Widgets_Loader();
		}
	}

	/**
	 * One-time migration from the pre-1.0.1 legacy data names
	 * (ahf_ prefix) to the TopsyTap names (topsytap_ prefix), so a
	 * Replace update keeps every header, footer, assignment and
	 * template exactly as designed. Runs once, guarded by an option.
	 * The removed Custom CSS options are deleted, not migrated:
	 * arbitrary CSS insertion is no longer part of the plugin.
	 */
	private function maybe_migrate_legacy_data() {
		// v2 guard: sites that ran the v1 migration run this improved
		// pass once more. Every step is idempotent (existing new data
		// always wins, legacy leftovers are removed), so a partial or
		// interrupted earlier run heals instead of being blocked
		// forever by the old guard. On multisite this runs per site,
		// on the first load of each site where the plugin is active.
		if ( get_option( 'topsytap_migrated_v2' ) ) {
			return;
		}

		$option_map = [
			'ahf_headers_registry'      => 'topsytap_headers_registry',
			'ahf_header_assignments'    => 'topsytap_header_assignments',
			'ahf_header_builder_config' => 'topsytap_header_builder_config',
		];
		foreach ( $option_map as $old_key => $new_key ) {
			$old_value = get_option( $old_key, null );
			if ( null !== $old_value ) {
				$new_value = get_option( $new_key, false );
				// Heal installs where activation seeded a default
				// single-header config before migration ran: a seeded
				// default must never discard the designed legacy
				// header, so the legacy value wins in that case.
				$is_seeded_default = 'topsytap_header_builder_config' === $new_key
					&& false !== $new_value
					&& $new_value === TopsyTap_Header_Builder_Admin::get_default_config()
					&& $old_value !== $new_value;
				if ( false === $new_value || $is_seeded_default ) {
					update_option( $new_key, $old_value );
					$new_value = get_option( $new_key, false );
				}
				// Delete the legacy copy only after the new value is
				// safely stored (copied, identical, or an existing
				// TopsyTap value that intentionally wins).
				if ( false !== $new_value ) {
					delete_option( $old_key );
				}
			}
		}

		// Per-header configs: ahf_header_config_{id}.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time migration key lookup.
		$legacy_keys = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( 'ahf_header_config_' ) . '%'
			)
		);
		if ( is_array( $legacy_keys ) ) {
			foreach ( $legacy_keys as $old_key ) {
				$new_key   = 'topsytap_' . substr( $old_key, 4 );
				$old_value = get_option( $old_key, null );
				if ( null !== $old_value ) {
					if ( false === get_option( $new_key, false ) ) {
						update_option( $new_key, $old_value );
					}
					if ( false !== get_option( $new_key, false ) ) {
						delete_option( $old_key );
					}
				}
			}
		}

		// Templates: post type and meta keys. Collect affected post
		// ids first so their object caches can be cleaned after the
		// direct updates below (direct SQL bypasses the cache).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time migration rename.
		$affected_ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('ahf_template', 'topsytap_template')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time migration rename.
		$wpdb->update( $wpdb->posts, [ 'post_type' => 'topsytap_template' ], [ 'post_type' => 'ahf_template' ] );
		$meta_map = [
			'_ahf_template_type'       => '_topsytap_template_type',
			'_ahf_display_status'      => '_topsytap_display_status',
			'_ahf_footer_preset'       => '_topsytap_footer_preset',
			'_ahf_mega_mode'           => '_topsytap_mega_mode',
			'_ahf_mega_width'          => '_topsytap_mega_width',
			'_ahf_mega_image_id'       => '_topsytap_mega_image_id',
			'_ahf_mega_image_position' => '_topsytap_mega_image_position',
			'_ahf_mega_image_enabled'  => '_topsytap_mega_image_enabled',
			'_ahf_mega_template_id'    => '_topsytap_mega_template_id',
		];
		foreach ( $meta_map as $old_meta => $new_meta ) {
			// If both keys exist on one post, the new key wins and the
			// legacy row is deleted, so no duplicate meta rows remain.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time migration dedupe.
			$wpdb->query( $wpdb->prepare( "DELETE old_meta FROM {$wpdb->postmeta} old_meta INNER JOIN {$wpdb->postmeta} new_meta ON old_meta.post_id = new_meta.post_id AND new_meta.meta_key = %s WHERE old_meta.meta_key = %s", $new_meta, $old_meta ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time migration rename.
			$wpdb->update( $wpdb->postmeta, [ 'meta_key' => $new_meta ], [ 'meta_key' => $old_meta ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-time migration rename.
			// These are single-value keys: keep the oldest row per post.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time migration dedupe.
			$wpdb->query( $wpdb->prepare( "DELETE dup FROM {$wpdb->postmeta} dup INNER JOIN {$wpdb->postmeta} keep_row ON dup.post_id = keep_row.post_id AND dup.meta_key = keep_row.meta_key AND dup.meta_id > keep_row.meta_id WHERE dup.meta_key = %s", $new_meta ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}

		// Elementor data inside migrated templates may still carry
		// legacy ahf- / ahf_ class and id prefixes. Rewrite only
		// those prefixes inside the JSON string values of template
		// posts, and the matching generated post content.
		if ( is_array( $affected_ids ) ) {
			foreach ( $affected_ids as $template_id ) {
				$template_id = absint( $template_id );
				$data = get_post_meta( $template_id, '_elementor_data', true );
				if ( is_string( $data ) && ( false !== strpos( $data, 'ahf-' ) || false !== strpos( $data, 'ahf_' ) ) ) {
					$decoded = json_decode( $data, true );
					if ( is_array( $decoded ) ) {
						$rewritten = self::rewrite_legacy_prefixes( $decoded );
						update_post_meta( $template_id, '_elementor_data', wp_slash( wp_json_encode( $rewritten ) ) );
					}
				}
				$content = (string) get_post_field( 'post_content', $template_id );
				if ( false !== strpos( $content, 'ahf-' ) || false !== strpos( $content, 'ahf_' ) ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time migration content prefix rename.
					$wpdb->update( $wpdb->posts, [ 'post_content' => str_replace( [ 'ahf-', 'ahf_' ], [ 'topsytap-', 'topsytap_' ], $content ) ], [ 'ID' => $template_id ] );
				}
				clean_post_cache( $template_id );
			}
		}

		$cpt_support = get_option( 'elementor_cpt_support', [] );
		if ( is_array( $cpt_support ) && in_array( 'ahf_template', $cpt_support, true ) ) {
			$cpt_support = array_values( array_diff( $cpt_support, [ 'ahf_template' ] ) );
			if ( ! in_array( 'topsytap_template', $cpt_support, true ) ) {
				$cpt_support[] = 'topsytap_template';
			}
			update_option( 'elementor_cpt_support', $cpt_support );
		}

		// Custom CSS feature removed in 1.0.1: drop stored CSS so it
		// is never output again.
		delete_option( 'ahf_global_custom_css' );
		delete_option( 'ahf_footer_custom_css' );
		delete_option( 'topsytap_global_custom_css' );
		delete_option( 'topsytap_footer_custom_css' );

		update_option( 'topsytap_migrated_v1', TOPSYTAP_VERSION );
		update_option( 'topsytap_migrated_v2', TOPSYTAP_VERSION );
	}

	/**
	 * Recursively rename legacy ahf- / ahf_ prefixes at the start of
	 * a value or after whitespace/quote (class lists, ids, settings
	 * keys), leaving ordinary text that merely contains the letters
	 * untouched as far as practical.
	 *
	 * @param mixed $value Decoded Elementor data node.
	 * @return mixed
	 */
	private static function rewrite_legacy_prefixes( $value ) {
		if ( is_array( $value ) ) {
			$out = [];
			foreach ( $value as $key => $item ) {
				$new_key = is_string( $key ) ? preg_replace( "/(^|[\s\"'])ahf([-_])/", '$1topsytap$2', $key ) : $key;
				$out[ $new_key ] = self::rewrite_legacy_prefixes( $item );
			}
			return $out;
		}
		if ( is_string( $value ) ) {
			// Class-style ahf- prefixes anywhere in a class list;
			// ahf_ only at the very start of a value, so plain text
			// mentioning ahf_ mid-sentence is left alone.
			$value = preg_replace( "/(^|[\s\"'])ahf-/", '$1topsytap-', $value );
			return preg_replace( '/^ahf_/', 'topsytap_', $value );
		}
		return $value;
	}

	/**
	 * Activation hook: seed default header configuration and enable Elementor CPT support.
	 */
	public function on_activate() {
		// Migrate legacy data first, before any default is
		// seeded below, so a designed legacy header is copied and
		// preserved instead of being discarded.
		$this->maybe_migrate_legacy_data();
		// Register the template post type before flushing, otherwise
		// its rewrite rules are missing and footer previews 404.
		if ( ! post_type_exists( 'topsytap_template' ) ) {
			( new TopsyTap_CPT_Manager() )->register_cpt();
		}
		$cpt_support = get_option( 'elementor_cpt_support', [ 'page', 'post' ] );
		if ( is_array( $cpt_support ) && ! in_array( 'topsytap_template', $cpt_support, true ) ) {
			$cpt_support[] = 'topsytap_template';
			update_option( 'elementor_cpt_support', $cpt_support );
		}

		if ( false === get_option( 'topsytap_header_builder_config' ) ) {
			update_option( 'topsytap_header_builder_config', TopsyTap_Header_Builder_Admin::get_default_config() );
		}

		update_option( 'topsytap_rewrite_version', TopsyTap_CPT_Manager::REWRITE_VERSION, true );
		flush_rewrite_rules( false );
	}
}

TopsyTap_Plugin::instance();
