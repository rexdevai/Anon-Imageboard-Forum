<?php
/**
 * AIF REST API — includes/rest-api.php (v2)
 *
 * Endpoints:
 *   GET  /wp-json/aif/v1/terms                  — categorías y tags (público)
 *   GET  /wp-json/aif/v1/threads                 — lista de hilos paginada (público)
 *   GET  /wp-json/aif/v1/threads/{id}            — hilo con respuestas (público)
 *   POST /wp-json/aif/v1/submit-thread           — crear hilo (API key)
 *   POST /wp-json/aif/v1/threads/{id}/reply      — crear respuesta (API key)
 *
 * Agregar en wp-config.php:
 *   define( 'AIF_BOT_API_KEY', 'clave-larga-y-secreta' );
 */

if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'rest_api_init', 'aif_register_rest_routes' );

function aif_register_rest_routes() {
    register_rest_route( 'aif/v1', '/terms', [
        'methods'             => 'GET',
        'callback'            => 'aif_rest_get_terms',
        'permission_callback' => '__return_true',
    ] );
    register_rest_route( 'aif/v1', '/threads', [
        'methods'             => 'GET',
        'callback'            => 'aif_rest_get_threads',
        'permission_callback' => '__return_true',
    ] );
    register_rest_route( 'aif/v1', '/threads/(?P<id>\d+)', [
        'methods'             => 'GET',
        'callback'            => 'aif_rest_get_thread',
        'permission_callback' => '__return_true',
    ] );
    register_rest_route( 'aif/v1', '/submit-thread', [
        'methods'             => 'POST',
        'callback'            => 'aif_rest_submit_thread',
        'permission_callback' => 'aif_rest_check_api_key',
    ] );
    register_rest_route( 'aif/v1', '/threads/(?P<id>\d+)/reply', [
        'methods'             => 'POST',
        'callback'            => 'aif_rest_submit_reply',
        'permission_callback' => 'aif_rest_check_api_key',
    ] );
}

// ── Auth ──────────────────────────────────────────────────────────

function aif_rest_check_api_key( WP_REST_Request $request ) {
    $defined_key = defined( 'AIF_BOT_API_KEY' ) ? AIF_BOT_API_KEY : '';
    if ( empty( $defined_key ) )
        return new WP_Error( 'no_key', 'AIF_BOT_API_KEY no configurada en wp-config.php.', [ 'status' => 500 ] );
    $incoming = $request->get_header( 'X-AIF-API-Key' );
    if ( empty( $incoming ) || ! hash_equals( $defined_key, $incoming ) )
        return new WP_Error( 'unauthorized', 'API key inválida.', [ 'status' => 401 ] );
    return true;
}

// ── GET /terms ────────────────────────────────────────────────────

function aif_rest_get_terms( WP_REST_Request $request ) {
    $cats = get_terms( [ 'taxonomy' => 'aif_category', 'hide_empty' => false, 'orderby' => 'name' ] );
    $tags = get_terms( [ 'taxonomy' => 'aif_tag', 'hide_empty' => true, 'orderby' => 'count', 'order' => 'DESC', 'number' => 30 ] );
    return new WP_REST_Response( [
        'categories' => is_wp_error( $cats ) ? [] : array_map( fn( $t ) => [ 'id' => $t->term_id, 'name' => $t->name ], $cats ),
        'tags'       => is_wp_error( $tags ) ? [] : array_map( fn( $t ) => [ 'id' => $t->term_id, 'name' => $t->name ], $tags ),
    ] );
}

// ── GET /threads ──────────────────────────────────────────────────

function aif_rest_get_threads( WP_REST_Request $request ) {
    $page     = max( 1, intval( $request->get_param( 'page' ) ?? 1 ) );
    $per_page = 5;
    $query    = new WP_Query( [
        'post_type'      => 'aif_thread',
        'post_status'    => 'publish',
        'posts_per_page' => $per_page,
        'paged'          => $page,
        'orderby'        => 'meta_value_num',
        'meta_key'       => '_aif_last_reply',
        'order'          => 'DESC',
    ] );
    $threads = [];
    foreach ( $query->posts as $post ) {
        $threads[] = [
            'id'          => $post->ID,
            'title'       => $post->post_title,
            'reply_count' => (int) get_post_meta( $post->ID, '_aif_reply_count', true ),
            'author'      => get_post_meta( $post->ID, '_aif_anon_author', true ) ?: 'Anónimo',
            'country'     => get_post_meta( $post->ID, '_aif_country', true ),
            'date'        => wp_date( 'd/m/Y', get_post_time( 'U', true, $post ) ),
        ];
    }
    return new WP_REST_Response( [
        'threads' => $threads,
        'total'   => (int) $query->found_posts,
        'pages'   => (int) $query->max_num_pages,
        'page'    => $page,
    ] );
}

