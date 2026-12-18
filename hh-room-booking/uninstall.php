<?php
/**
 * Uninstall handler for Harbour House Room Booking.
 *
 * Cleans up plugin options and transients when the plugin is deleted from WP Admin.
 * Room and booking posts are preserved by default unless HH_ROOM_BOOKING_DELETE_DATA is defined and true.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('hh_room_booking_seeded');
delete_option('hh_room_booking_version');

if (defined('HH_ROOM_BOOKING_DELETE_DATA') && HH_ROOM_BOOKING_DELETE_DATA) {
    $post_types = ['hh_room', 'hh_booking'];
    foreach ($post_types as $post_type) {
        $posts = get_posts([
            'post_type'      => $post_type,
            'posts_per_page' => -1,
            'post_status'    => 'any',
            'fields'         => 'ids',
        ]);
        foreach ($posts as $post_id) {
            wp_delete_post($post_id, true);
        }
    }
}
