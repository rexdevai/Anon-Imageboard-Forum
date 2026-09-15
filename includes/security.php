<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// ============================================================
// IP logging helper
// ============================================================
function aif_get_client_ip() {
    foreach (['HTTP_CF_CONNECTING_IP','HTTP_X_FORWARDED_FOR','HTTP_CLIENT_IP','REMOTE_ADDR'] as $k) {
        if (!empty($_SERVER[$k])) {
            $ip = trim(explode(',',$_SERVER[$k])[0]);
            if (filter_var($ip,FILTER_VALIDATE_IP)) return $ip;
        }
    }
    return '0.0.0.0';
}

function aif_is_ip_banned($ip=null) {
    if (!$ip) $ip = aif_get_client_ip();
    $banned = get_option('aif_banned_ips',[]);
    return in_array($ip, (array)$banned, true);
}

function aif_ban_ip($ip) {
    $banned = (array)get_option('aif_banned_ips',[]);
    if (!in_array($ip,$banned,true)) {
        $banned[] = $ip;
        update_option('aif_banned_ips',$banned,'no');
    }
}

function aif_unban_ip($ip) {
    $banned = (array)get_option('aif_banned_ips',[]);
    update_option('aif_banned_ips',array_values(array_filter($banned,fn($b)=>$b!==$ip)),'no');
}

// ============================================================
// Check ban before any submission AJAX
// ============================================================
add_action('wp_ajax_nopriv_aif_submit_thread','aif_check_ban_before_submit',-10);
add_action('wp_ajax_nopriv_aif_submit_reply', 'aif_check_ban_before_submit',-10);
function aif_check_ban_before_submit() {
    if (aif_is_ip_banned()) {
        wp_send_json_error(['message'=>'Tu acceso a este foro ha sido restringido.']);
    }
}

// ============================================================
// Admin AJAX: ban / unban
// ============================================================
add_action('wp_ajax_aif_ban_ip',  'aif_ajax_ban_ip');
add_action('wp_ajax_aif_unban_ip','aif_ajax_unban_ip');

function aif_ajax_ban_ip() {
    check_ajax_referer('aif_mod_nonce','nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Sin permisos');
    $ip = sanitize_text_field($_POST['ip'] ?? '');
    if (!filter_var($ip,FILTER_VALIDATE_IP)) wp_send_json_error('IP inválida');
    aif_ban_ip($ip);
    wp_send_json_success(['ip'=>$ip,'message'=>'IP baneada. Sus posts existentes no han sido modificados.']);
}

function aif_ajax_unban_ip() {
    check_ajax_referer('aif_mod_nonce','nonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Sin permisos');
    $ip = sanitize_text_field($_POST['ip'] ?? '');
    aif_unban_ip($ip);
    wp_send_json_success(['ip'=>$ip,'message'=>'IP desbloqueada.']);
}

// ============================================================
// Admin page: IP log & ban manager
// ============================================================
add_action('admin_menu','aif_security_admin_menu');
function aif_security_admin_menu() {
    add_submenu_page('edit.php?post_type=aif_thread','Seguridad / IPs','🛡 IPs','manage_options','aif-security','aif_security_page');
}

