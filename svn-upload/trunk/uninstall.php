<?php
/**
 * Fired when the plugin is uninstalled from WordPress.
 *
 * Removes everything TopsyTap stored: options (including orphaned
 * per-header configs and legacy ahf_ names), transients, template
 * posts in every status including trash, template meta on other
 * posts (menu items), template capabilities from every role, and
 * the Elementor CPT support entries. On multisite every site is
 * cleaned in turn.
 *
 * @package TopsyTap
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Clean one site. Called once on single site, or once per site
 * (after switch_to_blog) on multisite.
 */
function topsytap_uninstall_site() {
	global $wpdb;

	// Named options, current and legacy.
	foreach ( [
		'topsytap_header_builder_config',
		'topsytap_headers_registry',
		'topsytap_header_assignments',
		'topsytap_migrated_v1',
		'topsytap_migrated_v2',
		'topsytap_migrated_legacy',
		'topsytap_rewrite_version',
		'topsytap_global_custom_css',
		'topsytap_footer_custom_css',
		'ahf_headers_registry',
		'ahf_header_assignments',
		'ahf_header_builder_config',
		'ahf_global_custom_css',
		'ahf_footer_custom_css',
	] as $topsytap_option ) {
		delete_option( $topsytap_option );
	}

	// Orphaned per-header configs and database transients (dynamic
	// CSS cache, import results) by name pattern. Transients held
	// only in an external object cache expire on their own; the
	// database rows are removed here.
	$topsytap_like_patterns = [
		'topsytap_header_config_',
		'ahf_header_config_',
		'_transient_topsytap_',
		'_transient_timeout_topsytap_',
		'_transient_ahf_',
		'_transient_timeout_ahf_',
	];
	foreach ( $topsytap_like_patterns as $topsytap_prefix ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall pattern lookup.
		$topsytap_option_names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( $topsytap_prefix ) . '%'
			)
		);
		if ( is_array( $topsytap_option_names ) ) {
			foreach ( $topsytap_option_names as $topsytap_option_name ) {
				delete_option( $topsytap_option_name );
			}
		}
	}

	// Template capabilities from every role, not only administrators,
	// in case another role was granted them by hand.
	$topsytap_caps = [
		'edit_topsytap_templates', 'edit_others_topsytap_templates', 'publish_topsytap_templates',
		'read_private_topsytap_templates', 'delete_topsytap_templates', 'delete_private_topsytap_templates',
		'delete_published_topsytap_templates', 'delete_others_topsytap_templates',
		'edit_private_topsytap_templates', 'edit_published_topsytap_templates', 'manage_topsytap_templates',
		'edit_ahf_templates', 'edit_others_ahf_templates', 'publish_ahf_templates',
		'read_private_ahf_templates', 'delete_ahf_templates', 'delete_private_ahf_templates',
		'delete_published_ahf_templates', 'delete_others_ahf_templates',
		'edit_private_ahf_templates', 'edit_published_ahf_templates', 'manage_ahf_templates',
	];
	$topsytap_roles = function_exists( 'wp_roles' ) ? wp_roles() : null;
	if ( $topsytap_roles && is_array( $topsytap_roles->roles ) ) {
		foreach ( array_keys( $topsytap_roles->roles ) as $topsytap_role_name ) {
			$topsytap_role = get_role( $topsytap_role_name );
			if ( $topsytap_role ) {
				foreach ( $topsytap_caps as $topsytap_cap ) {
					if ( $topsytap_role->has_cap( $topsytap_cap ) ) {
						$topsytap_role->remove_cap( $topsytap_cap );
					}
				}
			}
		}
	}

	// Delete template posts in every status, including trash and
	// auto-drafts (post_status "any" would miss those), current and
	// legacy post types, with revisions and meta.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall template lookup.
	$topsytap_template_ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ('topsytap_template', 'ahf_template')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	if ( is_array( $topsytap_template_ids ) ) {
		foreach ( $topsytap_template_ids as $topsytap_template_id ) {
			wp_delete_post( absint( $topsytap_template_id ), true );
		}
	}

	// Template meta left on other posts (menu items carry the mega
	// menu keys), current and legacy names.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall meta cleanup.
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ('_topsytap_template_type', '_topsytap_display_status', '_topsytap_mega_template_id', '_topsytap_mega_mode', '_topsytap_mega_width', '_topsytap_mega_image_id', '_topsytap_mega_image_position', '_topsytap_mega_image_enabled', '_topsytap_footer_preset', '_topsytap_mobile_accordion', '_ahf_template_type', '_ahf_display_status', '_ahf_mega_template_id', '_ahf_mega_mode', '_ahf_mega_width', '_ahf_mega_image_id', '_ahf_mega_image_position', '_ahf_mega_image_enabled', '_ahf_footer_preset')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

	// Remove Elementor CPT support entries added by the plugin.
	$topsytap_cpt_support = get_option( 'elementor_cpt_support', [] );
	if ( is_array( $topsytap_cpt_support ) ) {
		$topsytap_cpt_support = array_values( array_diff( $topsytap_cpt_support, [ 'topsytap_template', 'ahf_template' ] ) );
		update_option( 'elementor_cpt_support', $topsytap_cpt_support );
	}
}

if ( is_multisite() && function_exists( 'get_sites' ) ) {
	$topsytap_site_ids = get_sites( [ 'fields' => 'ids', 'number' => 0 ] );
	foreach ( (array) $topsytap_site_ids as $topsytap_site_id ) {
		switch_to_blog( absint( $topsytap_site_id ) );
		topsytap_uninstall_site();
		restore_current_blog();
	}
} else {
	topsytap_uninstall_site();
}
