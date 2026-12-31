<?php
/**
 * Theme compatibility engine: hard header takeover for Hello Elementor, Astra,
 * GeneratePress and Kadence, template part swap for block themes, and a
 * suppression fallback for every other classic theme, so the site only
 * ever shows one header.
 *
 * @package TopsyTap
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TopsyTap_Theme_Compat {

	private $footer_id   = 0;
	private $has_custom_header = false;
	private $has_custom_footer = false;
	private $header_rendered = false;
	private $footer_rendered = false;
	private static $footer_printed = false;

	public function __construct() {
		add_action( 'wp', [ $this, 'setup_theme_hooks' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_footer_assets' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_suppression_css' ], 20 );
	}

	/**
	 * Ready made footer preset assets (0.0.52): menu link styling
	 * and the mobile-only accordion. Loaded only while a custom
	 * footer is live, or inside the Elementor preview so a preset
	 * being edited shows its mobile accordion there too.
	 */
	public function enqueue_footer_assets() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview flag, no state change.
		$is_preview = isset( $_GET['elementor-preview'] );
		// A text-only live footer (plain post content, no Elementor
		// widgets) still renders, so assets must not require Elementor.
		if ( $this->footer_id <= 0 && ! ( $is_preview && class_exists( '\Elementor\Plugin' ) ) ) {
			return;
		}
		wp_enqueue_style( 'topsytap-frontend-footer', TOPSYTAP_URL . 'assets/css/frontend-footer.css', [], TOPSYTAP_VERSION );
		// Mobile accordion toggle (Footer screen): ON folds the
		// link/contact columns into one-tap headings on mobile,
		// OFF keeps the normal open footer. Script only when ON.
		$accordion_id = $this->footer_id;
		if ( $accordion_id <= 0 && $is_preview ) {
			$accordion_id = isset( $_GET['elementor-preview'] ) && is_scalar( $_GET['elementor-preview'] ) ? absint( wp_unslash( $_GET['elementor-preview'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview id.
		}
		if ( self::mobile_accordion_enabled( $accordion_id ) ) {
			wp_enqueue_script( 'topsytap-frontend-footer', TOPSYTAP_URL . 'assets/js/frontend-footer.js', [], TOPSYTAP_VERSION, true );
		}
	}

	/**
	 * Mobile accordion toggle for a footer. Default ON, including
	 * footers made before the toggle existed; only an explicit
	 * OFF ('0') on the Footer screen turns it off.
	 */
	public static function mobile_accordion_enabled( $footer_id ) {
		if ( $footer_id <= 0 ) {
			return true;
		}
		return '0' !== (string) get_post_meta( $footer_id, '_topsytap_mobile_accordion', true );
	}

	private static function get_active_template_id( $type ) {
		$query = new WP_Query( [
			'post_type'      => 'topsytap_template',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- single published template lookup, posts_per_page 1.
				'relation' => 'AND',
				[
					'key'   => '_topsytap_template_type',
					'value' => $type,
				],
				[
					'key'   => '_topsytap_display_status',
					'value' => 'entire_site',
				],
			],
		] );

		$id = ! empty( $query->posts ) ? absint( $query->posts[0] ) : 0;
		if ( $id > 0 && 'footer' === $type && ! self::footer_has_content( $id ) ) { return 0; }
		return $id;
	}

	/** True when the footer carries real Elementor widgets. */
	public static function footer_has_elementor_widgets( $id ) {
		$data = get_post_meta( $id, '_elementor_data', true );
		if ( is_string( $data ) ) { $data = json_decode( $data, true ); }
		if ( is_array( $data ) && ! empty( $data ) ) {
			$json = wp_json_encode( $data );
			return false !== strpos( $json, '"elType":"widget"' ) || false !== strpos( $json, '"widgetType"' );
		}
		return false;
	}

	/**
	 * A footer has content when it has Elementor widgets OR plain
	 * post content. render_footer() prints the plain content as a
	 * fallback, so a text-only live footer is never an empty box
	 * that suppresses the theme footer, and the admin empty-footer
	 * warning (which uses this same check) stays truthful. Empty
	 * Elementor containers with no widgets fall through to the
	 * post content check instead of counting as content.
	 */
	public static function footer_has_content( $id ) {
		// A block editor footer counts from its block content and
		// renders with or without Elementor.
		if ( 'gutenberg' === get_post_meta( $id, '_topsytap_editor', true ) ) {
			return '' !== trim( (string) get_post_field( 'post_content', $id ) );
		}
		// Elementor widgets only count while Elementor is active.
		// With Elementor off they render nothing, so the theme
		// footer must return instead of an empty suppressed box.
		if ( self::footer_has_elementor_widgets( $id ) && class_exists( '\Elementor\Plugin' ) ) {
			return true;
		}
		$content = trim( (string) get_post_field( 'post_content', $id ) );
		if ( '' === $content ) {
			return false;
		}
		return '' !== trim( wp_strip_all_tags( $content ) )
			|| (bool) preg_match( '/<(img|figure|video|iframe|audio|table|ul|ol)\b/i', $content );
	}

	public function setup_theme_hooks() {
		if ( is_admin() ) {
			return;
		}

		$this->footer_id = self::get_active_template_id( 'footer' );
		$has_custom_header = true;
		// Text-only footers render without Elementor (see render_footer).
		$has_custom_footer = ( $this->footer_id > 0 );
		$this->has_custom_header = $has_custom_header;
		$this->has_custom_footer = $has_custom_footer;

		// An existing header built with Elementor Theme Builder (or the
		// Header Footer Elementor plugin) is printed independently of the
		// theme's own header hooks, so the per-theme takeover below cannot
		// remove it. Suppress those wrappers on every theme while the
		// TopsyTap header is active, or the site shows two headers at once.
		// The same applies to an Elementor-built footer once an TopsyTap
		// footer is active.
		// Parent theme slug (automatically supports child themes)
		$theme = get_template();

		switch ( $theme ) {
			case 'astra':
				if ( $has_custom_header ) {
					remove_action( 'astra_header', 'astra_header_markup' );
					add_action( 'astra_header', [ $this, 'render_header' ] );
				}
				if ( $has_custom_footer ) {
					remove_action( 'astra_footer', 'astra_footer_markup' );
					add_action( 'astra_footer', [ $this, 'render_footer' ] );
				}
				break;

			case 'generatepress':
				if ( $has_custom_header ) {
					remove_action( 'generate_header', 'generate_construct_header' );
					add_action( 'generate_header', [ $this, 'render_header' ] );
				}
				if ( $has_custom_footer ) {
					remove_action( 'generate_footer', 'generate_construct_footer' );
					add_action( 'generate_footer', [ $this, 'render_footer' ] );
				}
				break;

			case 'kadence':
				if ( $has_custom_header ) {
					remove_action( 'kadence_header', 'Kadence\header_markup' );
					add_action( 'kadence_header', [ $this, 'render_header' ] );
				}
				if ( $has_custom_footer ) {
					remove_action( 'kadence_footer', 'Kadence\footer_markup' );
					add_action( 'kadence_footer', [ $this, 'render_footer' ] );
				}
				break;

			case 'hello-elementor':
				// Hello Elementor has one combined header/footer
				// switch. Only use it when TopsyTap replaces BOTH;
				// otherwise the theme part TopsyTap does not replace
				// must stay (fresh activation has no TopsyTap footer,
				// so the theme footer must not disappear). The single
				// replaced part is hidden by suppression CSS instead.
				if ( $has_custom_header && $has_custom_footer ) {
					add_filter( 'hello_elementor_header_footer', '__return_false' );
				}
				if ( $has_custom_header ) {
					add_action( 'wp_body_open', [ $this, 'render_header' ], 20 );
				}
				if ( $has_custom_footer ) {
					add_action( 'wp_footer', [ $this, 'render_footer' ], 5 );
				}
				break;

			default:
				// Every other theme: the TopsyTap header takes over completely,
				// so the site never shows two headers at once.
				if ( $has_custom_header ) {
					if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
						// Block themes build the header from a template part:
						// swap that part for the TopsyTap header.
						add_filter( 'render_block', [ $this, 'replace_block_header_part' ], 10, 2 );
					} else {
						// Classic themes: print the TopsyTap header at the top of
						// the body; the theme's own header wrappers are hidden
						// by the suppression CSS registered above.
						add_action( 'wp_body_open', [ $this, 'render_header' ], 20 );
					}
				}
				if ( $has_custom_footer ) {
					if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
						add_filter( 'render_block', [ $this, 'replace_block_footer_part' ], 10, 2 );
					} else {
						add_action( 'wp_footer', [ $this, 'render_footer' ], 5 );
					}
				}
				break;
		}

		if ( $has_custom_footer ) {
			// Safety net (1.0.5): on a block theme an Elementor
			// Header Footer template page never renders the footer
			// template part, so the swap above never fires while
			// suppression CSS hides the Elementor footer. If no
			// earlier hook printed the live footer, print it at
			// wp_footer. The rendered flag prevents duplicates.
			add_action( 'wp_footer', [ $this, 'render_footer_fallback' ], 6 );
		}
		if ( $has_custom_header ) {
			// Safety net (1.0.5): some classic themes never call
			// wp_body_open(), and a theme hook above may not fire
			// either. The suppression CSS already hides the theme
			// header, so without this the page would have no header
			// at all. If nothing printed the TopsyTap header by
			// wp_footer, print it there and move it to the top of
			// the body. When the normal hook fired, this does
			// nothing, so the header can never appear twice.
			add_action( 'wp_footer', [ $this, 'render_header_fallback' ], 1 );
		}
	}

	/**
	 * Print the header at wp_footer only when no earlier hook did,
	 * then move it to the start of <body> so it still sits at the
	 * top of the page. Without JavaScript the header stays visible
	 * at the end of the page instead of missing entirely.
	 */
	public function render_header_fallback() {
		if ( $this->header_rendered ) {
			return;
		}
		$this->render_header();
		wp_register_script( 'topsytap-header-fallback', false, [], TOPSYTAP_VERSION, true );
		wp_enqueue_script( 'topsytap-header-fallback' );
		wp_add_inline_script(
			'topsytap-header-fallback',
			"(function(){var h=document.getElementById('topsytap-site-header');if(h&&document.body&&document.body.firstChild!==h){document.body.insertBefore(h,document.body.firstChild);}})();"
		);
	}

	/**
	 * Hide the previous header (and footer) wrappers while TopsyTap owns
	 * them: the theme's own header wrappers plus the Elementor Theme
	 * Builder and Header Footer Elementor wrappers, which render outside
	 * the theme hooks. The TopsyTap header carries its own id and classes,
	 * so it never matches. Developers can adjust the lists with the
	 * topsytap_theme_header_selectors and topsytap_theme_footer_selectors filters.
	 */
	public function enqueue_suppression_css() {
		if ( ! $this->has_custom_header && ! $this->has_custom_footer ) {
			return;
		}
		$selectors = [];
		if ( $this->has_custom_header ) {
			$selectors = apply_filters( 'topsytap_theme_header_selectors', [
				'#masthead',
				'.site-header:not(.topsytap-site-header)',
				'#site-header',
				'.elementor-location-header',
				'.hfe-header',
				// Elementor Header Footer template on a theme with no
				// header.php prints its fallback #header wrapper.
				'body.page-template-elementor_header_footer #header',
				'body.page-template-elementor_header_footer > #page > hr',
			] );
		}
		if ( $this->has_custom_footer ) {
			$footer_selectors = apply_filters( 'topsytap_theme_footer_selectors', [
				'#site-footer',
				'.site-footer:not(.topsytap-site-footer)',
				'.elementor-location-footer',
				'.hfe-footer',
				'body.page-template-elementor_header_footer #footer',
			] );
			if ( is_array( $footer_selectors ) ) {
				$selectors = array_merge( (array) $selectors, $footer_selectors );
			}
		}
		if ( empty( $selectors ) || ! is_array( $selectors ) ) {
			return;
		}
		// Validate each selector against a selector-only character
		// set (0.0.49) instead of esc_html(), which encoded the ">"
		// child combinator and broke custom selectors. Anything
		// that could break out of the style block (<, {, }, ;) is
		// stripped, so the validated list is safe to print as CSS.
		$clean_selectors = [];
		foreach ( $selectors as $selector ) {
			if ( ! is_scalar( $selector ) ) {
				continue;
			}
			$selector = trim( preg_replace( '/[^a-zA-Z0-9#.:()\[\]="\'* >+~,\-_|^$]/', '', (string) $selector ) );
			if ( '' !== $selector ) {
				$clean_selectors[] = $selector;
			}
		}
		if ( empty( $clean_selectors ) ) {
			return;
		}
		$css = implode( ',', $clean_selectors ) . '{display:none!important}';
		wp_register_style( 'topsytap-theme-suppress', false, [], TOPSYTAP_VERSION );
		wp_enqueue_style( 'topsytap-theme-suppress' );
		wp_add_inline_style( 'topsytap-theme-suppress', $css );
	}

	/**
	 * Block themes: replace the header template part with the TopsyTap header,
	 * wherever the theme would have printed its own header.
	 *
	 * @param string $block_content The block content.
	 * @param array  $block         The block data.
	 * @return string
	 */
	public function replace_block_header_part( $block_content, $block ) {
		if ( isset( $block['blockName'] ) && 'core/template-part' === $block['blockName']
			&& isset( $block['attrs']['slug'] ) && 'header' === $block['attrs']['slug'] ) {
			ob_start();
			$this->render_header();
			return ob_get_clean();
		}
		return $block_content;
	}

	/**
	 * Block themes: replace the footer template part with the TopsyTap
	 * footer, only while a TopsyTap footer is live. Without a live
	 * footer the theme footer part renders untouched.
	 *
	 * @param string $block_content The block content.
	 * @param array  $block         The block data.
	 * @return string
	 */
	public function replace_block_footer_part( $block_content, $block ) {
		if ( isset( $block['blockName'] ) && 'core/template-part' === $block['blockName']
			&& isset( $block['attrs']['slug'] ) && 'footer' === $block['attrs']['slug'] ) {
			ob_start();
			$this->render_footer();
			return ob_get_clean();
		}
		return $block_content;
	}

	public function render_header() {
		if ( $this->header_rendered ) {
			return;
		}
		$this->header_rendered = true;
		TopsyTap_Header_Renderer::render_visual_header();
	}

	public function render_footer_fallback() {
		if ( ! $this->footer_rendered ) {
			$this->render_footer();
		}
	}

	public function render_footer() {
		if ( $this->footer_id <= 0 || $this->footer_rendered ) {
			return;
		}
		$this->footer_rendered = true;
		echo self::render_footer_html( $this->footer_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped and sanitized parts below.
	}

	/** Live footer HTML for the Gutenberg footer block. */
	public static function render_live_footer_html() {
		$id = self::get_active_template_id( 'footer' );
		return $id > 0 ? self::render_footer_html( $id ) : '';
	}

	private static function render_footer_html( $footer_id ) {
		// Duplicate guard: takeover, fallback and the footer block
		// can all ask; only the first one prints.
		if ( self::$footer_printed ) {
			return '';
		}
		self::$footer_printed = true;
		$config    = TopsyTap_Header_Builder_Admin::get_config();
		$animation = TopsyTap_Security::sanitize_animation_settings( $config['general']['animation'] ?? [] );
		$accordion_on = self::mobile_accordion_enabled( $footer_id );
		$html  = '<footer id="topsytap-site-footer" class="topsytap-site-footer topsytap-main-footer topsytap-mobile-accordion-' . ( $accordion_on ? 'on' : 'off' ) . '" data-mobile-accordion="' . ( $accordion_on ? 'on' : 'off' ) . '" role="contentinfo" style="--topsytap-anim-accordion:' . $animation['accordion_ms'] . 'ms">';
		$editor = get_post_meta( $footer_id, '_topsytap_editor', true );
		if ( 'gutenberg' !== $editor && self::footer_has_elementor_widgets( $footer_id ) && class_exists( '\Elementor\Plugin' ) ) {
			$html .= \Elementor\Plugin::instance()->frontend->get_builder_content_for_display( $footer_id );
		} else {
			// Block editor footer, or plain content: print through
			// the content filter so blocks render, sanitized.
			$content = (string) get_post_field( 'post_content', $footer_id );
			if ( '' !== trim( $content ) ) {
				$html .= '<div class="topsytap-footer-text-content">';
				$html .= wp_kses_post( apply_filters( 'the_content', $content ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core content filter.
				$html .= '</div>';
			}
		}
		$html .= '</footer>';
		return $html;
	}
}
