/**
 * AIF Forum JS v9
 * AJAX filtering without nonce (public data)
 */
(function($){
    'use strict';

    function ajaxUrl() {
        if (typeof AIF !== 'undefined' && AIF.ajaxurl) return AIF.ajaxurl;
        return '/wp-admin/admin-ajax.php';
    }
    function postNonce() {
        // Only needed for write operations (submit thread/reply, rate)
        if (typeof AIF !== 'undefined' && AIF.nonce) return AIF.nonce;
        var n = $('#aif-threads-grid').data('nonce');
        return n || '';
    }

    /* =============================================
       AJAX GRID FILTER
       No nonce needed — reads only published posts
       ============================================= */
    var _busy = false;

    function loadGrid(paged) {
        var $grid = $('#aif-threads-grid');
        if (!$grid.length) { return; }
        if (_busy) { return; }
        _busy = true;

        var order = $grid.data('order') || 'activity';
        var cat   = String($grid.data('cat')   || '');
        var tag   = String($grid.data('tag')   || '');

        $grid.css('opacity','0.4');
        $('#aif-grid-loader').show();
        $('#aif-grid-pagination').hide();

        $.ajax({
            url:  ajaxUrl(),
            type: 'POST',
            data: {
                action:       'aif_board_search',
                aif_order:    order,
                aif_category: cat,
                aif_tag:      tag,
                aif_search:   '',
                paged:        parseInt(paged) || 1
            },
            success: function(res) {
                _busy = false;
                $grid.css('opacity','1');
                $('#aif-grid-loader').hide();
                if (res && res.success && res.data) {
                    $grid.html(res.data.html || '<div class="aif-empty-board"><p>No hay hilos.</p></div>');
                    // Pagination
                    if (res.data.pages > 1) {
                        var h = '', p = parseInt(paged)||1;
                        for (var i=1;i<=res.data.pages;i++) {
                            h += i===p ? '<span class="page-numbers current">'+i+'</span>'
                                       : '<a href="#" class="page-numbers aif-pg-btn" data-page="'+i+'">'+i+'</a>';
                        }
                        $('#aif-grid-pagination').html(h).show();
                    }
                } else {
                    $grid.css('opacity','1');
                    $grid.html('<div class="aif-empty-board"><p>No se encontraron hilos.</p></div>');
                }
            },
            error: function(xhr, status, err) {
                _busy = false;
                $grid.css('opacity','1');
                $('#aif-grid-loader').hide();
                $grid.html('<div class="aif-empty-board"><p>Error al cargar (' + xhr.status + '). Recarga la página.</p></div>');
            }
        });
    }

    // Order buttons
    $(document).on('click', '.aif-order-btn', function(e) {
        e.preventDefault();
        $('.aif-order-btn').removeClass('active');
        $(this).addClass('active');
        $('#aif-threads-grid').data('order', $(this).data('order'));
        _busy = false;
        loadGrid(1);
    });

    // Category buttons
    $(document).on('click', '.aif-cat-btn', function(e) {
        e.preventDefault();
        $('.aif-cat-btn').removeClass('active');
        $(this).addClass('active');
        $('#aif-threads-grid').data('cat', $(this).data('cat')).data('tag','');
        _busy = false;
        loadGrid(1);
    });

    // Tag pills on cards
    $(document).on('click', '.aif-tag-pill-sm', function(e) {
        e.preventDefault();
        var tag = $(this).data('tag') || $(this).text().replace('#','').trim();
        $('#aif-threads-grid').data('tag', tag).data('cat','');
        $('.aif-cat-btn').removeClass('active');
        $('.aif-cat-btn[data-cat=""]').addClass('active');
        _busy = false;
        loadGrid(1);
    });

    // Category pills on cards
    $(document).on('click', '.aif-cat-pill', function(e) {
        e.preventDefault();
        var cat = $(this).data('cat') || '';
        $('#aif-threads-grid').data('cat', cat).data('tag','');
        $('.aif-cat-btn').removeClass('active');
        $('.aif-cat-btn[data-cat="'+cat+'"]').addClass('active');
        _busy = false;
        loadGrid(1);
    });

    // Pagination
    $(document).on('click', '.aif-pg-btn', function(e) {
        e.preventDefault();
        _busy = false;
        loadGrid(parseInt($(this).data('page')));
    });



    /* NEW THREAD FORM */
    $(document).on('click','#aif-toggle-form',function(){
        var open=$('#aif-new-thread-form').is(':visible');
        $('#aif-new-thread-form').slideToggle(180);$(this).text(open?'+ Nuevo Hilo':'✕ Cerrar');
    });
    $(document).on('click','#aif-cancel-thread',function(){
        $('#aif-new-thread-form').slideUp(180);$('#aif-toggle-form').text('+ Nuevo Hilo');
        $('#aif-thread-form')[0].reset();resetPrev();
    });
    function resetPrev(){$('#aif-image-preview').hide();$('#aif-image-placeholder').show();$('#aif-preview-img').attr('src','');}
    $(document).on('change','#aif-image',function(){
        var file=this.files[0];if(!file){resetPrev();return;}
        var r=new FileReader();r.onload=function(e){$('#aif-preview-img').attr('src',e.target.result);$('#aif-image-placeholder').hide();$('#aif-image-preview').show();};r.readAsDataURL(file);
    });
    $(document).on('click','#aif-remove-img',function(e){e.stopPropagation();$('#aif-image').val('');resetPrev();});
    $(document).on('dragover','#aif-image-drop',function(e){e.preventDefault();$(this).addClass('dragover');});
    $(document).on('dragleave','#aif-image-drop',function(){$(this).removeClass('dragover');});
    $(document).on('drop','#aif-image-drop',function(e){
        e.preventDefault();$(this).removeClass('dragover');
        var f=e.originalEvent.dataTransfer.files[0];
        if(f&&f.type.startsWith('image/')){$('#aif-image')[0].files=e.originalEvent.dataTransfer.files;$('#aif-image').trigger('change');}
    });
    $(document).on('submit','#aif-thread-form',function(e){
        e.preventDefault();
        var $btn=$('#aif-submit-thread'),$n=$('#aif-thread-notice');
        var fd=new FormData(this);fd.append('action','aif_submit_thread');fd.append('nonce',postNonce());
        $btn.prop('disabled',true).html('<span class="aif-spinner"></span> Enviando...');$n.hide().removeClass('success error');
        $.ajax({url:ajaxUrl(),type:'POST',data:fd,processData:false,contentType:false,
            success:function(r){if(r.success){$n.addClass('success').text(r.data.message).show();$('#aif-thread-form')[0].reset();resetPrev();$btn.prop('disabled',false).text('Enviar hilo');}else{$n.addClass('error').text(r.data.message).show();$btn.prop('disabled',false).text('Enviar hilo');}},
            error:function(){$n.addClass('error').text('Error de conexión.').show();$btn.prop('disabled',false).text('Enviar hilo');}
        });
    });

    /* REPLY FORMS */
    $(document).on('click','#aif-toggle-reply-form',function(){var $w=$('#aif-reply-form-wrap'),o=$w.is(':visible');$w.slideToggle(150);if(!o)fm($w);$(this).text(o?'Responder al hilo':'✕ Cerrar');});
    $(document).on('click','#aif-toggle-reply-bottom',function(){var $w=$('#aif-bottom-form'),o=$w.is(':visible');$w.slideToggle(150);if(!o)fm($w);$(this).text(o?'+ Agregar respuesta':'✕ Cerrar');});
    $(document).on('click','.aif-sub-reply-btn',function(){var $w=$('#sub-form-'+$(this).data('parent')),o=$w.is(':visible');$('.aif-sub-reply-form-wrap').not($w).slideUp(120);$w.slideToggle(150);if(!o)fm($w);});
    function fm($w){$w.find('.aif-field-thread-id').val($w.data('thread')||0);$w.find('.aif-field-parent-id').val($w.data('parent')||0);}
    $(document).on('click','.aif-btn-cancel-reply',function(){$(this).closest('.aif-reply-form-wrap,.aif-sub-reply-form-wrap,.aif-bottom-form').slideUp(150);var f=$(this).closest('form')[0];if(f)f.reset();});
    $(document).on('change','.aif-reply-img-input',function(){
        var file=this.files[0],$f=$(this).closest('form'),$p=$f.find('.aif-reply-img-preview'),$i=$p.find('.aif-reply-preview-img');
        if(!file){$p.hide();return;}if(file.size>50*1024*1024){$f.find('.aif-form-notice').addClass('error').text('⚠️ Mayor a 50MB.').show();$(this).val('');return;}
        $f.find('.aif-form-notice').hide().removeClass('error');
        var r=new FileReader();r.onload=function(e){if(file.type.startsWith('image/')){$i.attr('src',e.target.result);$p.show();}};r.readAsDataURL(file);
    });
    $(document).on('click','.aif-remove-reply-img',function(){var $f=$(this).closest('form');$f.find('.aif-reply-img-input').val('');$f.find('.aif-reply-img-preview').hide();});
    $(document).on('submit','.aif-reply-form',function(e){
        e.preventDefault();var $form=$(this),$btn=$form.find('.aif-btn-submit-reply'),$n=$form.find('.aif-form-notice');
        var fd=new FormData(this);fd.append('action','aif_submit_reply');fd.append('nonce',postNonce());
        $btn.prop('disabled',true).html('<span class="aif-spinner"></span>');$n.hide().removeClass('success error');
        $.ajax({url:ajaxUrl(),type:'POST',data:fd,processData:false,contentType:false,
            success:function(r){if(r.success){$n.addClass('success').text(r.data.message).show();$form[0].reset();$form.find('.aif-reply-img-preview').hide();$btn.prop('disabled',false).text('Enviar respuesta');}else{$n.addClass('error').text(r.data.message).show();$btn.prop('disabled',false).text('Enviar respuesta');}},
            error:function(){$n.addClass('error').text('Error de conexión.').show();$btn.prop('disabled',false).text('Enviar respuesta');}
        });
    });

    /* QUOTE */
    $(document).on('click','.aif-quote-btn',function(){
        var rid=$(this).data('reply'),auth=$(this).data('author'),$w=$('#aif-reply-form-wrap');
        $w.slideDown(150);fm($w);var $ta=$w.find('textarea');
        $ta.val('>>#'+String(rid).padStart(5,'0')+' ('+auth+')\n'+$ta.val());$ta.focus();
        $ta[0].scrollIntoView({behavior:'smooth',block:'center'});
    });

    /* STARS */
    $(document).on('mouseenter','.aif-star--interactive',function(){var v=$(this).data('value');$(this).closest('.aif-rating').find('.aif-star--interactive').each(function(){$(this).toggleClass('aif-star-hover',$(this).data('value')<=v);});}).on('mouseleave','.aif-rating',function(){$(this).find('.aif-star--interactive').removeClass('aif-star-hover');});
    $(document).on('click','.aif-star--interactive',function(){
        var val=$(this).data('value'),pid=$(this).data('post'),$w=$(this).closest('.aif-rating');
        $.post(ajaxUrl(),{action:'aif_rate_thread',post_id:pid,rating:val,nonce:postNonce()},function(r){
            if(r.success){var a=parseFloat(r.data.avg),c=r.data.count,h='';for(var i=1;i<=5;i++){h+='<span class="aif-star '+(a>=i?'aif-star--filled':(a>=i-0.5?'aif-star--half':''))+'">★</span>';}h+='<span class="aif-rating-label">'+a.toFixed(1)+' ('+c+')</span>';$w.html(h);}
            else{alert(r.data&&r.data.message?r.data.message:'Ya votaste.');}
        });
    });

    /* LIGHTBOX */
    $(document).on('click','.aif-responsive-img',function(e){e.preventDefault();openLB($(this).data('full')||$(this).attr('src'));});
    function openLB(src){$('#aif-lightbox-img').attr('src',src);$('#aif-lightbox').fadeIn(180);$('body').css('overflow','hidden');}
    function closeLB(){$('#aif-lightbox').fadeOut(150);$('body').css('overflow','');setTimeout(function(){$('#aif-lightbox-img').attr('src','');},200);}
    $(document).on('click','.aif-lightbox-close,.aif-lightbox-bg,#aif-lightbox-img',closeLB);

    /* DOWNLOAD */
    window._aifDlFiles=[];
    $(document).on('click','#aif-dl-media',function(){
        var tid=$(this).data('thread'),nonce=$(this).data('nonce');window._aifDlFiles=[];
        $('#aif-dl-modal-body').html('<p style="padding:12px;font-family:var(--aif-font-mono)">⏳ Cargando...</p>');
        $('#aif-dl-modal').fadeIn(180);$('body').css('overflow','hidden');
        $.post(ajaxUrl(),{action:'aif_get_media',thread_id:tid,nonce:nonce},function(res){
            if(!res.success||!res.data.files||!res.data.files.length){$('#aif-dl-modal-body').html('<p style="padding:12px">No hay archivos.</p>');return;}
            window._aifDlFiles=res.data.files;var files=res.data.files;
            var html='<div class="aif-dl-all-bar"><span class="aif-dl-all-count">'+files.length+' archivo'+(files.length!==1?'s':'')+'</span><button type="button" class="aif-btn aif-btn-sm aif-dl-all-btn" id="aif-dl-all-btn">⬇ Descargar todo</button></div>';
            $.each(files,function(i,f){var ext=f.name.split('.').pop().toLowerCase(),isImg=['jpg','jpeg','png','gif','webp'].indexOf(ext)!==-1;html+='<div class="aif-dl-item">'+(isImg?'<img class="aif-dl-thumb" src="'+f.url+'" loading="lazy" alt="">':'<div class="aif-dl-thumb aif-dl-thumb-video">🎬</div>')+'<div class="aif-dl-info"><div class="aif-dl-name" title="'+f.name+'">'+f.name+'</div><div class="aif-dl-source">'+f.source+'</div></div><a href="'+f.url+'" download="'+f.name+'" target="_blank" rel="noopener" class="aif-dl-link">⬇</a></div>';});
            $('#aif-dl-modal-body').html(html);
        }).fail(function(){$('#aif-dl-modal-body').html('<p style="padding:12px">Error.</p>');});
    });
    $(document).on('click','#aif-dl-all-btn',function(){
        var files=window._aifDlFiles;if(!files||!files.length)return;
        var $btn=$(this);$btn.prop('disabled',true).text('⏳...');
        var i=0;function dl(){if(i>=files.length){$btn.prop('disabled',false).text('⬇ Descargar todo');return;}var f=files[i++],a=document.createElement('a');a.href=f.url;a.download=f.name;a.style.display='none';document.body.appendChild(a);a.click();setTimeout(function(){document.body.removeChild(a);},100);setTimeout(dl,900);}dl();
    });
    function closeDL(){$('#aif-dl-modal').fadeOut(150);$('body').css('overflow','');}
    $(document).on('click','.aif-dl-modal-bg,.aif-dl-modal-close',closeDL);
    $(document).on('keydown',function(e){if(e.key==='Escape'){closeLB();closeDL();}});

})(jQuery);
