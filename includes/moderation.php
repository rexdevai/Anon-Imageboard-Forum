<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// =============================================
// Notificaciones
// =============================================
function aif_notify_admin_new_thread( $post_id, $title, $author ) {
    $admin_email = get_option('admin_email');
    $mod_url     = admin_url('edit.php?post_status=pending&post_type=aif_thread');
    wp_mail($admin_email, '[Foro] Nuevo hilo pendiente de moderación',
        sprintf("Nuevo hilo enviado:\n\nTítulo: %s\nAutor: %s\n\nModerar en: %s", $title, $author, $mod_url));
}
function aif_notify_admin_new_reply( $reply_id, $thread_id, $author ) {
    $admin_email  = get_option('admin_email');
    $thread_title = get_the_title($thread_id);
    $mod_url      = admin_url('edit.php?post_status=pending&post_type=aif_reply');
    wp_mail($admin_email, '[Foro] Nueva respuesta pendiente de moderación',
        sprintf("Nueva respuesta en el hilo: %s\nAutor: %s\n\nModerar en: %s", $thread_title, $author, $mod_url));
}

// =============================================
// AJAX: Aprobar — devuelve HTML de la fila actualizada
// =============================================
add_action('wp_ajax_aif_approve_post', 'aif_ajax_approve_post');
function aif_ajax_approve_post() {
    check_ajax_referer('aif_mod_nonce', 'nonce');
    if (!current_user_can('edit_posts')) wp_die();
    $post_id = intval($_POST['post_id']);
    $post    = get_post($post_id);
    if (!$post || !in_array($post->post_type, ['aif_thread','aif_reply'])) wp_send_json_error('Post no válido');

    wp_update_post(['ID' => $post_id, 'post_status' => 'publish']);

    // Retornar datos para actualizar la fila en el DOM
    wp_send_json_success([
        'post_id' => $post_id,
        'status'  => 'publish',
        'label'   => 'Publicada',
        'date'    => get_the_date('d/m/Y \a \l\a\s H:i', $post_id),
    ]);
}

// =============================================
// AJAX: Rechazar → papelera
// =============================================
add_action('wp_ajax_aif_reject_post', 'aif_ajax_reject_post');
function aif_ajax_reject_post() {
    check_ajax_referer('aif_mod_nonce', 'nonce');
    if (!current_user_can('edit_posts')) wp_die();
    $post_id = intval($_POST['post_id']);
    $post    = get_post($post_id);
    if (!$post || !in_array($post->post_type, ['aif_thread','aif_reply'])) wp_send_json_error('Post no válido');
    wp_trash_post($post_id);
    wp_send_json_success(['post_id' => $post_id, 'status' => 'trash']);
}

// =============================================
// AJAX: Rating
// =============================================
add_action('wp_ajax_nopriv_aif_rate_thread', 'aif_ajax_rate_thread');
add_action('wp_ajax_aif_rate_thread',        'aif_ajax_rate_thread');
function aif_ajax_rate_thread() {
    check_ajax_referer('aif_nonce', 'nonce');
    $post_id = intval($_POST['post_id']);
    $rating  = intval($_POST['rating']);
    if ($rating < 1 || $rating > 5) wp_send_json_error(['message'=>'Rating inválido']);
    $post = get_post($post_id);
    if (!$post || $post->post_type !== 'aif_thread' || $post->post_status !== 'publish')
        wp_send_json_error(['message'=>'Hilo inválido']);
    $cookie_key = 'aif_rated_'.$post_id;
    if (isset($_COOKIE[$cookie_key])) wp_send_json_error(['message'=>'Ya votaste en este hilo']);
    $total = (float)get_post_meta($post_id,'_aif_rating_sum',true);
    $count = (int)get_post_meta($post_id,'_aif_rating_count',true);
    $total += $rating; $count += 1;
    $avg = round($total/$count, 2);
    update_post_meta($post_id,'_aif_rating_sum',$total);
    update_post_meta($post_id,'_aif_rating_count',$count);
    update_post_meta($post_id,'_aif_rating_avg',$avg);
    setcookie($cookie_key,'1',time()+(86400*30),COOKIEPATH,COOKIE_DOMAIN);
    wp_send_json_success(['avg'=>$avg,'count'=>$count]);
}