// ── GET /threads/{id} ─────────────────────────────────────────────

function aif_rest_get_thread( WP_REST_Request $request ) {
    $id   = intval( $request['id'] );
    $post = get_post( $id );
    if ( ! $post || $post->post_type !== 'aif_thread' || $post->post_status !== 'publish' )
        return new WP_Error( 'not_found', 'Hilo no encontrado.', [ 'status' => 404 ] );

    $cats = wp_get_object_terms( $id, 'aif_category', [ 'fields' => 'names' ] );
    $tags = wp_get_object_terms( $id, 'aif_tag',      [ 'fields' => 'names' ] );

    $include_replies = $request->get_param( 'include_replies' ) !== 'false';
    $replies = [];

    if ( $include_replies ) {
        $rq = new WP_Query( [
            'post_type'      => 'aif_reply',
            'post_status'    => 'publish',
            'post_parent'    => $id,
            'posts_per_page' => -1,
            'orderby'        => 'date',
            'order'          => 'ASC',
        ] );
        foreach ( $rq->posts as $r ) {
            $replies[] = [
                'id'              => $r->ID,
                'content'         => strip_tags( $r->post_content ),
                'author'          => get_post_meta( $r->ID, '_aif_anon_author', true ) ?: 'Anónimo',
                'date'            => wp_date( 'd/m/Y H:i', get_post_time( 'U', true, $r ) ),
                'image_url'       => get_post_meta( $r->ID, '_aif_image_url', true ),
                'parent_reply_id' => (int) get_post_meta( $r->ID, '_aif_parent_reply', true ),
            ];
        }
    }

    return new WP_REST_Response( [
        'id'          => $post->ID,
        'title'       => $post->post_title,
        'content'     => strip_tags( $post->post_content ),
        'author'      => get_post_meta( $id, '_aif_anon_author', true ) ?: 'Anónimo',
        'date'        => wp_date( 'd/m/Y H:i', get_post_time( 'U', true, $post ) ),
        'image_url'   => get_post_meta( $id, '_aif_image_url', true ),
        'country'     => get_post_meta( $id, '_aif_country', true ),
        'categories'  => is_wp_error( $cats ) ? [] : array_values( $cats ),
        'tags'        => is_wp_error( $tags ) ? [] : array_values( $tags ),
        'reply_count' => (int) get_post_meta( $id, '_aif_reply_count', true ),
        'replies'     => $replies,
    ] );
}

// ── POST /submit-thread ───────────────────────────────────────────

