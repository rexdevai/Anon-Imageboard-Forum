<?php
if (!defined('ABSPATH')) exit;

// Use base URL passed from board.php, fallback to forum page
if (!function_exists('aif_term_url')) :
function aif_term_url($key, $slug) {
    $base    = $GLOBALS['_aif_base_url'] ?? trailingslashit(aif_get_board_url());
    $orderby = $GLOBALS['_aif_orderby']  ?? '';
    $params  = array_filter(['aif_order' => $orderby, $key => $slug]);
    return $base . ($params ? '?' . http_build_query($params) : '');
}
endif;
?>
<article class="aif-thread-card" data-thread="<?php echo esc_attr($tid); ?>">
    <a href="<?php echo esc_url(get_permalink($tid)); ?>" class="aif-card-image-link">
        <?php if ($img_url): ?>
        <div class="aif-card-image aif-nsfw-wrap">
            <img src="<?php echo esc_url($img_url); ?>" alt="<?php echo esc_attr(get_the_title($tid)); ?>" loading="lazy" class="aif-nsfw-img">
            <div class="aif-card-overlay"><span class="aif-view-label">Ver hilo →</span></div>
        </div>
        <?php else: ?>
        <div class="aif-card-image aif-card-image--empty"><span>Sin imagen</span></div>
        <?php endif; ?>
    </a>
    <div class="aif-card-body">
        <div class="aif-card-meta">
            <span class="aif-post-num"><?php echo aif_post_number($tid); ?></span>
            <span class="aif-author-tag"><?php echo esc_html($anon); ?></span>
            <span class="aif-card-time"><?php echo aif_time_ago($last_ts ?: get_post_timestamp($tid)); ?></span>
        </div>
        <?php
        $card_country = get_post_meta($tid, '_aif_country', true);
        if ($card_country && function_exists('aif_country_flag')):
            $card_flag = aif_country_flag($card_country);
            $card_cname = aif_country_name($card_country);
            $card_curl  = aif_term_url('aif_country', $card_country);
        ?>
        <div class="aif-card-country">
            <a href="<?php echo esc_url($card_curl); ?>" class="aif-country-pill" title="Filtrar por <?php echo esc_attr($card_cname); ?>">
                <span class="aif-country-flag"><?php echo $card_flag; ?></span>
                <span class="aif-country-name"><?php echo esc_html($card_cname); ?></span>
            </a>
        </div>
        <?php endif; ?>
        <div class="aif-card-rating">
            <?php for ($s=1;$s<=5;$s++): $sc=$avg>=$s?'filled':($avg>=$s-0.5?'half':'empty'); ?>
            <span class="aif-star-sm aif-star-sm--<?php echo $sc; ?>">★</span>
            <?php endfor; ?>
            <span class="aif-rating-count-sm"><?php echo $rcount>0?number_format($avg,1).' ('.$rcount.')':'—'; ?></span>
        </div>
        <?php if (!empty($thread_cats) && !is_wp_error($thread_cats)): ?>
        <div class="aif-card-cats">
            <?php foreach ($thread_cats as $tc): ?>
            <a href="<?php echo esc_url(aif_term_url('aif_cat', $tc->slug)); ?>" style="display:inline-block;padding:3px 12px;border:1px solid var(--aif-accent,#7c6af7);border-radius:20px;font-family:monospace;font-size:.73rem;color:var(--aif-accent,#7c6af7);text-decoration:none;font-weight:600;background:rgba(124,106,247,.1);"><?php echo esc_html($tc->name); ?></a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <h2 class="aif-card-title"><a href="<?php echo esc_url(get_permalink($tid)); ?>"><?php echo esc_html(get_the_title($tid)); ?></a></h2>
        <p class="aif-card-excerpt"><?php echo esc_html($excerpt); ?></p>
        <?php if (!empty($thread_tags) && !is_wp_error($thread_tags)): ?>
        <div class="aif-card-tags">
            <?php foreach (array_slice($thread_tags,0,5) as $tt): ?>
            <a href="<?php echo esc_url(aif_term_url('aif_tag', $tt->slug)); ?>" class="aif-tag-pill-sm">#<?php echo esc_html($tt->name); ?></a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="aif-card-stats">
            <span class="aif-stat"><span class="aif-stat-icon">💬</span><?php echo $replies; ?></span>
            <span class="aif-stat"><span class="aif-stat-icon">🖼</span><?php echo $media; ?></span>
            <?php if (!empty($link_data['internal'])): ?><span class="aif-stat"><span class="aif-stat-icon">🔗</span><?php echo $link_data['internal']; ?></span><?php endif; ?>
            <a href="<?php echo esc_url(get_permalink($tid)); ?>" class="aif-card-link">Entrar →</a>
        </div>
    </div>
</article>
