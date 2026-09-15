<?php
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'wp_ajax_nopriv_aif_submit_thread', 'aif_submit_thread' );
add_action( 'wp_ajax_aif_submit_thread',        'aif_submit_thread' );
function aif_submit_thread() {
    check_ajax_referer('aif_nonce','nonce');
    if (function_exists('aif_is_ip_banned') && aif_is_ip_banned()) wp_send_json_error(['message'=>'Tu acceso a este foro ha sido restringido.']);
    $title   = sanitize_text_field($_POST['aif_title']   ?? '');
    $content = wp_kses_post($_POST['aif_content'] ?? '');
    $author  = sanitize_text_field($_POST['aif_author']  ?? 'Anónimo');
    $cat_ids = array_map('intval', (array)($_POST['aif_categories'] ?? []));
    $tags_raw= sanitize_text_field($_POST['aif_tags_input'] ?? '');

    if (empty($title) || empty($content)) wp_send_json_error(['message'=>'El título y el contenido son obligatorios.']);
    if (empty($_FILES['aif_image']['name']))  wp_send_json_error(['message'=>'Debes subir una imagen para crear un hilo.']);

    $image_result = aif_handle_media_upload($_FILES['aif_image']);
    if (is_wp_error($image_result)) wp_send_json_error(['message'=>$image_result->get_error_message()]);

    $country   = strtoupper(sanitize_text_field($_POST['aif_country'] ?? ''));
    $video_url = esc_url_raw($_POST['aif_video_url'] ?? '');

    $post_id = wp_insert_post([
        'post_title'   => $title,
        'post_content' => $content,
        'post_status'  => 'pending',
        'post_type'    => 'aif_thread',
        'post_author'  => 0,
        'meta_input'   => [
            '_aif_anon_author'  => $author ?: 'Anónimo',
            '_aif_image_id'     => $image_result['attachment_id'],
            '_aif_image_url'    => $image_result['url'],
            '_aif_video_url'    => $video_url,
            '_aif_last_reply'   => time(),
            '_aif_reply_count'  => 0,
            '_aif_media_count'  => 1 + ($video_url ? 1 : 0),
            '_aif_country'      => $country,
        ],
    ]);
    if (is_wp_error($post_id)) wp_send_json_error(['message'=>'Error al guardar el hilo.']);

    set_post_thumbnail($post_id, $image_result['attachment_id']);

    // Categorías
    if (!empty($cat_ids)) {
        wp_set_object_terms($post_id, $cat_ids, 'aif_category');
    }
    // Tags (string separado por comas)
    if (!empty($tags_raw)) {
        $tags = array_map('trim', explode(',', $tags_raw));
        $tags = array_filter($tags);
        wp_set_object_terms($post_id, $tags, 'aif_tag');
    }

    update_post_meta($post_id, '_aif_author_ip', aif_get_client_ip());
    aif_notify_admin_new_thread($post_id, $title, $author);
    wp_send_json_success(['message'=>'Tu hilo fue enviado y está pendiente de moderación.']);
}

