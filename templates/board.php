<?php
if ( ! defined( 'ABSPATH' ) ) exit;

$per_page   = intval( $atts['per_page'] ?? 20 );
$paged      = max( 1, intval( $_GET['paged'] ?? 1 ) );
$orderby    = sanitize_key( $_GET['aif_order'] ?? 'activity' );
$filter_cat = sanitize_key( $_GET['aif_cat']   ?? '' );
$filter_tag = sanitize_key( $_GET['aif_tag']   ?? '' );

$filter_country = sanitize_key( $_GET['aif_country'] ?? '' );
$filters = [];
if ( $filter_cat )     $filters['category'] = $filter_cat;
if ( $filter_tag )     $filters['tag']      = $filter_tag;
if ( $filter_country ) $filters['country']  = $filter_country;

$query       = aif_get_threads( $per_page, $paged, $orderby, $filters );
$forum_title = get_option( 'aif_forum_title', get_bloginfo('name') . ' — Foro' );
$forum_desc  = get_option( 'aif_forum_description', '' );
$all_cats    = aif_get_all_categories();
$all_tags    = aif_get_all_tags();

// Base URL for filter links — always the forum page, never homepage
$base = trailingslashit( get_permalink( get_option('aif_forum_page_id') ) ?: get_permalink() );

// Build a filter URL keeping existing params, overriding one
function aif_furl( $base, $key, $val, $extras = [] ) {
    $params = array_filter( array_merge(
        [ 'aif_order' => sanitize_key($_GET['aif_order'] ?? ''),
          'aif_cat'   => sanitize_key($_GET['aif_cat']   ?? ''),
          'aif_tag'   => sanitize_key($_GET['aif_tag']   ?? '') ],
        $extras,
        [ $key => $val ]
    ), fn($v) => $v !== '' );
    return $base . ( $params ? '?' . http_build_query($params) : '' );
}
?>

