<?php
/**
 * Plugin Name: Harbour House Room Booking
 * Description: Boutique hotel direct room-booking plugin for WordPress + Elementor (Hotel Rooms CPT with pricing/location meta, responsive [hh_room_booking], [hh_rooms_grid], [hh_quick_calculator], [hh_faq], and [hh_manor_landing] shortcodes, live price calculator, admin booking queue, and Hotel/HotelRoom/FAQPage JSON-LD schema).
 * Version: 2.2.0
 * Author: Varun Dabke
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * Text Domain: hh-room-booking
 */

if (!defined('ABSPATH')) {
    exit;
}

define('HH_ROOM_BOOKING_VERSION', '2.2.0');
define('HH_ROOM_BOOKING_FILE', __FILE__);
define('HH_ROOM_BOOKING_DIR', plugin_dir_path(__FILE__));
define('HH_ROOM_BOOKING_URL', plugin_dir_url(__FILE__));

require_once HH_ROOM_BOOKING_DIR . 'includes/class-hh-multipage-builder.php';

class HH_Room_Booking {
    const CPT_ROOM    = 'hh_room';
    const CPT_BOOKING = 'hh_booking';

    const META_RATE     = '_hh_nightly_rate';
    const META_LOCATION = '_hh_location';
    const META_GUESTS   = '_hh_max_guests';
    const META_AREA     = '_hh_area_sqm';
    const META_AMENITY  = '_hh_amenity_badge';

    public function __construct() {
        add_action('init', [$this, 'register_post_types']);
        add_action('init', [$this, 'register_room_meta']);
        add_action('init', [$this, 'handle_booking_submission']);

        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('wp_head', [$this, 'output_structured_data'], 20);

        // Room CPT admin metabox & columns
        add_action('add_meta_boxes', [$this, 'add_room_meta_boxes']);
        add_action('save_post_' . self::CPT_ROOM, [$this, 'save_room_meta_box'], 10, 2);
        add_filter('manage_' . self::CPT_ROOM . '_posts_columns', [$this, 'room_admin_columns']);
        add_action('manage_' . self::CPT_ROOM . '_posts_custom_column', [$this, 'render_room_admin_column'], 10, 2);

        // Bookings admin dashboard
        add_action('admin_menu', [$this, 'register_admin_menu']);

        // Shortcodes
        add_shortcode('hh_room_booking', [$this, 'render_booking_shortcode']);
        add_shortcode('hh_rooms_grid', [$this, 'render_rooms_grid_shortcode']);
        add_shortcode('hh_quick_calculator', [$this, 'render_quick_calculator_shortcode']);
        add_shortcode('hh_faq', [$this, 'render_faq_shortcode']);
        add_shortcode('hh_nav_menu', [$this, 'render_nav_menu_shortcode']);
        add_shortcode('hh_manor_landing', [$this, 'render_landing_shortcode']);
    }

    /**
     * Plugin activation hook: register CPTs, seed default suites once, flush rewrite rules.
     */
    public static function activate() {
        $instance = new self();
        $instance->register_post_types();
        $instance->register_room_meta();

        if (!get_option('hh_room_booking_seeded')) {
            $existing = get_posts([
                'post_type'      => self::CPT_ROOM,
                'posts_per_page' => 1,
                'post_status'    => 'any',
                'fields'         => 'ids',
            ]);

            if (empty($existing)) {
                self::seed_default_rooms();
            }
            update_option('hh_room_booking_seeded', '1');
        }

        update_option('hh_room_booking_version', HH_ROOM_BOOKING_VERSION);
        flush_rewrite_rules();
    }

    /**
     * Plugin deactivation hook: flush rewrite rules cleanly.
     */
    public static function deactivate() {
        flush_rewrite_rules();
    }

    /**
     * Allowed location choices.
     */
    public static function get_locations() {
        return [
            'cotswolds' => 'Cotswolds',
            'london'    => 'London',
        ];
    }

    /**
     * Default 6-suite catalog used for initial seeding and graceful fallback.
     */
    public static function get_default_rooms_catalog() {
        return [
            [
                'slug'        => 'garden-courtyard-suite',
                'title'       => 'Garden Courtyard Suite',
                'location'    => 'cotswolds',
                'rate'        => 240,
                'max_guests'  => 2,
                'area_sqm'    => 38,
                'amenity'     => 'Private Garden Terrace',
                'description' => 'Ground-floor limestone suite opening directly onto our walled lavender courtyard with king-size Vispring bed and rainfall walk-in shower.',
            ],
            [
                'slug'        => 'honey-stone-loft',
                'title'       => 'Honey Stone Loft',
                'location'    => 'cotswolds',
                'rate'        => 295,
                'max_guests'  => 3,
                'area_sqm'    => 46,
                'amenity'     => 'Wood-Burning Hearth',
                'description' => 'Vaulted oak beams, an inglenook fireplace, and sweeping views across the Windrush Valley with a deep soaking tub.',
            ],
            [
                'slug'        => 'manor-canopy-suite',
                'title'       => 'Manor Canopy Suite',
                'location'    => 'cotswolds',
                'rate'        => 410,
                'max_guests'  => 4,
                'area_sqm'    => 64,
                'amenity'     => 'Freestanding Copper Bath',
                'description' => 'Our signature Cotswolds residence featuring a hand-carved four-poster bed, separate drawing room, and private orchard balcony.',
            ],
            [
                'slug'        => 'belgravia-mews-room',
                'title'       => 'Belgravia Mews Room',
                'location'    => 'london',
                'rate'        => 285,
                'max_guests'  => 2,
                'area_sqm'    => 32,
                'amenity'     => 'Quiet Mews Outlook',
                'description' => 'A hushed pied-a-terre overlooking cobbled Belgravia with bespoke oak joinery, marble vanity, and artisan morning coffee service.',
            ],
            [
                'slug'        => 'georgian-terrace-suite',
                'title'       => 'Georgian Terrace Suite',
                'location'    => 'london',
                'rate'        => 350,
                'max_guests'  => 2,
                'area_sqm'    => 44,
                'amenity'     => 'Sash-Window Sitting Room',
                'description' => 'High-ceilinged Georgian proportions, original cornice plasterwork, curated British art, and complimentary late check-out on direct stays.',
            ],
            [
                'slug'        => 'chelsea-penthouse-suite',
                'title'       => 'Chelsea Penthouse Suite',
                'location'    => 'london',
                'rate'        => 485,
                'max_guests'  => 4,
                'area_sqm'    => 72,
                'amenity'     => 'Private Rooftop Conservatory',
                'description' => 'Sunlit top-floor sanctuary with private glass conservatory, bespoke bar cabinet, and dedicated London concierge transfers.',
            ],
        ];
    }

    /**
     * FAQ items shared between [hh_faq], [hh_manor_landing], and FAQPage JSON-LD.
     */
    public static function get_faq_items() {
        return [
            [
                'question' => 'Why book directly with Harbour House Manor instead of an OTA?',
                'answer'   => 'Direct guests save approximately 15% compared to third-party booking portals, receive complimentary artisan breakfast each morning, enjoy priority suite upgrades when available, and deal directly with our in-house concierge.',
            ],
            [
                'question' => 'What is your cancellation and date-change policy?',
                'answer'   => 'All standard direct bookings may be modified or cancelled free of charge up to 48 hours prior to arrival (3:00 PM local time). No prepayment is taken until your stay is confirmed by our concierge.',
            ],
            [
                'question' => 'What are check-in and check-out times at both locations?',
                'answer'   => 'Check-in is from 3:00 PM and check-out is by 11:00 AM. Direct guests may request complimentary early check-in or 12:30 PM late check-out, subject to suite turnaround.',
            ],
            [
                'question' => 'Do you offer parking and EV charging?',
                'answer'   => 'Our Cotswolds manor includes complimentary private courtyard parking and four 22kW EV chargers. At our London townhouse, our concierge arranges discounted valet parking two minutes from the front door.',
            ],
            [
                'question' => 'Are dogs or families welcome?',
                'answer'   => 'Yes. Our Garden Courtyard Suite and Honey Stone Loft in the Cotswolds are dog-friendly (with beds and bowls provided), and our larger Manor Canopy and Chelsea Penthouse suites comfortably accommodate families of up to four.',
            ],
            [
                'question' => 'How quickly will my booking request be confirmed?',
                'answer'   => 'You receive an instant email summary upon submitting your request, and our concierge team personally confirms suite availability and any tailored requests within two hours between 8:00 AM and 8:00 PM GMT.',
            ],
        ];
    }

    /**
     * Seed the 6 default rooms as hh_room CPT posts.
     */
    public static function seed_default_rooms() {
        foreach (self::get_default_rooms_catalog() as $item) {
            $post_id = wp_insert_post([
                'post_type'    => self::CPT_ROOM,
                'post_status'  => 'publish',
                'post_title'   => $item['title'],
                'post_name'    => $item['slug'],
                'post_content' => $item['description'],
                'post_excerpt' => $item['description'],
            ]);

            if ($post_id && !is_wp_error($post_id)) {
                update_post_meta($post_id, self::META_RATE, (float) $item['rate']);
                update_post_meta($post_id, self::META_LOCATION, $item['location']);
                update_post_meta($post_id, self::META_GUESTS, (int) $item['max_guests']);
                update_post_meta($post_id, self::META_AREA, (int) $item['area_sqm']);
                update_post_meta($post_id, self::META_AMENITY, $item['amenity']);
            }
        }
    }

    /**
     * Register hh_room and hh_booking Custom Post Types.
     */
    public function register_post_types() {
        register_post_type(self::CPT_ROOM, [
            'labels' => [
                'name'               => __('Hotel Rooms', 'hh-room-booking'),
                'singular_name'      => __('Hotel Room', 'hh-room-booking'),
                'add_new_item'       => __('Add New Room', 'hh-room-booking'),
                'edit_item'          => __('Edit Room', 'hh-room-booking'),
                'view_item'          => __('View Room', 'hh-room-booking'),
                'all_items'          => __('All Rooms', 'hh-room-booking'),
                'not_found'          => __('No rooms found.', 'hh-room-booking'),
            ],
            'public'       => true,
            'has_archive'  => true,
            'show_in_rest' => true, // Gutenberg & Elementor CPT compatible
            'menu_icon'    => 'dashicons-building',
            'rewrite'      => ['slug' => 'suites'],
            'supports'     => ['title', 'editor', 'excerpt', 'thumbnail', 'custom-fields'],
        ]);

        register_post_type(self::CPT_BOOKING, [
            'labels' => [
                'name'          => __('Room Bookings', 'hh-room-booking'),
                'singular_name' => __('Room Booking', 'hh-room-booking'),
            ],
            'public'       => false,
            'show_ui'      => false, // Displayed via custom dashboard page
            'supports'     => ['title'],
            'capabilities' => [
                'create_posts' => 'do_not_allow',
            ],
            'map_meta_cap' => true,
        ]);
    }

    /**
     * Register room custom meta fields for REST API, Gutenberg, and Elementor Dynamic Tags.
     */
    public function register_room_meta() {
        $auth_cb = function () {
            return current_user_can('edit_posts');
        };

        register_post_meta(self::CPT_ROOM, self::META_RATE, [
            'type'              => 'number',
            'single'            => true,
            'default'           => 240,
            'show_in_rest'      => true,
            'sanitize_callback' => [$this, 'sanitize_nightly_rate'],
            'auth_callback'     => $auth_cb,
        ]);

        register_post_meta(self::CPT_ROOM, self::META_LOCATION, [
            'type'              => 'string',
            'single'            => true,
            'default'           => 'cotswolds',
            'show_in_rest'      => true,
            'sanitize_callback' => [$this, 'sanitize_location'],
            'auth_callback'     => $auth_cb,
        ]);

        register_post_meta(self::CPT_ROOM, self::META_GUESTS, [
            'type'              => 'integer',
            'single'            => true,
            'default'           => 2,
            'show_in_rest'      => true,
            'sanitize_callback' => [$this, 'sanitize_max_guests'],
            'auth_callback'     => $auth_cb,
        ]);

        register_post_meta(self::CPT_ROOM, self::META_AREA, [
            'type'              => 'integer',
            'single'            => true,
            'default'           => 38,
            'show_in_rest'      => true,
            'sanitize_callback' => 'absint',
            'auth_callback'     => $auth_cb,
        ]);

        register_post_meta(self::CPT_ROOM, self::META_AMENITY, [
            'type'              => 'string',
            'single'            => true,
            'default'           => '',
            'show_in_rest'      => true,
            'sanitize_callback' => 'sanitize_text_field',
            'auth_callback'     => $auth_cb,
        ]);
    }

