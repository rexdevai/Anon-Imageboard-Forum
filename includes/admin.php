<?php
if ( ! defined( 'ABSPATH' ) ) exit;

add_action('admin_menu', 'aif_admin_menu');
function aif_admin_menu() {
    add_submenu_page('edit.php?post_type=aif_thread','Configuración del Foro','Configuración','manage_options','aif-settings','aif_settings_page');
}

function aif_settings_page() {
    if (isset($_POST['aif_save_settings']) && check_admin_referer('aif_settings')) {
        update_option('aif_forum_title',       sanitize_text_field($_POST['aif_forum_title']));
        update_option('aif_forum_description', sanitize_textarea_field($_POST['aif_forum_description']));
        update_option('aif_forum_page_id',     intval($_POST['aif_forum_page_id']));
        update_option('aif_max_image_size',    intval($_POST['aif_max_image_size']));
        update_option('aif_font_color',        sanitize_hex_color($_POST['aif_font_color']));
        update_option('aif_bg_color',          sanitize_hex_color($_POST['aif_bg_color']));
        update_option('aif_accent_color',      sanitize_hex_color($_POST['aif_accent_color']));
        update_option('aif_star_color',        sanitize_hex_color($_POST['aif_star_color']));
        do_action('aif_settings_save_extra');
        // Flush rewrite rules al cambiar la página
        aif_register_post_types();
        flush_rewrite_rules();
        echo '<div class="notice notice-success"><p>✅ Configuración guardada. Si cambiaste la página del foro, visita <a href="'.admin_url('options-permalink.php').'">Ajustes → Enlaces permanentes</a> y guarda para refrescar las reglas de reescritura.</p></div>';
    }

    $title        = get_option('aif_forum_title', get_bloginfo('name').' - Foro');
    $description  = get_option('aif_forum_description', '');
    $page_id      = get_option('aif_forum_page_id', 0);
    $max_size     = get_option('aif_max_image_size', 5);
    $font_color   = get_option('aif_font_color',   '#d4d4d8');
    $bg_color     = get_option('aif_bg_color',     '#1a1a1f');
    $accent_color = get_option('aif_accent_color', '#7c6af7');
    $star_color   = get_option('aif_star_color',   '#f1c40f');
    $pages        = get_pages();
    ?>
    <div class="wrap">
        <h1>⚙️ Configuración del Foro Anónimo</h1>
        <form method="post">
            <?php wp_nonce_field('aif_settings'); ?>
            <table class="form-table">
                <tr><th>Título del Foro</th><td><input type="text" name="aif_forum_title" value="<?php echo esc_attr($title); ?>" class="regular-text"></td></tr>
                <tr><th>Descripción</th><td><textarea name="aif_forum_description" rows="3" class="large-text"><?php echo esc_textarea($description); ?></textarea></td></tr>
                <tr>
                    <th>Página del foro</th>
                    <td>
                        <select name="aif_forum_page_id">
                            <option value="0">— Seleccionar —</option>
                            <?php foreach ($pages as $p): ?>
                            <option value="<?php echo $p->ID; ?>" <?php selected($page_id, $p->ID); ?>><?php echo esc_html($p->post_title); ?> (<?php echo esc_html($p->post_name); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description">Agrega el shortcode <code>[aif_forum]</code> en esa página. Los hilos se publicarán bajo el slug de esa página.</p>
                    </td>
                </tr>
                <tr><th>Tamaño máx. imagen (MB)</th><td><input type="number" name="aif_max_image_size" value="<?php echo esc_attr($max_size); ?>" min="1" max="50" style="width:80px;"> <em>(Videos siempre limitados a 50MB)</em></td></tr>
                <tr>
                    <th>🎨 Colores del foro</th>
                    <td>
                        <table><tr>
                            <td><label>Color de texto<br><input type="color" name="aif_font_color" value="<?php echo esc_attr($font_color); ?>"> <code><?php echo esc_html($font_color); ?></code></label></td>
                            <td style="padding-left:20px"><label>Color de fondo<br><input type="color" name="aif_bg_color" value="<?php echo esc_attr($bg_color); ?>"> <code><?php echo esc_html($bg_color); ?></code></label></td>
                            <td style="padding-left:20px"><label>Color de acento<br><input type="color" name="aif_accent_color" value="<?php echo esc_attr($accent_color); ?>"> <code><?php echo esc_html($accent_color); ?></code></label></td>
                            <td style="padding-left:20px"><label>Color de estrellas<br><input type="color" name="aif_star_color" value="<?php echo esc_attr($star_color); ?>"> <code><?php echo esc_html($star_color); ?></code></label></td>
                        </tr></table>
                        <p class="description">Se aplican como CSS variables en el frontend. Si el fondo no cambia, asegúrate de que tu tema no sobreescriba el fondo de <code>body</code> o del contenedor principal.</p>
                    </td>
                </tr>
            </table>
            <hr>
            <h3>📋 Instrucciones</h3>
            <ol>
                <li>Crea una página (ej: slug <code>forum</code>) y agrega <code>[aif_forum]</code> en su contenido.</li>
                <li>Selecciona esa página arriba y guarda. Los hilos quedarán en <code>/forum/nombre-del-hilo</code>.</li>
                <li>Después de cambiar la página, visita <strong>Ajustes → Enlaces permanentes</strong> y guarda (sin cambiar nada) para refrescar las URLs.</li>
                <li>Hilos pendientes: <strong>Hilos → Pendientes</strong>. Usa <strong>✔ Aprobar</strong> (queda visible en la lista) o <strong>✖ Rechazar</strong> (va a papelera).</li>
            </ol>
            <?php do_action('aif_settings_extra_fields'); ?>
            <?php submit_button('Guardar configuración', 'primary', 'aif_save_settings'); ?>
        </form>
    </div>
    <?php
}

// =============================================
// Inyectar colores custom como CSS en el frontend
// Stars have their own CSS vars — NOT inherited from text color
// =============================================
add_action('wp_head', 'aif_inject_custom_colors', 99);
function aif_inject_custom_colors() {
    $font_color   = get_option('aif_font_color',   '#d4d4d8');
    $bg_color     = get_option('aif_bg_color',     '#1a1a1f');
    $accent_color = get_option('aif_accent_color', '#7c6af7');
    $star_color   = get_option('aif_star_color',   '#f1c40f');
    $star_color   = get_option('aif_star_color',   '#f1c40f');

    echo '<style id="aif-custom-colors">';
    // Variables base
    echo ':root{';
    echo '--aif-text:'.esc_attr($font_color).';';
    echo '--aif-bg:'.esc_attr($bg_color).';';
    echo '--aif-bg2:'.esc_attr($bg_color).';';
    echo '--aif-bg3:'.esc_attr($bg_color).';';
    echo '--aif-accent:'.esc_attr($accent_color).';';
    echo '--aif-text-bright:'.esc_attr($font_color).';';
    // Star colors completamente separados del texto
    echo '--aif-star-on:'.esc_attr($star_color).';';
    echo '--aif-star-off:#3a3a4a;';
    echo '}';

    // Fondo de wrappers del plugin
    echo '.aif-board,.aif-thread-wrap{background:'.esc_attr($bg_color).' !important;}';
    // Texto general del foro — usar color de texto configurado
    // IMPORTANTE: NO usar color:inherit en * porque eso hereda en estrellas
    echo '.aif-board,.aif-thread-wrap,.aif-card-title,.aif-card-title a,.aif-card-excerpt,.aif-post-text,.aif-op-title,.aif-author-tag,.aif-card-time,.aif-post-meta time{color:'.esc_attr($font_color).'}';
    echo '.aif-card-title a:hover{color:'.esc_attr($accent_color).' !important;}';

    // Derivar variantes bg2/bg3
    echo '.aif-new-thread-form,.aif-op,.aif-reply,.aif-thread-card,.aif-board-header,.aif-thread-topbar,.aif-dl-modal-box{background:color-mix(in srgb,'.esc_attr($bg_color).' 80%,white 20%) !important;}';
    echo '.aif-image-drop,.aif-reply-form-wrap,.aif-sub-reply-form-wrap,.aif-search-panel{background:color-mix(in srgb,'.esc_attr($bg_color).' 70%,white 30%) !important;}';
    echo '.aif-form-row input,.aif-form-row textarea,.aif-reply-form input,.aif-reply-form textarea{background:color-mix(in srgb,'.esc_attr($bg_color).' 60%,white 40%) !important;color:'.esc_attr($font_color).' !important;}';

    // Stars SIEMPRE usan sus propios colores, nunca heredan
    echo '.aif-star,.aif-star-sm{color:var(--aif-star-off) !important;}';
    echo '.aif-star--filled,.aif-star-sm--filled{color:var(--aif-star-on) !important;}';
    echo '.aif-star--half,.aif-star-sm--half{color:var(--aif-star-on) !important;opacity:.6;}';
    echo '.aif-star--empty,.aif-star-sm--empty{color:#3a3a4a !important;}';
    echo '.aif-star--interactive:hover,.aif-star--interactive.aif-star-hover{color:'.esc_attr($star_color).' !important;}';
    echo '</style>';
}
