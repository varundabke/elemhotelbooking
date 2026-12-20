<?php
/**
 * Harbour House Manor — Multi-Page Elementor Site Builder & Global Header/Footer Engine
 *
 * Creates 7 fully editable Elementor pages + 2 reusable Elementor Saved Templates
 * (Global Header & Global Footer) that render automatically across every page
 * without requiring Elementor Pro.
 */

if (!defined('ABSPATH')) {
    exit;
}

class HH_MultiPage_Builder {
    const OPT_HEADER_ID   = 'hh_global_header_template_id';
    const OPT_FOOTER_ID   = 'hh_global_footer_template_id';
    const OPT_PAGES_MAP   = 'hh_multipage_ids';
    const OPT_MULTIPAGE   = 'hh_multipage_enabled';

    private static $uid_counter = 0;

    public function __construct() {
        // Render Global Header & Footer on frontend pages when multi-page mode is enabled
        add_action('wp_body_open', [$this, 'render_global_header'], 5);
        add_action('wp_footer', [$this, 'render_global_footer'], 5);
        add_filter('hello_elementor_page_title', [$this, 'maybe_hide_page_title']);
        add_action('wp_head', [$this, 'hide_default_hello_chrome'], 30);
    }

    public static function is_multipage_enabled() {
        return get_option(self::OPT_MULTIPAGE) === '1';
    }

    /**
     * Get the live URL for one of the managed multi-page routes, or anchor fallback.
     */
    public static function get_page_url($slug, $fallback_anchor = '#hh-top') {
        $map = get_option(self::OPT_PAGES_MAP, []);
        if (is_array($map) && !empty($map[$slug])) {
            $post_id = (int) $map[$slug];
            if ($post_id > 0 && get_post_status($post_id) === 'publish') {
                return get_permalink($post_id);
            }
        }
        return $fallback_anchor;
    }

    /**
     * Hide Hello Elementor's default page title on managed pages so Elementor controls layout.
     */
    public function maybe_hide_page_title($show) {
        if (self::is_multipage_enabled() && is_page()) {
            return false;
        }
        return $show;
    }

    /**
     * Hide Hello Elementor's default header/footer chrome when our Global Header/Footer templates are active.
     */
    public function hide_default_hello_chrome() {
        if (!self::is_multipage_enabled() || is_admin()) {
            return;
        }
        if ($this->is_editing_template()) {
            return;
        }
        $header_id = (int) get_option(self::OPT_HEADER_ID);
        $footer_id = (int) get_option(self::OPT_FOOTER_ID);
        if ($header_id <= 0 && $footer_id <= 0) {
            return;
        }
        echo "<style id='hh-global-chrome-reset'>\n";
        if ($header_id > 0) {
            echo "header#site-header, .site-header { display: none !important; }\n";
        }
        if ($footer_id > 0) {
            echo "footer#site-footer, .site-footer { display: none !important; }\n";
        }
        echo ".page-header { display: none !important; }\n";
        echo "</style>\n";
    }

    private function is_editing_template() {
        if (is_singular('elementor_library')) {
            return true;
        }
        if (isset($_GET['elementor-preview'])) {
            $preview_id = absint($_GET['elementor-preview']);
            if ($preview_id > 0 && get_post_type($preview_id) === 'elementor_library') {
                return true;
            }
        }
        return false;
    }