    public function sanitize_nightly_rate($value) {
        $rate = round((float) $value, 2);
        return $rate > 0 ? $rate : 0;
    }

    public function sanitize_location($value) {
        $loc = sanitize_key($value);
        $allowed = array_keys(self::get_locations());
        return in_array($loc, $allowed, true) ? $loc : 'cotswolds';
    }

    public function sanitize_max_guests($value) {
        $guests = absint($value);
        if ($guests < 1) {
            return 1;
        }
        return min($guests, 12);
    }

    /**
     * Enqueue frontend styles, Google Fonts, and interactive booking script.
     */
    public function enqueue_assets() {
        if (apply_filters('hh_room_booking_load_google_fonts', true)) {
            wp_enqueue_style(
                'hh-google-fonts',
                'https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;0,700;1,500&family=Inter:wght@400;500;600;700&display=swap',
                [],
                null
            );
        }

        wp_enqueue_style(
            'hh-booking-style',
            HH_ROOM_BOOKING_URL . 'assets/hh-booking.css',
            [],
            HH_ROOM_BOOKING_VERSION
        );

        wp_enqueue_script(
            'hh-booking-script',
            HH_ROOM_BOOKING_URL . 'assets/hh-booking.js',
            [],
            HH_ROOM_BOOKING_VERSION,
            true
        );

        wp_localize_script('hh-booking-script', 'HHBookingConfig', [
            'currencySymbol' => '£',
            'directSavings'  => 0.15,
            'today'          => wp_date('Y-m-d'),
        ]);
    }

    /**
     * Add meta box on hh_room edit screen.
     */
    public function add_room_meta_boxes() {
        add_meta_box(
            'hh_room_details',
            __('Room Details & Pricing', 'hh-room-booking'),
            [$this, 'render_room_meta_box'],
            self::CPT_ROOM,
            'normal',
            'high'
        );
    }

    public function render_room_meta_box($post) {
        wp_nonce_field('hh_room_meta_save', 'hh_room_meta_nonce');

        $rate     = get_post_meta($post->ID, self::META_RATE, true);
        $location = get_post_meta($post->ID, self::META_LOCATION, true) ?: 'cotswolds';
        $guests   = get_post_meta($post->ID, self::META_GUESTS, true) ?: 2;
        $area     = get_post_meta($post->ID, self::META_AREA, true) ?: 38;
        $amenity  = get_post_meta($post->ID, self::META_AMENITY, true);
        ?>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="hh_nightly_rate"><?php esc_html_e('Nightly Rate (£)', 'hh-room-booking'); ?></label></th>
                <td>
                    <input type="number" id="hh_nightly_rate" name="hh_nightly_rate" value="<?php echo esc_attr($rate !== '' ? $rate : '240'); ?>" min="1" step="1" class="small-text" required />
                    <p class="description"><?php esc_html_e('Direct-booking nightly rate in GBP (£). Used in live price estimates and HotelRoom JSON-LD.', 'hh-room-booking'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="hh_location"><?php esc_html_e('Location', 'hh-room-booking'); ?></label></th>
                <td>
                    <select id="hh_location" name="hh_location">
                        <?php foreach (self::get_locations() as $key => $label): ?>
                            <option value="<?php echo esc_attr($key); ?>" <?php selected($location, $key); ?>>
                                <?php echo esc_html($label); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="hh_max_guests"><?php esc_html_e('Max Guests', 'hh-room-booking'); ?></label></th>
                <td>
                    <input type="number" id="hh_max_guests" name="hh_max_guests" value="<?php echo esc_attr($guests); ?>" min="1" max="12" step="1" class="small-text" required />
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="hh_area_sqm"><?php esc_html_e('Room Area (sq m)', 'hh-room-booking'); ?></label></th>
                <td>
                    <input type="number" id="hh_area_sqm" name="hh_area_sqm" value="<?php echo esc_attr($area); ?>" min="10" max="500" step="1" class="small-text" required />
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="hh_amenity_badge"><?php esc_html_e('Key Amenity Badge', 'hh-room-booking'); ?></label></th>
                <td>
                    <input type="text" id="hh_amenity_badge" name="hh_amenity_badge" value="<?php echo esc_attr($amenity); ?>" class="regular-text" placeholder="e.g. Freestanding Copper Bath" />
                    <p class="description"><?php esc_html_e('Short highlight badge displayed on the room card in [hh_rooms_grid].', 'hh-room-booking'); ?></p>
                </td>
            </tr>
        </table>
        <?php
    }

    public function save_room_meta_box($post_id, $post) {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (wp_is_post_revision($post_id)) {
            return;
        }
        if (!isset($_POST['hh_room_meta_nonce'])) {
            return;
        }
        $nonce = sanitize_text_field(wp_unslash($_POST['hh_room_meta_nonce']));
        if (!wp_verify_nonce($nonce, 'hh_room_meta_save')) {
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        if (isset($_POST['hh_nightly_rate'])) {
            update_post_meta($post_id, self::META_RATE, $this->sanitize_nightly_rate(wp_unslash($_POST['hh_nightly_rate'])));
        }
        if (isset($_POST['hh_location'])) {
            update_post_meta($post_id, self::META_LOCATION, $this->sanitize_location(wp_unslash($_POST['hh_location'])));
        }
        if (isset($_POST['hh_max_guests'])) {
            update_post_meta($post_id, self::META_GUESTS, $this->sanitize_max_guests(wp_unslash($_POST['hh_max_guests'])));
        }
        if (isset($_POST['hh_area_sqm'])) {
            update_post_meta($post_id, self::META_AREA, absint(wp_unslash($_POST['hh_area_sqm'])));
        }
        if (isset($_POST['hh_amenity_badge'])) {
            update_post_meta($post_id, self::META_AMENITY, sanitize_text_field(wp_unslash($_POST['hh_amenity_badge'])));
        }
    }

    public function room_admin_columns($columns) {
        $new_columns = [];
        foreach ($columns as $key => $label) {
            $new_columns[$key] = $label;
            if ($key === 'title') {
                $new_columns['hh_location'] = __('Location', 'hh-room-booking');
                $new_columns['hh_rate']     = __('Nightly Rate', 'hh-room-booking');
                $new_columns['hh_guests']   = __('Max Guests', 'hh-room-booking');
                $new_columns['hh_area']     = __('Area', 'hh-room-booking');
                $new_columns['hh_amenity']  = __('Amenity Badge', 'hh-room-booking');
            }
        }
        return $new_columns;
    }

    public function render_room_admin_column($column, $post_id) {
        $locations = self::get_locations();
        switch ($column) {
            case 'hh_location':
                $loc = get_post_meta($post_id, self::META_LOCATION, true) ?: 'cotswolds';
                echo esc_html($locations[$loc] ?? ucfirst($loc));
                break;
            case 'hh_rate':
                $rate = (float) get_post_meta($post_id, self::META_RATE, true);
                echo $rate > 0 ? '£' . esc_html(number_format($rate, 0)) . '/nt' : '—';
                break;
            case 'hh_guests':
                $guests = (int) get_post_meta($post_id, self::META_GUESTS, true);
                echo $guests > 0 ? esc_html($guests) : '—';
                break;
            case 'hh_area':
                $area = (int) get_post_meta($post_id, self::META_AREA, true);
                echo $area > 0 ? esc_html($area) . ' sq m' : '—';
                break;
            case 'hh_amenity':
                $amenity = get_post_meta($post_id, self::META_AMENITY, true);
                echo $amenity ? esc_html($amenity) : '—';
                break;
        }
    }

    /**
     * Fetch normalized room data from published hh_room posts, or fallback catalog if none exist.
     */
    public function get_rooms_data() {
        $posts = get_posts([
            'post_type'      => self::CPT_ROOM,
            'posts_per_page' => -1,
            'post_status'    => 'publish',
            'orderby'        => 'menu_order date',
            'order'          => 'ASC',
        ]);

        $locations = self::get_locations();
        $rooms = [];

        if (!empty($posts)) {
            foreach ($posts as $post) {
                $loc_key = get_post_meta($post->ID, self::META_LOCATION, true) ?: 'cotswolds';
                $rate    = (float) get_post_meta($post->ID, self::META_RATE, true);
                $guests  = (int) get_post_meta($post->ID, self::META_GUESTS, true);
                $area    = (int) get_post_meta($post->ID, self::META_AREA, true);
                $amenity = get_post_meta($post->ID, self::META_AMENITY, true);
                $desc    = has_excerpt($post) ? get_the_excerpt($post) : wp_trim_words(wp_strip_all_tags($post->post_content), 24, '…');
                $thumb   = get_the_post_thumbnail_url($post->ID, 'large');

                $rooms[] = [
                    'id'             => (string) $post->ID,
                    'post_id'        => (int) $post->ID,
                    'title'          => $post->post_title,
                    'location'       => $loc_key,
                    'location_label' => $locations[$loc_key] ?? ucfirst($loc_key),
                    'rate'           => $rate > 0 ? $rate : 240,
                    'max_guests'     => $guests > 0 ? $guests : 2,
                    'area_sqm'       => $area > 0 ? $area : 38,
                    'amenity'        => $amenity ?: 'Complimentary Breakfast',
                    'description'    => $desc,
                    'image'          => $thumb ?: '',
                    'url'            => get_permalink($post->ID),
                ];
            }
            return $rooms;
        }

        // Graceful fallback if no CPT posts are published yet
        foreach (self::get_default_rooms_catalog() as $item) {
            $loc_key = $item['location'];
            $rooms[] = [
                'id'             => 'demo:' . $item['slug'],
                'post_id'        => 0,
                'title'          => $item['title'],
                'location'       => $loc_key,
                'location_label' => $locations[$loc_key] ?? ucfirst($loc_key),
                'rate'           => (float) $item['rate'],
                'max_guests'     => (int) $item['max_guests'],
                'area_sqm'       => (int) $item['area_sqm'],
                'amenity'        => $item['amenity'],
                'description'    => $item['description'],
                'image'          => '',
                'url'            => home_url('/#hh-suites'),
            ];
        }

        return $rooms;
    }

    /**
     * Resolve a submitted room identifier (post ID or demo:slug) into room metadata.
     */
    private function resolve_room_by_identifier($identifier) {
        $rooms = $this->get_rooms_data();
        foreach ($rooms as $room) {
            if ((string) $room['id'] === (string) $identifier) {
                return $room;
            }
        }
        return null;
    }

    /**
     * Parse and validate a YYYY-MM-DD date string strictly.
     */
    private function parse_iso_date($date_str) {
        if (!is_string($date_str) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_str)) {
            return null;
        }
        $tz = wp_timezone();
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date_str, $tz);
        if (!$dt || $dt->format('Y-m-d') !== $date_str) {
            return null;
        }
        return $dt;
    }

