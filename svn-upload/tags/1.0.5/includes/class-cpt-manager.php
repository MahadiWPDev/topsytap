<?php
/**
 * Registers Elementor Header & Footer Templates CPT and display condition meta box.
 *
 * @package TopsyTap
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TopsyTap_CPT_Manager {

	const REWRITE_VERSION = '1';

	public function __construct() {
		add_action( 'init', [ $this, 'register_cpt' ] );
		add_action( 'init', [ $this, 'maybe_flush_rewrite_rules' ], 20 );
		add_action( 'template_redirect', [ $this, 'block_public_template' ] );
		add_action( 'pre_get_posts', [ $this, 'exclude_template_from_public_queries' ] );
		add_filter( 'wp_sitemaps_post_types', [ $this, 'exclude_from_sitemaps' ] );
		add_filter( 'oembed_discovery_links', [ $this, 'block_oembed_discovery' ] );
		add_filter( 'oembed_response_data', [ $this, 'block_oembed_response' ], 10, 2 );
		add_filter( 'rest_pre_dispatch', [ $this, 'block_oembed_rest' ], 10, 3 );
		add_filter( 'rest_post_search_query', [ $this, 'exclude_template_from_rest_search' ], 10, 2 );
		add_action( 'add_meta_boxes', [ $this, 'add_template_metabox' ] );
		add_action( 'save_post_topsytap_template', [ $this, 'save_template_meta' ] );
	}

	/**
	 * One-time rewrite flush for existing installs: activation flushed
	 * before this post type was registered, so footer preview URLs
	 * returned 404 and the Elementor editor never finished loading.
	 */
	public function maybe_flush_rewrite_rules() {
		if ( ! post_type_exists( 'topsytap_template' ) ) {
			return;
		}
		if ( self::REWRITE_VERSION === get_option( 'topsytap_rewrite_version', '' ) ) {
			return;
		}
		update_option( 'topsytap_rewrite_version', self::REWRITE_VERSION, true );
		flush_rewrite_rules( false );
	}

	public function exclude_from_sitemaps( $post_types ) { unset( $post_types['topsytap_template'] ); return $post_types; }

	/**
	 * Is the current request for a TopsyTap template in any public
	 * form: singular page, feed (singular or post type archive feed)
	 * or embed? Templates are building blocks for the header and
	 * footer, never public content, so every form is blocked.
	 */
	private function is_template_request() {
		if ( is_singular( 'topsytap_template' ) || is_post_type_archive( 'topsytap_template' ) ) {
			return true;
		}
		// Any public query naming the template type (archive,
		// search, feed, embed, author/date with post_type) is
		// blocked: templates are building blocks, never listings.
		$post_type = get_query_var( 'post_type' );
		if ( 'topsytap_template' === $post_type || ( is_array( $post_type ) && in_array( 'topsytap_template', $post_type, true ) ) ) {
			return true;
		}
		if ( is_feed() || is_embed() ) {
			$queried = get_queried_object();
			if ( $queried instanceof WP_Post && 'topsytap_template' === $queried->post_type ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Second lock: strip the template type from any non-admin
	 * front-end query, so no listing (search, archive, author,
	 * date) can ever return template titles or content even if
	 * another plugin makes the type public again. The 404 in
	 * block_public_template() is the visible response; this keeps
	 * the underlying query empty too. Admin queries and the
	 * singular Elementor/block preview are untouched.
	 */
	public function exclude_template_from_public_queries( $query ) {
		if ( is_admin() || current_user_can( 'manage_options' ) ) {
			return;
		}
		$post_type = $query->get( 'post_type' );
		if ( 'topsytap_template' === $post_type ) {
			$query->set( 'post__in', [ 0 ] );
		} elseif ( is_array( $post_type ) && in_array( 'topsytap_template', $post_type, true ) ) {
			$remaining = array_values( array_diff( $post_type, [ 'topsytap_template' ] ) );
			if ( empty( $remaining ) ) {
				$query->set( 'post__in', [ 0 ] );
			} else {
				$query->set( 'post_type', $remaining );
			}
		}
	}

	public function block_public_template() {
		if ( ! $this->is_template_request() ) { return; }
		// Elementor editor preview for administrators must keep working
		// (1.0.3 fix), but only for the plain singular preview: feeds
		// and embeds stay blocked for everyone.
		if ( is_singular( 'topsytap_template' ) && ! is_feed() && ! is_embed() && current_user_can( 'manage_options' )
			&& ( isset( $_GET['elementor-preview'] ) || isset( $_GET['preview'] ) ) ) { return; } // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		global $wp_query; $wp_query->set_404(); status_header( 404 ); nocache_headers();
		$template = get_404_template(); if ( $template ) { include $template; } exit;
	}

	/** No oEmbed discovery links on template requests. */
	public function block_oembed_discovery( $output ) {
		return $this->is_template_request() ? '' : $output;
	}

	/** No oEmbed response data for templates. */
	public function block_oembed_response( $data, $post ) {
		if ( $post instanceof WP_Post && 'topsytap_template' === $post->post_type ) {
			return false;
		}
		return $data;
	}

	/**
	 * Block the REST oEmbed endpoint when the requested URL is a
	 * template, so templates cannot be embedded elsewhere. Other
	 * oEmbed lookups pass through untouched.
	 */
	public function block_oembed_rest( $result, $server, $request ) {
		if ( null !== $result || ! $request instanceof WP_REST_Request ) {
			return $result;
		}
		if ( '/oembed/1.0/embed' !== $request->get_route() ) {
			return $result;
		}
		$url = $request->get_param( 'url' );
		if ( ! is_string( $url ) || '' === $url ) {
			return $result;
		}
		$post_id = url_to_postid( $url );
		if ( $post_id > 0 && 'topsytap_template' === get_post_type( $post_id ) ) {
			return new WP_Error( 'rest_oembed_invalid_url', __( 'Not Found', 'topsytap' ), [ 'status' => 404 ] );
		}
		return $result;
	}

	/**
	 * Templates must never appear in the public REST search
	 * (/wp/v2/search), which otherwise returns their title and URL
	 * to anyone, logged in or not. The post type is registered
	 * non-public below, which already keeps it out of the search
	 * handler's subtype list; this filter is a second lock in case
	 * another plugin makes the type public again. Administrators
	 * keep full search for their own editing screens.
	 */
	public function exclude_template_from_rest_search( $query_args, $request ) {
		if ( current_user_can( 'manage_options' ) ) {
			return $query_args;
		}
		$post_types = isset( $query_args['post_type'] ) ? (array) $query_args['post_type'] : [];
		if ( ! in_array( 'topsytap_template', $post_types, true ) ) {
			return $query_args;
		}
		$post_types = array_values( array_diff( $post_types, [ 'topsytap_template' ] ) );
		if ( empty( $post_types ) ) {
			// Only templates were asked for: return nothing instead
			// of letting WP_Query fall back to regular posts.
			$query_args['post__in'] = [ 0 ];
			return $query_args;
		}
		$query_args['post_type'] = $post_types;
		return $query_args;
	}

	public function register_cpt() {
		$labels = [
			'name'          => __( 'Header & Footer Templates', 'topsytap' ),
			'singular_name' => __( 'Template', 'topsytap' ),
			'menu_name'     => __( 'TopsyTap Header/Footer', 'topsytap' ),
			'all_items'     => __( 'Header and Footer Templates', 'topsytap' ),
			'add_new'       => __( 'Add New Template', 'topsytap' ),
			'add_new_item'  => __( 'Add New Header/Footer Template', 'topsytap' ),
			'edit_item'     => __( 'Edit Template', 'topsytap' ),
		];

		$args = [
			'labels'              => $labels,
			// Templates are building blocks, never public content.
			// Non-public keeps them out of the REST search handler
			// (which only searches public types) and out of public
			// search generally. publicly_queryable stays true so
			// the administrator Elementor/block editor preview URL
			// keeps resolving; block_public_template() 404s every
			// other public request for a template.
			'public'              => false,
			'publicly_queryable'  => true,
			'show_ui'             => true,
			// 0.0.10: the templates stay stored for the footer, but the
			// post list and Add New screens leave the menu. The Footer
			// page under TopsyTap Header/Footer manages the footer now.
			'show_in_menu'        => false,
			'menu_position'       => 59,
			'menu_icon'           => 'dashicons-layout',
			'supports'            => [ 'title', 'editor', 'elementor' ],
			'exclude_from_search' => true,
			'has_archive'         => false,
			// Security (0.0.48): templates become the sitewide header
			// or footer, so only administrators may create or edit
			// them. The plain 'post' capability type let authors
			// publish a template and switch it to entire_site.
			// REST is on only so the block editor can load a
			// template. Every REST route for this post type is
			// restricted to administrators in
			// TopsyTap_Blocks::guard_template_rest(), so published
			// templates stay unreadable through the API.
			// The capability is a unique name on purpose: reusing
			// 'manage_options' as a post type capability value makes
			// WordPress register it as a meta cap and breaks
			// manage_options checks sitewide. Administrators are
			// granted manage_topsytap_templates in register_cpt().
			'show_in_rest'        => true,
			// Unique capability type: WordPress generates
			// edit_topsytap_templates, publish_topsytap_templates and friends,
			// granted to administrators below. Reusing an existing
			// primitive such as manage_options as a capability value
			// would register it as a meta cap and break that
			// capability check sitewide.
			'capability_type'     => [ 'topsytap_template', 'topsytap_templates' ],
			'map_meta_cap'        => true,
		];

		register_post_type( 'topsytap_template', $args );

		$admin_role = get_role( 'administrator' );
		if ( $admin_role ) {
			foreach ( [ 'edit_topsytap_templates', 'edit_others_topsytap_templates', 'publish_topsytap_templates', 'read_private_topsytap_templates', 'delete_topsytap_templates', 'delete_private_topsytap_templates', 'delete_published_topsytap_templates', 'delete_others_topsytap_templates', 'edit_private_topsytap_templates', 'edit_published_topsytap_templates' ] as $topsytap_cap ) {
				if ( ! $admin_role->has_cap( $topsytap_cap ) ) {
					$admin_role->add_cap( $topsytap_cap );
				}
			}
			// Drop the single-cap name an earlier 0.0.48 draft used.
			if ( $admin_role->has_cap( 'manage_topsytap_templates' ) ) {
				$admin_role->remove_cap( 'manage_topsytap_templates' );
			}
		}
	}

	public function add_template_metabox() {
		add_meta_box(
			'topsytap_template_settings',
			__( 'TopsyTap Template Settings', 'topsytap' ),
			[ $this, 'render_metabox' ],
			'topsytap_template',
			'side',
			'high'
		);
	}

	public function render_metabox( $post ) {
		wp_nonce_field( 'topsytap_save_template_meta', 'topsytap_template_nonce' );

		$type   = get_post_meta( $post->ID, '_topsytap_template_type', true );
		$status = get_post_meta( $post->ID, '_topsytap_display_status', true );
		?>
		<p>
			<label for="topsytap_template_type"><strong><?php esc_html_e( 'Template Role:', 'topsytap' ); ?></strong></label><br>
			<select name="topsytap_template_type" id="topsytap_template_type" style="width:100%; margin-top:4px;">
				<option value="footer" <?php selected( $type, 'footer' ); ?>><?php esc_html_e( 'Site Footer', 'topsytap' ); ?></option>
			</select>
		</p>
		<p>
			<label for="topsytap_display_status"><strong><?php esc_html_e( 'Display Rule:', 'topsytap' ); ?></strong></label><br>
			<select name="topsytap_display_status" id="topsytap_display_status" style="width:100%; margin-top:4px;">
				<option value="entire_site" <?php selected( $status, 'entire_site' ); ?>><?php esc_html_e( 'Entire Website', 'topsytap' ); ?></option>
				<option value="disabled" <?php selected( $status, 'disabled' ); ?>><?php esc_html_e( 'Disabled (Draft)', 'topsytap' ); ?></option>
			</select>
		</p>
		<?php
	}

	public function save_template_meta( $post_id ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		// 'edit_post' is a meta capability: it only works when the
		// specific post ID is passed. Checking it without an ID
		// always fails in WordPress, which silently blocked every
		// metabox save. Check the meta cap against this post first,
		// then verify the nonce with a primitive capability.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( ! TopsyTap_Security::verify_request( 'topsytap_template_nonce', 'topsytap_save_template_meta', 'manage_options' ) ) {
			return;
		}

		if ( isset( $_POST['topsytap_template_type'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce and capability verified above in this handler.
			$type = sanitize_key( is_scalar( $_POST['topsytap_template_type'] ) ? wp_unslash( $_POST['topsytap_template_type'] ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce and capability verified above in this handler.
			if ( 'footer' === $type ) {
				update_post_meta( $post_id, '_topsytap_template_type', $type );
			}
		}

		if ( isset( $_POST['topsytap_display_status'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce and capability verified above in this handler.
			$status = sanitize_key( is_scalar( $_POST['topsytap_display_status'] ) ? wp_unslash( $_POST['topsytap_display_status'] ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce and capability verified above in this handler.
			if ( in_array( $status, [ 'entire_site', 'disabled' ], true ) ) {
				if ( 'entire_site' === $status ) {
					$others = get_posts( [ 'post_type' => 'topsytap_template', 'posts_per_page' => -1, 'post_status' => [ 'publish', 'private', 'draft' ], 'fields' => 'ids', 'meta_key' => '_topsytap_template_type', 'meta_value' => 'footer' ] ); // phpcs:ignore WordPress.DB.SlowDBQuery
					foreach ( $others as $other_id ) { if ( (int) $other_id !== (int) $post_id ) { update_post_meta( $other_id, '_topsytap_display_status', 'disabled' ); } }
				}
				update_post_meta( $post_id, '_topsytap_display_status', $status );
			}
		}
	}
}
