<?php

/**
 * Plugin Name: WACK Preview
 * Plugin URI: https://github.com/kodansha/wack-preview
 * Description: Helpers to make it possible to preview posts on frontend.
 * Version: 0.6.0
 * Author: KODANSHAtech LLC.
 * Author URI: https://github.com/kodansha
 * License: GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 */

// Don't do anything if called directly.
if (!defined('ABSPATH') || !defined('WPINC')) {
    die();
}

// Autoloader
if (is_readable(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

/**
 * Verify that a preview token is valid and was issued for the given post
 *
 * This only verifies the token. The caller is responsible for deciding which
 * post statuses can be previewed.
 *
 * @param string $preview_token The token string (JWT) to verify
 * @param WP_Post $post The post to be displayed
 *
 * @return bool Returns true if the token is valid for the post, false otherwise
 *
 * @example
 * if (wack_preview_verify_token($token, $post)) {
 *     // Allow preview access
 * } else {
 *     // Deny preview access
 * }
 */
function wack_preview_verify_token(string $preview_token, WP_Post $post): bool
{
    return (new WackPreview\TokenManager())->verifyToken($preview_token, $post);
}

/**
 * Initialize plugin
 */
function wack_preview_init()
{
    (new WackPreview\AdminMenu())->init();
    (new WackPreview\LinkRewriteHook())->init();
}

add_action('plugins_loaded', 'wack_preview_init', PHP_INT_MAX - 1);