add_action( 'wp_ajax_nopriv_aif_submit_reply', 'aif_submit_reply' );
add_action( 'wp_ajax_aif_submit_reply',        'aif_submit_reply' );
function aif_submit_reply() {
    check_ajax_referer('aif_nonce','nonce');
    if (function_exists('aif_is_ip_banned') && aif_is_ip_banned()) wp_send_json_error(['message'=>'Tu acceso a este foro ha sido restringido.']);
    $thread_id = intval($_POST['thread_id'] ?? 0);
    $parent_id = intval($_POST['parent_id'] ?? 0);
    $content   = wp_kses_post($_POST['aif_content'] ?? '');
    $author    = sanitize_text_field($_POST['aif_author'] ?? 'Anónimo');
    if (!$thread_id || empty($content)) wp_send_json_error(['message'=>'El contenido es obligatorio.']);
    $thread = get_post($thread_id);
    if (!$thread || $thread->post_type !== 'aif_thread' || $thread->post_status !== 'publish')
        wp_send_json_error(['message'=>'Hilo no válido.']);

    $image_data = []; $video_url = '';
    if (!empty($_FILES['aif_image']['name'])) {
        $r = aif_handle_media_upload($_FILES['aif_image']);
        if (!is_wp_error($r)) $image_data = $r;
    }
    if (!empty($_POST['aif_video_url'])) $video_url = esc_url_raw($_POST['aif_video_url']);

    $reply_id = wp_insert_post([
        'post_content' => $content, 'post_status' => 'pending',
        'post_type'    => 'aif_reply', 'post_author' => 0, 'post_parent' => $thread_id,
        'meta_input'   => [
            '_aif_anon_author'  => $author ?: 'Anónimo',
            '_aif_thread_id'    => $thread_id,
            '_aif_parent_reply' => $parent_id,
            '_aif_image_id'     => $image_data['attachment_id'] ?? 0,
            '_aif_image_url'    => $image_data['url'] ?? '',
            '_aif_video_url'    => $video_url,
        ],
    ]);
    if (is_wp_error($reply_id)) wp_send_json_error(['message'=>'Error al guardar la respuesta.']);
    update_post_meta($reply_id, '_aif_author_ip', aif_get_client_ip());
    aif_notify_admin_new_reply($reply_id, $thread_id, $author);
    wp_send_json_success(['message'=>'Tu respuesta está pendiente de moderación.']);
}

function aif_handle_media_upload( $file ) {
    $allowed_types = ['image/jpeg','image/png','image/gif','image/webp','video/mp4'];
    $max_size_mb   = (int)get_option('aif_max_image_size', 5);
    $max_size      = $max_size_mb * 1024 * 1024;
    $size_limit    = 50 * 1024 * 1024;

    if (!in_array($file['type'], $allowed_types))
        return new WP_Error('invalid_type','Solo se permiten imágenes (JPG, PNG, GIF, WebP) o video MP4.');
    if ($file['size'] > $size_limit)
        return new WP_Error('too_large','El archivo supera 50MB. Súbelo a Google Drive, Dropbox o Gofile y pega el enlace externo.');

    if (!function_exists('wp_handle_upload')) require_once ABSPATH.'wp-admin/includes/file.php';
    if (!function_exists('wp_generate_attachment_metadata')) require_once ABSPATH.'wp-admin/includes/image.php';
    if (!function_exists('media_handle_upload')) require_once ABSPATH.'wp-admin/includes/media.php';

    $uploaded = wp_handle_upload($file, ['test_form'=>false]);
    if (isset($uploaded['error'])) return new WP_Error('upload_error',$uploaded['error']);

    $attachment_id = wp_insert_attachment([
        'guid'=>$uploaded['url'],'post_mime_type'=>$uploaded['type'],
        'post_title'=>sanitize_file_name($file['name']),'post_status'=>'inherit',
    ], $uploaded['file']);
    wp_update_attachment_metadata($attachment_id, wp_generate_attachment_metadata($attachment_id,$uploaded['file']));
    return ['attachment_id'=>$attachment_id,'url'=>$uploaded['url'],'type'=>$file['type']];
}

add_action('transition_post_status','aif_on_reply_published',10,3);
function aif_on_reply_published($new_status,$old_status,$post) {
    if ($post->post_type!=='aif_reply'||$new_status!=='publish') return;
    $thread_id = (int)get_post_meta($post->ID,'_aif_thread_id',true) ?: $post->post_parent;
    if (!$thread_id) return;
    update_post_meta($thread_id,'_aif_last_reply',time());
    $count = (int)get_post_meta($thread_id,'_aif_reply_count',true);
    update_post_meta($thread_id,'_aif_reply_count',$count+1);
    aif_update_thread_media_count($thread_id);
}