    public function render_global_header() {
        if (!self::is_multipage_enabled() || is_admin() || $this->is_editing_template()) {
            return;
        }
        $header_id = (int) get_option(self::OPT_HEADER_ID);
        if ($header_id <= 0 || get_post_status($header_id) !== 'publish') {
            return;
        }
        if (class_exists('\Elementor\Plugin')) {
            echo '<div class="hh-global-header-wrap">';
            echo \Elementor\Plugin::$instance->frontend->get_builder_content_for_display($header_id, true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo '</div>';
        }
    }

    public function render_global_footer() {
        if (!self::is_multipage_enabled() || is_admin() || $this->is_editing_template()) {
            return;
        }
        $footer_id = (int) get_option(self::OPT_FOOTER_ID);
        if ($footer_id <= 0 || get_post_status($footer_id) !== 'publish') {
            return;
        }
        if (class_exists('\Elementor\Plugin')) {
            echo '<div class="hh-global-footer-wrap">';
            echo \Elementor\Plugin::$instance->frontend->get_builder_content_for_display($footer_id, true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo '</div>';
        }
    }

    /**
     * 1-Click Multi-Page Site Setup:
     * Creates/updates Global Header & Footer Elementor templates + 7 Elementor pages + sets static Home.
     */
    public static function setup_multipage_site() {
        self::$uid_counter = 0;

        $page_defs = [
            'home'          => ['title' => 'Home',             'slug' => 'home'],
            'suites-rates'  => ['title' => 'Suites & Rates',   'slug' => 'suites-rates'],
            'facilities'    => ['title' => 'Facilities',       'slug' => 'facilities'],
            'our-story'     => ['title' => 'Our Story',        'slug' => 'our-story'],
            'guest-reviews' => ['title' => 'Guest Reviews',    'slug' => 'guest-reviews'],
            'faqs'          => ['title' => 'FAQs',             'slug' => 'faqs'],
            'book'          => ['title' => 'Locations & Book', 'slug' => 'book'],
        ];

        $existing_map = get_option(self::OPT_PAGES_MAP, []);
        if (!is_array($existing_map)) {
            $existing_map = [];
        }

        // First pass: ensure all 7 pages exist so their real permalinks are known
        $pages_map = [];
        foreach ($page_defs as $key => $def) {
            $post_id = !empty($existing_map[$key]) ? (int) $existing_map[$key] : 0;
            if ($post_id > 0 && get_post_type($post_id) === 'page' && get_post_status($post_id) !== 'trash') {
                wp_update_post([
                    'ID'          => $post_id,
                    'post_title'  => $def['title'],
                    'post_status' => 'publish',
                ]);
            } else {
                $by_path = get_page_by_path($def['slug']);
                if ($by_path && $by_path->post_status !== 'trash') {
                    $post_id = (int) $by_path->ID;
                    wp_update_post([
                        'ID'          => $post_id,
                        'post_title'  => $def['title'],
                        'post_status' => 'publish',
                    ]);
                } else {
                    $post_id = (int) wp_insert_post([
                        'post_type'    => 'page',
                        'post_status'  => 'publish',
                        'post_title'   => $def['title'],
                        'post_name'    => $def['slug'],
                        'post_content' => '',
                    ]);
                }
            }
            $pages_map[$key] = $post_id;
        }

        update_option(self::OPT_PAGES_MAP, $pages_map);
        update_option(self::OPT_MULTIPAGE, '1');

        // Set static homepage to Home
        if (!empty($pages_map['home'])) {
            update_option('show_on_front', 'page');
            update_option('page_on_front', (int) $pages_map['home']);
        }

        // Build Global Header & Global Footer Elementor Saved Templates
        $header_id = self::upsert_elementor_template(
            (int) get_option(self::OPT_HEADER_ID),
            'Harbour House — Global Header',
            self::build_global_header_elements()
        );
        update_option(self::OPT_HEADER_ID, $header_id);

        $footer_id = self::upsert_elementor_template(
            (int) get_option(self::OPT_FOOTER_ID),
            'Harbour House — Global Footer',
            self::build_global_footer_elements()
        );
        update_option(self::OPT_FOOTER_ID, $footer_id);

        // Populate each of the 7 pages with native Elementor drag-and-drop layouts
        $builders = [
            'home'          => self::build_home_elements(),
            'suites-rates'  => self::build_suites_elements(),
            'facilities'    => self::build_facilities_elements(),
            'our-story'     => self::build_story_elements(),
            'guest-reviews' => self::build_reviews_elements(),
            'faqs'          => self::build_faqs_elements(),
            'book'          => self::build_book_elements(),
        ];

        $pages_created = 0;
        foreach ($builders as $key => $elements) {
            if (!empty($pages_map[$key])) {
                self::save_elementor_data((int) $pages_map[$key], $elements, 'elementor_header_footer');
                $pages_created++;
            }
        }

        // Apply universal design system & flush Elementor CSS cache
        HH_Room_Booking::apply_elementor_design_system();
        flush_rewrite_rules();

        return [
            'pages_count' => $pages_created,
            'header_id'   => $header_id,
            'footer_id'   => $footer_id,
            'pages_map'   => $pages_map,
        ];
    }

    private static function upsert_elementor_template($existing_id, $title, $elements) {
        $post_id = 0;
        if ($existing_id > 0 && get_post_type($existing_id) === 'elementor_library' && get_post_status($existing_id) !== 'trash') {
            $post_id = $existing_id;
            wp_update_post([
                'ID'          => $post_id,
                'post_title'  => $title,
                'post_status' => 'publish',
            ]);
        } else {
            $post_id = (int) wp_insert_post([
                'post_type'    => 'elementor_library',
                'post_status'  => 'publish',
                'post_title'   => $title,
                'post_content' => '',
            ]);
        }

        if ($post_id > 0) {
            wp_set_object_terms($post_id, 'section', 'elementor_library_type');
            update_post_meta($post_id, '_elementor_template_type', 'section');
            self::save_elementor_data($post_id, $elements, 'elementor_canvas');
        }

        return $post_id;
    }

    private static function save_elementor_data($post_id, $elements, $page_template = 'elementor_header_footer') {
        $json = wp_json_encode($elements, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        update_post_meta($post_id, '_elementor_edit_mode', 'builder');
        update_post_meta($post_id, '_elementor_version', defined('ELEMENTOR_VERSION') ? ELEMENTOR_VERSION : '3.25.0');
        update_post_meta($post_id, '_elementor_data', wp_slash($json));
        update_post_meta($post_id, '_wp_page_template', $page_template);
        update_post_meta($post_id, '_elementor_page_settings', [
            'hide_title'                 => 'yes',
            'background_background'      => 'classic',
            'background_color'           => '#FAF8F4',
        ]);
        delete_post_meta($post_id, '_elementor_css');
    }

    /* =====================================================================
       Elementor Node Helpers
       ===================================================================== */

    private static function uid($prefix = 'hh') {
        self::$uid_counter++;
        return substr(md5($prefix . '-' . self::$uid_counter), 0, 7);
    }

    private static function sz($val, $unit = 'px') {
        return ['unit' => $unit, 'size' => $val, 'sizes' => []];
    }

    private static function box($t, $r, $b, $l, $unit = 'px', $linked = false) {
        return [
            'unit'     => $unit,
            'top'      => (string) $t,
            'right'    => (string) $r,
            'bottom'   => (string) $b,
            'left'     => (string) $l,
            'isLinked' => $linked,
        ];
    }

    private static function container($settings, $elements, $is_inner = false) {
        return [
            'id'       => self::uid('c'),
            'elType'   => 'container',
            'isInner'  => $is_inner,
            'settings' => $settings,
            'elements' => $elements,
        ];
    }

    private static function widget($type, $settings) {
        return [
            'id'         => self::uid('w'),
            'elType'     => 'widget',
            'widgetType' => $type,
            'settings'   => $settings,
            'elements'   => [],
        ];
    }

    private static function eyebrow($text, $align = 'left') {
        return self::widget('heading', [
            'title'                     => $text,
            'header_size'               => 'p',
            'align'                     => $align,
            'title_color'               => '#B08D57',
            'typography_typography'     => 'custom',
            'typography_font_family'    => 'Inter',
            'typography_font_size'      => self::sz(12),
            'typography_font_weight'    => '600',
            'typography_text_transform' => 'uppercase',
            'typography_letter_spacing' => self::sz(1.6),
        ]);
    }

    private static function heading($text, $tag = 'h2', $px = 42, $align = 'left', $color = '#1A2421') {
        return self::widget('heading', [
            'title'                  => $text,
            'header_size'            => $tag,
            'align'                  => $align,
            'title_color'            => $color,
            'typography_typography'  => 'custom',
            'typography_font_family' => 'Cormorant Garamond',
            'typography_font_size'   => self::sz($px),
            'typography_font_weight' => '600',
            'typography_line_height' => self::sz(1.15, 'em'),
        ]);
    }

    private static function text($html, $align = 'left', $color = '#52605B', $px = 15) {
        return self::widget('text-editor', [
            'editor'                 => $html,
            'align'                  => $align,
            'text_color'             => $color,
            'typography_typography'  => 'custom',
            'typography_font_family' => 'Inter',
            'typography_font_size'   => self::sz($px),
            'typography_line_height' => self::sz(1.65, 'em'),
        ]);
    }

    private static function button($text, $url, $primary = true, $align = 'left') {
        return self::widget('button', [
            'text'                          => $text,
            'align'                         => $align,
            'link'                          => ['url' => $url, 'is_external' => false, 'nofollow' => false],
            'typography_typography'         => 'custom',
            'typography_font_family'        => 'Inter',
            'typography_font_size'          => self::sz(14),
            'typography_font_weight'        => '600',
            'background_color'              => $primary ? '#1F4E46' : 'rgba(0,0,0,0)',
            'button_text_color'             => $primary ? '#FFFFFF' : '#1F4E46',
            'hover_color'                   => '#FFFFFF',
            'button_background_hover_color' => $primary ? '#153832' : '#1F4E46',
            'border_border'                 => 'solid',
            'border_width'                  => self::box(1.5, 1.5, 1.5, 1.5, 'px', true),
            'border_color'                  => '#1F4E46',
            'border_radius'                 => self::box(999, 999, 999, 999, 'px', true),
            'text_padding'                  => self::box(13, 24, 13, 24),
        ]);
    }

    private static function card($elements, $bg = '#FFFFFF', $pad = 24) {
        return self::container([
            'content_width'         => 'full',
            'background_background' => 'classic',
            'background_color'      => $bg,
            'border_border'         => 'solid',
            'border_width'          => self::box(1, 1, 1, 1, 'px', true),
            'border_color'          => '#E2DCD2',
            'border_radius'         => self::box(16, 16, 16, 16, 'px', true),
            'padding'               => self::box($pad, $pad, $pad, $pad, 'px', true),
            'flex_gap'              => self::sz(10),
        ], $elements, true);
    }

    private static function page_banner($eyebrow_txt, $title_txt, $sub_txt) {
        return self::container([
            'content_width'         => 'boxed',
            'boxed_width'           => self::sz(1180),
            'background_background' => 'classic',
            'background_color'      => '#F2EEE7',
            'border_border'         => 'solid',
            'border_width'          => self::box(0, 0, 1, 0),
            'border_color'          => '#E2DCD2',
            'flex_direction'        => 'column',
            'flex_align_items'      => 'center',
            'flex_gap'              => self::sz(10),
            'padding'               => self::box(56, 24, 52, 24),
        ], [
            self::eyebrow($eyebrow_txt, 'center'),
            self::heading($title_txt, 'h1', 48, 'center'),
            self::text('<p style="max-width:620px;margin:0 auto;">' . esc_html($sub_txt) . '</p>', 'center', '#52605B', 16),
        ]);
    }

    /* =====================================================================
       Global Header & Footer Templates
       ===================================================================== */

    private static function build_global_header_elements() {
        $home_url = self::get_page_url('home', home_url('/'));
        $book_url = self::get_page_url('book', '#hh-booking-form') . '#hh-booking-form';

        $utility = self::container([
            'content_width'         => 'boxed',
            'boxed_width'           => self::sz(1180),
            'background_background' => 'classic',
            'background_color'      => '#153832',
            'flex_direction'        => 'row',
            'flex_justify_content'  => 'space-between',
            'flex_align_items'      => 'center',
            'flex_wrap'             => 'wrap',
            'padding'               => self::box(8, 24, 8, 24),
        ], [
            self::text('<p style="margin:0;">Cotswolds Manor &amp; London Townhouse · Direct Concierge</p>', 'left', '#E8F0EC', 12),
            self::text('<p style="margin:0;">Daily 08:00–20:00 GMT · <a href="tel:+441451820412" style="color:#F3ECDF;font-weight:600;">+44 (0)1451 820 412</a></p>', 'right', '#E8F0EC', 12),
        ]);

        $navbar = self::container([
            'content_width'         => 'boxed',
            'boxed_width'           => self::sz(1180),
            'background_background' => 'classic',
            'background_color'      => '#FAF8F4',
            'border_border'         => 'solid',
            'border_width'          => self::box(0, 0, 1, 0),
            'border_color'          => '#E2DCD2',
            'flex_direction'        => 'row',
            'flex_justify_content'  => 'space-between',
            'flex_align_items'      => 'center',
            'flex_wrap'             => 'wrap',
            'padding'               => self::box(14, 24, 14, 24),
            'css_classes'           => 'hh-sticky-header',
        ], [
            self::container(['content_width' => 'full', 'width' => self::sz(26, '%'), 'flex_gap' => self::sz(2)], [
                self::text('<p style="margin:0;"><a href="' . esc_url($home_url) . '" style="font-family:\'Cormorant Garamond\',serif;font-size:26px;font-weight:700;color:#1A2421;text-decoration:none;line-height:1.05;display:block;">Harbour House Manor</a><span style="font-size:11px;letter-spacing:0.14em;text-transform:uppercase;color:#B08D57;font-weight:600;">Cotswolds · Belgravia</span></p>', 'left', '#1A2421', 14),
            ], true),
            self::widget('shortcode', ['shortcode' => '[hh_nav_menu]']),
            self::button('Book a Room', $book_url, true, 'right'),
        ]);

        return [$utility, $navbar];
    }

    private static function build_global_footer_elements() {
        $suites_url  = self::get_page_url('suites-rates', '#hh-suites');
        $fac_url     = self::get_page_url('facilities', '#hh-suites');
        $story_url   = self::get_page_url('our-story', '#hh-owner');
        $faq_url     = self::get_page_url('faqs', '#hh-faq');
        $book_url    = self::get_page_url('book', '#hh-booking-form');
        $privacy_url = get_privacy_policy_url() ?: home_url('/privacy-policy/');

        $footer = self::container([
            'content_width'         => 'boxed',
            'boxed_width'           => self::sz(1180),
            'background_background' => 'classic',
            'background_color'      => '#1A2421',
            'flex_direction'        => 'row',
            'flex_justify_content'  => 'space-between',
            'flex_align_items'      => 'center',
            'flex_wrap'             => 'wrap',
            'flex_gap'              => self::sz(24),
            'padding'               => self::box(42, 24, 42, 24),
        ], [
            self::container(['content_width' => 'full', 'width' => self::sz(42, '%'), 'flex_gap' => self::sz(6)], [
                self::heading('Harbour House Manor', 'div', 26, 'left', '#FFFFFF'),
                self::text('<p style="margin:0;">Boutique stays in Bourton-on-the-Water &amp; Belgravia.<br>© ' . esc_html(wp_date('Y')) . ' Harbour House Manor Ltd. All rights reserved.</p>', 'left', '#B5C0BC', 13),
            ], true),
            self::text(
                '<p style="margin:0;display:flex;gap:18px;flex-wrap:wrap;justify-content:flex-end;">'
                . '<a href="' . esc_url($suites_url) . '" style="color:#F3ECDF;text-decoration:none;">Suites &amp; Rates</a>'
                . '<a href="' . esc_url($fac_url) . '" style="color:#F3ECDF;text-decoration:none;">Facilities</a>'
                . '<a href="' . esc_url($story_url) . '" style="color:#F3ECDF;text-decoration:none;">Our Story</a>'
                . '<a href="' . esc_url($faq_url) . '" style="color:#F3ECDF;text-decoration:none;">Cancellation &amp; FAQs</a>'
                . '<a href="' . esc_url($book_url) . '" style="color:#F3ECDF;text-decoration:none;">Locations &amp; Book</a>'
                . '<a href="' . esc_url($privacy_url) . '" style="color:#B5C0BC;text-decoration:none;">Privacy</a>'
                . '</p>',
                'right', '#F3ECDF', 13
            ),
        ]);

        return [$footer];
    }

    /* =====================================================================
       7 Individual Editable Elementor Pages
       ===================================================================== */

    private static function build_home_elements() {
        $suites_url  = self::get_page_url('suites-rates', '#hh-suites');
        $story_url   = self::get_page_url('our-story', '#hh-owner');
        $fac_url     = self::get_page_url('facilities', '#hh-suites');
        $reviews_url = self::get_page_url('guest-reviews', '#hh-reviews');
        $book_url    = self::get_page_url('book', '#hh-booking-form') . '#hh-booking-form';

        $hero = self::container([
            'content_width'         => 'boxed',
            'boxed_width'           => self::sz(1180),
            'background_background' => 'classic',
            'background_color'      => '#FAF8F4',
            'flex_direction'        => 'row',
            'flex_align_items'      => 'center',
            'flex_gap'              => self::sz(44),
            'padding'               => self::box(64, 24, 56, 24),
        ], [
            self::container(['content_width' => 'full', 'width' => self::sz(54, '%'), 'flex_gap' => self::sz(16)], [
                self::eyebrow('Boutique British Hospitality · Since 2016'),
                self::heading('Quiet Luxury Across the Cotswolds & London', 'h1', 54),
                self::text('<p>Six individually restored suites across two heritage residences. Book directly with our house team for guaranteed best rates, artisan breakfast each morning, and unhurried personal service.</p>', 'left', '#52605B', 17),
                self::container(['content_width' => 'full', 'flex_direction' => 'row', 'flex_wrap' => 'wrap', 'flex_gap' => self::sz(12)], [
                    self::button('Explore Suites & Rates', $suites_url, true),
                    self::button('Meet the Owner', $story_url, false),
                ], true),
                self::text('<p style="margin:0;">✓ Free cancellation up to 48 hours before arrival<br>✓ Complimentary breakfast &amp; priority suite upgrades<br>✓ Personal confirmation within 2 hours</p>', 'left', '#52605B', 14),
            ], true),
            self::container(['content_width' => 'full', 'width' => self::sz(46, '%')], [
                self::widget('shortcode', ['shortcode' => '[hh_quick_calculator booking_anchor="' . esc_attr($book_url) . '"]']),
            ], true),
        ]);

        $trust_items = [
            ['Since 2016', 'Independently owned & hosted'],
            ['2 Locations', 'Bourton-on-the-Water & Belgravia'],
            ['4.9 / 5 Rating', 'Across 640+ verified guest stays'],
            ['~15% Saved Direct', 'No OTA commissions or hidden fees'],
        ];
        $trust = self::container([
            'content_width'         => 'boxed',
            'boxed_width'           => self::sz(1180),
            'background_background' => 'classic',
            'background_color'      => '#FAF8F4',
            'flex_direction'        => 'row',
            'flex_gap'              => self::sz(16),
            'padding'               => self::box(0, 24, 64, 24),
        ], array_map(function ($t) {
            return self::card([
                self::heading($t[0], 'div', 28, 'center', '#1F4E46'),
                self::text('<p style="margin:0;">' . esc_html($t[1]) . '</p>', 'center', '#52605B', 13),
            ], '#FFFFFF', 20);
        }, $trust_items));

        $explore = self::container([
            'content_width'         => 'boxed',
            'boxed_width'           => self::sz(1180),
            'background_background' => 'classic',
            'background_color'      => '#F2EEE7',
            'border_border'         => 'solid',
            'border_width'          => self::box(1, 0, 1, 0),
            'border_color'          => '#E2DCD2',
            'flex_direction'        => 'column',
            'flex_gap'              => self::sz(24),
            'padding'               => self::box(68, 24, 68, 24),
        ], [
            self::eyebrow('Discover Harbour House Manor', 'center'),
            self::heading('Everything Prepared for an Unhurried Stay', 'h2', 40, 'center'),
            self::container(['content_width' => 'full', 'flex_direction' => 'row', 'flex_gap' => self::sz(22)], [
                self::card([
                    self::eyebrow('6 Restored Suites'),
                    self::heading('Suites & Direct Rates', 'h3', 28),
                    self::text('<p>Filter between our Cotswolds limestone manor and Belgravia townhouse, with transparent direct nightly rates from £240.</p>'),
                    self::button('View Suites & Rates', $suites_url, false),
                ], '#FFFFFF', 26),
                self::card([
                    self::eyebrow('Manor Amenities'),
                    self::heading('Facilities & Dining', 'h3', 28),
                    self::text('<p>Walled lavender gardens, freestanding copper baths, artisan breakfast pantry, 22kW EV chargers, and dog-friendly walks.</p>'),
                    self::button('Explore Facilities', $fac_url, false),
                ], '#FFFFFF', 26),
                self::card([
                    self::eyebrow('4.9 / 5 Guest Score'),
                    self::heading('Verified Reviews', 'h3', 28),
                    self::text('<p>Read stories from direct guests across 640+ stays, or speak directly with our founders and resident hosts.</p>'),
                    self::button('Read Guest Reviews', $reviews_url, false),
                ], '#FFFFFF', 26),
            ], true),
        ]);

        return [$hero, $trust, $explore];
    }

    private static function build_suites_elements() {
        $book_url = self::get_page_url('book', '#hh-booking-form') . '#hh-booking-form';

        $banner = self::page_banner(
            'Six Restored Residences',
            'Suites & Direct Nightly Rates',
            'Filter by residence and select any suite to pre-fill your direct booking request with guaranteed ~15% savings.'
        );

        $grid = self::container([
            'content_width'         => 'boxed',
            'boxed_width'           => self::sz(1180),
            'background_background' => 'classic',
            'background_color'      => '#FAF8F4',
            'flex_direction'        => 'column',
            'padding'               => self::box(56, 24, 72, 24),
        ], [
            self::widget('shortcode', ['shortcode' => '[hh_rooms_grid booking_anchor="' . esc_attr($book_url) . '"]']),
        ]);

        return [$banner, $grid];
    }

    private static function build_facilities_elements() {
        $book_url = self::get_page_url('book', '#hh-booking-form') . '#hh-booking-form';
        $banner   = self::page_banner(
            'Thoughtful Comforts',
            'Manor & Townhouse Facilities',
            'Every direct stay includes artisan breakfast, high-speed fibre Wi-Fi, and personal concierge attention across both addresses.'
        );

        $items = HH_Room_Booking::get_facilities_items();
        $rows  = array_chunk($items, 3);
        $row_containers = [];

        foreach ($rows as $row) {
            $cards = [];
            foreach ($row as $fac) {
                $cards[] = self::card([
                    self::widget('image', [
                        'image' => ['url' => $fac['image'], 'id' => ''],
                    ]),
                    self::eyebrow($fac['badge']),
                    self::heading($fac['title'], 'h3', 26),
                    self::text('<p style="margin:0;">' . esc_html($fac['subtitle']) . '</p>'),
                ], '#FFFFFF', 20);
            }
            $row_containers[] = self::container([
                'content_width'  => 'full',
                'flex_direction' => 'row',
                'flex_gap'       => self::sz(22),
            ], $cards, true);
        }

        $body = self::container([
            'content_width'         => 'boxed',
            'boxed_width'           => self::sz(1180),
            'background_background' => 'classic',
            'background_color'      => '#FAF8F4',
            'flex_direction'        => 'column',
            'flex_gap'              => self::sz(24),
            'padding'               => self::box(56, 24, 72, 24),
        ], array_merge($row_containers, [
            self::container(['content_width' => 'full', 'flex_align_items' => 'center', 'padding' => self::box(16, 0, 0, 0)], [
                self::button('Request Your Direct Stay', $book_url, true, 'center'),
            ], true),
        ]));

        return [$banner, $body];
    }

    private static function build_story_elements() {
        $suites_url = self::get_page_url('suites-rates', '#hh-suites');
        $banner     = self::page_banner(
            'A Note From the Proprietors',
            'Our Story & Hospitality Promise',
            'Independently restored and personally hosted since 2016.'
        );

        $owner = self::container([
            'content_width'         => 'boxed',
            'boxed_width'           => self::sz(1180),
            'background_background' => 'classic',
            'background_color'      => '#FAF8F4',
            'flex_direction'        => 'row',
            'flex_align_items'      => 'center',
            'flex_gap'              => self::sz(40),
            'padding'               => self::box(64, 24, 72, 24),
        ], [
            self::container(['content_width' => 'full', 'width' => self::sz(54, '%'), 'flex_gap' => self::sz(16)], [
                self::heading('“A great stay feels like arriving at a friend’s country house—never a transaction.”', 'h2', 38),
                self::text('<p>When we restored Harbour House Manor in 2016, we wanted guests to speak directly with the people preparing their room, lighting the hearth, and sourcing their morning sourdough. Booking directly lets us put those savings straight back into the craft of your stay.</p>', 'left', '#52605B', 16),
                self::text('<p><strong style="color:#1A2421;font-size:17px;">Clara &amp; Edward Aldridge</strong><br>Founders &amp; Resident Hosts, Harbour House Manor</p>', 'left', '#52605B', 13),
                self::button('Explore Our Suites', $suites_url, true),
            ], true),
            self::container(['content_width' => 'full', 'width' => self::sz(46, '%')], [
                self::card([
                    self::heading('Our Direct Hospitality Promise', 'h3', 28),
                    self::text(
                        '<ul style="padding-left:18px;margin:0;line-height:1.9;">'
                        . '<li><strong>Best Rate Verified:</strong> Always ~15% below major travel portals.</li>'
                        . '<li><strong>Zero Upfront Penalty:</strong> Flexible 48-hour free cancellation.</li>'
                        . '<li><strong>Tailored Arrival:</strong> Early check-in, EV bay, or celebratory touches noted personally.</li>'
                        . '<li><strong>Private Concierge Line:</strong> Speak directly with our house team daily 08:00–20:00.</li>'
                        . '</ul>', 'left', '#52605B', 14
                    ),
                ], '#FFFFFF', 28),
            ], true),
        ]);

        return [$banner, $owner];
    }

    private static function build_reviews_elements() {
        $book_url = self::get_page_url('book', '#hh-booking-form') . '#hh-booking-form';
        $banner   = self::page_banner(
            'Verified Direct Guests',
            'Words From Recent Stays',
            'Rated 4.9 / 5 across 640+ verified stays in the Cotswolds and Belgravia.'
        );

        $reviews = [
            ['“The Manor Canopy Suite was extraordinary—copper bath, orchard views, and the warmest welcome we have experienced in the Cotswolds. Booking direct saved us over £140 across three nights.”', 'Dr. Hannah Whitaker', 'Manor Canopy Suite · Cotswolds'],
            ['“Remarkably quiet for Belgravia. Clara arranged our late arrival and morning coffee to the minute. It has become our permanent London base for work and theatre weekends.”', 'James & Sophie Patel', 'Georgian Terrace Suite · London'],
            ['“Effortless from inquiry to check-out. Our spaniel was greeted with his own wool bed and treats in the Garden Courtyard Suite, and the EV charger right outside made the drive seamless.”', 'Oliver Henderson', 'Garden Courtyard Suite · Cotswolds'],
        ];

        $grid = self::container([
            'content_width'         => 'boxed',
            'boxed_width'           => self::sz(1180),
            'background_background' => 'classic',
            'background_color'      => '#FAF8F4',
            'flex_direction'        => 'column',
            'flex_gap'              => self::sz(32),
            'padding'               => self::box(60, 24, 72, 24),
        ], [
            self::container(['content_width' => 'full', 'flex_direction' => 'row', 'flex_gap' => self::sz(22)], array_map(function ($r) {
                return self::card([
                    self::text('<p style="margin:0;color:#B08D57;letter-spacing:3px;">★★★★★</p>', 'left', '#B08D57', 15),
                    self::text('<p>' . esc_html($r[0]) . '</p>', 'left', '#1A2421', 14),
                    self::text('<p style="margin:0;"><strong style="color:#1A2421;">' . esc_html($r[1]) . '</strong><br>' . esc_html($r[2]) . '</p>', 'left', '#52605B', 13),
                ], '#FFFFFF', 24);
            }, $reviews), true),
            self::container(['content_width' => 'full', 'flex_align_items' => 'center'], [
                self::button('Book Your Direct Stay', $book_url, true, 'center'),
            ], true),
        ]);

        return [$banner, $grid];
    }

    private static function build_faqs_elements() {
        $book_url = self::get_page_url('book', '#hh-booking-form') . '#hh-booking-form';
        $banner   = self::page_banner(
            'Clarity Before Arrival',
            'Answers Before You Book',
            'Cancellation terms, check-in times, EV charging, dog-friendly suites, and direct-booking benefits.'
        );

        $faq_body = self::container([
            'content_width'         => 'boxed',
            'boxed_width'           => self::sz(840),
            'background_background' => 'classic',
            'background_color'      => '#FAF8F4',
            'flex_direction'        => 'column',
            'flex_gap'              => self::sz(28),
            'padding'               => self::box(56, 24, 72, 24),
        ], [
            self::widget('shortcode', ['shortcode' => '[hh_faq]']),
            self::container(['content_width' => 'full', 'flex_align_items' => 'center'], [
                self::button('Ready to Request a Room?', $book_url, true, 'center'),
            ], true),
        ]);

        return [$banner, $faq_body];
    }

    private static function build_book_elements() {
        $banner = self::page_banner(
            'Two Heritage Addresses',
            'Locations & Direct Booking Request',
            'Zero booking fees, no upfront deposit, and personal concierge confirmation within 2 hours.'
        );

        $locations = self::container([
            '_element_id'           => 'hh-locations',
            'content_width'         => 'boxed',
            'boxed_width'           => self::sz(1180),
            'background_background' => 'classic',
            'background_color'      => '#FAF8F4',
            'flex_direction'        => 'row',
            'flex_align_items'      => 'flex-start',
            'flex_gap'              => self::sz(40),
            'padding'               => self::box(56, 24, 72, 24),
        ], [
            self::container(['content_width' => 'full', 'width' => self::sz(44, '%'), 'flex_gap' => self::sz(16)], [
                self::eyebrow('Where to Find Us'),
                self::heading('Choose Your Residence', 'h2', 36),
                self::card([
                    self::heading('Cotswolds Manor', 'h3', 24),
                    self::text('<p style="margin:0;color:#1A2421;">14 Mill Lane, Bourton-on-the-Water, Cheltenham GL54 2BY</p><p style="margin:6px 0 0;font-size:12.5px;">Private courtyard parking · 4× 22kW EV chargers · Dog-friendly suites</p>', 'left', '#52605B', 14),
                ], '#FFFFFF', 20),
                self::card([
                    self::heading('London Townhouse', 'h3', 24),
                    self::text('<p style="margin:0;color:#1A2421;">28 Wilton Mews, Belgravia, London SW1X 8AL</p><p style="margin:6px 0 0;font-size:12.5px;">5 mins to Hyde Park Corner · Concierge valet · Quiet cobbled mews</p>', 'left', '#52605B', 14),
                ], '#FFFFFF', 20),
            ], true),
            self::container(['content_width' => 'full', 'width' => self::sz(56, '%')], [
                self::widget('shortcode', ['shortcode' => '[hh_room_booking]']),
            ], true),
        ]);

        return [$banner, $locations];
    }
}