function aif_security_page() {
    // Manual ban form
    if (isset($_POST['aif_manual_ban']) && check_admin_referer('aif_security')) {
        $ip = sanitize_text_field($_POST['aif_ban_ip_manual']??'');
        if (filter_var($ip,FILTER_VALIDATE_IP)) { aif_ban_ip($ip); echo '<div class="notice notice-warning"><p>IP <code>'.esc_html($ip).'</code> baneada.</p></div>'; }
        else { echo '<div class="notice notice-error"><p>IP inválida.</p></div>'; }
    }
    if (isset($_POST['aif_manual_unban']) && check_admin_referer('aif_security')) {
        $ip = sanitize_text_field($_POST['aif_unban_ip_manual']??'');
        aif_unban_ip($ip);
        echo '<div class="notice notice-success"><p>IP <code>'.esc_html($ip).'</code> desbloqueada.</p></div>';
    }

    $banned = (array)get_option('aif_banned_ips',[]);

    // Recent IPs from threads and replies
    $recent_threads = get_posts(['post_type'=>'aif_thread','posts_per_page'=>50,'post_status'=>['publish','pending'],'orderby'=>'date','order'=>'DESC']);
    $recent_replies = get_posts(['post_type'=>'aif_reply', 'posts_per_page'=>50,'post_status'=>['publish','pending'],'orderby'=>'date','order'=>'DESC']);

    $ip_log = [];
    foreach ($recent_threads as $p) {
        $ip = get_post_meta($p->ID,'_aif_author_ip',true);
        if ($ip) $ip_log[] = ['ip'=>$ip,'type'=>'Hilo','title'=>$p->post_title,'id'=>$p->ID,'date'=>get_the_date('d/m/Y H:i',$p->ID),'status'=>$p->post_status];
    }
    foreach ($recent_replies as $p) {
        $ip = get_post_meta($p->ID,'_aif_author_ip',true);
        $tid = (int)get_post_meta($p->ID,'_aif_thread_id',true);
        if ($ip) $ip_log[] = ['ip'=>$ip,'type'=>'Respuesta','title'=>get_the_title($tid),'id'=>$p->ID,'date'=>get_the_date('d/m/Y H:i',$p->ID),'status'=>$p->post_status];
    }
    usort($ip_log,fn($a,$b)=>strcmp($b['date'],$a['date']));
    ?>
    <div class="wrap">
        <h1>🛡 Seguridad — Gestión de IPs</h1>
        <p>Las IPs se registran en cada hilo y respuesta. Banear una IP impide nuevos envíos pero <strong>no borra el contenido existente</strong>.</p>

        <div style="display:flex;gap:24px;flex-wrap:wrap;margin-bottom:24px;">
            <!-- Ban manual -->
            <div style="background:#fff;padding:16px 20px;border:1px solid #ccd0d4;border-radius:4px;flex:1;min-width:280px;">
                <h3 style="margin-top:0">Banear IP manualmente</h3>
                <form method="post">
                    <?php wp_nonce_field('aif_security'); ?>
                    <input type="text" name="aif_ban_ip_manual" placeholder="192.168.1.1" style="width:200px;margin-right:8px;">
                    <button type="submit" name="aif_manual_ban" class="button button-primary">🚫 Banear</button>
                </form>
            </div>
            <!-- Unban manual -->
            <div style="background:#fff;padding:16px 20px;border:1px solid #ccd0d4;border-radius:4px;flex:1;min-width:280px;">
                <h3 style="margin-top:0">Desbloquear IP</h3>
                <form method="post">
                    <?php wp_nonce_field('aif_security'); ?>
                    <input type="text" name="aif_unban_ip_manual" placeholder="192.168.1.1" style="width:200px;margin-right:8px;">
                    <button type="submit" name="aif_manual_unban" class="button">✅ Desbloquear</button>
                </form>
            </div>
        </div>

        <!-- IPs baneadas -->
        <h2>IPs baneadas (<?php echo count($banned); ?>)</h2>
        <?php if (empty($banned)): ?>
        <p style="color:#777">No hay IPs baneadas.</p>
        <?php else: ?>
        <table class="widefat fixed" style="max-width:600px;margin-bottom:24px;">
            <thead><tr><th>IP</th><th>Acción</th></tr></thead>
            <tbody>
            <?php foreach ($banned as $ip): ?>
            <tr>
                <td><code><?php echo esc_html($ip); ?></code></td>
                <td>
                    <button class="button aif-unban-btn" data-ip="<?php echo esc_attr($ip); ?>"
                            data-nonce="<?php echo wp_create_nonce('aif_mod_nonce'); ?>">
                        ✅ Desbloquear
                    </button>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>

        <!-- Log de IPs -->
        <h2>Registro reciente de IPs</h2>
        <?php if (empty($ip_log)): ?>
        <p style="color:#777">No hay registros aún. Los nuevos hilos y respuestas registrarán la IP automáticamente.</p>
        <?php else: ?>
        <table class="widefat" style="margin-bottom:24px;">
            <thead><tr><th>IP</th><th>Tipo</th><th>Hilo</th><th>Fecha</th><th>Estado</th><th>Acción</th></tr></thead>
            <tbody>
            <?php foreach ($ip_log as $row):
                $is_banned = in_array($row['ip'],$banned,true); ?>
            <tr style="<?php echo $is_banned?'background:#fff3f3':''; ?>">
                <td>
                    <code><?php echo esc_html($row['ip']); ?></code>
                    <?php if ($is_banned): ?><span style="color:#e74c3c;font-size:11px;"> 🚫 Baneada</span><?php endif; ?>
                </td>
                <td><?php echo esc_html($row['type']); ?></td>
                <td><?php echo esc_html(wp_trim_words($row['title'],6)); ?></td>
                <td><?php echo esc_html($row['date']); ?></td>
                <td><?php echo esc_html($row['status']); ?></td>
                <td>
                    <?php if ($is_banned): ?>
                    <button class="button aif-unban-btn" data-ip="<?php echo esc_attr($row['ip']); ?>"
                            data-nonce="<?php echo wp_create_nonce('aif_mod_nonce'); ?>">✅ Desbloquear</button>
                    <?php else: ?>
                    <button class="button aif-ban-btn" data-ip="<?php echo esc_attr($row['ip']); ?>"
                            data-nonce="<?php echo wp_create_nonce('aif_mod_nonce'); ?>">🚫 Banear</button>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

    <script>
    (function($){
        $(document).on('click','.aif-ban-btn',function(){
            var $btn=$(this),ip=$btn.data('ip'),nonce=$btn.data('nonce');
            if(!confirm('¿Banear IP '+ip+'? Sus posts existentes no serán eliminados.')) return;
            $btn.prop('disabled',true).text('...');
            $.post(ajaxurl,{action:'aif_ban_ip',ip:ip,nonce:nonce},function(res){
                if(res.success){ location.reload(); }
                else { alert(res.data||'Error'); $btn.prop('disabled',false).text('🚫 Banear'); }
            });
        });
        $(document).on('click','.aif-unban-btn',function(){
            var $btn=$(this),ip=$btn.data('ip'),nonce=$btn.data('nonce');
            $btn.prop('disabled',true).text('...');
            $.post(ajaxurl,{action:'aif_unban_ip',ip:ip,nonce:nonce},function(res){
                if(res.success){ location.reload(); }
                else { alert(res.data||'Error'); $btn.prop('disabled',false).text('✅ Desbloquear'); }
            });
        });
    })(jQuery);
    </script>
    <?php
}
