<?php
/**
 * Plugin Name: Anon Imageboard Forum
 * Description: Anonymous imageboard-style forum with full moderation, integrated SEO, and optional Telegram bot integration.
 * Version: 1.0.0
 * Author: Rexdevai
 * Text Domain: aif
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'AIF_VERSION',    '1.0.0' );
define( 'AIF_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'AIF_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once AIF_PLUGIN_DIR . 'includes/post-types.php';
require_once AIF_PLUGIN_DIR . 'includes/submission.php';
require_once AIF_PLUGIN_DIR . 'includes/moderation.php';
require_once AIF_PLUGIN_DIR . 'includes/shortcodes.php';
require_once AIF_PLUGIN_DIR . 'includes/admin.php';
require_once AIF_PLUGIN_DIR . 'includes/helpers.php';
require_once AIF_PLUGIN_DIR . 'includes/seo.php';
require_once AIF_PLUGIN_DIR . 'includes/search.php';
require_once AIF_PLUGIN_DIR . 'includes/agegate.php';
require_once AIF_PLUGIN_DIR . 'includes/security.php';
require_once AIF_PLUGIN_DIR . 'includes/rest-api.php';

register_activation_hook( __FILE__, 'aif_activate' );
function aif_activate() {
    aif_register_post_types();
    flush_rewrite_rules();
    $upload = wp_upload_dir();
    $dir    = $upload['basedir'] . '/aif-uploads';
    if ( ! file_exists( $dir ) ) {
        wp_mkdir_p( $dir );
        file_put_contents( $dir . '/.htaccess', 'Options -Indexes' );
    }
    // Defaults SEO
    add_option('aif_seo_enabled',    1);
    add_option('aif_seo_sitemap',    1);
    add_option('aif_seo_og_enabled', 1);
    add_option('aif_seo_schema',     1);
}

register_deactivation_hook( __FILE__, function() {
    flush_rewrite_rules();
});

add_action( 'wp_enqueue_scripts', 'aif_enqueue' );
function aif_enqueue() {
    wp_enqueue_style( 'aif-style', AIF_PLUGIN_URL . 'assets/css/forum.css', [], AIF_VERSION );
    wp_enqueue_script( 'aif-script', AIF_PLUGIN_URL . 'assets/js/forum.js', ['jquery'], AIF_VERSION, true );
    // Pass BOTH nonces so JS always has them regardless of which page loads
    wp_localize_script( 'aif-script', 'AIF', [
        'ajaxurl'       => admin_url( 'admin-ajax.php' ),
        'nonce'         => wp_create_nonce( 'aif_nonce' ),
        'search_nonce'  => wp_create_nonce( 'aif_live_search' ),
    ]);
}
