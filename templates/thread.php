<?php
if ( ! defined( 'ABSPATH' ) ) exit;

$thread = get_post($thread_id);
if (!$thread || $thread->post_status !== 'publish') return;

$img_url      = get_post_meta($thread_id, '_aif_image_url', true);
$video_url    = get_post_meta($thread_id, '_aif_video_url', true);
$anon         = get_post_meta($thread_id, '_aif_anon_author', true) ?: 'Anónimo';
$thread_country = get_post_meta($thread_id, '_aif_country', true);
$replies_data = aif_get_replies($thread_id);
$direct       = $replies_data['direct'];
$children     = $replies_data['children'];
$media_list   = aif_get_thread_media_list($thread_id);
$link_data    = aif_count_thread_links($thread_id);
$board_url    = aif_get_board_url();

// Is GIF?
function aif_is_gif($url) { return preg_match('/\.gif(\?.*)?$/i', $url); }
function aif_is_video($url) { return preg_match('/\.(mp4|webm|ogg)(\?.*)?$/i', $url); }

function aif_render_media($url, $css_class = 'aif-op-image') {
    if (!$url) return '';
    $is_gif   = aif_is_gif($url);
    $is_video = aif_is_video($url);
    ob_start();
    if ($is_video) { ?>
        <div class="<?php echo esc_attr($css_class); ?> aif-media-video">
            <video controls preload="metadata" class="aif-responsive-media">
                <source src="<?php echo esc_url($url); ?>" type="video/mp4">
                Tu navegador no soporta video.
            </video>
        </div>
    <?php } elseif ($url) { ?>
        <div class="<?php echo esc_attr($css_class); ?>">
            <img src="<?php echo esc_url($url); ?>"
                 alt="Imagen"
                 class="aif-responsive-img aif-nsfw-img<?php echo $is_gif?' aif-is-gif':''; ?>"
                 data-full="<?php echo esc_url($url); ?>"
                 loading="lazy">
        </div>
    <?php }
    return ob_get_clean();
}
?>