// =============================================
// AJAX: Get media list
// =============================================
add_action('wp_ajax_nopriv_aif_get_media', 'aif_ajax_get_media');
add_action('wp_ajax_aif_get_media',        'aif_ajax_get_media');
function aif_ajax_get_media() {
    check_ajax_referer('aif_nonce', 'nonce');
    $thread_id = intval($_POST['thread_id']);
    $post = get_post($thread_id);
    if (!$post || $post->post_type !== 'aif_thread' || $post->post_status !== 'publish') wp_send_json_error();
    $files = aif_get_thread_media_list($thread_id);
    wp_send_json_success(['files' => $files]);
}

// =============================================
// Contador de pendientes para menú sidebar + admin bar
// =============================================
add_action('admin_menu', 'aif_pending_count_bubble');
function aif_pending_count_bubble() {
    global $menu, $submenu;

    $pending_threads = wp_count_posts('aif_thread')->pending ?? 0;
    $pending_replies = wp_count_posts('aif_reply')->pending  ?? 0;
    $total           = $pending_threads + $pending_replies;

    // Burbuja en el ítem principal del menú (Foro Anon)
    if ($total > 0) {
        $bubble = ' <span class="awaiting-mod count-'.$total.'"><span class="pending-count">'.$total.'</span></span>';
        // Buscar y actualizar el ítem del menú principal
        foreach ($menu as $key => $item) {
            if (isset($item[5]) && $item[5] === 'menu-posts-aif_thread') {
                $menu[$key][0] .= $bubble;
                break;
            }
        }
    }

    // Burbuja en submenú "Todos los Hilos"
    if ($pending_threads > 0 && isset($submenu['edit.php?post_type=aif_thread'])) {
        $bubble_t = ' <span class="awaiting-mod count-'.$pending_threads.'"><span class="pending-count">'.$pending_threads.'</span></span>';
        foreach ($submenu['edit.php?post_type=aif_thread'] as $k => $sub) {
            if (strpos($sub[2], 'post_type=aif_thread') !== false && strpos($sub[2], 'post_status') === false) {
                $submenu['edit.php?post_type=aif_thread'][$k][0] .= $bubble_t;
                break;
            }
        }
    }

    // Burbuja en submenú "Todas las Respuestas"
    if ($pending_replies > 0 && isset($submenu['edit.php?post_type=aif_thread'])) {
        $bubble_r = ' <span class="awaiting-mod count-'.$pending_replies.'"><span class="pending-count">'.$pending_replies.'</span></span>';
        foreach ($submenu['edit.php?post_type=aif_thread'] as $k => $sub) {
            if (strpos($sub[2], 'post_type=aif_reply') !== false) {
                $submenu['edit.php?post_type=aif_thread'][$k][0] .= $bubble_r;
                break;
            }
        }
    }
}

// Admin bar: parent node + submenus for threads and replies
add_action('admin_bar_menu', 'aif_admin_bar_bubble', 100);
function aif_admin_bar_bubble($wp_admin_bar) {
    if (!current_user_can('edit_posts')) return;
    $pending_threads = (int)(wp_count_posts('aif_thread')->pending ?? 0);
    $pending_replies = (int)(wp_count_posts('aif_reply')->pending  ?? 0);
    $total = $pending_threads + $pending_replies;
    if ($total < 1) return;

    $bubble = '<span style="display:inline-flex;align-items:center;justify-content:center;background:#e74c3c;color:#fff;border-radius:50%;min-width:18px;height:18px;font-size:11px;font-weight:700;padding:0 4px;margin-left:5px;">'.$total.'</span>';

    // Parent node — visible on both frontend and backend
    $wp_admin_bar->add_node([
        'id'    => 'aif-pending',
        'title' => '💬 Foro'.$bubble,
        'href'  => admin_url('edit.php?post_status=pending&post_type=aif_thread'),
        'meta'  => ['title' => $total.' pendiente(s) de moderación'],
    ]);

    // Submenu: threads
    if ($pending_threads > 0) {
        $tb = '<span style="display:inline-flex;align-items:center;justify-content:center;background:#e74c3c;color:#fff;border-radius:50%;min-width:16px;height:16px;font-size:10px;font-weight:700;padding:0 3px;margin-left:5px;">'.$pending_threads.'</span>';
        $wp_admin_bar->add_node([
            'id'     => 'aif-pending-threads',
            'parent' => 'aif-pending',
            'title'  => '📌 Hilos nuevos'.$tb,
            'href'   => admin_url('edit.php?post_status=pending&post_type=aif_thread'),
        ]);
    }

    // Submenu: replies
    if ($pending_replies > 0) {
        $rb = '<span style="display:inline-flex;align-items:center;justify-content:center;background:#e74c3c;color:#fff;border-radius:50%;min-width:16px;height:16px;font-size:10px;font-weight:700;padding:0 3px;margin-left:5px;">'.$pending_replies.'</span>';
        $wp_admin_bar->add_node([
            'id'     => 'aif-pending-replies',
            'parent' => 'aif-pending',
            'title'  => '💬 Respuestas nuevas'.$rb,
            'href'   => admin_url('edit.php?post_status=pending&post_type=aif_reply'),
        ]);
    }
}