    /**
     * Human-readable validation error messages.
     */
    private function get_error_message($code) {
        $messages = [
            'missing_fields'  => __('Please complete your name, valid email address, phone number, and suite selection.', 'hh-room-booking'),
            'invalid_room'    => __('Please select a valid suite from the list.', 'hh-room-booking'),
            'invalid_dates'   => __('Please provide valid check-in and check-out dates.', 'hh-room-booking'),
            'past_date'       => __('Check-in date cannot be in the past. Please choose today or a future date.', 'hh-room-booking'),
            'checkout_order'  => __('Check-out date must be at least one night after your check-in date.', 'hh-room-booking'),
            'stay_too_long'   => __('Online requests support stays up to 60 nights. For longer residencies, please call our concierge.', 'hh-room-booking'),
            'too_many_guests' => __('The selected suite cannot accommodate that many guests. Please choose a larger suite or reduce the guest count.', 'hh-room-booking'),
            'save_failed'     => __('We could not save your booking request. Please try again or call our concierge directly.', 'hh-room-booking'),
        ];

        return $messages[$code] ?? __('Please review your booking details and try again.', 'hh-room-booking');
    }

    /**
     * [hh_room_booking] shortcode: responsive direct booking request form with live JS pricing.
     */
    public function render_booking_shortcode($atts = []) {
        $atts = shortcode_atts([
            'title'    => 'Request Your Direct Stay',
            'subtitle' => 'No deposit required today. Personal concierge confirmation within 2 hours.',
            'anchor'   => 'hh-booking-form',
        ], $atts, 'hh_room_booking');

        $rooms = $this->get_rooms_data();
        $preselected_room = isset($_GET['hh_room']) ? sanitize_text_field(wp_unslash($_GET['hh_room'])) : '';

        $today    = wp_date('Y-m-d');
        $tomorrow = wp_date('Y-m-d', strtotime('+1 day'));
        $default_checkout = wp_date('Y-m-d', strtotime('+3 days'));

        $prefill_in = isset($_GET['hh_in']) ? sanitize_text_field(wp_unslash($_GET['hh_in'])) : '';
        $prefill_out = isset($_GET['hh_out']) ? sanitize_text_field(wp_unslash($_GET['hh_out'])) : '';
        $prefill_guests = isset($_GET['hh_guests']) ? absint(wp_unslash($_GET['hh_guests'])) : 2;
        if ($this->parse_iso_date($prefill_in)) {
            $tomorrow = $prefill_in;
        }
        if ($this->parse_iso_date($prefill_out)) {
            $default_checkout = $prefill_out;
        }
        if ($prefill_guests < 1 || $prefill_guests > 12) {
            $prefill_guests = 2;
        }

        $status_html = '';
        if (isset($_GET['hh_booked']) && wp_unslash($_GET['hh_booked']) === '1') {
            $ref    = isset($_GET['hh_ref']) ? sanitize_text_field(wp_unslash($_GET['hh_ref'])) : '';
            $nights = isset($_GET['hh_nights']) ? absint(wp_unslash($_GET['hh_nights'])) : 0;
            $total  = isset($_GET['hh_total']) ? floatval(wp_unslash($_GET['hh_total'])) : 0;

            $detail = '';
            if ($nights > 0 && $total > 0) {
                $detail = sprintf(
                    ' (%d %s · Est. £%s)',
                    $nights,
                    $nights === 1 ? 'night' : 'nights',
                    number_format($total, 0)
                );
            }
            $ref_text = $ref ? sprintf(' Reference: #%s.', $ref) : '';

            $status_html = sprintf(
                '<div class="hh-alert hh-alert--success" role="status"><strong>%s</strong> %s%s%s</div>',
                esc_html__('Booking request received.', 'hh-room-booking'),
                esc_html__('A confirmation summary has been emailed to you, and our concierge will confirm availability shortly.', 'hh-room-booking'),
                esc_html($detail),
                esc_html($ref_text)
            );
        } elseif (isset($_GET['hh_error'])) {
            $error_code = sanitize_key(wp_unslash($_GET['hh_error']));
            $status_html = sprintf(
                '<div class="hh-alert hh-alert--error" role="alert"><strong>%s</strong> %s</div>',
                esc_html__('Unable to submit request:', 'hh-room-booking'),
                esc_html($this->get_error_message($error_code))
            );
        }

        ob_start();
        ?>
        <div id="<?php echo esc_attr($atts['anchor']); ?>" class="hh-booking-card hh-scope">
            <?php if (!empty($atts['title'])): ?>
                <div class="hh-booking-card__header">
                    <span class="hh-eyebrow"><?php esc_html_e('Direct Rate Guarantee · Save ~15%', 'hh-room-booking'); ?></span>
                    <h3 class="hh-booking-card__title"><?php echo esc_html($atts['title']); ?></h3>
                    <?php if (!empty($atts['subtitle'])): ?>
                        <p class="hh-booking-card__subtitle"><?php echo esc_html($atts['subtitle']); ?></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php echo $status_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above ?>

            <form method="post" class="hh-booking-form" data-hh-booking-form novalidate>
                <?php wp_nonce_field('hh_booking_submit', 'hh_booking_nonce'); ?>

                <!-- Lightweight anti-spam honeypot -->
                <div class="hh-honeypot" aria-hidden="true">
                    <label for="hh_website">Website</label>
                    <input type="text" id="hh_website" name="hh_website" tabindex="-1" autocomplete="off" />
                </div>

                <div class="hh-form-grid hh-form-grid--2">
                    <div class="hh-field">
                        <label for="hh_guest_name"><?php esc_html_e('Full Name *', 'hh-room-booking'); ?></label>
                        <input type="text" id="hh_guest_name" name="hh_guest_name" placeholder="e.g. Eleanor Vance" required autocomplete="name" />
                    </div>
                    <div class="hh-field">
                        <label for="hh_guest_email"><?php esc_html_e('Email Address *', 'hh-room-booking'); ?></label>
                        <input type="email" id="hh_guest_email" name="hh_guest_email" placeholder="eleanor@example.co.uk" required autocomplete="email" />
                    </div>
                </div>

                <div class="hh-form-grid hh-form-grid--2">
                    <div class="hh-field">
                        <label for="hh_guest_phone"><?php esc_html_e('Phone Number *', 'hh-room-booking'); ?></label>
                        <input type="tel" id="hh_guest_phone" name="hh_guest_phone" placeholder="+44 7700 900123" required autocomplete="tel" />
                    </div>
                    <div class="hh-field">
                        <label for="hh_room_id"><?php esc_html_e('Suite Selection *', 'hh-room-booking'); ?></label>
                        <select id="hh_room_id" name="hh_room_id" required data-hh-room-select>
                            <option value="" data-rate="0" data-max-guests="4" data-location=""><?php esc_html_e('Select a Room Suite…', 'hh-room-booking'); ?></option>
                            <?php foreach ($rooms as $room): ?>
                                <option
                                    value="<?php echo esc_attr($room['id']); ?>"
                                    data-rate="<?php echo esc_attr($room['rate']); ?>"
                                    data-max-guests="<?php echo esc_attr($room['max_guests']); ?>"
                                    data-location="<?php echo esc_attr($room['location_label']); ?>"
                                    <?php selected($preselected_room, (string) $room['id']); ?>
                                >
                                    <?php
                                    echo esc_html(sprintf(
                                        '%s — %s (£%s/night)',
                                        $room['title'],
                                        $room['location_label'],
                                        number_format($room['rate'], 0)
                                    ));
                                    ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="hh-form-grid hh-form-grid--3">
                    <div class="hh-field">
                        <label for="hh_check_in"><?php esc_html_e('Check-In *', 'hh-room-booking'); ?></label>
                        <input type="date" id="hh_check_in" name="hh_check_in" min="<?php echo esc_attr($today); ?>" value="<?php echo esc_attr($tomorrow); ?>" required data-hh-checkin />
                    </div>
                    <div class="hh-field">
                        <label for="hh_check_out"><?php esc_html_e('Check-Out *', 'hh-room-booking'); ?></label>
                        <input type="date" id="hh_check_out" name="hh_check_out" min="<?php echo esc_attr($tomorrow); ?>" value="<?php echo esc_attr($default_checkout); ?>" required data-hh-checkout />
                    </div>
                    <div class="hh-field">
                        <label for="hh_guests"><?php esc_html_e('Guests *', 'hh-room-booking'); ?></label>
                        <input type="number" id="hh_guests" name="hh_guests" min="1" max="6" value="<?php echo esc_attr($prefill_guests); ?>" required data-hh-guests />
                        <span class="hh-field__hint" data-hh-guests-hint><?php esc_html_e('Up to 4 guests', 'hh-room-booking'); ?></span>
                    </div>
                </div>

                <div class="hh-estimate" data-hh-estimate aria-live="polite">
                    <div class="hh-estimate__row">
                        <span class="hh-estimate__label" data-hh-estimate-breakdown><?php esc_html_e('Select a suite and dates to view your live direct-rate estimate.', 'hh-room-booking'); ?></span>
                        <strong class="hh-estimate__total" data-hh-estimate-total>—</strong>
                    </div>
                    <div class="hh-estimate__meta" data-hh-estimate-savings>
                        <?php esc_html_e('Includes artisan breakfast · Free cancellation up to 48 hours prior', 'hh-room-booking'); ?>
                    </div>
                </div>

                <div class="hh-field">
                    <label for="hh_notes"><?php esc_html_e('Special Requests (Optional)', 'hh-room-booking'); ?></label>
                    <textarea id="hh_notes" name="hh_notes" rows="3" placeholder="<?php esc_attr_e('Early check-in, EV charger bay, dog-friendly setup, dietary notes…', 'hh-room-booking'); ?>"></textarea>
                </div>

                <div class="hh-form-actions">
                    <button type="submit" name="hh_booking_action" value="1" class="hh-btn hh-btn--primary hh-btn--full">
                        <?php esc_html_e('Request Direct Booking', 'hh-room-booking'); ?>
                    </button>
                    <p class="hh-form-reassurance">
                        <?php esc_html_e('Zero booking fees · Pay at the manor or by secure link once confirmed.', 'hh-room-booking'); ?>
                    </p>
                </div>
            </form>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * [hh_rooms_grid] shortcode: filterable Suites Grid (All / Cotswolds / London) with Select Suite pre-fill.
     */
    public function render_rooms_grid_shortcode($atts = []) {
        $default_anchor = HH_MultiPage_Builder::is_multipage_enabled()
            ? HH_MultiPage_Builder::get_page_url('book', '#hh-booking-form') . '#hh-booking-form'
            : '#hh-booking-form';

        $atts = shortcode_atts([
            'location'       => 'all',
            'booking_anchor' => $default_anchor,
            'show_filters'   => 'yes',
        ], $atts, 'hh_rooms_grid');

        $rooms = $this->get_rooms_data();
        $initial_filter = sanitize_key($atts['location']);
        if (!in_array($initial_filter, ['all', 'cotswolds', 'london'], true)) {
            $initial_filter = 'all';
        }

        ob_start();
        ?>
        <div class="hh-suites-widget hh-scope" data-hh-rooms-widget data-booking-anchor="<?php echo esc_attr($atts['booking_anchor']); ?>">
            <?php if ($atts['show_filters'] !== 'no'): ?>
                <div class="hh-filter-bar" role="group" aria-label="<?php esc_attr_e('Filter suites by location', 'hh-room-booking'); ?>">
                    <button type="button" class="hh-chip <?php echo $initial_filter === 'all' ? 'is-active' : ''; ?>" data-hh-filter="all" aria-pressed="<?php echo $initial_filter === 'all' ? 'true' : 'false'; ?>">
                        <?php esc_html_e('All Locations', 'hh-room-booking'); ?>
                        <span class="hh-chip__count"><?php echo esc_html(count($rooms)); ?></span>
                    </button>
                    <?php
                    foreach (self::get_locations() as $loc_key => $loc_label):
                        $count = count(array_filter($rooms, function ($r) use ($loc_key) {
                            return $r['location'] === $loc_key;
                        }));
                        $active = ($initial_filter === $loc_key);
                        ?>
                        <button type="button" class="hh-chip <?php echo $active ? 'is-active' : ''; ?>" data-hh-filter="<?php echo esc_attr($loc_key); ?>" aria-pressed="<?php echo $active ? 'true' : 'false'; ?>">
                            <?php echo esc_html($loc_label); ?>
                            <span class="hh-chip__count"><?php echo esc_html($count); ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="hh-rooms-grid" data-hh-rooms-grid>
                <?php foreach ($rooms as $index => $room):
                    $hidden = ($initial_filter !== 'all' && $room['location'] !== $initial_filter);
                    $tone_class = ($room['location'] === 'london') ? 'hh-room-card__media--london' : 'hh-room-card__media--cotswolds';
                    ?>
                    <article
                        class="hh-room-card<?php echo $hidden ? ' is-hidden' : ''; ?>"
                        data-hh-room-card
                        data-location="<?php echo esc_attr($room['location']); ?>"
                    >
                        <div class="hh-room-card__media <?php echo esc_attr($tone_class); ?>">
                            <?php if (!empty($room['image'])): ?>
                                <img src="<?php echo esc_url($room['image']); ?>" alt="<?php echo esc_attr($room['title']); ?>" loading="lazy" />
                            <?php else: ?>
                                <div class="hh-room-card__placeholder" aria-hidden="true">
                                    <span><?php echo esc_html($room['location_label']); ?></span>
                                    <strong><?php echo esc_html(sprintf('%02d', $index + 1)); ?></strong>
                                </div>
                            <?php endif; ?>
                            <span class="hh-badge hh-badge--location"><?php echo esc_html($room['location_label']); ?></span>
                            <?php if (!empty($room['amenity'])): ?>
                                <span class="hh-badge hh-badge--amenity"><?php echo esc_html($room['amenity']); ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="hh-room-card__body">
                            <div class="hh-room-card__top">
                                <h3 class="hh-room-card__title"><?php echo esc_html($room['title']); ?></h3>
                                <div class="hh-room-card__rate">
                                    <strong>£<?php echo esc_html(number_format($room['rate'], 0)); ?></strong>
                                    <span>/ night</span>
                                </div>
                            </div>

                            <ul class="hh-room-card__specs">
                                <li><?php echo esc_html(sprintf('Up to %d guests', $room['max_guests'])); ?></li>
                                <li><?php echo esc_html(sprintf('%d sq m', $room['area_sqm'])); ?></li>
                                <li><?php esc_html_e('Breakfast incl.', 'hh-room-booking'); ?></li>
                            </ul>

                            <?php if (!empty($room['description'])): ?>
                                <p class="hh-room-card__desc"><?php echo esc_html($room['description']); ?></p>
                            <?php endif; ?>

                            <div class="hh-room-card__footer">
                                <button
                                    type="button"
                                    class="hh-btn hh-btn--outline hh-btn--full"
                                    data-hh-select-suite="<?php echo esc_attr($room['id']); ?>"
                                    data-hh-suite-name="<?php echo esc_attr($room['title']); ?>"
                                >
                                    <?php esc_html_e('Select Suite', 'hh-room-booking'); ?>
                                </button>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * [hh_quick_calculator] shortcode: Hero Quick Booking Calculator card that pre-fills [hh_room_booking].
     */
    public function render_quick_calculator_shortcode($atts = []) {
        $default_anchor = HH_MultiPage_Builder::is_multipage_enabled()
            ? HH_MultiPage_Builder::get_page_url('book', '#hh-booking-form') . '#hh-booking-form'
            : '#hh-booking-form';

        $atts = shortcode_atts([
            'booking_anchor' => $default_anchor,
        ], $atts, 'hh_quick_calculator');

        $rooms = $this->get_rooms_data();
        $today = wp_date('Y-m-d');
        $tomorrow = wp_date('Y-m-d', strtotime('+1 day'));
        $default_checkout = wp_date('Y-m-d', strtotime('+3 days'));

        ob_start();
        ?>
        <div class="hh-calc-card hh-scope" data-hh-quick-calc data-booking-anchor="<?php echo esc_attr($atts['booking_anchor']); ?>">
            <div class="hh-calc-card__head">
                <span class="hh-eyebrow"><?php esc_html_e('Instant Direct Estimate', 'hh-room-booking'); ?></span>
                <h3 class="hh-calc-card__title"><?php esc_html_e('Check Dates & Direct Rate', 'hh-room-booking'); ?></h3>
            </div>

            <div class="hh-field">
                <label for="hh_calc_suite"><?php esc_html_e('Choose Suite', 'hh-room-booking'); ?></label>
                <select id="hh_calc_suite" data-hh-calc-room>
                    <?php foreach ($rooms as $room): ?>
                        <option
                            value="<?php echo esc_attr($room['id']); ?>"
                            data-rate="<?php echo esc_attr($room['rate']); ?>"
                            data-max-guests="<?php echo esc_attr($room['max_guests']); ?>"
                        >
                            <?php
                            echo esc_html(sprintf(
                                '%s (%s · £%s/nt)',
                                $room['title'],
                                $room['location_label'],
                                number_format($room['rate'], 0)
                            ));
                            ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="hh-form-grid hh-form-grid--2">
                <div class="hh-field">
                    <label for="hh_calc_in"><?php esc_html_e('Check-In', 'hh-room-booking'); ?></label>
                    <input type="date" id="hh_calc_in" min="<?php echo esc_attr($today); ?>" value="<?php echo esc_attr($tomorrow); ?>" data-hh-calc-checkin />
                </div>
                <div class="hh-field">
                    <label for="hh_calc_out"><?php esc_html_e('Check-Out', 'hh-room-booking'); ?></label>
                    <input type="date" id="hh_calc_out" min="<?php echo esc_attr($tomorrow); ?>" value="<?php echo esc_attr($default_checkout); ?>" data-hh-calc-checkout />
                </div>
            </div>

            <div class="hh-field">
                <label for="hh_calc_guests"><?php esc_html_e('Guests', 'hh-room-booking'); ?></label>
                <input type="number" id="hh_calc_guests" min="1" max="4" value="2" data-hh-calc-guests />
            </div>

            <div class="hh-estimate hh-estimate--compact" aria-live="polite">
                <div class="hh-estimate__row">
                    <span class="hh-estimate__label" data-hh-calc-breakdown>2 nights × £240</span>
                    <strong class="hh-estimate__total" data-hh-calc-total>£480</strong>
                </div>
                <div class="hh-estimate__meta" data-hh-calc-savings>
                    <?php esc_html_e('Est. £85 saved vs OTA · Breakfast included', 'hh-room-booking'); ?>
                </div>
            </div>

            <button type="button" class="hh-btn hh-btn--primary hh-btn--full" data-hh-calc-continue>
                <?php esc_html_e('Continue to Booking Request', 'hh-room-booking'); ?>
            </button>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * [hh_faq] shortcode: Expandable "Answers Before You Book" FAQ accordion.
     */
    public function render_faq_shortcode($atts = []) {
        $faqs = self::get_faq_items();
        ob_start();
        ?>
        <div class="hh-faq hh-scope" data-hh-faq>
            <?php foreach ($faqs as $i => $item):
                $panel_id = 'hh-faq-panel-' . ($i + 1);
                $is_open = ($i === 0);
                ?>
                <div class="hh-faq__item <?php echo $is_open ? 'is-open' : ''; ?>">
                    <button
                        type="button"
                        class="hh-faq__trigger"
                        aria-expanded="<?php echo $is_open ? 'true' : 'false'; ?>"
                        aria-controls="<?php echo esc_attr($panel_id); ?>"
                        data-hh-faq-trigger
                    >
                        <span><?php echo esc_html($item['question']); ?></span>
                        <span class="hh-faq__icon" aria-hidden="true"></span>
                    </button>
                    <div id="<?php echo esc_attr($panel_id); ?>" class="hh-faq__panel" <?php echo $is_open ? '' : 'hidden'; ?>>
                        <p><?php echo esc_html($item['answer']); ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Facilities catalog for the interactive hover mega-menu.
     */
    public static function get_facilities_items() {
        return [
            [
                'id'       => 'courtyard-gardens',
                'title'    => 'Walled Courtyard & Gardens',
                'subtitle' => 'Private Cotswolds limestone terraces & lavender walks',
                'badge'    => 'Cotswolds Manor',
                'url'      => '#hh-suites',
                'image'    => 'https://images.unsplash.com/photo-1582719478250-c89cae4dc85b?auto=format&fit=crop&w=720&q=80',
            ],
            [
                'id'       => 'spa-copper-baths',
                'title'    => 'Copper Bath & Wellness Suites',
                'subtitle' => 'Deep freestanding soaking tubs & botanical bath rituals',
                'badge'    => 'In-Suite Wellness',
                'url'      => '#hh-suites',
                'image'    => 'https://images.unsplash.com/photo-1618773928121-c32242e63f39?auto=format&fit=crop&w=720&q=80',
            ],
            [
                'id'       => 'artisan-dining',
                'title'    => 'Artisan Breakfast & Pantry',
                'subtitle' => 'Complimentary seasonal British breakfast every morning',
                'badge'    => 'Included Direct',
                'url'      => '#hh-owner',
                'image'    => 'https://images.unsplash.com/photo-1551882547-ff40c63fe5fa?auto=format&fit=crop&w=720&q=80',
            ],
            [
                'id'       => 'ev-charging-valet',
                'title'    => 'Private Parking & 22kW EV Chargers',
                'subtitle' => 'Four courtyard EV bays in Cotswolds & Belgravia valet',
                'badge'    => 'Both Residences',
                'url'      => '#hh-locations',
                'image'    => 'https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=720&q=80',
            ],
            [
                'id'       => 'dog-friendly',
                'title'    => 'Dog-Friendly Manor Stays',
                'subtitle' => 'Wool beds, welcome treats & mapped valley walks',
                'badge'    => 'Cotswolds Suites',
                'url'      => '#hh-faq',
                'image'    => 'https://images.unsplash.com/photo-1542314831-068cd1dbfeeb?auto=format&fit=crop&w=720&q=80',
            ],
            [
                'id'       => 'concierge-lounge',
                'title'    => 'Belgravia Drawing Room & Concierge',
                'subtitle' => 'Theatre transfers, private dining & tailored itineraries',
                'badge'    => 'London Townhouse',
                'url'      => '#hh-booking-form',
                'image'    => 'https://images.unsplash.com/photo-1590490360182-c33d57733427?auto=format&fit=crop&w=720&q=80',
            ],
        ];
    }

    /**
     * [hh_nav_menu] shortcode: Primary navigation bar with hover-preview Facilities mega-menu.
     */
    public function render_nav_menu_shortcode($atts = []) {
        $atts = shortcode_atts([
            'show_newsletter' => 'no',
            'newsletter_url'  => '/newsletter/',
        ], $atts, 'hh_nav_menu');

        $facilities = self::get_facilities_items();
        $first      = $facilities[0];
        $is_mp      = HH_MultiPage_Builder::is_multipage_enabled();

        $suites_url  = $is_mp ? HH_MultiPage_Builder::get_page_url('suites-rates', '#hh-suites') : '#hh-suites';
        $fac_url     = $is_mp ? HH_MultiPage_Builder::get_page_url('facilities', '#hh-suites') : '#hh-suites';
        $story_url   = $is_mp ? HH_MultiPage_Builder::get_page_url('our-story', '#hh-owner') : '#hh-owner';
        $reviews_url = $is_mp ? HH_MultiPage_Builder::get_page_url('guest-reviews', '#hh-reviews') : '#hh-reviews';
        $faqs_url    = $is_mp ? HH_MultiPage_Builder::get_page_url('faqs', '#hh-faq') : '#hh-faq';
        $book_url    = $is_mp ? HH_MultiPage_Builder::get_page_url('book', '#hh-locations') : '#hh-locations';

        ob_start();
        ?>
        <nav class="hh-nav hh-nav--mega hh-scope" aria-label="<?php esc_attr_e('Primary navigation', 'hh-room-booking'); ?>">
            <a href="<?php echo esc_url($suites_url); ?>" class="hh-nav__link"><?php esc_html_e('Suites & Rates', 'hh-room-booking'); ?></a>

            <div class="hh-mega" data-hh-mega>
                <a href="<?php echo esc_url($fac_url); ?>" class="hh-nav__link hh-mega__trigger" aria-expanded="false" aria-haspopup="true" data-hh-mega-trigger>
                    <span><?php esc_html_e('Facilities', 'hh-room-booking'); ?></span>
                    <span class="hh-mega__chev" aria-hidden="true">▾</span>
                </a>

                <div class="hh-mega__panel" role="region" aria-label="<?php esc_attr_e('Hotel Facilities', 'hh-room-booking'); ?>" data-hh-mega-panel>
                    <div class="hh-mega__list">
                        <span class="hh-mega__eyebrow"><?php esc_html_e('Explore Our Amenities', 'hh-room-booking'); ?></span>
                        <?php foreach ($facilities as $index => $fac):
                            $item_url = $is_mp ? $fac_url : $fac['url'];
                            ?>
                            <a
                                href="<?php echo esc_url($item_url); ?>"
                                class="hh-mega__item<?php echo $index === 0 ? ' is-active' : ''; ?>"
                                data-hh-facility-item
                                data-image="<?php echo esc_url($fac['image']); ?>"
                                data-title="<?php echo esc_attr($fac['title']); ?>"
                                data-subtitle="<?php echo esc_attr($fac['subtitle']); ?>"
                                data-badge="<?php echo esc_attr($fac['badge']); ?>"
                            >
                                <strong><?php echo esc_html($fac['title']); ?></strong>
                                <span><?php echo esc_html($fac['subtitle']); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>

                    <div class="hh-mega__preview" data-hh-facility-preview>
                        <div class="hh-mega__preview-media">
                            <img
                                src="<?php echo esc_url($first['image']); ?>"
                                alt="<?php echo esc_attr($first['title']); ?>"
                                data-hh-preview-img
                            />
                            <span class="hh-mega__preview-badge" data-hh-preview-badge><?php echo esc_html($first['badge']); ?></span>
                        </div>
                        <div class="hh-mega__preview-caption">
                            <strong data-hh-preview-title><?php echo esc_html($first['title']); ?></strong>
                            <p data-hh-preview-sub><?php echo esc_html($first['subtitle']); ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <a href="<?php echo esc_url($story_url); ?>" class="hh-nav__link"><?php esc_html_e('Our Story', 'hh-room-booking'); ?></a>
            <a href="<?php echo esc_url($reviews_url); ?>" class="hh-nav__link"><?php esc_html_e('Guest Reviews', 'hh-room-booking'); ?></a>
            <a href="<?php echo esc_url($faqs_url); ?>" class="hh-nav__link"><?php esc_html_e('FAQs', 'hh-room-booking'); ?></a>
            <a href="<?php echo esc_url($book_url); ?>" class="hh-nav__link"><?php esc_html_e('Locations', 'hh-room-booking'); ?></a>
            <?php if ($atts['show_newsletter'] === 'yes'): ?>
                <a href="<?php echo esc_url($atts['newsletter_url']); ?>" class="hh-nav__link"><?php esc_html_e('Newsletter', 'hh-room-booking'); ?></a>
            <?php endif; ?>
        </nav>
        <?php
        return ob_get_clean();
    }

    /**
     * [hh_manor_landing] shortcode: Complete 9-section Harbour House Manor layout for Elementor Canvas / Full Width.
     */
    public function render_landing_shortcode() {
        ob_start();
        ?>
        <div class="hh-landing hh-scope">
            <!-- 1. Utility Bar & Sticky Header -->
            <div class="hh-utility-bar">
                <div class="hh-container hh-utility-bar__inner">
                    <span>Cotswolds Manor &amp; London Townhouse · Direct Concierge</span>
                    <span>Daily 08:00–20:00 GMT · <a href="tel:+441451820412">+44 (0)1451 820 412</a></span>
                </div>
            </div>

            <header class="hh-header">
                <div class="hh-container hh-header__inner">
                    <a href="#hh-top" class="hh-brand">
                        <span class="hh-brand__name">Harbour House Manor</span>
                        <span class="hh-brand__sub">Cotswolds · Belgravia</span>
                    </a>
                    <?php echo $this->render_nav_menu_shortcode(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <a href="#hh-booking-form" class="hh-btn hh-btn--primary">Book a Room</a>
                </div>
            </header>

            <!-- 2. Dual-CTA Hero + Quick Booking Calculator -->
            <section id="hh-top" class="hh-hero">
                <div class="hh-container hh-hero__grid">
                    <div class="hh-hero__copy">
                        <span class="hh-eyebrow">Boutique British Hospitality · Since 2016</span>
                        <h1 class="hh-hero__title">Quiet Luxury Across the Cotswolds &amp; London</h1>
                        <p class="hh-hero__lead">
                            Six individually restored suites across two heritage residences. Book directly with our house team for guaranteed best rates, artisan breakfast each morning, and unhurried personal service.
                        </p>
                        <div class="hh-hero__actions">
                            <a href="#hh-suites" class="hh-btn hh-btn--primary">Explore Suites &amp; Rates</a>
                            <a href="#hh-owner" class="hh-btn hh-btn--outline">Meet the Owner</a>
                        </div>
                        <ul class="hh-hero__bullets">
                            <li>Free cancellation up to 48 hours before arrival</li>
                            <li>Complimentary breakfast &amp; priority suite upgrades</li>
                            <li>Personal confirmation within 2 hours</li>
                        </ul>
                    </div>
                    <div class="hh-hero__calc">
                        <?php echo $this->render_quick_calculator_shortcode(['booking_anchor' => '#hh-booking-form']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </div>
                </div>
            </section>

            <!-- 3. 4-Card Trust Strip -->
            <section class="hh-trust-strip" aria-label="Hospitality credentials">
                <div class="hh-container hh-trust-grid">
                    <div class="hh-trust-card">
                        <strong class="hh-trust-card__value">Since 2016</strong>
                        <span class="hh-trust-card__label">Independently owned &amp; hosted</span>
                    </div>
                    <div class="hh-trust-card">
                        <strong class="hh-trust-card__value">2 Locations</strong>
                        <span class="hh-trust-card__label">Bourton-on-the-Water &amp; Belgravia</span>
                    </div>
                    <div class="hh-trust-card">
                        <strong class="hh-trust-card__value">4.9 / 5 Rating</strong>
                        <span class="hh-trust-card__label">Across 640+ verified guest stays</span>
                    </div>
                    <div class="hh-trust-card">
                        <strong class="hh-trust-card__value">~15% Saved Direct</strong>
                        <span class="hh-trust-card__label">No OTA commissions or hidden fees</span>
                    </div>
                </div>
            </section>

            <!-- 4. Filterable Suites Grid -->
            <section id="hh-suites" class="hh-section">
                <div class="hh-container">
                    <div class="hh-section-head">
                        <span class="hh-eyebrow">Six Restored Residences</span>
                        <h2 class="hh-section-head__title">Suites &amp; Direct Nightly Rates</h2>
                        <p class="hh-section-head__sub">Filter by residence and select any suite to pre-fill your direct booking request below.</p>
                    </div>
                    <?php echo $this->render_rooms_grid_shortcode(['booking_anchor' => '#hh-booking-form']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
            </section>

            <!-- 5. Owner Quote & Hospitality Promise -->
            <section id="hh-owner" class="hh-section hh-section--alt">
                <div class="hh-container hh-owner-grid">
                    <div class="hh-owner-quote">
                        <span class="hh-eyebrow">A Note From the Proprietor</span>
                        <h2 class="hh-section-head__title">“A great stay feels like arriving at a friend’s country house—never a transaction.”</h2>
                        <p>
                            When we restored Harbour House Manor in 2016, we wanted guests to speak directly with the people preparing their room, lighting the hearth, and sourcing their morning sourdough. Booking directly lets us put those savings straight back into the craft of your stay.
                        </p>
                        <div class="hh-owner-sig">
                            <strong>Clara &amp; Edward Aldridge</strong>
                            <span>Founders &amp; Resident Hosts, Harbour House Manor</span>
                        </div>
                    </div>
                    <div class="hh-promise-card">
                        <h3>Our Direct Hospitality Promise</h3>
                        <ul>
                            <li><strong>Best Rate Verified:</strong> Always ~15% below major travel portals.</li>
                            <li><strong>Zero Upfront Penalty:</strong> Flexible 48-hour free cancellation.</li>
                            <li><strong>Tailored Arrival:</strong> Early check-in, EV bay, or celebratory touches noted personally.</li>
                            <li><strong>Private Concierge Line:</strong> Speak directly with our house team daily 08:00–20:00.</li>
                        </ul>
                    </div>
                </div>
            </section>

            <!-- 6. Guest Reviews Grid -->
            <section id="hh-reviews" class="hh-section">
                <div class="hh-container">
                    <div class="hh-section-head">
                        <span class="hh-eyebrow">Verified Direct Guests</span>
                        <h2 class="hh-section-head__title">Words From Recent Stays</h2>
                    </div>
                    <div class="hh-reviews-grid">
                        <article class="hh-review-card">
                            <div class="hh-review-card__stars" aria-label="5 out of 5 stars">★★★★★</div>
                            <p>“The Manor Canopy Suite was extraordinary—copper bath, orchard views, and the warmest welcome we have experienced in the Cotswolds. Booking direct saved us over £140 across three nights.”</p>
                            <footer>
                                <strong>Dr. Hannah Whitaker</strong>
                                <span>Manor Canopy Suite · Cotswolds</span>
                            </footer>
                        </article>
                        <article class="hh-review-card">
                            <div class="hh-review-card__stars" aria-label="5 out of 5 stars">★★★★★</div>
                            <p>“Remarkably quiet for Belgravia. Clara arranged our late arrival and morning coffee to the minute. It has become our permanent London base for work and theatre weekends.”</p>
                            <footer>
                                <strong>James &amp; Sophie Patel</strong>
                                <span>Georgian Terrace Suite · London</span>
                            </footer>
                        </article>
                        <article class="hh-review-card">
                            <div class="hh-review-card__stars" aria-label="5 out of 5 stars">★★★★★</div>
                            <p>“Effortless from inquiry to check-out. Our spaniel was greeted with his own wool bed and treats in the Garden Courtyard Suite, and the EV charger right outside made the drive seamless.”</p>
                            <footer>
                                <strong>Oliver Henderson</strong>
                                <span>Garden Courtyard Suite · Cotswolds</span>
                            </footer>
                        </article>
                    </div>
                </div>
            </section>

            <!-- 7. Expandable FAQ Accordion -->
            <section id="hh-faq" class="hh-section hh-section--alt">
                <div class="hh-container hh-container--narrow">
                    <div class="hh-section-head">
                        <span class="hh-eyebrow">Clarity Before Arrival</span>
                        <h2 class="hh-section-head__title">Answers Before You Book</h2>
                    </div>
                    <?php echo $this->render_faq_shortcode(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                </div>
            </section>

            <!-- 8. Locations + Full Booking Request Form -->
            <section id="hh-locations" class="hh-section">
                <div class="hh-container hh-locations-grid">
                    <div class="hh-locations-info">
                        <span class="hh-eyebrow">Two Heritage Addresses</span>
                        <h2 class="hh-section-head__title">Plan Your Stay With Us</h2>
                        <p class="hh-section-head__sub">Choose either our limestone country manor in the Cotswolds or our Georgian townhouse in Belgravia.</p>

                        <div class="hh-location-cards">
                            <div class="hh-location-card">
                                <h3>Cotswolds Manor</h3>
                                <p>14 Mill Lane, Bourton-on-the-Water, Cheltenham GL54 2BY</p>
                                <span>Private courtyard parking · 4× 22kW EV chargers · Dog-friendly suites</span>
                            </div>
                            <div class="hh-location-card">
                                <h3>London Townhouse</h3>
                                <p>28 Wilton Mews, Belgravia, London SW1X 8AL</p>
                                <span>5 mins to Hyde Park Corner · Concierge valet · Quiet cobbled mews</span>
                            </div>
                        </div>
                    </div>
                    <div>
                        <?php echo $this->render_booking_shortcode(['anchor' => 'hh-booking-form']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    </div>
                </div>
            </section>

            <!-- 9. Clean Footer -->
            <footer class="hh-footer">
                <div class="hh-container hh-footer__inner">
                    <div>
                        <strong class="hh-footer__brand">Harbour House Manor</strong>
                        <p class="hh-footer__copy">© <?php echo esc_html(wp_date('Y')); ?> Harbour House Manor Ltd. All rights reserved.</p>
                    </div>
                    <div class="hh-footer__links">
                        <a href="<?php echo esc_url(get_privacy_policy_url() ?: home_url('/privacy-policy/')); ?>">Privacy Policy</a>
                        <a href="#hh-faq">Cancellation Policy</a>
                        <a href="<?php echo esc_url(home_url('/terms/')); ?>">Terms &amp; Conditions</a>
                    </div>
                </div>
            </footer>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Handle booking form submission with strict validation, server-side pricing, and email alerts.
     */
    public function handle_booking_submission() {
        if (!isset($_POST['hh_booking_action'])) {
            return;
        }

        $nonce = isset($_POST['hh_booking_nonce']) ? sanitize_text_field(wp_unslash($_POST['hh_booking_nonce'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'hh_booking_submit')) {
            wp_die(esc_html__('Security check failed. Please refresh the page and try again.', 'hh-room-booking'), 403);
        }

        $redirect_base = wp_get_referer() ?: home_url('/');
        $redirect_base = remove_query_arg(['hh_booked', 'hh_error', 'hh_ref', 'hh_nights', 'hh_total'], $redirect_base);

        // Silent honeypot trap for bots
        $honeypot = isset($_POST['hh_website']) ? trim(sanitize_text_field(wp_unslash($_POST['hh_website']))) : '';
        if ($honeypot !== '') {
            wp_safe_redirect(add_query_arg('hh_booked', '1', $redirect_base) . '#hh-booking-form');
            exit;
        }

        $name            = isset($_POST['hh_guest_name']) ? sanitize_text_field(wp_unslash($_POST['hh_guest_name'])) : '';
        $email           = isset($_POST['hh_guest_email']) ? sanitize_email(wp_unslash($_POST['hh_guest_email'])) : '';
        $phone           = isset($_POST['hh_guest_phone']) ? sanitize_text_field(wp_unslash($_POST['hh_guest_phone'])) : '';
        $room_identifier = isset($_POST['hh_room_id']) ? sanitize_text_field(wp_unslash($_POST['hh_room_id'])) : '';
        $check_in_raw    = isset($_POST['hh_check_in']) ? sanitize_text_field(wp_unslash($_POST['hh_check_in'])) : '';
        $check_out_raw   = isset($_POST['hh_check_out']) ? sanitize_text_field(wp_unslash($_POST['hh_check_out'])) : '';
        $guests          = isset($_POST['hh_guests']) ? absint(wp_unslash($_POST['hh_guests'])) : 0;
        $notes           = isset($_POST['hh_notes']) ? sanitize_textarea_field(wp_unslash($_POST['hh_notes'])) : '';

        if ($name === '' || !is_email($email) || $phone === '' || $room_identifier === '') {
            $this->redirect_with_error($redirect_base, 'missing_fields');
        }

        $room = $this->resolve_room_by_identifier($room_identifier);
        if (!$room) {
            $this->redirect_with_error($redirect_base, 'invalid_room');
        }

        $check_in_dt  = $this->parse_iso_date($check_in_raw);
        $check_out_dt = $this->parse_iso_date($check_out_raw);
        if (!$check_in_dt || !$check_out_dt) {
            $this->redirect_with_error($redirect_base, 'invalid_dates');
        }

        $today_dt = $this->parse_iso_date(wp_date('Y-m-d'));
        if ($today_dt && $check_in_dt < $today_dt) {
            $this->redirect_with_error($redirect_base, 'past_date');
        }

        if ($check_out_dt <= $check_in_dt) {
            $this->redirect_with_error($redirect_base, 'checkout_order');
        }

        $nights = (int) $check_in_dt->diff($check_out_dt)->days;
        if ($nights < 1) {
            $this->redirect_with_error($redirect_base, 'checkout_order');
        }
        if ($nights > 60) {
            $this->redirect_with_error($redirect_base, 'stay_too_long');
        }

        $max_allowed_guests = max(1, (int) $room['max_guests']);
        if ($guests < 1 || $guests > $max_allowed_guests) {
            $this->redirect_with_error($redirect_base, 'too_many_guests');
        }

        $nightly_rate    = (float) $room['rate'];
        $estimated_total = round($nights * $nightly_rate, 2);
        $room_name       = $room['title'];
        $location_label  = $room['location_label'];

        $booking_id = wp_insert_post([
            'post_type'   => self::CPT_BOOKING,
            'post_status' => 'publish',
            'post_title'  => sprintf('%s — %s (%s)', $name, $room_name, $check_in_raw),
        ], true);

        if (is_wp_error($booking_id) || !$booking_id) {
            $this->redirect_with_error($redirect_base, 'save_failed');
        }

        update_post_meta($booking_id, '_hh_guest_name', $name);
        update_post_meta($booking_id, '_hh_email', $email);
        update_post_meta($booking_id, '_hh_phone', $phone);
        update_post_meta($booking_id, '_hh_room_id', $room['post_id']);
        update_post_meta($booking_id, '_hh_room', $room_name);
        update_post_meta($booking_id, '_hh_location', $location_label);
        update_post_meta($booking_id, '_hh_check_in', $check_in_raw);
        update_post_meta($booking_id, '_hh_check_out', $check_out_raw);
        update_post_meta($booking_id, '_hh_nights', $nights);
        update_post_meta($booking_id, '_hh_nightly_rate', $nightly_rate);
        update_post_meta($booking_id, '_hh_estimated_total', $estimated_total);
        update_post_meta($booking_id, '_hh_guests', $guests);
        update_post_meta($booking_id, '_hh_notes', $notes);
        update_post_meta($booking_id, '_hh_status', 'Pending');

        $headers = ['Content-Type: text/plain; charset=UTF-8'];

        // Notify hotel owner / concierge
        $admin_email = get_option('admin_email');
        if (is_email($admin_email)) {
            $admin_body = sprintf(
                "New Direct Booking Request (#%d)\n\nGuest: %s\nEmail: %s\nPhone: %s\nSuite: %s (%s)\nDates: %s to %s (%d %s)\nGuests: %d\nDirect Rate: £%s/night\nEstimated Total: £%s\nNotes: %s\n\nReview in WP Admin: %s",
                $booking_id,
                $name,
                $email,
                $phone,
                $room_name,
                $location_label,
                $check_in_raw,
                $check_out_raw,
                $nights,
                $nights === 1 ? 'night' : 'nights',
                $guests,
                number_format($nightly_rate, 0),
                number_format($estimated_total, 0),
                $notes !== '' ? $notes : 'None',
                admin_url('admin.php?page=hh-bookings')
            );

            wp_mail(
                $admin_email,
                sprintf('New Booking Request #%d: %s (%s)', $booking_id, $room_name, $check_in_raw),
                $admin_body,
                $headers
            );
        }

        // Confirm receipt to guest
        $guest_body = sprintf(
            "Dear %s,\n\nThank you for your direct booking request with Harbour House Manor.\n\nReference: #%d\nSuite: %s (%s)\nDates: %s to %s (%d %s)\nGuests: %d\nEstimated Direct Total: £%s (£%s/night, breakfast included)\n\nOur concierge team will personally confirm availability within two hours (08:00–20:00 GMT). No payment is taken until confirmed.\n\nWarm regards,\nHarbour House Manor Concierge",
            $name,
            $booking_id,
            $room_name,
            $location_label,
            $check_in_raw,
            $check_out_raw,
            $nights,
            $nights === 1 ? 'night' : 'nights',
            $guests,
            number_format($estimated_total, 0),
            number_format($nightly_rate, 0)
        );

        wp_mail(
            $email,
            sprintf('Booking Request Received (#%d) — %s', $booking_id, $room_name),
            $guest_body,
            $headers
        );

        $success_url = add_query_arg([
            'hh_booked' => '1',
            'hh_ref'    => $booking_id,
            'hh_nights' => $nights,
            'hh_total'  => (int) round($estimated_total),
        ], $redirect_base) . '#hh-booking-form';

        wp_safe_redirect($success_url);
        exit;
    }

    private function redirect_with_error($redirect_base, $error_code) {
        $error_url = add_query_arg('hh_error', $error_code, $redirect_base) . '#hh-booking-form';
        wp_safe_redirect($error_url);
        exit;
    }

    /**
     * Output Hotel + HotelRoom + FAQPage JSON-LD structured data in wp_head.
     */
    public function output_structured_data() {
        if (is_admin()) {
            return;
        }

        $rooms     = $this->get_rooms_data();
        $faqs      = self::get_faq_items();
        $site_url  = home_url('/');
        $hotel_id  = trailingslashit($site_url) . '#hotel';

        $room_nodes = [];
        $room_refs  = [];

        foreach ($rooms as $room) {
            $room_node_id = trailingslashit($site_url) . '#room-' . sanitize_title($room['title']);
            $room_refs[]  = ['@id' => $room_node_id];

            $room_node = [
                '@type'          => 'HotelRoom',
                '@id'            => $room_node_id,
                'name'           => $room['title'],
                'description'    => $room['description'] ?: sprintf('%s at Harbour House Manor (%s).', $room['title'], $room['location_label']),
                'url'            => $room['url'],
                'occupancy'      => [
                    '@type'    => 'QuantitativeValue',
                    'maxValue' => (int) $room['max_guests'],
                ],
                'floorSize'      => [
                    '@type'    => 'QuantitativeValue',
                    'value'    => (int) $room['area_sqm'],
                    'unitCode' => 'MTK',
                ],
                'amenityFeature' => [
                    [
                        '@type' => 'LocationFeatureSpecification',
                        'name'  => $room['amenity'],
                        'value' => true,
                    ],
                    [
                        '@type' => 'LocationFeatureSpecification',
                        'name'  => 'Complimentary Artisan Breakfast',
                        'value' => true,
                    ],
                ],
                'offers'         => [
                    '@type'         => 'Offer',
                    'price'         => number_format((float) $room['rate'], 2, '.', ''),
                    'priceCurrency' => 'GBP',
                    'availability'  => 'https://schema.org/InStock',
                    'url'           => $room['url'],
                ],
                'containedInPlace' => [
                    '@id' => $hotel_id,
                ],
            ];

            if (!empty($room['image'])) {
                $room_node['image'] = $room['image'];
            }

            $room_nodes[] = $room_node;
        }

        $faq_entities = [];
        foreach ($faqs as $faq) {
            $faq_entities[] = [
                '@type'          => 'Question',
                'name'           => $faq['question'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text'  => $faq['answer'],
                ],
            ];
        }

        $rates = array_column($rooms, 'rate');
        $min_rate = !empty($rates) ? min($rates) : 240;
        $max_rate = !empty($rates) ? max($rates) : 485;

        $hotel_node = [
            '@type'           => 'Hotel',
            '@id'             => $hotel_id,
            'name'            => 'Harbour House Manor',
            'description'     => 'Boutique British manor and London townhouse offering six individually restored suites with direct-booking savings, artisan breakfast, and dedicated concierge.',
            'url'             => $site_url,
            'telephone'       => '+44 1451 820 412',
            'priceRange'      => sprintf('£%d - £%d', (int) $min_rate, (int) $max_rate),
            'checkinTime'     => '15:00',
            'checkoutTime'    => '11:00',
            'address'         => [
                '@type'           => 'PostalAddress',
                'streetAddress'   => '14 Mill Lane',
                'addressLocality' => 'Bourton-on-the-Water',
                'addressRegion'   => 'Gloucestershire',
                'postalCode'      => 'GL54 2BY',
                'addressCountry'  => 'GB',
            ],
            'department'      => [
                [
                    '@type'     => 'Hotel',
                    'name'      => 'Harbour House Manor — London Townhouse',
                    'telephone' => '+44 1451 820 412',
                    'address'   => [
                        '@type'           => 'PostalAddress',
                        'streetAddress'   => '28 Wilton Mews, Belgravia',
                        'addressLocality' => 'London',
                        'postalCode'      => 'SW1X 8AL',
                        'addressCountry'  => 'GB',
                    ],
                ],
            ],
            'aggregateRating' => [
                '@type'       => 'AggregateRating',
                'ratingValue' => '4.9',
                'bestRating'  => '5',
                'reviewCount' => '640',
            ],
            'amenityFeature'  => [
                ['@type' => 'LocationFeatureSpecification', 'name' => 'Complimentary Artisan Breakfast', 'value' => true],
                ['@type' => 'LocationFeatureSpecification', 'name' => 'EV Charging', 'value' => true],
                ['@type' => 'LocationFeatureSpecification', 'name' => 'Dedicated Concierge', 'value' => true],
                ['@type' => 'LocationFeatureSpecification', 'name' => 'Free 48-Hour Cancellation', 'value' => true],
            ],
            'containsPlace'   => $room_refs,
        ];

        $faq_node = [
            '@type'      => 'FAQPage',
            '@id'        => trailingslashit($site_url) . '#faq',
            'mainEntity' => $faq_entities,
        ];

        $graph = array_merge([$hotel_node], $room_nodes, [$faq_node]);

        $schema = [
            '@context' => 'https://schema.org',
            '@graph'   => $graph,
        ];

        echo "\n<!-- Harbour House Manor Structured Data (Hotel + HotelRoom + FAQPage) -->\n";
        echo '<script type="application/ld+json">' . wp_json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "</script>\n";
    }

    /**
     * Apply Harbour House Manor design tokens directly to Elementor's active Site Kit.
     */
    public static function apply_elementor_design_system() {
        $kit_id = (int) get_option('elementor_active_kit');
        if ($kit_id <= 0) {
            return false;
        }

        $existing = get_post_meta($kit_id, '_elementor_page_settings', true);
        if (!is_array($existing)) {
            $existing = [];
        }

        $hh_kit = [
            'system_colors' => [
                ['_id' => 'primary',   'title' => 'Primary (Manor Green)', 'color' => '#1F4E46'],
                ['_id' => 'secondary', 'title' => 'Secondary (Antique Gold)', 'color' => '#B08D57'],
                ['_id' => 'text',      'title' => 'Text (Deep Ink)', 'color' => '#1A2421'],
                ['_id' => 'accent',    'title' => 'Accent (Forest Dark)', 'color' => '#153832'],
            ],
            'custom_colors' => [
                ['_id' => 'hh_bg',          'title' => 'Manor Background', 'color' => '#FAF8F4'],
                ['_id' => 'hh_surface',     'title' => 'Surface White', 'color' => '#FFFFFF'],
                ['_id' => 'hh_surface_alt', 'title' => 'Alt Surface', 'color' => '#F2EEE7'],
                ['_id' => 'hh_muted',       'title' => 'Muted Copy', 'color' => '#52605B'],
                ['_id' => 'hh_gold_soft',   'title' => 'Soft Gold', 'color' => '#F3ECDF'],
                ['_id' => 'hh_border',      'title' => 'Warm Border', 'color' => '#E2DCD2'],
            ],
            'system_typography' => [
                [
                    '_id'                    => 'primary',
                    'title'                  => 'Primary (Serif Headings)',
                    'typography_typography'  => 'custom',
                    'typography_font_family' => 'Cormorant Garamond',
                    'typography_font_weight' => '600',
                ],
                [
                    '_id'                    => 'secondary',
                    'title'                  => 'Secondary (Subheadings)',
                    'typography_typography'  => 'custom',
                    'typography_font_family' => 'Cormorant Garamond',
                    'typography_font_weight' => '500',
                ],
                [
                    '_id'                    => 'text',
                    'title'                  => 'Text (Body)',
                    'typography_typography'  => 'custom',
                    'typography_font_family' => 'Inter',
                    'typography_font_weight' => '400',
                ],
                [
                    '_id'                    => 'accent',
                    'title'                  => 'Accent (Buttons & Eyebrows)',
                    'typography_typography'  => 'custom',
                    'typography_font_family' => 'Inter',
                    'typography_font_weight' => '600',
                ],
            ],
            'body_color'                     => '#1A2421',
            'body_typography_typography'     => 'custom',
            'body_typography_font_family'    => 'Inter',
            'body_typography_font_size'      => ['unit' => 'px', 'size' => 15, 'sizes' => []],
            'link_normal_color'              => '#1F4E46',
            'link_hover_color'               => '#153832',
            'h1_color'                       => '#1A2421',
            'h1_typography_typography'       => 'custom',
            'h1_typography_font_family'      => 'Cormorant Garamond',
            'h1_typography_font_weight'      => '600',
            'h2_color'                       => '#1A2421',
            'h2_typography_typography'       => 'custom',
            'h2_typography_font_family'      => 'Cormorant Garamond',
            'h2_typography_font_weight'      => '600',
            'h3_color'                       => '#1A2421',
            'h3_typography_typography'       => 'custom',
            'h3_typography_font_family'      => 'Cormorant Garamond',
            'h3_typography_font_weight'      => '600',
            'button_typography_typography'   => 'custom',
            'button_typography_font_family'  => 'Inter',
            'button_typography_font_weight'  => '600',
            'button_text_color'              => '#FFFFFF',
            'button_background_color'        => '#1F4E46',
            'button_hover_text_color'        => '#FFFFFF',
            'button_hover_background_color'  => '#153832',
            'button_border_radius'           => ['unit' => 'px', 'top' => '999', 'right' => '999', 'bottom' => '999', 'left' => '999', 'isLinked' => true],
            'body_background_background'     => 'classic',
            'body_background_color'          => '#FAF8F4',
        ];

        $merged = array_merge($existing, $hh_kit);
        update_post_meta($kit_id, '_elementor_page_settings', $merged);

        // Also sync Elementor v4 Design System Variables via Elementor's internal REST API
        $v4_stats = self::sync_elementor_v4_variables();

        if (class_exists('\Elementor\Plugin') && isset(\Elementor\Plugin::$instance->files_manager)) {
            \Elementor\Plugin::$instance->files_manager->clear_cache();
        }

        return [
            'ok'          => true,
            'v4_created'  => $v4_stats['created'],
            'v4_existing' => $v4_stats['existing'],
            'v4_note'     => $v4_stats['note'],
        ];
    }

    /**
     * Create Harbour House Manor color & font tokens in Elementor v4 Design System -> Variables.
     */
    private static function sync_elementor_v4_variables() {
        $stats = ['created' => 0, 'existing' => 0, 'note' => ''];

        if (!function_exists('rest_get_server') || !function_exists('rest_do_request')) {
            $stats['note'] = 'WP REST API unavailable';
            return $stats;
        }

        $server = rest_get_server();
        $routes = $server ? $server->get_routes() : [];
        if (empty($routes['/elementor/v1/variables/create'])) {
            $stats['note'] = 'Elementor v4 Variables REST route not registered';
            return $stats;
        }

        // Collect existing labels to stay idempotent
        $existing_labels = [];
        if (!empty($routes['/elementor/v1/variables/list'])) {
            $list_req = new WP_REST_Request('GET', '/elementor/v1/variables/list');
            $list_res = rest_do_request($list_req);
            if ($list_res && !$list_res->is_error()) {
                $data = $list_res->get_data();
                $items = [];
                if (isset($data['data']['variables']) && is_array($data['data']['variables'])) {
                    $items = $data['data']['variables'];
                } elseif (isset($data['variables']) && is_array($data['variables'])) {
                    $items = $data['variables'];
                } elseif (isset($data['data']) && is_array($data['data'])) {
                    $items = $data['data'];
                }
                foreach ($items as $var) {
                    if (is_array($var) && !empty($var['label']) && empty($var['deleted'])) {
                        $existing_labels[strtolower(trim((string) $var['label']))] = true;
                    }
                }
            }
        }

        $tokens = [
            ['type' => 'global-color-variable', 'label' => 'hh-background',   'value' => '#FAF8F4'],
            ['type' => 'global-color-variable', 'label' => 'hh-surface',      'value' => '#FFFFFF'],
            ['type' => 'global-color-variable', 'label' => 'hh-alt-surface',  'value' => '#F2EEE7'],
            ['type' => 'global-color-variable', 'label' => 'hh-ink',          'value' => '#1A2421'],
            ['type' => 'global-color-variable', 'label' => 'hh-muted',        'value' => '#52605B'],
            ['type' => 'global-color-variable', 'label' => 'hh-manor-green',  'value' => '#1F4E46'],
            ['type' => 'global-color-variable', 'label' => 'hh-forest-dark',  'value' => '#153832'],
            ['type' => 'global-color-variable', 'label' => 'hh-gold',         'value' => '#B08D57'],
            ['type' => 'global-color-variable', 'label' => 'hh-soft-gold',    'value' => '#F3ECDF'],
            ['type' => 'global-color-variable', 'label' => 'hh-border',       'value' => '#E2DCD2'],
            ['type' => 'global-font-variable',  'label' => 'hh-heading-font', 'value' => 'Cormorant Garamond'],
            ['type' => 'global-font-variable',  'label' => 'hh-body-font',    'value' => 'Inter'],
        ];

        $last_error = '';
        foreach ($tokens as $token) {
            $key = strtolower($token['label']);
            if (isset($existing_labels[$key])) {
                $stats['existing']++;
                continue;
            }

            $req = new WP_REST_Request('POST', '/elementor/v1/variables/create');
            $req->set_param('type', $token['type']);
            $req->set_param('label', $token['label']);
            $req->set_param('value', $token['value']);
            $res = rest_do_request($req);

            if ($res && !$res->is_error() && $res->get_status() >= 200 && $res->get_status() < 300) {
                $stats['created']++;
                $existing_labels[$key] = true;
            } elseif ($res) {
                $err_data = $res->get_data();
                $last_error = is_array($err_data) && !empty($err_data['message'])
                    ? (string) $err_data['message']
                    : 'HTTP ' . (int) $res->get_status();
            }
        }

        if ($stats['created'] === 0 && $stats['existing'] === 0 && $last_error !== '') {
            $stats['note'] = $last_error;
        }

        return $stats;
    }

    /**
     * Register WP Admin "Room Bookings" dashboard menu.
     */
    public function register_admin_menu() {
        add_menu_page(
            __('Room Bookings', 'hh-room-booking'),
            __('Room Bookings', 'hh-room-booking'),
            'manage_options',
            'hh-bookings',
            [$this, 'render_admin_page'],
            'dashicons-calendar-alt',
            26
        );
    }

    /**
     * Render WP Admin Room Bookings dashboard with Confirm / Cancel actions & optional suite seeder.
     */
    public function render_admin_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'hh-room-booking'), 403);
        }

        $notice = '';

        // Handle status update
        if (isset($_GET['hh_status'], $_GET['booking_id'], $_GET['_wpnonce'])) {
            $id    = absint(wp_unslash($_GET['booking_id']));
            $nonce = sanitize_text_field(wp_unslash($_GET['_wpnonce']));

            if ($id > 0 && get_post_type($id) === self::CPT_BOOKING && wp_verify_nonce($nonce, 'hh_status_' . $id)) {
                $allowed    = ['Pending', 'Confirmed', 'Cancelled'];
                $new_status = sanitize_text_field(wp_unslash($_GET['hh_status']));
                if (in_array($new_status, $allowed, true)) {
                    update_post_meta($id, '_hh_status', $new_status);
                    $notice = sprintf(
                        __('Booking #%d updated to %s.', 'hh-room-booking'),
                        $id,
                        $new_status
                    );
                }
            }
        }

        // Optional one-click demo suite seeder if all rooms were deleted
        if (isset($_GET['hh_seed_rooms'], $_GET['_wpnonce'])) {
            $seed_nonce = sanitize_text_field(wp_unslash($_GET['_wpnonce']));
            if (wp_verify_nonce($seed_nonce, 'hh_seed_rooms')) {
                self::seed_default_rooms();
                $notice = __('6 Harbour House Manor suites have been added to Hotel Rooms.', 'hh-room-booking');
            }
        }

        // One-click Multi-Page Editable Elementor Site Builder (7 pages + Global Header & Footer)
        if (isset($_GET['hh_setup_multipage'], $_GET['_wpnonce'])) {
            $mp_nonce = sanitize_text_field(wp_unslash($_GET['_wpnonce']));
            if (wp_verify_nonce($mp_nonce, 'hh_setup_multipage')) {
                $mp = HH_MultiPage_Builder::setup_multipage_site();
                $notice = sprintf(
                    __('Multi-Page Elementor site ready! Created/updated %d editable pages + Global Header & Global Footer templates, and set Home as your static front page.', 'hh-room-booking'),
                    (int) $mp['pages_count']
                );
            }
        }

        // One-click Elementor Global Design System sync (Classic Site Kit + Elementor v4 Variables)
        if (isset($_GET['hh_sync_elementor_kit'], $_GET['_wpnonce'])) {
            $kit_nonce = sanitize_text_field(wp_unslash($_GET['_wpnonce']));
            if (wp_verify_nonce($kit_nonce, 'hh_sync_elementor_kit')) {
                $result = self::apply_elementor_design_system();
                if (!empty($result['ok'])) {
                    $notice = sprintf(
                        __('Harbour House Manor design system applied! Classic Site Kit updated + %d Elementor v4 Variables created (%d already existed).', 'hh-room-booking'),
                        (int) $result['v4_created'],
                        (int) $result['v4_existing']
                    );
                    if (!empty($result['v4_note'])) {
                        $notice .= ' [' . $result['v4_note'] . ']';
                    }
                } else {
                    $notice = __('Could not find an active Elementor Kit. Make sure Elementor is activated and try again.', 'hh-room-booking');
                }
            }
        }

        $bookings = get_posts([
            'post_type'      => self::CPT_BOOKING,
            'posts_per_page' => 100,
            'post_status'    => 'publish',
            'orderby'        => 'date',
            'order'          => 'DESC',
        ]);

        $room_count = wp_count_posts(self::CPT_ROOM);
        $published_rooms = isset($room_count->publish) ? (int) $room_count->publish : 0;

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Harbour House — Room Bookings', 'hh-room-booking') . '</h1>';

        if ($notice !== '') {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($notice) . '</p></div>';
        }

        if ($published_rooms === 0) {
            $seed_url = wp_nonce_url(admin_url('admin.php?page=hh-bookings&hh_seed_rooms=1'), 'hh_seed_rooms');
            echo '<div class="notice notice-info"><p>';
            echo esc_html__('No published Hotel Rooms found yet. ', 'hh-room-booking');
            echo '<a href="' . esc_url($seed_url) . '" class="button button-secondary">' . esc_html__('Seed 6 Harbour House Suites', 'hh-room-booking') . '</a>';
            echo '</p></div>';
        }

        echo '<p>' . esc_html__('Shortcodes available for Elementor:', 'hh-room-booking') . ' <code>[hh_room_booking]</code> · <code>[hh_rooms_grid]</code> · <code>[hh_quick_calculator]</code> · <code>[hh_faq]</code> · <code>[hh_manor_landing]</code></p>';

        if (did_action('elementor/loaded') || get_option('elementor_active_kit')) {
            $kit_url = wp_nonce_url(admin_url('admin.php?page=hh-bookings&hh_sync_elementor_kit=1'), 'hh_sync_elementor_kit');
            $mp_url  = wp_nonce_url(admin_url('admin.php?page=hh-bookings&hh_setup_multipage=1'), 'hh_setup_multipage');

            echo '<div class="card" style="max-width:920px;margin:14px 0 20px;padding:16px 20px;">';
            echo '<h2 style="margin-top:0;">' . esc_html__('Elementor Site Setup & Non-Tech Handoff Controls', 'hh-room-booking') . '</h2>';
            echo '<p style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">';
            echo '<a href="' . esc_url($mp_url) . '" class="button button-primary">' . esc_html__('Build 7-Page Editable Elementor Site + Shared Header & Footer (1-Click)', 'hh-room-booking') . '</a> ';
            echo '<a href="' . esc_url($kit_url) . '" class="button button-secondary">' . esc_html__('Sync Harbour House Design System to Elementor', 'hh-room-booking') . '</a>';
            echo '</p>';

            if (HH_MultiPage_Builder::is_multipage_enabled()) {
                $h_id = (int) get_option(HH_MultiPage_Builder::OPT_HEADER_ID);
                $f_id = (int) get_option(HH_MultiPage_Builder::OPT_FOOTER_ID);
                $map  = get_option(HH_MultiPage_Builder::OPT_PAGES_MAP, []);

                echo '<p style="margin-bottom:6px;"><strong>' . esc_html__('Edit Shared Site Chrome (updates every page automatically):', 'hh-room-booking') . '</strong> ';
                if ($h_id > 0) {
                    echo '<a href="' . esc_url(admin_url('post.php?post=' . $h_id . '&action=elementor')) . '" target="_blank">' . esc_html__('Edit Global Header', 'hh-room-booking') . '</a> · ';
                }
                if ($f_id > 0) {
                    echo '<a href="' . esc_url(admin_url('post.php?post=' . $f_id . '&action=elementor')) . '" target="_blank">' . esc_html__('Edit Global Footer', 'hh-room-booking') . '</a>';
                }
                echo '</p>';

                if (is_array($map) && !empty($map)) {
                    $links = [];
                    foreach ($map as $slug => $pid) {
                        $pid = (int) $pid;
                        if ($pid > 0 && get_post_status($pid) === 'publish') {
                            $links[] = '<a href="' . esc_url(admin_url('post.php?post=' . $pid . '&action=elementor')) . '" target="_blank">' . esc_html(get_the_title($pid)) . '</a>';
                        }
                    }
                    if (!empty($links)) {
                        echo '<p style="margin-top:0;"><strong>' . esc_html__('Edit Individual Pages in Elementor:', 'hh-room-booking') . '</strong> ' . implode(' · ', $links) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    }
                }
            }
            echo '</div>';
        }

        echo '<table class="widefat striped"><thead><tr>';
        echo '<th>' . esc_html__('Ref', 'hh-room-booking') . '</th>';
        echo '<th>' . esc_html__('Guest', 'hh-room-booking') . '</th>';
        echo '<th>' . esc_html__('Email / Phone', 'hh-room-booking') . '</th>';
        echo '<th>' . esc_html__('Suite & Location', 'hh-room-booking') . '</th>';
        echo '<th>' . esc_html__('Dates & Nights', 'hh-room-booking') . '</th>';
        echo '<th>' . esc_html__('Guests', 'hh-room-booking') . '</th>';
        echo '<th>' . esc_html__('Est. Total', 'hh-room-booking') . '</th>';
        echo '<th>' . esc_html__('Notes', 'hh-room-booking') . '</th>';
        echo '<th>' . esc_html__('Status', 'hh-room-booking') . '</th>';
        echo '<th>' . esc_html__('Actions', 'hh-room-booking') . '</th>';
        echo '</tr></thead><tbody>';

        foreach ($bookings as $b) {
            $id         = $b->ID;
            $status     = get_post_meta($id, '_hh_status', true) ?: 'Pending';
            $guest_name = get_post_meta($id, '_hh_guest_name', true) ?: $b->post_title;
            $email      = get_post_meta($id, '_hh_email', true);
            $phone      = get_post_meta($id, '_hh_phone', true);
            $room       = get_post_meta($id, '_hh_room', true);
            $location   = get_post_meta($id, '_hh_location', true);
            $check_in   = get_post_meta($id, '_hh_check_in', true);
            $check_out  = get_post_meta($id, '_hh_check_out', true);
            $nights     = (int) get_post_meta($id, '_hh_nights', true);
            $total      = (float) get_post_meta($id, '_hh_estimated_total', true);
            $guests     = (int) get_post_meta($id, '_hh_guests', true);
            $notes      = get_post_meta($id, '_hh_notes', true);

            $confirm_url = wp_nonce_url(admin_url("admin.php?page=hh-bookings&booking_id={$id}&hh_status=Confirmed"), 'hh_status_' . $id);
            $cancel_url  = wp_nonce_url(admin_url("admin.php?page=hh-bookings&booking_id={$id}&hh_status=Cancelled"), 'hh_status_' . $id);

            $badge_color = '#8a6d3b';
            if ($status === 'Confirmed') {
                $badge_color = '#1F4E46';
            } elseif ($status === 'Cancelled') {
                $badge_color = '#991b1b';
            }

            echo '<tr>';
            echo '<td><code>#' . esc_html($id) . '</code></td>';
            echo '<td><strong>' . esc_html($guest_name) . '</strong></td>';
            echo '<td>' . esc_html($email) . '<br />' . esc_html($phone) . '</td>';
            echo '<td>' . esc_html($room) . ($location ? '<br /><small>' . esc_html($location) . '</small>' : '') . '</td>';
            echo '<td>' . esc_html($check_in) . ' → ' . esc_html($check_out) . ($nights > 0 ? '<br /><small>' . esc_html(sprintf('%d %s', $nights, $nights === 1 ? 'night' : 'nights')) . '</small>' : '') . '</td>';
            echo '<td>' . esc_html($guests) . '</td>';
            echo '<td>' . ($total > 0 ? '<strong>£' . esc_html(number_format($total, 0)) . '</strong>' : '—') . '</td>';
            echo '<td>' . ($notes ? esc_html($notes) : '—') . '</td>';
            echo '<td><strong style="color:' . esc_attr($badge_color) . ';">' . esc_html($status) . '</strong></td>';
            echo '<td><a href="' . esc_url($confirm_url) . '">' . esc_html__('Confirm', 'hh-room-booking') . '</a> | <a href="' . esc_url($cancel_url) . '">' . esc_html__('Cancel', 'hh-room-booking') . '</a></td>';
            echo '</tr>';
        }

        if (empty($bookings)) {
            echo '<tr><td colspan="10">' . wp_kses_post(__('No bookings yet. Add the <code>[hh_room_booking]</code> or <code>[hh_manor_landing]</code> shortcode to any Elementor page.', 'hh-room-booking')) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
}

register_activation_hook(__FILE__, ['HH_Room_Booking', 'activate']);
register_deactivation_hook(__FILE__, ['HH_Room_Booking', 'deactivate']);

new HH_Room_Booking();
new HH_MultiPage_Builder();
