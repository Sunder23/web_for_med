<?php
/**
 * Plugin Name: atplus heartbeat limit
 * Description: Fewer background admin-ajax heartbeat requests (2026-11-26, hosting CPU limit): 120 s in the post/product editor (autosave, edit lock), off elsewhere in the admin and on the front end. Remove this file to restore the WordPress default.
 */
if (!defined('ABSPATH')) { exit; }

add_filter('heartbeat_settings', function ($settings) {
    $settings['interval'] = 120;
    $settings['minimalInterval'] = 120;
    return $settings;
});

add_action('init', function () {
    if (!is_admin()) {
        wp_deregister_script('heartbeat');
        return;
    }
    global $pagenow;
    if (!in_array($pagenow, ['post.php', 'post-new.php'], true)) {
        wp_deregister_script('heartbeat');
    }
}, 1);
