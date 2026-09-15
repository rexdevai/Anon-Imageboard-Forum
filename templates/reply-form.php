<?php if (!defined('ABSPATH')) exit; ?>
<form class="aif-reply-form" enctype="multipart/form-data">
    <input type="hidden" name="action"    value="aif_submit_reply">
    <input type="hidden" name="nonce"     value="<?php echo wp_create_nonce('aif_nonce'); ?>">
    <input type="hidden" name="thread_id" class="aif-field-thread-id" value="">
    <input type="hidden" name="parent_id" class="aif-field-parent-id" value="">
    <div class="aif-form-row">
        <input type="text" name="aif_author" placeholder="Nombre (Anónimo)" maxlength="50">
    </div>
    <div class="aif-form-row">
        <textarea name="aif_content" rows="4" placeholder="Escribe tu respuesta..." required></textarea>
    </div>
    <div class="aif-form-row">
        <label class="aif-file-label">
            <input type="file" name="aif_image" accept="image/jpeg,image/png,image/gif,image/webp,video/mp4" class="aif-reply-img-input">
            <span>+ Adjuntar imagen/video (opcional, máx. 50MB)</span>
        </label>
        <div class="aif-reply-img-preview" style="display:none;">
            <img class="aif-reply-preview-img" src="" alt="">
            <button type="button" class="aif-remove-reply-img">✕</button>
        </div>
    </div>
    <div class="aif-form-row">
        <input type="url" name="aif_video_url" placeholder="URL video externo (Drive, Dropbox, Gofile...)" class="aif-video-url-input">
    </div>
    <div class="aif-form-actions">
        <button type="submit" class="aif-btn aif-btn-sm aif-btn-submit-reply">Enviar respuesta</button>
        <button type="button" class="aif-btn aif-btn-sm aif-btn-cancel-reply">Cancelar</button>
    </div>
    <div class="aif-form-notice" style="display:none;"></div>
</form>
