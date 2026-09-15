<?php
if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode( 'aif_forum', 'aif_shortcode_forum' );
function aif_shortcode_forum( $atts ) {
    $atts  = shortcode_atts( [ 'per_page' => 20 ], $atts );
    $paged = max( 1, get_query_var('paged') ?: intval($_GET['paged'] ?? 1) );
    ob_start();
    include AIF_PLUGIN_DIR . 'templates/board.php';
    return ob_get_clean();
}

add_shortcode( 'aif_thread', 'aif_shortcode_thread' );
function aif_shortcode_thread( $atts ) {
    $atts      = shortcode_atts( [ 'id' => 0 ], $atts );
    $thread_id = intval( $atts['id'] ) ?: get_the_ID();
    ob_start();
    include AIF_PLUGIN_DIR . 'templates/thread.php';
    return ob_get_clean();
}

add_filter( 'the_content', 'aif_inject_thread_content' );
function aif_inject_thread_content( $content ) {
    if ( ! is_singular( 'aif_thread' ) ) return $content;
    global $post;
    $thread_id = $post->ID;
    ob_start();
    include AIF_PLUGIN_DIR . 'templates/thread.php';
    return ob_get_clean();
}
// aif_get_board_url() is defined in helpers.php


// Register custom query vars so WordPress passes them through on all pages including homepage
add_filter('query_vars', 'aif_register_query_vars');
function aif_register_query_vars($vars) {
    $vars[] = 'aif_cat';
    $vars[] = 'aif_tag';
    $vars[] = 'aif_order';
    return $vars;
}
