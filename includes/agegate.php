<?php
/**
 * AIF Age Gate (+18 popup) + NSFW blur toggle
 */
if ( ! defined( 'ABSPATH' ) ) exit;

// =============================================
// Inject age gate HTML + NSFW toggle on frontend
// =============================================
add_action('wp_footer', 'aif_render_agegate_and_nsfw');
function aif_render_agegate_and_nsfw() {
    $age_gate_on = get_option('aif_age_gate', 0);
    $nsfw_on     = get_option('aif_nsfw_toggle', 0);

    if (!$age_gate_on && !$nsfw_on) return;
    ?>
    <style>
    /* ---- AGE GATE ---- */
    #aif-agegate {
        position: fixed; inset: 0; z-index: 99999;
        display: flex; align-items: center; justify-content: center;
        backdrop-filter: blur(18px) brightness(.45);
        -webkit-backdrop-filter: blur(18px) brightness(.45);
        background: rgba(0,0,0,.6);
    }
    #aif-agegate-box {
        background: #1a1a1f;
        border: 1px solid #3a3a4a;
        border-radius: 12px;
        padding: 40px 48px;
        text-align: center;
        max-width: 420px;
        width: 90%;
        box-shadow: 0 24px 80px rgba(0,0,0,.7);
        font-family: 'IBM Plex Sans', sans-serif;
        color: #d4d4d8;
    }
    #aif-agegate-box .ag-icon { font-size: 3rem; margin-bottom: 12px; }
    #aif-agegate-box h2 { font-size: 1.5rem; color: #f4f4f6; margin: 0 0 10px; font-family: 'IBM Plex Mono', monospace; }
    #aif-agegate-box p  { font-size: .92rem; color: #9a9aaa; margin: 0 0 28px; line-height: 1.6; }
    .ag-btn {
        display: inline-block; padding: 12px 28px; border-radius: 8px;
        font-size: .95rem; font-weight: 700; cursor: pointer; border: none;
        font-family: 'IBM Plex Mono', monospace; transition: all .15s; margin: 0 6px;
    }
    .ag-btn-yes { background: #7c6af7; color: #fff; }
    .ag-btn-yes:hover { background: #6355d6; }
    .ag-btn-no  { background: transparent; color: #7a7a90; border: 1px solid #3a3a4a; }
    .ag-btn-no:hover { background: #e74c3c; color: #fff; border-color: #e74c3c; }
    /* ---- NSFW TOGGLE ---- */
    #aif-nsfw-toggle {
        position: fixed; bottom: 20px; right: 20px; z-index: 9990;
        background: #1a1a1f; border: 1px solid #3a3a4a; border-radius: 40px;
        padding: 8px 14px 8px 10px;
        display: flex; align-items: center; gap: 9px;
        font-family: 'IBM Plex Mono', monospace; font-size: .72rem;
        color: #7a7a90; cursor: pointer; box-shadow: 0 4px 16px rgba(0,0,0,.5);
        transition: border-color .2s, color .2s;
        user-select: none;
    }
    #aif-nsfw-toggle:hover { border-color: #7c6af7; color: #d4d4d8; }
    #aif-nsfw-toggle.nsfw-active { border-color: #e74c3c; color: #e74c3c; }
    /* Switch */
    .aif-nsfw-sw { position:relative; width:30px; height:16px; flex-shrink:0; }
    .aif-nsfw-sw input { opacity:0; width:0; height:0; }
    .aif-nsfw-sw-track {
        position:absolute; inset:0; background:#3a3a4a; border-radius:16px; transition:.2s;
    }
    .aif-nsfw-sw-track::before {
        content:''; position:absolute; height:12px; width:12px;
        left:2px; bottom:2px; background:#fff; border-radius:50%; transition:.2s;
    }
    input:checked + .aif-nsfw-sw-track { background:#e74c3c; }
    input:checked + .aif-nsfw-sw-track::before { transform:translateX(14px); }
    /* NSFW blur on images */
    .aif-nsfw-blur .aif-nsfw-img,
    .aif-nsfw-blur .aif-responsive-img {
        filter: blur(16px) !important;
        transition: filter .3s;
    }
    .aif-nsfw-blur .aif-nsfw-img:hover,
    .aif-nsfw-blur .aif-responsive-img:hover {
        filter: blur(0) !important;
    }
    </style>

    <?php if ($age_gate_on): ?>
    <div id="aif-agegate">
        <div id="aif-agegate-box">
            <div class="ag-icon">🔞</div>
            <h2>Contenido para adultos</h2>
            <p>Este sitio contiene contenido exclusivo para mayores de 18 años.<br>¿Confirmas que eres mayor de edad?</p>
            <button class="ag-btn ag-btn-yes" id="ag-yes">Sí, tengo +18</button>
            <button class="ag-btn ag-btn-no"  id="ag-no">No, salir</button>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($nsfw_on): ?>
    <div id="aif-nsfw-toggle" title="Mostrar/ocultar imágenes NSFW">
        <label class="aif-nsfw-sw">
            <input type="checkbox" id="aif-nsfw-chk">
            <span class="aif-nsfw-sw-track"></span>
        </label>
        <span id="aif-nsfw-label">NSFW OFF</span>
    </div>
    <?php endif; ?>

    <script>
    (function(){
        var AGE_KEY  = 'aif_age_ok';
        var NSFW_KEY = 'aif_nsfw_blur';

        /* ---------- Cookies helper ---------- */
        function setCookie(name, val, days) {
            var d = new Date(); d.setTime(d.getTime() + days*864e5);
            document.cookie = name+'='+val+';expires='+d.toUTCString()+';path=/;SameSite=Lax';
        }
        function getCookie(name) {
            var v = document.cookie.match('(^|;)\\s*'+name+'\\s*=\\s*([^;]+)');
            return v ? v.pop() : '';
        }

        /* ---------- AGE GATE ---------- */
        var gate = document.getElementById('aif-agegate');
        if (gate) {
            if (getCookie(AGE_KEY) === '1') {
                gate.style.display = 'none';
            } else {
                document.getElementById('ag-yes').addEventListener('click', function(){
                    setCookie(AGE_KEY, '1', 365);
                    gate.style.display = 'none';
                });
                document.getElementById('ag-no').addEventListener('click', function(){
                    setCookie(AGE_KEY, '0', 365);
                    window.location.href = 'https://www.google.com';
                });
            }
        }

        /* ---------- NSFW BLUR TOGGLE ---------- */
        var nsfwWrap = document.getElementById('aif-nsfw-toggle');
        var nsfwChk  = document.getElementById('aif-nsfw-chk');
        var nsfwLbl  = document.getElementById('aif-nsfw-label');
        if (nsfwWrap && nsfwChk) {
            var isBlur = getCookie(NSFW_KEY) === '1';

            function applyNsfw(active) {
                document.body.classList.toggle('aif-nsfw-blur', active);
                nsfwChk.checked = active;
                nsfwWrap.classList.toggle('nsfw-active', active);
                if (nsfwLbl) nsfwLbl.textContent = active ? 'NSFW ON' : 'NSFW OFF';
                setCookie(NSFW_KEY, active ? '1' : '0', 365);
            }

            // Apply saved state immediately
            applyNsfw(isBlur);

            nsfwChk.addEventListener('change', function(){ applyNsfw(this.checked); });
            // Also allow clicking the whole widget
            nsfwWrap.addEventListener('click', function(e){
                if (e.target !== nsfwChk) { applyNsfw(!nsfwChk.checked); }
            });
        }
    })();
    </script>
    <?php
}

// =============================================
// Admin settings (hooked into main settings page)
// =============================================
add_action('aif_settings_extra_fields', 'aif_agegate_settings_fields');
function aif_agegate_settings_fields() {
    $age  = get_option('aif_age_gate', 0);
    $nsfw = get_option('aif_nsfw_toggle', 0);
    ?>
    <tr>
        <th>🔞 Modo +18 (Age Gate)</th>
        <td>
            <label>
                <input type="checkbox" name="aif_age_gate" value="1" <?php checked($age,1); ?>>
                Activar popup de verificación de edad al entrar al sitio
            </label>
            <p class="description">Si el visitante dice que no es mayor de edad, será redirigido a Google y se guardará la cookie por 1 año.</p>
        </td>
    </tr>
    <tr>
        <th>👁 Toggle NSFW (blur de imágenes)</th>
        <td>
            <label>
                <input type="checkbox" name="aif_nsfw_toggle" value="1" <?php checked($nsfw,1); ?>>
                Mostrar botón flotante "NSFW mode" que aplica blur a todas las imágenes del foro
            </label>
            <p class="description">El usuario puede activar/desactivar a voluntad. Su elección se guarda en cookie por 1 año. Al pasar el cursor sobre una imagen con blur, se muestra sin blur.</p>
        </td>
    </tr>
    <?php
}

// Save those options (hooked into settings save)
add_action('aif_settings_save_extra', 'aif_agegate_settings_save');
function aif_agegate_settings_save() {
    update_option('aif_age_gate',    isset($_POST['aif_age_gate'])    ? 1 : 0);
    update_option('aif_nsfw_toggle', isset($_POST['aif_nsfw_toggle']) ? 1 : 0);
}
