/**
 * AIF Admin JS v3
 * Aprobar: recarga la página automáticamente luego de confirmar éxito
 * Rechazar: elimina la fila sin recargar
 * Contadores: se actualizan en tiempo real
 */
(function($){
    'use strict';

    function updatePendingCounters(delta) {
        // Burbujas del menú lateral
        $('.awaiting-mod .pending-count').each(function(){
            var n = parseInt($(this).text(), 10) + delta;
            if (isNaN(n) || n <= 0) {
                $(this).closest('.awaiting-mod').remove();
            } else {
                $(this).text(n);
                $(this).closest('.awaiting-mod').attr('class', 'awaiting-mod count-' + n);
            }
        });
        // Filtros de la tabla (ej: "Pendientes (3)")
        $('ul.subsubsub a[href*="post_status=pending"]').each(function(){
            var txt   = $(this).text();
            var match = txt.match(/\((\d+)\)/);
            if (match) {
                var newN = parseInt(match[1], 10) + delta;
                if (newN <= 0) {
                    $(this).closest('li').remove();
                } else {
                    $(this).text(txt.replace(/\(\d+\)/, '(' + newN + ')'));
                }
            }
        });
        // Admin bar bubble
        $('#wp-admin-bar-aif-pending .ab-item span').each(function(){
            var n = parseInt($(this).text(), 10) + delta;
            if (n <= 0) { $('#wp-admin-bar-aif-pending').hide(); }
            else { $(this).text(n); }
        });
    }

    // ---- APROBAR: AJAX + recarga automática ----
    $(document).on('click', '.aif-approve-btn', function(e){
        e.preventDefault();
        var $btn   = $(this);
        var $row   = $btn.closest('tr');
        var postId = parseInt($btn.data('id'), 10);

        $btn.prop('disabled', true).html('<span style="opacity:.6">Aprobando...</span>');
        $row.css('opacity', '0.6');

        $.post(AIF_ADMIN.ajaxurl, {
            action:  'aif_approve_post',
            post_id: postId,
            nonce:   AIF_ADMIN.nonce
        })
        .done(function(res){
            if (res && res.success) {
                updatePendingCounters(-1);
                // Marca visual breve y luego recarga
                $row.css({'opacity':'1','background':'#d4edda'});
                $row.find('.column-status, .column-date strong').first().text('Publicada');
                setTimeout(function(){
                    window.location.reload();
                }, 800);
            } else {
                $row.css('opacity','1');
                $btn.prop('disabled',false).html('✔ Aprobar');
                alert('Error al aprobar: ' + (res && res.data ? res.data : 'desconocido'));
            }
        })
        .fail(function(xhr){
            $row.css('opacity','1');
            $btn.prop('disabled',false).html('✔ Aprobar');
            alert('Error de conexión. Código: ' + xhr.status);
        });
    });

    // ---- RECHAZAR: AJAX, elimina fila ----
    $(document).on('click', '.aif-reject-btn', function(e){
        e.preventDefault();
        var $btn   = $(this);
        var $row   = $btn.closest('tr');
        var postId = parseInt($btn.data('id'), 10);

        if (!confirm('¿Enviar a la papelera este elemento?')) return;

        $btn.prop('disabled', true).html('...');
        $row.css('opacity', '0.4');

        $.post(AIF_ADMIN.ajaxurl, {
            action:  'aif_reject_post',
            post_id: postId,
            nonce:   AIF_ADMIN.nonce
        })
        .done(function(res){
            if (res && res.success) {
                $row.fadeOut(400, function(){ $(this).remove(); });
                updatePendingCounters(-1);
            } else {
                $row.css('opacity','1');
                $btn.prop('disabled',false).html('✖ Rechazar');
                alert('Error al rechazar.');
            }
        })
        .fail(function(){
            $row.css('opacity','1');
            $btn.prop('disabled',false).html('✖ Rechazar');
            alert('Error de conexión.');
        });
    });

})(jQuery);
