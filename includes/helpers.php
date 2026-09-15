<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function aif_get_threads( $per_page = 20, $paged = 1, $orderby = 'activity', $filters = [] ) {
    $args = [
        'post_type'      => 'aif_thread',
        'post_status'    => 'publish',
        'posts_per_page' => $per_page,
        'paged'          => $paged,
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
    if ( ! empty($filters['search']) )   $args['s'] = sanitize_text_field($filters['search']);
    $tax_query = [];
    if ( ! empty($filters['category']) ) $tax_query[] = ['taxonomy'=>'aif_category','field'=>'slug','terms'=>sanitize_text_field($filters['category'])];
    if ( ! empty($filters['tag']) )      $tax_query[] = ['taxonomy'=>'aif_tag','field'=>'slug','terms'=>sanitize_text_field($filters['tag'])];
    if ( ! empty($tax_query) )           $args['tax_query'] = $tax_query;
    if ( ! empty($filters['country']) ) {
        $args['meta_query'] = [['key'=>'_aif_country','value'=>sanitize_text_field($filters['country']),'compare'=>'=']];
    }
    return new WP_Query($args);
}

function aif_get_replies( $thread_id ) {
    $raw = get_posts(['post_type'=>'aif_reply','post_status'=>'publish','post_parent'=>$thread_id,'posts_per_page'=>-1,'orderby'=>'date','order'=>'ASC']);
    $direct = []; $children = [];
    foreach ($raw as $r) {
        $p = (int)get_post_meta($r->ID,'_aif_parent_reply',true);
        if ($p) { $children[$p][] = $r; } else { $direct[] = $r; }
    }
    return ['direct'=>$direct,'children'=>$children];
}

function aif_get_thread_media_list( $thread_id ) {
    $files = [];
    $op_img = get_post_meta($thread_id,'_aif_image_url',true);
    if ($op_img) $files[] = ['url'=>$op_img,'name'=>basename($op_img),'source'=>'OP'];
    $op_vid = get_post_meta($thread_id,'_aif_video_url',true);
    if ($op_vid) $files[] = ['url'=>$op_vid,'name'=>basename(parse_url($op_vid,PHP_URL_PATH)),'source'=>'OP'];
    $replies = get_posts(['post_type'=>'aif_reply','post_status'=>'publish','post_parent'=>$thread_id,'posts_per_page'=>-1]);
    foreach ($replies as $r) {
        $ri = get_post_meta($r->ID,'_aif_image_url',true);
        $rv = get_post_meta($r->ID,'_aif_video_url',true);
        if ($ri) $files[] = ['url'=>$ri,'name'=>basename($ri),'source'=>'#'.str_pad($r->ID,5,'0',STR_PAD_LEFT)];
        if ($rv) $files[] = ['url'=>$rv,'name'=>basename(parse_url($rv,PHP_URL_PATH)),'source'=>'#'.str_pad($r->ID,5,'0',STR_PAD_LEFT)];
    }
    return $files;
}

function aif_count_thread_media( $thread_id ) {
    return count(aif_get_thread_media_list($thread_id));
}

function aif_count_thread_links( $thread_id ) {
    $post = get_post($thread_id);
    $all  = $post ? $post->post_content : '';
    foreach (get_posts(['post_type'=>'aif_reply','post_status'=>'publish','post_parent'=>$thread_id,'posts_per_page'=>-1]) as $r)
        $all .= ' '.$r->post_content;
    preg_match_all('/<a\s[^>]*href=["\']([^"\']+)["\'][^>]*>/i',$all,$m);
    $links = $m[1] ?? [];
    $base  = home_url();
    return ['total'=>count($links),'internal'=>count(array_filter($links,fn($l)=>strpos($l,$base)===0))];
}

function aif_update_thread_media_count($thread_id) {
    update_post_meta($thread_id,'_aif_media_count',aif_count_thread_media($thread_id));
}

function aif_time_ago($ts) {
    return $ts ? human_time_diff($ts,time()).' atrás' : '—';
}

function aif_post_number($id) {
    return '#'.str_pad($id,5,'0',STR_PAD_LEFT);
}

function aif_render_stars($post_id,$interactive=true) {
    $avg   = (float)get_post_meta($post_id,'_aif_rating_avg',true);
    $count = (int)get_post_meta($post_id,'_aif_rating_count',true);
    $rated = isset($_COOKIE['aif_rated_'.$post_id]);
    $out   = '';
    for ($i=1;$i<=5;$i++) {
        $cls = $avg>=$i ? 'aif-star--filled' : ($avg>=$i-0.5 ? 'aif-star--half' : 'aif-star--empty');
        if ($interactive && !$rated)
            $out .= '<span class="aif-star aif-star--interactive '.$cls.'" data-value="'.$i.'" data-post="'.$post_id.'">★</span>';
        else
            $out .= '<span class="aif-star '.$cls.'">★</span>';
    }
    $label = $count>0 ? number_format($avg,1).' ('.$count.')' : 'Sin votos';
    return '<div class="aif-rating" data-avg="'.$avg.'" data-count="'.$count.'">'.$out.'<span class="aif-rating-label">'.$label.'</span></div>';
}

function aif_get_all_categories() {
    return get_terms(['taxonomy'=>'aif_category','hide_empty'=>false,'orderby'=>'name']);
}

function aif_get_all_tags() {
    return get_terms(['taxonomy'=>'aif_tag','hide_empty'=>false,'orderby'=>'count','order'=>'DESC','number'=>50]);
}

// Single source of truth for board URL
if ( ! function_exists('aif_get_board_url') ) {
    function aif_get_board_url() {
        // 1. Configured page in settings
        $pid = get_option('aif_forum_page_id', 0);
        if ($pid) {
            // If forum page is the static front page, return home_url
            if ((int)get_option('page_on_front') === (int)$pid) {
                return trailingslashit(home_url('/'));
            }
            $page = get_post($pid);
            if ($page && $page->post_status === 'publish') {
                $u = get_permalink($pid);
                if ($u) return trailingslashit($u);
            }
        }
        // 2. Auto-detect page with shortcode
        global $wpdb;
        $found = $wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_content LIKE '%[aif_forum%' AND post_status='publish' AND post_type='page' LIMIT 1");
        if ($found) {
            update_option('aif_forum_page_id', (int)$found);
            // Check if it's the front page
            if ((int)get_option('page_on_front') === (int)$found) {
                return trailingslashit(home_url('/'));
            }
            $u = get_permalink((int)$found);
            if ($u) return trailingslashit($u);
        }
        return trailingslashit(home_url('/'));
    }
}

// =============================================
// AJAX: board search/filter (returns rendered HTML)
// This avoids the query var conflict on homepage-as-forum setups
// =============================================
add_action('wp_ajax_nopriv_aif_board_search', 'aif_ajax_board_search');
add_action('wp_ajax_aif_board_search',        'aif_ajax_board_search');
function aif_ajax_board_search() {
    // Public read-only endpoint — no nonce required (only shows published posts)

    $orderby    = sanitize_key($_POST['aif_order']    ?? 'activity');
    $search     = sanitize_text_field($_POST['aif_search']   ?? '');
    $filter_cat = sanitize_text_field($_POST['aif_category'] ?? '');
    $filter_tag = sanitize_text_field($_POST['aif_tag']      ?? '');
    $paged      = max(1, intval($_POST['paged'] ?? 1));
    $per_page   = 20;

    $filters = [];
    if ($search)     $filters['search']   = $search;
    if ($filter_cat) $filters['category'] = $filter_cat;
    if ($filter_tag) $filters['tag']      = $filter_tag;

    $query = aif_get_threads($per_page, $paged, $orderby, $filters);

    ob_start();
    if ($query->have_posts()):
        while ($query->have_posts()): $query->the_post();
            $tid       = get_the_ID();
            $img_url   = get_post_meta($tid,'_aif_image_url',true);
            $anon      = get_post_meta($tid,'_aif_anon_author',true) ?: 'Anónimo';
            $replies   = (int)get_post_meta($tid,'_aif_reply_count',true);
            $media     = (int)get_post_meta($tid,'_aif_media_count',true);
            $last_ts   = get_post_meta($tid,'_aif_last_reply',true);
            $avg       = (float)get_post_meta($tid,'_aif_rating_avg',true);
            $rcount    = (int)get_post_meta($tid,'_aif_rating_count',true);
            $excerpt   = wp_trim_words(get_the_content(),18,'...');
            $link_data = aif_count_thread_links($tid);
            $thread_cats = get_the_terms($tid,'aif_category');
            $thread_tags = get_the_terms($tid,'aif_tag');
            include AIF_PLUGIN_DIR . 'templates/card.php';
        endwhile;
        wp_reset_postdata();
    else:
        echo '<div class="aif-empty-board"><p>No se encontraron hilos con esos filtros.</p></div>';
    endif;
    $html = ob_get_clean();

    wp_send_json_success([
        'html'      => $html,
        'found'     => $query->found_posts,
        'pages'     => $query->max_num_pages,
        'paged'     => $paged,
    ]);
}

// =============================================
// Country list with flag emojis
// =============================================
function aif_countries() {
    return [
        'AR'=>['name'=>'Argentina',       'flag'=>'🇦🇷'],
        'BO'=>['name'=>'Bolivia',         'flag'=>'🇧🇴'],
        'BR'=>['name'=>'Brasil',          'flag'=>'🇧🇷'],
        'CA'=>['name'=>'Canadá',          'flag'=>'🇨🇦'],
        'CL'=>['name'=>'Chile',           'flag'=>'🇨🇱'],
        'CO'=>['name'=>'Colombia',        'flag'=>'🇨🇴'],
        'CR'=>['name'=>'Costa Rica',      'flag'=>'🇨🇷'],
        'CU'=>['name'=>'Cuba',            'flag'=>'🇨🇺'],
        'DO'=>['name'=>'R. Dominicana',   'flag'=>'🇩🇴'],
        'EC'=>['name'=>'Ecuador',         'flag'=>'🇪🇨'],
        'SV'=>['name'=>'El Salvador',     'flag'=>'🇸🇻'],
        'ES'=>['name'=>'España',          'flag'=>'🇪🇸'],
        'US'=>['name'=>'Estados Unidos',  'flag'=>'🇺🇸'],
        'GT'=>['name'=>'Guatemala',       'flag'=>'🇬🇹'],
        'HN'=>['name'=>'Honduras',        'flag'=>'🇭🇳'],
        'MX'=>['name'=>'México',          'flag'=>'🇲🇽'],
        'NI'=>['name'=>'Nicaragua',       'flag'=>'🇳🇮'],
        'PA'=>['name'=>'Panamá',          'flag'=>'🇵🇦'],
        'PY'=>['name'=>'Paraguay',        'flag'=>'🇵🇾'],
        'PE'=>['name'=>'Perú',            'flag'=>'🇵🇪'],
        'PR'=>['name'=>'Puerto Rico',     'flag'=>'🇵🇷'],
        'UY'=>['name'=>'Uruguay',         'flag'=>'🇺🇾'],
        'VE'=>['name'=>'Venezuela',       'flag'=>'🇻🇪'],
        'DE'=>['name'=>'Alemania',        'flag'=>'🇩🇪'],
        'FR'=>['name'=>'Francia',         'flag'=>'🇫🇷'],
        'IT'=>['name'=>'Italia',          'flag'=>'🇮🇹'],
        'JP'=>['name'=>'Japón',           'flag'=>'🇯🇵'],
        'KR'=>['name'=>'Corea del Sur',   'flag'=>'🇰🇷'],
        'MX'=>['name'=>'México',          'flag'=>'🇲🇽'],
        'PT'=>['name'=>'Portugal',        'flag'=>'🇵🇹'],
        'GB'=>['name'=>'Reino Unido',     'flag'=>'🇬🇧'],
        'RU'=>['name'=>'Rusia',           'flag'=>'🇷🇺'],
        'TR'=>['name'=>'Turquía',         'flag'=>'🇹🇷'],
        'CN'=>['name'=>'China',           'flag'=>'🇨🇳'],
        'PH'=>['name'=>'Filipinas',       'flag'=>'🇵🇭'],
        'IN'=>['name'=>'India',           'flag'=>'🇮🇳'],
        'XX'=>['name'=>'Otro',            'flag'=>'🌍'],
    ];
}

function aif_country_flag($code) {
    $list = aif_countries();
    return $list[$code]['flag'] ?? '🌍';
}
function aif_country_name($code) {
    $list = aif_countries();
    return $list[$code]['name'] ?? $code;
}