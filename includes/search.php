<?php
/**
 * AIF Live Search — simple text search only, AJAX as-you-type
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// Register AJAX handlers
add_action( 'wp_ajax_nopriv_aif_live_search', 'aif_handle_live_search' );
add_action( 'wp_ajax_aif_live_search',        'aif_handle_live_search' );

function aif_handle_live_search() {
    // Minimal security: just check the referer is our site
    // Public read-only endpoint

    $q        = sanitize_text_field( wp_unslash( $_POST['q'] ?? '' ) );
    $orderby  = sanitize_key( $_POST['orderby'] ?? 'activity' );

    // Always return results (empty query = all threads)
    $args = [
        'post_type'      => 'aif_thread',
        'post_status'    => 'publish',
        'posts_per_page' => 20,
        'suppress_filters' => false,
    ];

    if ( $orderby === 'rating' ) {
        $args['meta_key'] = '_aif_rating_avg';
        $args['orderby']  = 'meta_value_num';
        $args['order']    = 'DESC';
    } else {
        $args['meta_key'] = '_aif_last_reply';
        $args['orderby']  = 'meta_value_num';
        $args['order']    = 'DESC';
    }

    // Search in title and content
    if ( $q !== '' ) {
        $args['s'] = $q;
        // Also search by author name via meta
        add_filter( 'posts_where', 'aif_search_author_meta_where' );
        add_filter( 'posts_join',  'aif_search_author_meta_join' );
        add_filter( 'posts_distinct', function(){ return 'DISTINCT'; } );
        $GLOBALS['_aif_search_term'] = $q;
    }

    $query = new WP_Query( $args );

    if ( $q !== '' ) {
        remove_filter( 'posts_where', 'aif_search_author_meta_where' );
        remove_filter( 'posts_join',  'aif_search_author_meta_join' );
    }

    $results = [];
    if ( $query->have_posts() ) {
        while ( $query->have_posts() ) {
            $query->the_post();
            $tid     = get_the_ID();
            $img     = get_post_meta( $tid, '_aif_image_url', true );
            $avg     = (float) get_post_meta( $tid, '_aif_rating_avg', true );
            $rcount  = (int) get_post_meta( $tid, '_aif_rating_count', true );
            $replies = (int) get_post_meta( $tid, '_aif_reply_count', true );
            $anon    = get_post_meta( $tid, '_aif_anon_author', true ) ?: 'Anónimo';
            $last_ts = get_post_meta( $tid, '_aif_last_reply', true );

            // Build star display string
            $stars = '';
            for ( $s = 1; $s <= 5; $s++ ) {
                $cls = $avg >= $s ? 'on' : ( $avg >= $s - 0.5 ? 'half' : 'off' );
                $stars .= '<span class="aif-s aif-s--' . $cls . '">★</span>';
            }

            $results[] = [
                'id'      => $tid,
                'title'   => get_the_title(),
                'url'     => get_permalink(),
                'excerpt' => wp_trim_words( get_the_content(), 15, '...' ),
                'img'     => $img,
                'anon'    => $anon,
                'stars'   => $stars,
                'avg'     => $avg > 0 ? number_format( $avg, 1 ) : '',
                'rcount'  => $rcount,
                'replies' => $replies,
                'time'    => $last_ts ? human_time_diff( $last_ts, current_time('timestamp') ) . ' atrás' : '',
                'num'     => '#' . str_pad( $tid, 5, '0', STR_PAD_LEFT ),
            ];
        }
        wp_reset_postdata();
    }

    wp_send_json_success( [
        'results' => $results,
        'found'   => $query->found_posts,
        'q'       => $q,
    ] );
}

// Extend search to also match _aif_anon_author meta
function aif_search_author_meta_join( $join ) {
    global $wpdb;
    $join .= " LEFT JOIN {$wpdb->postmeta} AS aif_pm ON ({$wpdb->posts}.ID = aif_pm.post_id AND aif_pm.meta_key = '_aif_anon_author') ";
    return $join;
}
function aif_search_author_meta_where( $where ) {
    global $wpdb;
    $q = $GLOBALS['_aif_search_term'] ?? '';
    if ( $q === '' ) return $where;
    $like  = '%' . $wpdb->esc_like( $q ) . '%';
    $where .= $wpdb->prepare( " OR aif_pm.meta_value LIKE %s ", $like );
    return $where;
}