// =============================================
// Admin enqueue
// =============================================
add_action('admin_enqueue_scripts', 'aif_admin_enqueue');
function aif_admin_enqueue($hook) {
    $screen = get_current_screen();
    if (!$screen || !in_array($screen->post_type, ['aif_thread','aif_reply'])) return;
    wp_enqueue_script('aif-admin-js', AIF_PLUGIN_URL.'assets/js/admin.js', ['jquery'], AIF_VERSION, true);
    wp_localize_script('aif-admin-js', 'AIF_ADMIN', [
        'ajaxurl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('aif_mod_nonce'),
    ]);
    wp_add_inline_style('wp-admin','
        .aif-approve-btn{color:#fff!important;background:#2ecc71!important;border-color:#27ae60!important;padding:2px 10px;border-radius:4px;font-weight:700;cursor:pointer;border:1px solid;font-size:12px;text-decoration:none;display:inline-block;}
        .aif-reject-btn{color:#fff!important;background:#e74c3c!important;border-color:#c0392b!important;padding:2px 10px;border-radius:4px;font-weight:700;cursor:pointer;border:1px solid;font-size:12px;text-decoration:none;display:inline-block;margin-left:4px;}
        .aif-approve-btn:hover{background:#27ae60!important;}
        .aif-reject-btn:hover{background:#c0392b!important;}
        .aif-row-approved td{background:#f0fff4!important;}
        .aif-fading{opacity:.35;pointer-events:none;transition:opacity .3s;}
    ');
    // Ban/Unban JS inline (works on both thread and reply list pages)
    wp_add_inline_script('aif-admin-js', '
        (function($){
            $(document).on("click",".aif-ban-btn",function(){
                var btn=$(this),ip=btn.data("ip"),nonce=btn.data("nonce");
                if(!confirm("¿Banear IP "+ip+"? Sus posts NO serán eliminados.")) return;
                btn.prop("disabled",true).text("...");
                $.post("'.admin_url('admin-ajax.php').'",{action:"aif_ban_ip",ip:ip,nonce:nonce},function(r){
                    if(r.success){ btn.text("✅ Desbloquear").removeClass("aif-ban-btn").addClass("aif-unban-btn").css({color:"#2ecc71","border-color":"#2ecc71"}).prop("disabled",false); }
                    else{ alert(r.data||"Error"); btn.prop("disabled",false).text("🚫 Banear"); }
                });
            });
            $(document).on("click",".aif-unban-btn",function(){
                var btn=$(this),ip=btn.data("ip"),nonce=btn.data("nonce");
                btn.prop("disabled",true).text("...");
                $.post("'.admin_url('admin-ajax.php').'",{action:"aif_unban_ip",ip:ip,nonce:nonce},function(r){
                    if(r.success){ btn.text("🚫 Banear").removeClass("aif-unban-btn").addClass("aif-ban-btn").css({color:"#e74c3c","border-color":"#e74c3c"}).prop("disabled",false); }
                    else{ alert(r.data||"Error"); btn.prop("disabled",false).text("✅ Desbloquear"); }
                });
            });
        })(jQuery);
    ');
}

// =============================================
// Row actions: Aprobar / Rechazar
// =============================================
add_filter('post_row_actions', 'aif_quick_mod_actions', 10, 2);
function aif_quick_mod_actions($actions, $post) {
    if (!in_array($post->post_type, ['aif_thread','aif_reply'])) return $actions;
    if (!current_user_can('edit_posts')) return $actions;
    if (in_array($post->post_status, ['pending','draft'])) {
        $actions['aif_approve'] = sprintf('<a href="#" class="aif-approve-btn" data-id="%d" data-type="%s">✔ Aprobar</a>',   $post->ID, $post->post_type);
        $actions['aif_reject']  = sprintf('<a href="#" class="aif-reject-btn"  data-id="%d" data-type="%s">✖ Rechazar</a>', $post->ID, $post->post_type);
    }
    return $actions;
}

// =============================================
// Columnas hilos
// =============================================
add_filter('manage_aif_thread_posts_columns', 'aif_thread_columns');
function aif_thread_columns($cols) {
    $cols['aif_author']     = 'Autor';
    $cols['aif_content']    = 'Contenido';
    $cols['aif_image']      = 'Imagen';
    $cols['aif_rating']     = '⭐ Rating';
    $cols['aif_replies']    = '💬';
    $cols['aif_media']      = '🖼';
    $cols['aif_last_reply'] = 'Actividad';
    $cols['aif_ip']         = 'IP';
    $cols['aif_country']    = '🌍';
    return $cols;
}
add_action('manage_aif_thread_posts_custom_column', 'aif_thread_column_content', 10, 2);
function aif_thread_column_content($col, $post_id) {
    switch ($col) {
        case 'aif_author': echo esc_html(get_post_meta($post_id,'_aif_anon_author',true)?:'Anónimo'); break;
        case 'aif_content':
            $excerpt = wp_strip_all_tags(get_post_field('post_content', $post_id));
            echo '<span style="font-size:12px;color:#ccc;">' . esc_html(mb_substr($excerpt,0,120)) . (mb_strlen($excerpt)>120?'…':'') . '</span>';
            break;
        case 'aif_image':
            $img = get_post_meta($post_id,'_aif_image_url',true);
            echo $img ? '<img src="'.esc_url($img).'" style="max-width:60px;max-height:60px;object-fit:cover;border-radius:4px;">' : '—';
            break;
        case 'aif_rating':
            $r = (float)get_post_meta($post_id,'_aif_rating_avg',true);
            $c = (int)get_post_meta($post_id,'_aif_rating_count',true);
            echo $r > 0 ? number_format($r,1).' ('.$c.')' : '—';
            break;
        case 'aif_replies': echo intval(get_post_meta($post_id,'_aif_reply_count',true)); break;
        case 'aif_media':   echo intval(get_post_meta($post_id,'_aif_media_count',true)); break;
        case 'aif_last_reply':
            $ts = get_post_meta($post_id,'_aif_last_reply',true);
            echo $ts ? human_time_diff($ts,current_time('timestamp')).' atrás' : '—';
            break;
        case 'aif_country':
            $code = get_post_meta($post_id,'_aif_country',true);
            if ($code && function_exists('aif_country_flag')) {
                echo '<span title="'.esc_attr(aif_country_name($code)).'">'.aif_country_flag($code).'</span>';
            } else { echo '—'; }
            break;
        case 'aif_ip':
            $ip      = get_post_meta($post_id,'_aif_author_ip',true);
            $banned  = $ip && function_exists('aif_is_ip_banned') && aif_is_ip_banned($ip);
            $nonce   = wp_create_nonce('aif_mod_nonce');
            if ($ip) {
                echo '<code style="font-size:11px">'.esc_html($ip).'</code><br>';
                if ($banned) {
                    echo '<button class="button button-small aif-unban-btn" data-ip="'.esc_attr($ip).'" data-nonce="'.esc_attr($nonce).'" style="color:#2ecc71;border-color:#2ecc71;margin-top:2px;">✅ Desbloquear</button>';
                } else {
                    echo '<button class="button button-small aif-ban-btn" data-ip="'.esc_attr($ip).'" data-nonce="'.esc_attr($nonce).'" style="color:#e74c3c;border-color:#e74c3c;margin-top:2px;">🚫 Banear</button>';
                }
            } else { echo '—'; }
            break;
    }
}

// Columnas respuestas
add_filter('manage_aif_reply_posts_columns', 'aif_reply_columns');
function aif_reply_columns($cols) {
    $cols['aif_author']  = 'Autor';
    $cols['aif_content'] = 'Contenido';
    $cols['aif_thread']  = 'Hilo';
    $cols['aif_image']   = 'Imagen';
    $cols['aif_ip']      = 'IP';
    return $cols;
}
add_action('manage_aif_reply_posts_custom_column', 'aif_reply_column_content', 10, 2);
function aif_reply_column_content($col, $post_id) {
    switch ($col) {
        case 'aif_author': echo esc_html(get_post_meta($post_id,'_aif_anon_author',true)?:'Anónimo'); break;
        case 'aif_content':
            $excerpt = wp_strip_all_tags(get_post_field('post_content', $post_id));
            echo '<span style="font-size:12px;color:#ccc;">' . esc_html(mb_substr($excerpt,0,120)) . (mb_strlen($excerpt)>120?'…':'') . '</span>';
            break;
        case 'aif_thread':
            $tid = (int)get_post_meta($post_id,'_aif_thread_id',true);
            if ($tid) echo '<a href="'.get_edit_post_link($tid).'">'.esc_html(get_the_title($tid)).'</a>';
            break;
        case 'aif_image':
            $img = get_post_meta($post_id,'_aif_image_url',true);
            echo $img ? '<img src="'.esc_url($img).'" style="max-width:60px;max-height:60px;object-fit:cover;border-radius:4px;">' : '—';
            break;
        case 'aif_ip':
            $ip     = get_post_meta($post_id,'_aif_author_ip',true);
            $banned = $ip && function_exists('aif_is_ip_banned') && aif_is_ip_banned($ip);
            $nonce  = wp_create_nonce('aif_mod_nonce');
            if ($ip) {
                echo '<code style="font-size:11px">'.esc_html($ip).'</code><br>';
                if ($banned) {
                    echo '<button class="button button-small aif-unban-btn" data-ip="'.esc_attr($ip).'" data-nonce="'.esc_attr($nonce).'" style="color:#2ecc71;border-color:#2ecc71;margin-top:2px;">✅ Desbloquear</button>';
                } else {
                    echo '<button class="button button-small aif-ban-btn" data-ip="'.esc_attr($ip).'" data-nonce="'.esc_attr($nonce).'" style="color:#e74c3c;border-color:#e74c3c;margin-top:2px;">🚫 Banear</button>';
                }
            } else { echo '—'; }
            break;
    }
}

// =============================================
// Meta box: editar país en el editor del hilo
// =============================================
add_action('add_meta_boxes', 'aif_country_meta_box');
function aif_country_meta_box() {
    add_meta_box('aif_country_box', '🌍 Nacionalidad del hilo', 'aif_country_meta_box_html', 'aif_thread', 'side', 'default');
}
function aif_country_meta_box_html($post) {
    wp_nonce_field('aif_country_meta', 'aif_country_nonce');
    $saved = get_post_meta($post->ID, '_aif_country', true);
    $countries = aif_countries();
    echo '<select name="aif_country_meta" style="width:100%;margin-top:4px;">';
    echo '<option value="">— Sin especificar —</option>';
    foreach ($countries as $code => $ctry) {
        $sel = selected($saved, $code, false);
        echo '<option value="'.esc_attr($code).'" '.$sel.'>'.$ctry['flag'].' '.esc_html($ctry['name']).'</option>';
    }
    echo '</select>';
}
add_action('save_post_aif_thread', 'aif_save_country_meta');
function aif_save_country_meta($post_id) {
    if (!isset($_POST['aif_country_nonce']) || !wp_verify_nonce($_POST['aif_country_nonce'], 'aif_country_meta')) return;
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    $code = strtoupper(sanitize_text_field($_POST['aif_country_meta'] ?? ''));
    update_post_meta($post_id, '_aif_country', $code);
}