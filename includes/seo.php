<?php
/**
 * AIF SEO Module
 * - Meta title y description automáticos para hilos
 * - Open Graph / Twitter Card
 * - Schema.org DiscussionForumPosting
 * - Sitemap XML dedicado para hilos
 * - Canonical URLs
 * - noindex para estados no publicados
 * - Configuración desde admin
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// =============================================
// Inyectar meta tags en el <head>
// =============================================
add_action('wp_head', 'aif_seo_head', 1);
function aif_seo_head() {
    if ( ! is_singular('aif_thread') ) return;

    global $post;
    if ( ! $post || $post->post_status !== 'publish' ) return;

    $thread_id   = $post->ID;
    $site_name   = get_bloginfo('name');
    $title_raw   = get_the_title($thread_id);
    $content_raw = wp_strip_all_tags($post->post_content);
    $excerpt     = wp_trim_words($content_raw, 30, '');
    $img_url     = get_post_meta($thread_id, '_aif_image_url', true);
    $canonical   = get_permalink($thread_id);
    $replies     = (int) get_post_meta($thread_id, '_aif_reply_count', true);
    $date_pub    = get_the_date('c', $thread_id);
    $date_mod    = get_the_modified_date('c', $thread_id);
    $author_anon = get_post_meta($thread_id, '_aif_anon_author', true) ?: 'Anónimo';

    // Custom meta description from meta box, or auto-generated
    $custom_desc = get_post_meta($thread_id, '_aif_seo_desc', true);
    $description = $custom_desc ?: ($excerpt ?: $title_raw);
    $description = esc_attr(wp_strip_all_tags($description));
    $title_tag   = esc_attr($title_raw . ' — ' . $site_name);

    // SEO enabled check
    if ( ! get_option('aif_seo_enabled', 1) ) return;

    // Canonical
    echo '<link rel="canonical" href="' . esc_url($canonical) . '" />' . "\n";

    // Basic meta
    echo '<meta name="description" content="' . $description . '" />' . "\n";
    echo '<meta name="robots" content="index, follow, max-image-preview:large" />' . "\n";

    // Open Graph
    echo '<meta property="og:type"        content="article" />' . "\n";
    echo '<meta property="og:title"       content="' . esc_attr($title_raw) . '" />' . "\n";
    echo '<meta property="og:description" content="' . $description . '" />' . "\n";
    echo '<meta property="og:url"         content="' . esc_url($canonical) . '" />' . "\n";
    echo '<meta property="og:site_name"   content="' . esc_attr($site_name) . '" />' . "\n";
    echo '<meta property="article:published_time" content="' . esc_attr($date_pub) . '" />' . "\n";
    echo '<meta property="article:modified_time"  content="' . esc_attr($date_mod) . '" />' . "\n";
    if ( $img_url ) {
        echo '<meta property="og:image" content="' . esc_url($img_url) . '" />' . "\n";
        echo '<meta property="og:image:width"  content="1200" />' . "\n";
        echo '<meta property="og:image:height" content="630" />' . "\n";
    }

    // Twitter Card
    $tw_card = $img_url ? 'summary_large_image' : 'summary';
    echo '<meta name="twitter:card"        content="' . $tw_card . '" />' . "\n";
    echo '<meta name="twitter:title"       content="' . esc_attr($title_raw) . '" />' . "\n";
    echo '<meta name="twitter:description" content="' . $description . '" />' . "\n";
    if ( $img_url ) {
        echo '<meta name="twitter:image" content="' . esc_url($img_url) . '" />' . "\n";
    }

    // Schema.org DiscussionForumPosting
    $schema = [
        '@context'      => 'https://schema.org',
        '@type'         => 'DiscussionForumPosting',
        'headline'      => $title_raw,
        'description'   => wp_trim_words($content_raw, 50, ''),
        'url'           => $canonical,
        'datePublished' => $date_pub,
        'dateModified'  => $date_mod,
        'author'        => [
            '@type' => 'Person',
            'name'  => $author_anon,
        ],
        'interactionStatistic' => [
            '@type'                => 'InteractionCounter',
            'interactionType'      => 'https://schema.org/ReplyAction',
            'userInteractionCount' => $replies,
        ],
        'isPartOf' => [
            '@type' => 'DiscussionForum',
            'name'  => get_option('aif_forum_title', $site_name . ' Foro'),
            'url'   => aif_get_board_url(),
        ],
    ];
    if ( $img_url ) {
        $schema['image'] = $img_url;
    }
    echo '<script type="application/ld+json">' . wp_json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n";
}

// =============================================
// Modificar el <title> del hilo
// =============================================
add_filter('pre_get_document_title', 'aif_thread_title', 20);
function aif_thread_title($title) {
    if ( ! is_singular('aif_thread') ) return $title;
    if ( ! get_option('aif_seo_enabled', 1) ) return $title;
    global $post;
    if ( ! $post ) return $title;
    $custom_title = get_post_meta($post->ID, '_aif_seo_title', true);
    if ($custom_title) return $custom_title . ' — ' . get_bloginfo('name');
    return get_the_title($post->ID) . ' — ' . get_bloginfo('name');
}

// =============================================
// noindex para taxonomías según configuración
add_action('wp_head', 'aif_noindex_taxonomies', 1);
function aif_noindex_taxonomies() {
    if (is_tax('aif_category') && !get_option('aif_seo_index_cats', 1)) {
        echo '<meta name="robots" content="noindex, follow" />' . "\n";
    }
    if (is_tax('aif_tag') && !get_option('aif_seo_index_tags', 0)) {
        echo '<meta name="robots" content="noindex, follow" />' . "\n";
    }
}

// noindex para páginas de archivo del CPT (evitar duplicados con shortcode)
// =============================================
add_action('wp_head', 'aif_noindex_archive', 1);
function aif_noindex_archive() {
    if ( ! is_post_type_archive('aif_thread') ) return;
    echo '<meta name="robots" content="noindex, follow" />' . "\n";
}

// =============================================
// Meta box SEO en el editor del hilo
// =============================================
add_action('add_meta_boxes', 'aif_seo_meta_box');
function aif_seo_meta_box() {
    if ( ! get_option('aif_seo_enabled', 1) ) return;
    add_meta_box(
        'aif_seo_box',
        '🔍 SEO — Anon Forum',
        'aif_seo_meta_box_html',
        'aif_thread',
        'normal',
        'high'
    );
}
function aif_seo_meta_box_html($post) {
    wp_nonce_field('aif_seo_nonce', 'aif_seo_nonce_field');
    $seo_title = get_post_meta($post->ID, '_aif_seo_title', true);
    $seo_desc  = get_post_meta($post->ID, '_aif_seo_desc',  true);
    $noindex   = get_post_meta($post->ID, '_aif_noindex',   true);
    ?>
    <style>
        .aif-seo-box { padding: 6px 0; }
        .aif-seo-box label { font-weight: 600; display: block; margin-bottom: 4px; }
        .aif-seo-box input, .aif-seo-box textarea { width: 100%; box-sizing: border-box; }
        .aif-seo-box .aif-seo-hint { font-size: 11px; color: #777; margin-top: 3px; }
        .aif-seo-counter { font-size: 11px; color: #777; float: right; }
        .aif-seo-counter.warn { color: #c0392b; font-weight: 600; }
        .aif-seo-row { margin-bottom: 14px; }
        .aif-seo-preview { background: #f9f9f9; border: 1px solid #ddd; border-radius: 4px; padding: 12px; margin-bottom: 14px; }
        .aif-seo-preview .prev-title { color: #1a0dab; font-size: 18px; text-decoration: underline; cursor: pointer; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .aif-seo-preview .prev-url   { color: #006621; font-size: 13px; margin: 2px 0; }
        .aif-seo-preview .prev-desc  { color: #545454; font-size: 13px; line-height: 1.4; }
        .aif-seo-preview .prev-label { font-size: 11px; color: #999; text-transform: uppercase; margin-bottom: 8px; }
    </style>

    <div class="aif-seo-box">
        <!-- Vista previa Google -->
        <div class="aif-seo-preview" id="aif-seo-preview">
            <div class="prev-label">Vista previa en Google</div>
            <div class="prev-title" id="aif-prev-title"><?php echo esc_html($seo_title ?: $post->post_title); ?> — <?php echo esc_html(get_bloginfo('name')); ?></div>
            <div class="prev-url" id="aif-prev-url"><?php echo esc_html(get_permalink($post->ID) ?: get_home_url() . '/.../' . $post->post_name . '/'); ?></div>
            <div class="prev-desc" id="aif-prev-desc"><?php echo esc_html($seo_desc ?: wp_trim_words(wp_strip_all_tags($post->post_content), 25, '...')); ?></div>
        </div>

        <div class="aif-seo-row">
            <label>Título SEO <span class="aif-seo-counter" id="aif-seo-title-count">0 / 60</span></label>
            <input type="text" name="aif_seo_title" id="aif-seo-title" value="<?php echo esc_attr($seo_title); ?>"
                   placeholder="<?php echo esc_attr($post->post_title . ' — ' . get_bloginfo('name')); ?>" maxlength="70">
            <div class="aif-seo-hint">Recomendado: 50–60 caracteres. Si se deja vacío, se usa el título del hilo.</div>
        </div>

        <div class="aif-seo-row">
            <label>Meta descripción <span class="aif-seo-counter" id="aif-seo-desc-count">0 / 160</span></label>
            <textarea name="aif_seo_desc" id="aif-seo-desc" rows="3" maxlength="200"
                      placeholder="Descripción corta para buscadores..."><?php echo esc_textarea($seo_desc); ?></textarea>
            <div class="aif-seo-hint">Recomendado: 120–160 caracteres. Si se deja vacío, se genera desde el contenido.</div>
        </div>

        <div class="aif-seo-row">
            <label>
                <input type="checkbox" name="aif_noindex" value="1" <?php checked($noindex, '1'); ?>>
                No indexar este hilo (noindex, nofollow)
            </label>
            <div class="aif-seo-hint">Activa esto para excluir este hilo de los buscadores.</div>
        </div>
    </div>

    <script>
    (function(){
        var $title    = document.getElementById('aif-seo-title');
        var $desc     = document.getElementById('aif-seo-desc');
        var $cntTitle = document.getElementById('aif-seo-title-count');
        var $cntDesc  = document.getElementById('aif-seo-desc-count');
        var $prevTitle= document.getElementById('aif-prev-title');
        var $prevDesc = document.getElementById('aif-prev-desc');
        var siteName  = '<?php echo esc_js(get_bloginfo('name')); ?>';
        var postTitle = '<?php echo esc_js($post->post_title); ?>';

        function updateTitle(){
            var v = $title.value || (postTitle + ' — ' + siteName);
            var l = $title.value.length;
            $cntTitle.textContent = l + ' / 60';
            $cntTitle.className   = 'aif-seo-counter' + (l > 60 ? ' warn' : '');
            $prevTitle.textContent = v.length > 70 ? v.substring(0,70) + '...' : v;
        }
        function updateDesc(){
            var v = $desc.value;
            var l = v.length;
            $cntDesc.textContent = l + ' / 160';
            $cntDesc.className   = 'aif-seo-counter' + (l > 160 ? ' warn' : '');
            $prevDesc.textContent = v || '<?php echo esc_js(wp_trim_words(wp_strip_all_tags($post->post_content), 25, "...")); ?>';
        }
        $title.addEventListener('input', updateTitle);
        $desc.addEventListener('input',  updateDesc);
        updateTitle(); updateDesc();
    })();
    </script>
    <?php
}

// Guardar meta SEO
add_action('save_post_aif_thread', 'aif_save_seo_meta');
function aif_save_seo_meta($post_id) {
    if ( ! isset($_POST['aif_seo_nonce_field']) || ! wp_verify_nonce($_POST['aif_seo_nonce_field'], 'aif_seo_nonce') ) return;
    if ( defined('DOING_AUTOSAVE') && DOING_AUTOSAVE ) return;
    update_post_meta($post_id, '_aif_seo_title', sanitize_text_field($_POST['aif_seo_title'] ?? ''));
    update_post_meta($post_id, '_aif_seo_desc',  sanitize_textarea_field($_POST['aif_seo_desc'] ?? ''));
    update_post_meta($post_id, '_aif_noindex',   isset($_POST['aif_noindex']) ? '1' : '0');
}

// Aplicar noindex por hilo si está marcado
add_action('wp_head', 'aif_per_thread_noindex', 2);
function aif_per_thread_noindex() {
    if ( ! is_singular('aif_thread') ) return;
    global $post;
    if ( get_post_meta($post->ID, '_aif_noindex', true) === '1' ) {
        echo '<meta name="robots" content="noindex, nofollow" />' . "\n";
    }
}

// =============================================
// Sitemap XML de hilos del foro
// =============================================
add_action('init', 'aif_register_sitemap_rewrite');
function aif_register_sitemap_rewrite() {
    add_rewrite_rule('^aif-sitemap\.xml$', 'index.php?aif_sitemap=1', 'top');
    add_rewrite_tag('%aif_sitemap%', '([0-9]+)');
}
add_filter('query_vars', function($vars){ $vars[] = 'aif_sitemap'; return $vars; });

add_action('template_redirect', 'aif_serve_sitemap');
function aif_serve_sitemap() {
    if ( ! get_query_var('aif_sitemap') ) return;
    if ( ! get_option('aif_seo_sitemap', 1) ) {
        status_header(404); exit;
    }

    $threads = get_posts([
        'post_type'      => 'aif_thread',
        'post_status'    => 'publish',
        'posts_per_page' => 500,
        'orderby'        => 'modified',
        'order'          => 'DESC',
    ]);

    header('Content-Type: application/xml; charset=UTF-8');
    header('X-Robots-Tag: noindex');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    // Board page
    $board = aif_get_board_url();
    echo '  <url><loc>'.esc_url($board).'</loc><changefreq>hourly</changefreq><priority>0.9</priority></url>' . "\n";
    foreach ($threads as $thread) {
        if (get_post_meta($thread->ID, '_aif_noindex', true) === '1') continue;
        $url    = get_permalink($thread->ID);
        $mod    = get_the_modified_date('Y-m-d', $thread->ID);
        $img    = get_post_meta($thread->ID, '_aif_image_url', true);
        echo "  <url>\n";
        echo "    <loc>".esc_url($url)."</loc>\n";
        echo "    <lastmod>".esc_html($mod)."</lastmod>\n";
        echo "    <changefreq>daily</changefreq>\n";
        echo "    <priority>0.7</priority>\n";
        if ($img) {
            echo "    <image:image xmlns:image=\"http://www.google.com/schemas/sitemap-image/1.1\">\n";
            echo "      <image:loc>".esc_url($img)."</image:loc>\n";
            echo "      <image:title>".esc_html(get_the_title($thread->ID))."</image:title>\n";
            echo "    </image:image>\n";
        }
        echo "  </url>\n";
    }
    echo '</urlset>';
    exit;
}

// Añadir sitemap AIF al sitemap index de WordPress (6.0+)
add_filter('wp_sitemaps_add_provider', 'aif_register_wp_sitemap_provider', 10, 2);
function aif_register_wp_sitemap_provider($provider, $name) {
    return $provider; // No bloquear otros
}

// =============================================
// Página de configuración SEO en admin
// =============================================
add_action('admin_menu', 'aif_seo_admin_menu');
function aif_seo_admin_menu() {
    add_submenu_page(
        'edit.php?post_type=aif_thread',
        'SEO del Foro',
        '🔍 SEO',
        'manage_options',
        'aif-seo',
        'aif_seo_settings_page'
    );
}

function aif_seo_settings_page() {
    if (isset($_POST['aif_seo_save']) && check_admin_referer('aif_seo_settings')) {
        update_option('aif_seo_enabled',    intval($_POST['aif_seo_enabled']   ?? 1));
        update_option('aif_seo_sitemap',    intval($_POST['aif_seo_sitemap']   ?? 1));
        update_option('aif_seo_og_enabled', intval($_POST['aif_seo_og_enabled']?? 1));
        update_option('aif_seo_schema',     intval($_POST['aif_seo_schema']    ?? 1));
        update_option('aif_seo_index_cats', intval($_POST['aif_seo_index_cats'] ?? 1));
        update_option('aif_seo_index_tags', intval($_POST['aif_seo_index_tags'] ?? 0));
        // Flush para el sitemap
        flush_rewrite_rules();
        echo '<div class="notice notice-success"><p>✅ Configuración SEO guardada.</p></div>';
    }

    $seo_on   = get_option('aif_seo_enabled',    1);
    $sitemap  = get_option('aif_seo_sitemap',    1);
    $og       = get_option('aif_seo_og_enabled', 1);
    $schema   = get_option('aif_seo_schema',     1);
    $sitemap_url = home_url('/aif-sitemap.xml');
    ?>
    <div class="wrap">
        <h1>🔍 SEO — Foro Anónimo</h1>
        <p>El módulo SEO genera automáticamente meta tags, Open Graph, Twitter Cards y Schema.org para cada hilo del foro.</p>

        <div style="background:#fff;padding:16px 20px;border:1px solid #ccd0d4;border-radius:4px;margin-bottom:20px;">
            <h3 style="margin-top:0">📋 Estado actual</h3>
            <table style="border-collapse:collapse;width:100%;max-width:600px;">
                <tr><td style="padding:6px 0;font-weight:600;width:180px;">SEO activo:</td><td><?php echo $seo_on ? '<span style="color:#2ecc71">✔ Sí</span>' : '<span style="color:#e74c3c">✖ No</span>'; ?></td></tr>
                <tr><td style="padding:6px 0;font-weight:600;">Open Graph:</td><td><?php echo $og ? '<span style="color:#2ecc71">✔ Sí</span>' : '<span style="color:#e74c3c">✖ No</span>'; ?></td></tr>
                <tr><td style="padding:6px 0;font-weight:600;">Schema.org:</td><td><?php echo $schema ? '<span style="color:#2ecc71">✔ Sí</span>' : '<span style="color:#e74c3c">✖ No</span>'; ?></td></tr>
                <tr><td style="padding:6px 0;font-weight:600;">Sitemap XML:</td><td><?php echo $sitemap ? '<span style="color:#2ecc71">✔ Activo</span>' : '<span style="color:#e74c3c">✖ Inactivo</span>'; ?> <?php if($sitemap): ?> — <a href="<?php echo esc_url($sitemap_url); ?>" target="_blank">Ver sitemap ↗</a><?php endif; ?></td></tr>
                <tr><td style="padding:6px 0;font-weight:600;">URL sitemap:</td><td><code><?php echo esc_html($sitemap_url); ?></code></td></tr>
            </table>
        </div>

        <form method="post">
            <?php wp_nonce_field('aif_seo_settings'); ?>
            <table class="form-table">
                <tr>
                    <th>SEO general</th>
                    <td>
                        <label><input type="checkbox" name="aif_seo_enabled" value="1" <?php checked($seo_on,1); ?>>
                        Activar meta tags SEO (title, description, canonical, robots)</label>
                        <p class="description">Genera automáticamente los meta tags desde el título y contenido de cada hilo.</p>
                    </td>
                </tr>
                <tr>
                    <th>Open Graph / Twitter Card</th>
                    <td>
                        <label><input type="checkbox" name="aif_seo_og_enabled" value="1" <?php checked($og,1); ?>>
                        Activar Open Graph y Twitter Cards</label>
                        <p class="description">Permite que Facebook, Twitter/X, WhatsApp y otros muestren el título, descripción e imagen del hilo al compartir el enlace.</p>
                    </td>
                </tr>
                <tr>
                    <th>Schema.org</th>
                    <td>
                        <label><input type="checkbox" name="aif_seo_schema" value="1" <?php checked($schema,1); ?>>
                        Activar datos estructurados (DiscussionForumPosting)</label>
                        <p class="description">Ayuda a Google a entender que el contenido es un hilo de foro. Puede mejorar el rich snippet en resultados de búsqueda.</p>
                    </td>
                </tr>
                <tr>
                    <th>Sitemap XML</th>
                    <td>
                        <label><input type="checkbox" name="aif_seo_sitemap" value="1" <?php checked($sitemap,1); ?>>
                        Generar sitemap XML del foro</label>
                        <p class="description">Genera un sitemap en <code><?php echo esc_html($sitemap_url); ?></code> con todos los hilos publicados e imágenes. Envía esta URL a Google Search Console.</p>
                        <?php if($sitemap): ?>
                        <a href="<?php echo esc_url($sitemap_url); ?>" target="_blank" class="button button-secondary" style="margin-top:6px;">Ver sitemap ↗</a>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>

            <hr>
            <h3>📌 Instrucciones de indexación</h3>
            <ol style="max-width:700px;line-height:1.8;">
                <li>Activa todas las opciones de arriba y guarda.</li>
                <li>Ve a <strong><a href="https://search.google.com/search-console" target="_blank">Google Search Console ↗</a></strong> y añade tu sitio si aún no lo tienes.</li>
                <li>En Search Console → <strong>Sitemaps</strong>, añade: <code><?php echo esc_html($sitemap_url); ?></code></li>
                <li>Usa <strong>Inspección de URL</strong> en Search Console para solicitar indexación de hilos individuales importantes.</li>
                <li>Para cada hilo puedes personalizar su título SEO y descripción desde la caja <strong>SEO — Anon Forum</strong> en el editor del hilo.</li>
                <li>Si usas un plugin de caché (SpeedyCache, WP Rocket, etc.), purga el caché después de cambios SEO.</li>
            </ol>

            <h3>🏷 Taxonomías — Indexación</h3>
            <table class="form-table">
                <tr>
                    <th>Páginas de categorías</th>
                    <td>
                        <label><input type="checkbox" name="aif_seo_index_cats" value="1" <?php checked(get_option('aif_seo_index_cats',1),1); ?>>
                        Indexar páginas de archivo de categorías del foro</label>
                        <p class="description">Si está desmarcado, las páginas <code>/foro-categoria/nombre/</code> tendrán noindex. Recomendado: <strong>activado</strong>.</p>
                    </td>
                </tr>
                <tr>
                    <th>Páginas de etiquetas</th>
                    <td>
                        <label><input type="checkbox" name="aif_seo_index_tags" value="1" <?php checked(get_option('aif_seo_index_tags',0),1); ?>>
                        Indexar páginas de archivo de etiquetas del foro</label>
                        <p class="description">Las etiquetas suelen generar muchas páginas de baja calidad. Recomendado: <strong>desactivado</strong>.</p>
                    </td>
                </tr>
            </table>
            <hr>
            <h3>⚠️ Compatibilidad con otros plugins SEO</h3>
            <p style="max-width:700px;background:#fff8e1;padding:12px;border-left:4px solid #f39c12;">
                Si tienes instalado <strong>Yoast SEO, Rank Math, AIOSEO</strong> u otro plugin SEO, pueden surgir conflictos de meta tags duplicados.
                En ese caso, <strong>desactiva el SEO general de este plugin</strong> (desmarca la primera opción) y gestiona los meta tags desde tu plugin SEO preferido.
                El sitemap y el Schema.org son independientes y pueden dejarse activos.
            </p>

            <?php submit_button('Guardar configuración SEO', 'primary', 'aif_seo_save'); ?>
        </form>
    </div>
    <?php
}