<div class="aif-thread-wrap" id="aif-thread-wrap">

    <nav class="aif-breadcrumb">
        <a href="<?php echo esc_url($board_url); ?>">← Volver al tablero</a>
    </nav>

    <!-- ORIGINAL POST -->
    <article class="aif-op" id="post-<?php echo $thread_id; ?>">

        <!-- Barra de info/stats del hilo -->
        <div class="aif-thread-topbar">
            <div class="aif-thread-stats">
                <span class="aif-stat"><span class="aif-stat-icon">💬</span><?php echo count($direct); ?> resp.</span>
                <span class="aif-stat"><span class="aif-stat-icon">🖼</span><?php echo count($media_list); ?> media</span>
                <?php if ($link_data['internal'] > 0): ?>
                <span class="aif-stat"><span class="aif-stat-icon">🔗</span><?php echo $link_data['internal']; ?> links</span>
                <?php endif; ?>
            </div>
            <?php if (!empty($media_list)): ?>
            <button class="aif-btn aif-btn-sm aif-dl-media-btn" id="aif-dl-media"
                    data-thread="<?php echo $thread_id; ?>"
                    data-nonce="<?php echo wp_create_nonce('aif_nonce'); ?>">
                ⬇ Descargar multimedia (<?php echo count($media_list); ?>)
            </button>
            <?php endif; ?>
        </div>

        <div class="aif-post-meta">
            <span class="aif-post-num"><?php echo aif_post_number($thread_id); ?></span>
            <strong class="aif-author-tag aif-op-tag"><?php echo esc_html($anon); ?></strong>
            <span class="aif-author-role">OP</span>
            <?php if ($thread_country && function_exists('aif_country_flag')): ?>
            <span class="aif-country-pill aif-country-pill--inline" title="<?php echo esc_attr(aif_country_name($thread_country)); ?>">
                <?php echo aif_country_flag($thread_country); ?> <?php echo esc_html(aif_country_name($thread_country)); ?>
            </span>
            <?php endif; ?>
            <time><?php echo get_the_date('d/m/Y H:i', $thread); ?></time>
        </div>

        <!-- Rating interactivo -->
        <div class="aif-op-rating-wrap">
            <span class="aif-rating-label-text">Calificar:</span>
            <?php echo aif_render_stars($thread_id, true); ?>
        </div>

        <div class="aif-post-body">
            <?php if ($img_url) echo aif_render_media($img_url, 'aif-op-image'); ?>
            <?php if ($video_url) echo aif_render_media($video_url, 'aif-op-image aif-video-wrap'); ?>
            <div class="aif-op-content">
                <h1 class="aif-op-title"><?php echo esc_html($thread->post_title); ?></h1>
                <div class="aif-post-text"><?php echo wpautop(wp_kses_post($thread->post_content)); ?></div>
            </div>
        </div>
    </article>

    <!-- Reply header -->
    <div class="aif-reply-header">
        <span><?php echo count($direct); ?> respuesta<?php echo count($direct)!==1?'s':''; ?></span>
        <button class="aif-btn aif-btn-sm" id="aif-toggle-reply-form">Responder al hilo</button>
    </div>

    <div class="aif-reply-form-wrap" id="aif-reply-form-wrap" data-thread="<?php echo $thread_id; ?>" data-parent="0" style="display:none;">
        <?php include __DIR__ . '/reply-form.php'; ?>
    </div>

    <!-- REPLIES -->
    <div class="aif-replies" id="aif-replies">
        <?php foreach ($direct as $reply):
            $rid         = $reply->ID;
            $r_author    = get_post_meta($rid, '_aif_anon_author', true) ?: 'Anónimo';
            $r_img       = get_post_meta($rid, '_aif_image_url', true);
            $r_video     = get_post_meta($rid, '_aif_video_url', true);
            $sub_replies = $children[$rid] ?? [];
        ?>
        <div class="aif-reply" id="reply-<?php echo $rid; ?>">
            <div class="aif-post-meta">
                <span class="aif-post-num"><?php echo aif_post_number($rid); ?></span>
                <strong class="aif-author-tag"><?php echo esc_html($r_author); ?></strong>
                <time><?php echo get_the_date('d/m/Y H:i', $reply); ?></time>
                <button class="aif-quote-btn" data-reply="<?php echo $rid; ?>" data-author="<?php echo esc_attr($r_author); ?>">Citar</button>
            </div>
            <div class="aif-post-body">
                <?php if ($r_img)   echo aif_render_media($r_img,   'aif-reply-image'); ?>
                <?php if ($r_video) echo aif_render_media($r_video, 'aif-reply-image aif-video-wrap'); ?>
                <div class="aif-post-text"><?php echo wpautop(wp_kses_post($reply->post_content)); ?></div>
            </div>
            <div class="aif-reply-actions">
                <button class="aif-sub-reply-btn aif-btn aif-btn-xs" data-parent="<?php echo $rid; ?>" data-thread="<?php echo $thread_id; ?>">
                    ↩ Responder a este
                </button>
            </div>
            <div class="aif-sub-reply-form-wrap" id="sub-form-<?php echo $rid; ?>" style="display:none;" data-thread="<?php echo $thread_id; ?>" data-parent="<?php echo $rid; ?>">
                <?php include __DIR__ . '/reply-form.php'; ?>
            </div>
            <?php if ($sub_replies): ?>
            <div class="aif-nested-replies">
                <?php foreach ($sub_replies as $sr):
                    $sr_author = get_post_meta($sr->ID, '_aif_anon_author', true) ?: 'Anónimo';
                    $sr_img    = get_post_meta($sr->ID, '_aif_image_url', true);
                    $sr_video  = get_post_meta($sr->ID, '_aif_video_url', true);
                ?>
                <div class="aif-reply aif-reply--nested" id="reply-<?php echo $sr->ID; ?>">
                    <div class="aif-post-meta">
                        <span class="aif-post-num"><?php echo aif_post_number($sr->ID); ?></span>
                        <strong class="aif-author-tag"><?php echo esc_html($sr_author); ?></strong>
                        <time><?php echo get_the_date('d/m/Y H:i', $sr); ?></time>
                        <span class="aif-replying-to">↩ <?php echo aif_post_number($rid); ?></span>
                    </div>
                    <div class="aif-post-body">
                        <?php if ($sr_img)   echo aif_render_media($sr_img,   'aif-reply-image'); ?>
                        <?php if ($sr_video) echo aif_render_media($sr_video, 'aif-reply-image aif-video-wrap'); ?>
                        <div class="aif-post-text"><?php echo wpautop(wp_kses_post($sr->post_content)); ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
        <?php if (empty($direct)): ?><div class="aif-no-replies"><p>Sé el primero en responder.</p></div><?php endif; ?>
    </div>

    <div class="aif-bottom-reply">
        <button class="aif-btn" id="aif-toggle-reply-bottom">+ Agregar respuesta</button>
        <div class="aif-reply-form-wrap aif-bottom-form" id="aif-bottom-form" data-thread="<?php echo $thread_id; ?>" data-parent="0" style="display:none;">
            <?php include __DIR__ . '/reply-form.php'; ?>
        </div>
    </div>

    <!-- LIGHTBOX (toggle click) -->
    <div class="aif-lightbox" id="aif-lightbox" style="display:none;">
        <div class="aif-lightbox-bg"></div>
        <div class="aif-lightbox-content">
            <button class="aif-lightbox-close">✕</button>
            <img id="aif-lightbox-img" src="" alt="">
        </div>
    </div>

    <!-- Download modal -->
    <div class="aif-dl-modal" id="aif-dl-modal" style="display:none;">
        <div class="aif-dl-modal-bg"></div>
        <div class="aif-dl-modal-box">
            <div class="aif-dl-modal-header">
                <h3>📦 Multimedia del hilo</h3>
                <button class="aif-dl-modal-close">✕</button>
            </div>
            <div class="aif-dl-modal-body" id="aif-dl-modal-body">Cargando...</div>
        </div>
    </div>

</div>