function aif_rest_submit_thread( WP_REST_Request $request ) {
    if ( ! function_exists( 'wp_handle_upload' ) )           require_once ABSPATH . 'wp-admin/includes/file.php';
    if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) require_once ABSPATH . 'wp-admin/includes/image.php';
    if ( ! function_exists( 'media_handle_upload' ) )        require_once ABSPATH . 'wp-admin/includes/media.php';

    $title   = sanitize_text_field( $request->get_param( 'title' )   ?? '' );
    $content = wp_kses_post(        $request->get_param( 'content' ) ?? '' );
    $author  = sanitize_text_field( $request->get_param( 'author' )  ?? 'Anónimo' );
    $country = strtoupper( sanitize_text_field( $request->get_param( 'country' ) ?? '' ) );
    $tags_raw = sanitize_text_field( $request->get_param( 'tags' ) ?? '' );
    $cat_ids  = array_filter( array_map( 'intval', explode( ',', $request->get_param( 'categories' ) ?? '' ) ) );

    if ( empty( $title ) || empty( $content ) )
        return new WP_REST_Response( [ 'success' => false, 'message' => 'title y content son obligatorios.' ], 400 );

    $files = $request->get_file_params();
    if ( empty( $files['image']['name'] ) )
        return new WP_REST_Response( [ 'success' => false, 'message' => 'Imagen obligatoria (campo: image).' ], 400 );

    $image_result = aif_handle_media_upload( $files['image'] );
    if ( is_wp_error( $image_result ) )
        return new WP_REST_Response( [ 'success' => false, 'message' => $image_result->get_error_message() ], 422 );

    $post_id = wp_insert_post( [
        'post_title'   => $title,
        'post_content' => $content,
        'post_status'  => 'pending',
        'post_type'    => 'aif_thread',
        'post_author'  => 0,
        'meta_input'   => [
            '_aif_anon_author' => $author ?: 'Anónimo',
            '_aif_image_id'    => $image_result['attachment_id'],
            '_aif_image_url'   => $image_result['url'],
            '_aif_video_url'   => '',
            '_aif_last_reply'  => current_time( 'timestamp' ),
            '_aif_reply_count' => 0,
            '_aif_media_count' => 1,
            '_aif_country'     => $country,
        ],
    ] );
    if ( is_wp_error( $post_id ) )
        return new WP_REST_Response( [ 'success' => false, 'message' => 'Error al guardar el hilo.' ], 500 );

    set_post_thumbnail( $post_id, $image_result['attachment_id'] );
    if ( ! empty( $cat_ids ) ) wp_set_object_terms( $post_id, $cat_ids, 'aif_category' );
    if ( ! empty( $tags_raw ) ) {
        $tags = array_filter( array_map( 'trim', explode( ',', $tags_raw ) ) );
        wp_set_object_terms( $post_id, $tags, 'aif_tag' );
    }
    update_post_meta( $post_id, '_aif_author_ip', 'telegram-bot' );
    if ( function_exists( 'aif_notify_admin_new_thread' ) )
        aif_notify_admin_new_thread( $post_id, $title, $author );

    return new WP_REST_Response( [ 'success' => true, 'post_id' => $post_id, 'image_url' => $image_result['url'] ], 201 );
}

// ── POST /threads/{id}/reply ──────────────────────────────────────

function aif_rest_submit_reply( WP_REST_Request $request ) {
    if ( ! function_exists( 'wp_handle_upload' ) )           require_once ABSPATH . 'wp-admin/includes/file.php';
    if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) require_once ABSPATH . 'wp-admin/includes/image.php';
    if ( ! function_exists( 'media_handle_upload' ) )        require_once ABSPATH . 'wp-admin/includes/media.php';

    $thread_id = intval( $request['id'] );
    $thread    = get_post( $thread_id );
    if ( ! $thread || $thread->post_type !== 'aif_thread' || $thread->post_status !== 'publish' )
        return new WP_REST_Response( [ 'success' => false, 'message' => 'Hilo no válido.' ], 404 );

    $content         = wp_kses_post( $request->get_param( 'content' ) ?? '' );
    $author          = sanitize_text_field( $request->get_param( 'author' ) ?? 'Anónimo' );
    $parent_reply_id = intval( $request->get_param( 'parent_reply_id' ) ?? 0 );

    if ( empty( $content ) )
        return new WP_REST_Response( [ 'success' => false, 'message' => 'El contenido es obligatorio.' ], 400 );

    $image_data = [];
    $files      = $request->get_file_params();
    if ( ! empty( $files['image']['name'] ) ) {
        $r = aif_handle_media_upload( $files['image'] );
        if ( ! is_wp_error( $r ) ) $image_data = $r;
    }

    $reply_id = wp_insert_post( [
        'post_content' => $content,
        'post_status'  => 'pending',
        'post_type'    => 'aif_reply',
        'post_author'  => 0,
        'post_parent'  => $thread_id,
        'meta_input'   => [
            '_aif_anon_author'  => $author ?: 'Anónimo',
            '_aif_thread_id'    => $thread_id,
            '_aif_parent_reply' => $parent_reply_id,
            '_aif_image_id'     => $image_data['attachment_id'] ?? 0,
            '_aif_image_url'    => $image_data['url'] ?? '',
            '_aif_video_url'    => '',
        ],
    ] );
    if ( is_wp_error( $reply_id ) )
        return new WP_REST_Response( [ 'success' => false, 'message' => 'Error guardando la respuesta.' ], 500 );

    update_post_meta( $reply_id, '_aif_author_ip', 'telegram-bot' );
    if ( function_exists( 'aif_notify_admin_new_reply' ) )
        aif_notify_admin_new_reply( $reply_id, $thread_id, $author );

    return new WP_REST_Response( [ 'success' => true, 'reply_id' => $reply_id ], 201 );
}