// Recalcular _aif_last_reply y _aif_reply_count al eliminar/rechazar una respuesta
add_action('wp_trash_post', 'aif_on_reply_trashed');
function aif_on_reply_trashed($post_id) {
    $post = get_post($post_id);
    if (!$post || $post->post_type !== 'aif_reply') return;
    $thread_id = (int)get_post_meta($post_id,'_aif_thread_id',true) ?: $post->post_parent;
    if (!$thread_id) return;

    // Respuestas publicadas que quedan tras el borrado (excluir la que se está borrando)
    $remaining = get_posts([
        'post_type'      => 'aif_reply',
        'post_status'    => 'publish',
        'post_parent'    => $thread_id,
        'posts_per_page' => 1,
        'orderby'        => 'date',
        'order'          => 'DESC',
        'exclude'        => [$post_id],
    ]);

    if ($remaining) {
        // Última respuesta que queda
        update_post_meta($thread_id,'_aif_last_reply', get_post_time('U', true, $remaining[0]));
    } else {
        // No quedan respuestas: usar la fecha del hilo mismo
        $thread = get_post($thread_id);
        update_post_meta($thread_id,'_aif_last_reply', get_post_time('U', true, $thread));
    }

    // Recalcular reply_count
    $count = get_posts([
        'post_type'      => 'aif_reply',
        'post_status'    => 'publish',
        'post_parent'    => $thread_id,
        'posts_per_page' => -1,
        'exclude'        => [$post_id],
        'fields'         => 'ids',
    ]);
    update_post_meta($thread_id,'_aif_reply_count', count($count));
    aif_update_thread_media_count($thread_id);
}


// Recalcular al restaurar una respuesta de la papelera
add_action('untrashed_post', 'aif_on_reply_untrashed');
function aif_on_reply_untrashed($post_id) {
    $post = get_post($post_id);
    if (!$post || $post->post_type !== 'aif_reply') return;
    $thread_id = (int)get_post_meta($post_id,'_aif_thread_id',true) ?: $post->post_parent;
    if (!$thread_id) return;

    $all = get_posts([
        'post_type'      => 'aif_reply',
        'post_status'    => 'publish',
        'post_parent'    => $thread_id,
        'posts_per_page' => 1,
        'orderby'        => 'date',
        'order'          => 'DESC',
    ]);
    if ($all) {
        update_post_meta($thread_id,'_aif_last_reply', get_post_time('U', true, $all[0]));
    }
    $count = get_posts([
        'post_type'      => 'aif_reply',
        'post_status'    => 'publish',
        'post_parent'    => $thread_id,
        'posts_per_page' => -1,
        'fields'         => 'ids',
    ]);
    update_post_meta($thread_id,'_aif_reply_count', count($count));
    aif_update_thread_media_count($thread_id);
}

add_action('wp_ajax_nopriv_aif_get_terms','aif_ajax_get_terms');
add_action('wp_ajax_aif_get_terms',       'aif_ajax_get_terms');
function aif_ajax_get_terms() {
    check_ajax_referer('aif_nonce','nonce');
    $cats = get_terms(['taxonomy'=>'aif_category','hide_empty'=>true,'orderby'=>'name']);
    $tags = get_terms(['taxonomy'=>'aif_tag','hide_empty'=>true,'orderby'=>'count','order'=>'DESC','number'=>30]);
    $cats_out = is_wp_error($cats) ? [] : array_map(fn($t)=>['id'=>$t->term_id,'name'=>$t->name,'slug'=>$t->slug,'count'=>$t->count],$cats);
    $tags_out = is_wp_error($tags) ? [] : array_map(fn($t)=>['id'=>$t->term_id,'name'=>$t->name,'slug'=>$t->slug,'count'=>$t->count],$tags);
    wp_send_json_success(['categories'=>$cats_out,'tags'=>$tags_out]);
}