<div class="aif-board" id="aif-board">

    <div class="aif-board-header">
        <div class="aif-board-header-inner">
            <div class="aif-board-header-text">
                <h1 class="aif-board-title"><?php echo esc_html($forum_title); ?></h1>
                <?php if ($forum_desc): ?><p class="aif-board-desc"><?php echo esc_html($forum_desc); ?></p><?php endif; ?>
            </div>
            <div class="aif-board-controls">
                <div class="aif-filter-bar">
                    <span class="aif-filter-label">Ordenar:</span>
                    <a href="<?php echo esc_url(aif_furl($base,'aif_order','activity')); ?>"
                       class="aif-filter-btn<?php echo ($orderby==='activity'||$orderby==='')?' active':''; ?>">⏱ Recientes</a>
                    <a href="<?php echo esc_url(aif_furl($base,'aif_order','rating')); ?>"
                       class="aif-filter-btn<?php echo $orderby==='rating'?' active':''; ?>">⭐ Rating</a>
                </div>
                <button class="aif-btn aif-btn-new" id="aif-toggle-form">+ Nuevo Hilo</button>
            </div>
        </div>

        <!-- Category pills -->
        <?php if (!empty($all_cats) && !is_wp_error($all_cats)): ?>
        <div class="aif-cat-bar">
            <?php
            $s_active = 'display:inline-block;padding:5px 16px;border:1px solid var(--aif-accent,#7c6af7);border-radius:20px;font-family:monospace;font-size:.78rem;color:#fff;text-decoration:none;background:var(--aif-accent,#7c6af7);font-weight:600;white-space:nowrap;';
            $s_normal = 'display:inline-block;padding:5px 16px;border:1px solid var(--aif-accent,#7c6af7);border-radius:20px;font-family:monospace;font-size:.78rem;color:var(--aif-accent,#7c6af7);text-decoration:none;background:rgba(124,106,247,.08);white-space:nowrap;cursor:pointer;';
            ?>
            <a href="<?php echo esc_url(aif_furl($base,'aif_cat','')); ?>"
               style="<?php echo !$filter_cat ? $s_active : $s_normal; ?>">Todas</a>
            <?php foreach ($all_cats as $cat): ?>
            <a href="<?php echo esc_url(aif_furl($base,'aif_cat',$cat->slug,['aif_tag'=>''])); ?>"
               style="<?php echo $filter_cat===$cat->slug ? $s_active : $s_normal; ?>">
                <?php echo esc_html($cat->name); ?>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- Active filter badge -->
        <?php if ($filter_cat || $filter_tag): ?>
        <div class="aif-active-filters" style="margin-top:10px;">
            <?php if ($filter_cat):
                $t = get_term_by('slug',$filter_cat,'aif_category');
                if($t): ?><span class="aif-filter-active-tag">📂 <?php echo esc_html($t->name); ?></span><?php endif; endif; ?>
            <?php if ($filter_country):
            $ctry = aif_countries()[$filter_country] ?? null;
            if($ctry): ?><span class="aif-filter-active-tag"><?php echo $ctry['flag'].' '.$ctry['name']; ?></span><?php endif; endif; ?>
        <?php if ($filter_tag):
                $t = get_term_by('slug',$filter_tag,'aif_tag');
                if($t): ?><span class="aif-filter-active-tag">🏷 #<?php echo esc_html($t->name); ?></span><?php endif; endif; ?>
            <span class="aif-filter-count"><?php echo $query->found_posts; ?> resultado<?php echo $query->found_posts!==1?'s':''; ?></span>
            <a href="<?php echo esc_url($base.($orderby&&$orderby!=='activity'?'?aif_order='.$orderby:'')); ?>"
               class="aif-btn aif-btn-xs aif-btn-cancel" style="margin-left:auto;">✕ Limpiar</a>
        </div>
        <?php endif; ?>
    </div>

    <!-- NEW THREAD FORM -->
    <div class="aif-new-thread-form" id="aif-new-thread-form" style="display:none;">
        <div class="aif-form-inner">
            <h2 class="aif-form-title">Crear nuevo hilo</h2>
            <form id="aif-thread-form" enctype="multipart/form-data">
                <?php wp_nonce_field('aif_nonce','aif_nonce_field'); ?>
                <div class="aif-form-row">
                    <label>Tu nombre <span class="aif-optional">(opcional)</span></label>
                    <input type="text" name="aif_author" placeholder="Anónimo" maxlength="50">
                </div>
                <div class="aif-form-row">
                    <label>Título del hilo <span class="aif-required">*</span></label>
                    <input type="text" name="aif_title" placeholder="Escribe el título..." maxlength="150" required>
                </div>
                <div class="aif-form-row">
                    <label>Contenido <span class="aif-required">*</span></label>
                    <textarea name="aif_content" rows="5" placeholder="Escribe tu mensaje..." required></textarea>
                </div>
                <div class="aif-form-row aif-image-row">
                    <label>Imagen <span class="aif-required">*</span>
                        <span class="aif-hint">JPG, PNG, GIF, WebP — máx. <?php echo get_option('aif_max_image_size',5); ?>MB</span>
                    </label>
                    <div class="aif-image-drop" id="aif-image-drop">
                        <input type="file" id="aif-image" name="aif_image" accept="image/jpeg,image/png,image/gif,image/webp" required>
                        <div class="aif-image-placeholder" id="aif-image-placeholder">
                            <span class="aif-upload-icon">📁</span>
                            <span>Arrastra una imagen o <u>haz clic aquí</u></span>
                        </div>
                        <div class="aif-image-preview" id="aif-image-preview" style="display:none;">
                            <img id="aif-preview-img" src="" alt="Preview">
                            <button type="button" class="aif-remove-img" id="aif-remove-img">✕</button>
                        </div>
                    </div>
                </div>
                <div class="aif-form-row">
                    <label>Video externo <span class="aif-optional">(Drive, Dropbox, Gofile, MP4 directo)</span></label>
                    <input type="url" name="aif_video_url" placeholder="https://...">
                </div>
                <?php if (!empty($all_cats) && !is_wp_error($all_cats)): ?>
                <div class="aif-form-row">
                    <label>Categoría <span class="aif-optional">(opcional)</span></label>
                    <div class="aif-checkbox-group">
                        <?php foreach ($all_cats as $cat): ?>
                        <label class="aif-checkbox-label">
                            <input type="checkbox" name="aif_categories[]" value="<?php echo $cat->term_id; ?>">
                            <?php echo esc_html($cat->name); ?>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                <div class="aif-form-row">
                    <label>Etiquetas <span class="aif-optional">(separadas por coma)</span></label>
                    <input type="text" name="aif_tags_input" placeholder="ej: anime, cosplay..." maxlength="200">
                </div>
                <div class="aif-form-row">
                    <label>🌍 Nacionalidad <span class="aif-optional">(opcional)</span></label>
                    <div class="aif-country-wrap" id="aif-country-wrap">
                        <button type="button" id="aif-country-trigger" onclick="aifToggleCountry(this)"
                                style="display:flex;align-items:center;gap:8px;width:100%;box-sizing:border-box;
                                       background:var(--aif-bg3,#2b2b35);border:1px solid var(--aif-border,#3a3a4a);
                                       border-radius:6px;padding:9px 12px;cursor:pointer;
                                       font-family:sans-serif;font-size:.9rem;
                                       color:var(--aif-text,#d4d4d8);text-align:left;
                                       transition:border-color .15s;">
                            <span class="aif-ct-flag" id="aif-ct-flag">🌍</span>
                            <span class="aif-ct-name" id="aif-ct-name">Seleccionar país</span>
                            <span class="aif-ct-arrow">▾</span>
                        </button>
                        <input type="hidden" name="aif_country" id="aif-country-input" value="">
                        <div class="aif-country-dropdown" id="aif-country-dropdown" style="display:none;position:fixed;z-index:99999;background:var(--aif-bg2,#22222a);border:1px solid var(--aif-accent,#7c6af7);border-radius:6px;box-shadow:0 8px 32px rgba(0,0,0,.7);width:280px;">
                            <input type="text" id="aif-country-search"
                                   placeholder="Buscar país..."
                                   oninput="(function(inp){var q=inp.value.toLowerCase();document.querySelectorAll('#aif-country-list .aif-co').forEach(function(o){o.style.display=(!q||o.dataset.name.toLowerCase().indexOf(q)!==-1)?'':'none';});})(this)"
                                   style="width:100%;box-sizing:border-box;background:var(--aif-bg3,#2b2b35);border:none;border-bottom:1px solid var(--aif-border,#3a3a4a);color:var(--aif-text,#d4d4d8);padding:8px 12px;font-size:.87rem;outline:none;">
                            <div id="aif-country-list" style="max-height:200px;overflow-y:auto;">
                                <div class="aif-co" data-code="" data-flag="🌍" data-name="Sin especificar"
                                     onclick="aifPickCountry(this)"
                                     style="padding:8px 14px;cursor:pointer;font-size:.88rem;color:var(--aif-text,#d4d4d8);">🌍 Sin especificar</div>
                                <?php foreach (aif_countries() as $code => $ctry): ?>
                                <div class="aif-co" data-code="<?php echo esc_attr($code); ?>" data-flag="<?php echo $ctry['flag']; ?>" data-name="<?php echo esc_attr($ctry['name']); ?>"
                                     onclick="aifPickCountry(this)"
                                     style="padding:8px 14px;cursor:pointer;font-size:.88rem;color:var(--aif-text,#d4d4d8);">
                                    <?php echo $ctry['flag']; ?> <?php echo esc_html($ctry['name']); ?>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <script>
                    function aifPosDrop(){
                        var btn=document.getElementById('aif-country-trigger');
                        var drop=document.getElementById('aif-country-dropdown');
                        if(!btn||!drop||drop.style.display==='none') return;
                        var r=btn.getBoundingClientRect();
                        drop.style.top=(r.bottom+2)+'px';
                        drop.style.left=r.left+'px';
                        drop.style.width=r.width+'px';
                    }
                    function aifToggleCountry(btn){
                        var drop=document.getElementById('aif-country-dropdown');
                        var open=drop.style.display!=='none';
                        if(open){ drop.style.display='none'; btn.style.borderColor=''; return; }
                        drop.style.display='block';
                        drop.style.position='fixed';
                        drop.style.zIndex='99999';
                        btn.style.borderColor='var(--aif-accent,#7c6af7)';
                        aifPosDrop();
                        setTimeout(function(){var s=document.getElementById('aif-country-search');if(s)s.focus();},30);
                    }
                    function aifPickCountry(el){
                        document.getElementById('aif-country-input').value = el.dataset.code||'';
                        document.getElementById('aif-ct-flag').textContent  = el.dataset.flag||'🌍';
                        document.getElementById('aif-ct-name').textContent  = el.dataset.name||'Seleccionar país';
                        document.getElementById('aif-ct-name').style.color  = 'var(--aif-text,#d4d4d8)';
                        var btn=document.getElementById('aif-country-trigger');
                        if(btn) btn.style.borderColor='var(--aif-accent,#7c6af7)';
                        document.getElementById('aif-country-dropdown').style.display = 'none';
                        document.getElementById('aif-country-search').value = '';
                        document.querySelectorAll('#aif-country-list .aif-co').forEach(function(o){o.style.display='';});
                    }
                    // Reposition on scroll so dropdown follows the button
                    window.addEventListener('scroll', aifPosDrop, true);
                    document.addEventListener('click',function(e){
                        if(!e.target.closest('#aif-country-wrap')&&!e.target.closest('#aif-country-dropdown')){
                            var d=document.getElementById('aif-country-dropdown');
                            var btn=document.getElementById('aif-country-trigger');
                            if(d) d.style.display='none';
                            if(btn) btn.style.borderColor='';
                        }
                    });
                    </script>
                </div>
                <div class="aif-form-actions">
                    <button type="submit" class="aif-btn aif-btn-submit" id="aif-submit-thread">Enviar hilo</button>
                    <button type="button" class="aif-btn aif-btn-cancel" id="aif-cancel-thread">Cancelar</button>
                </div>
                <div class="aif-form-notice" id="aif-thread-notice" style="display:none;"></div>
            </form>
        </div>
    </div>

    <!-- GRID -->
    <div class="aif-threads-grid" id="aif-threads-grid">
        <?php if ($query->have_posts()): while ($query->have_posts()): $query->the_post();
            $tid         = get_the_ID();
            $img_url     = get_post_meta($tid,'_aif_image_url',true);
            $anon        = get_post_meta($tid,'_aif_anon_author',true) ?: 'Anónimo';
            $replies     = (int)get_post_meta($tid,'_aif_reply_count',true);
            $media       = (int)get_post_meta($tid,'_aif_media_count',true);
            $last_ts     = get_post_meta($tid,'_aif_last_reply',true);
            $avg         = (float)get_post_meta($tid,'_aif_rating_avg',true);
            $rcount      = (int)get_post_meta($tid,'_aif_rating_count',true);
            $excerpt     = wp_trim_words(get_the_content(),18,'...');
            $link_data   = aif_count_thread_links($tid);
            $thread_cats = get_the_terms($tid,'aif_category');
            $thread_tags = get_the_terms($tid,'aif_tag');
            // Pass base URL to card for building filter links
            $GLOBALS['_aif_base_url'] = $base;
            $GLOBALS['_aif_orderby']  = $orderby;
            include __DIR__ . '/card.php';
        endwhile; wp_reset_postdata(); else: ?>
        <div class="aif-empty-board">
            <p><?php echo ($filter_cat||$filter_tag) ? 'No hay hilos con ese filtro.' : 'Aún no hay hilos publicados.'; ?></p>
        </div>
        <?php endif; ?>
    </div>

    <?php if ($query->max_num_pages > 1): ?>
    <div class="aif-pagination">
        <?php
        $pg_args = array_filter(['aif_order'=>$orderby,'aif_cat'=>$filter_cat,'aif_tag'=>$filter_tag]);
        echo paginate_links([
            'total'   => $query->max_num_pages,
            'current' => $paged,
            'base'    => $base . '%_%',
            'format'  => '?' . http_build_query($pg_args) . '&paged=%#%',
        ]);
        ?>
    </div>
    <?php endif; ?>

</div>
