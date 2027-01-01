=== TopsyTap ===
Contributors: devmahadi
Tags: header builder, footer builder, mega menu, sticky header, templates
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.5
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Visual header, footer, mega menu and layout builder. Ready-made designs, separate desktop, tablet and mobile layouts, one click to go live.

== Description ==

TopsyTap is a visual header, footer, mega menu and layout builder for WordPress. Pick a ready-made design, customize it a little, and make it live on your website in one click. No coding needed, and the settings stay simple and easy to find.

The header goes live on activation and replaces your theme header; the footer only replaces your theme footer after you press Make live. The header is built in its own friendly builder: three rows (top, main and bottom), each with left, center and right zones, and 16 elements you can place anywhere: logo, main menu with dropdown and mega menu, categories menu, call button, search, social icons, call-to-action button, mobile burger menu, Elementor template block, spacer, divider, cart, wishlist, compare, account and text. Wishlist and compare count badges appear only when a theme or plugin supplies a count through the topsytap_wishlist_count or topsytap_compare_count filter.

Desktop, tablet and mobile each have their own layout and settings, including a separate sticky header design per device. Build several headers and assign them to specific pages, posts, products or whole content types. Edit on the frontend while seeing the real page live, before anything is published.

Footers are designed with Elementor, starting from ready-made templates: Four Column, Three Column, Centered Minimal and Amoria Template. On mobile the footer columns become a tap-to-open accordion automatically; on desktop everything stays open. Applying a template creates a new design and never changes your live footer until you press Make live.

TopsyTap works with Hello Elementor, Astra, GeneratePress, Kadence, block themes and other classic themes. Elementor is used for footer templates and the Elementor template block element; the header builder itself is native to TopsyTap.

TopsyTap stores and prints no user CSS; extra CSS belongs in Appearance > Customize > Additional CSS.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install it from the WordPress admin Plugins screen.
2. Activate TopsyTap.
3. Open the TopsyTap menu in the dashboard. Build your header in the Header screen, or start from a ready-made header preset.
4. For the footer, open the Footer screen, pick a ready-made template, customize it in Elementor, then press Make live.

== Frequently Asked Questions ==

= Does TopsyTap replace my theme header and footer? =

The TopsyTap header goes live as soon as the plugin is activated, replacing your theme header. There is no separate header on/off switch; deactivate TopsyTap and your theme header returns. The footer works the other way: your theme footer stays until you make a TopsyTap footer live, and it returns if you switch the TopsyTap footer off.

= Do I need Elementor? =

No. The header builder works without Elementor, and footer templates can be designed with the WordPress block editor or Elementor. Elementor is only needed for Elementor footer designs.

= Can desktop, tablet and mobile look different? =

Yes. Each device has its own layout, elements, colors and sticky header design.

= Where do I put extra CSS? =

In Appearance > Customize > Additional CSS, the built-in WordPress CSS editor.

== External services ==

TopsyTap only contacts an external service when the site owner picks a Google font (Cormorant Garamond, Inter, Playfair Display, Poppins, Montserrat, Roboto, Open Sans or Lato) in a header element Font Family setting. The visitor's browser then loads that font from Google Fonts (fonts.googleapis.com, with font files served from fonts.gstatic.com), which sends the visitor's IP address and browser user agent to Google. Choosing Inherit, Serif or Sans-serif loads nothing external, and no other data is sent anywhere.

* Google Fonts terms: https://developers.google.com/fonts/terms
* Google privacy policy: https://policies.google.com/privacy

== Screenshots ==

1. Add any element in one click, 16 elements to choose from.
2. Drag and drop elements to reorder, no code needed.
3. Separate desktop, tablet and mobile layouts, switch in one click.
4. Turn any menu item into a mega menu, live on your site.
5. Add your logo from the media library, size and link included.
6. Style any widget visually, button style, colors, fonts and spacing.

== Changelog ==

= 1.0.5 =
* Footer template names and URLs no longer appear in the public REST search; templates stay administrator-only in every public form.
* Classic themes that never call wp_body_open now still get the TopsyTap header: if no theme hook printed it, it is printed at the end of the page and moved to the top, so a site can never end up with no header.
* Block themes with Elementor Header Footer template pages now always get exactly one header and one live footer, never zero and never two.
* New Amoria Template header and footer templates: transparent charcoal header, serif wordmark, uppercase menu, outline pill button and a matching footer.
* New Content width setting for the header container and a Font Family setting on text elements, so a 1140px container and fonts like Cormorant Garamond and Inter are one pick away.
* Block editor support: every footer template can now be created and edited with the WordPress block editor or Elementor, block editor footers work with Elementor off, and new TopsyTap Header and TopsyTap Footer blocks show the live header and footer without ever duplicating them.
* Animation settings: separate speed sliders for sticky header, menu dropdown, mega menu, mobile drawer, categories, footer accordion, element hover and element entrance. Defaults keep the previous smooth timing.
* The current page now stays highlighted inside submenus, mega menus, categories and the mobile drawer, so you can always tell which page you are on.
* Sticky logo settings are clearer per device, with Media Library pickers, normal and sticky previews, optional sticky width and height, and a contrast hint so a light logo never disappears on a light sticky bar.

= 1.0.4 =
* Menu fallback and builder warning, legacy mega menu templates, empty footer handling, private footer designs, one live footer enforcement, safer assignments and uninstall cleanup. Widget fixes: unique element ids, legacy templates in the Elementor Template element, complete Style settings, desktop burger hint, one-line site name logo.

= 1.0.3 =
* Fixed the footer Edit with Elementor screen loading forever on some sites.

= 1.0.2 =
* Removed the AI Prompt page and its builder buttons, keeping the interface simpler.

= 1.0.1 =
* Renamed to TopsyTap with a new unique name and slug.
* Removed the Custom CSS boxes; extra CSS now belongs in the WordPress Customizer.
* All styles and scripts load through the WordPress enqueue system.
* Longer unique prefixes for all stored data, with automatic migration so existing designs are kept.
* The theme footer now stays visible until a TopsyTap footer is made live.

= 1.0.0 =
* First submission.
