/** Local-first product editor. Canonical document geometry never depends on the viewport. */
( function () {
    'use strict';
    var config = window.petshopPersonalizerConfig;
    if ( ! config || ! window.fabric ) { return; }
    var product = config.product, text = config.i18n, CANVAS_SIZE = 720, PRINT_AREA_RATIO = 0.76, VIEW_MARGIN = 1.4;
    var $ = function ( selector ) { return document.querySelector( selector ); };
    var $$ = function ( selector ) { return Array.from( document.querySelectorAll( selector ) ); };
    var button = function ( action ) { return $( '[data-action="' + action + '"]' ); };
    var dom = {};
    var state = { canvas: null, printArea: null, productionArea: null, safetyArea: null, guides: [], maskImage: null, safetySample: null, cutSample: null,
        assets: {}, history: [], historyIndex: -1, restoring: false, busy: true, selectedId: null, confirmed: null,
        panel: '', view: { width: CANVAS_SIZE, height: CANVAS_SIZE }, baseViewport: [1,0,0,1,0,0], zoom: 1, pan: false, dragging: null, saveTimer: null, pendingSave: false, draftRevision: 0, db: null, requestId: null };
    // Same fixed geometry as the template's lock action; aria-pressed switches open/closed.
    var LOCK_ICON = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="5" y="10" width="14" height="11" rx="2"/><path class="pe-lock-closed" d="M8 10V7a4 4 0 0 1 8 0v3"/><path class="pe-lock-open" d="M8 10V7a4 4 0 0 1 7.5-2"/></svg>';
    var draftKey = config.sessionKey + ':' + product.productId;
    var configKey = JSON.stringify( [product.widthMm, product.heightMm, product.dpi, product.bleedMm, product.safeMarginMm, product.maskUrl, product.mockupUrl] );
    function uuid() {
        if (window.crypto.randomUUID) { return window.crypto.randomUUID(); }
        var bytes = window.crypto.getRandomValues(new Uint8Array(16)); bytes[6] = (bytes[6] & 15) | 64; bytes[8] = (bytes[8] & 63) | 128;
        var hex = Array.from(bytes, function(value) { return value.toString(16).padStart(2, '0'); }).join('');
        return hex.slice(0,8) + '-' + hex.slice(8,12) + '-' + hex.slice(12,16) + '-' + hex.slice(16,20) + '-' + hex.slice(20);
    }
    function announce( value ) { dom.status.textContent = value || ''; }
    function artObjects() { return state.canvas.getObjects().filter( function ( item ) { return ! item.petshopGuide; } ); }
    // Objects that print: an empty text box stays editable but is left out of the art.
    function printableObjects() { return artObjects().filter( function ( item ) { return !isText(item) || item.text.trim() !== ''; } ); }
    function selected() { return artObjects().find( function ( item ) { return item.editorId === state.selectedId; } ) || null; }
    function isText( item ) { return item && item.type !== 'image'; }
    function raiseGuides() { state.guides.forEach( function ( item ) { state.canvas.bringToFront( item ); } ); }
    function lockObject( item, value ) {
        item.editorLocked = value;
        item.set( { lockMovementX: value, lockMovementY: value, lockScalingX: value, lockScalingY: value, lockRotation: value, hasControls: ! value, editable: ! value } );
    }
    document.addEventListener( 'DOMContentLoaded', function () { init().catch( function () { announce( text.error ); dom.root.setAttribute( 'aria-busy', 'false' ); } ); } );
    async function init() {
        dom.root = $( '[data-petshop-personalizer]' ); dom.stage = $( '[data-stage]' ); dom.status = $( '[data-status]' );
        dom.warnings = $( '[data-warnings]' ); dom.panel = $( '#editor-panel' ); dom.session = $( '[data-session-status]' );
        announce( text.loading );
        await Promise.all( product.fonts.map( function ( font ) { return document.fonts.load( '20px "' + font + '"' ); } ) );
        state.canvas = new fabric.Canvas( 'petshop-personalizer-canvas', { width: CANVAS_SIZE, height: CANVAS_SIZE, backgroundColor: '#ffffff', preserveObjectStacking: true, selection: false, uniformScaling: true } );
        state.canvas.upperCanvasEl.setAttribute( 'aria-hidden', 'true' );
        var ratio = totalWidthMm() / totalHeightMm(), areaW = CANVAS_SIZE * PRINT_AREA_RATIO, areaH = areaW / ratio;
        if ( areaH > CANVAS_SIZE * PRINT_AREA_RATIO ) { areaH = CANVAS_SIZE * PRINT_AREA_RATIO; areaW = areaH * ratio; }
        layoutAreas( areaW, areaH ); setupView();
        if ( product.mockupUrl ) {
            var bg = new fabric.Image( await loadImage( product.mockupUrl ) );
            var scale = Math.min( CANVAS_SIZE / bg.width, CANVAS_SIZE / bg.height );
            bg.set( { originX: 'center', originY: 'center', left: CANVAS_SIZE / 2, top: CANVAS_SIZE / 2, scaleX: scale, scaleY: scale } );
            state.canvas.setBackgroundImage( bg, state.canvas.renderAll.bind( state.canvas ) );
        }
        if ( product.maskUrl ) { state.maskImage = await loadImage( product.maskUrl ); state.safetySample = buildSafetySample( state.maskImage, product.safeMarginMm || 0 ); state.cutSample = buildSafetySample( state.maskImage, 0 ); }
        if ( product.bleedMm > 0 ) { state.guides.push( makeGuide( state.productionArea, '#a86618', 1.5 ) ); }
        if ( state.maskImage ) { state.guides.push(maskGuide(state.maskImage, state.printArea, '#17676a')); }
        else { state.guides.push.apply( state.guides, contrastGuide( state.printArea ) ); }
        if ( product.safeMarginMm > 0 ) { state.guides.push(state.safetySample ? maskGuide(state.safetySample, state.printArea, '#17676a') : makeGuide( state.safetyArea, '#17676a', 1.5 )); }
        state.guides.forEach( function ( guide ) { state.canvas.add( guide ); } ); bind();
        try {
            state.db = await openDraftDb(); await clearExpiredDrafts(); var draft = await readDraft();
            if ( draft && draft.expires > Date.now() && draft.configKey === configKey ) {
                state.assets = draft.assets || {};
                Object.values( state.assets ).forEach( function ( asset ) { asset.url = URL.createObjectURL( asset.blob ); asset.token = ''; } );
                await restoreDocument( draft.design ); dom.session.textContent = text.restored;
            } else if ( draft ) { await deleteDraft(); dom.session.textContent = text.expired; }
        } catch ( error ) { dom.session.textContent = text.storageError; }
        commit( false ); fitStage(); new ResizeObserver( fitStage ).observe( dom.stage );
        new ResizeObserver(function(entries) { dom.root.style.setProperty('--pe-footer-height', entries[0].target.getBoundingClientRect().height + 'px'); }).observe($('.pe-footer'));
        setBusy( false ); announce( artObjects().length ? '' : text.empty ); preloadPhotos();
    }
    function bind() {
        dom.root.addEventListener( 'click', function ( event ) {
            var panel = event.target.closest( '[data-panel]' );
            if ( panel && ! panel.disabled ) { openPanel( state.panel === panel.dataset.panel ? '' : panel.dataset.panel ); return; }
            var action = event.target.closest( '[data-action]' );
            if ( action && ! action.disabled && actions[action.dataset.action] ) {
                Promise.resolve().then( actions[action.dataset.action] ).catch( function ( error ) { announce( error.message || text.error ); setBusy( false ); } );
            }
        } );
        $( '[data-upload]' ).addEventListener( 'change', function ( event ) { addFiles( Array.from( event.target.files ) ).finally( function () { event.target.value = ''; } ); } );
        [ $( '[data-dropzone]' ), dom.stage ].forEach( function ( zone ) {
            zone.addEventListener( 'dragover', function ( event ) {
                if ( !product.allowImage || state.busy || !Array.from( event.dataTransfer.types ).includes( 'Files' ) ) { return; }
                event.preventDefault(); event.dataTransfer.dropEffect = 'copy'; zone.classList.add( 'pe-dragover' ); announce( text.dropHere );
            } );
            zone.addEventListener( 'dragleave', function () { zone.classList.remove( 'pe-dragover' ); } );
            zone.addEventListener( 'drop', function ( event ) {
                zone.classList.remove( 'pe-dragover' ); if ( !product.allowImage || state.busy || !event.dataTransfer.files.length ) { return; }
                event.preventDefault(); announce( '' ); addFiles( Array.from( event.dataTransfer.files ) );
            } );
        } );
        $( '[data-quantity]' ).addEventListener( 'input', renderReviewSummary ); bindCarousel();
        $( '[data-pack]' ).addEventListener( 'change', selectPack );
        $( '[data-observation]' ).addEventListener( 'input', function () { $('[data-observation]').setCustomValidity(''); $('[data-observation-error]').hidden = true; } );
        // `input` previews on the canvas while typing; `change` records one history step.
        $$( '[data-prop]' ).forEach( function ( input ) {
            input.addEventListener( 'input', function () { changeProperty( input, true ); } );
            input.addEventListener( 'change', function () { changeProperty( input, false ); } );
        } );
        var hexChange = function ( live ) { return function ( event ) {
            if ( ! /^#[a-f0-9]{6}$/i.test( event.target.value ) ) { if ( !live ) { event.target.setCustomValidity( text.colorError ); event.target.reportValidity(); } return; }
            event.target.setCustomValidity( '' ); apply( function ( item ) { item.set( 'fill', event.target.value ); }, live );
        }; };
        $( '[data-hex]' ).addEventListener( 'input', hexChange( true ) ); $( '[data-hex]' ).addEventListener( 'change', hexChange( false ) );
        var widthChange = function ( live ) { return function ( event ) {
            var value = Number( event.target.value );
            if ( event.target.value === '' || ! Number.isFinite( value ) || value <= 0 || value > product.widthMm * 20 ) { if ( !live ) { syncProperties(); } return; }
            apply( function ( item ) { item.scale( value / product.widthMm * state.printArea.width / item.width ); }, live );
        }; };
        $( '[data-width]' ).addEventListener( 'input', widthChange( true ) ); $( '[data-width]' ).addEventListener( 'change', widthChange( false ) );
        var fontSizeChange = function ( live ) { return function ( event ) {
            var value = Number( event.target.value ), item = selected();
            if ( !item || event.target.value === '' || !event.target.checkValidity() ) { if ( !live ) { event.target.reportValidity(); syncProperties(); } return; }
            apply( function ( target ) { target.set( 'fontSize', value / product.heightMm * state.printArea.height / target.scaleY ); }, live );
        }; };
        $( '[data-font-size]' ).addEventListener( 'input', fontSizeChange( true ) ); $( '[data-font-size]' ).addEventListener( 'change', fontSizeChange( false ) );
        state.canvas.on( 'selection:created', onSelection ); state.canvas.on( 'selection:updated', onSelection );
        state.canvas.on( 'selection:cleared', function () { state.selectedId = null; syncProperties(); renderLayers(); } );
        state.canvas.on( 'object:modified', function () { commit(); } );
        state.canvas.on( 'text:editing:exited', function () { commit(); } );
        ['object:scaling', 'object:moving', 'object:rotating', 'text:changed'].forEach( function ( name ) { state.canvas.on( name, renderWarnings ); } );
        state.canvas.on( 'mouse:down', function ( event ) { if ( state.pan && !state.busy ) { state.dragging = fabric.util.getPointer(event.e); } } );
        state.canvas.on( 'mouse:move', function ( event ) {
            if ( ! state.dragging || state.busy ) { return; }
            var point = fabric.util.getPointer(event.e), rect = state.canvas.upperCanvasEl.getBoundingClientRect();
            state.canvas.relativePan( new fabric.Point( ( point.x - state.dragging.x ) * state.view.width / rect.width, ( point.y - state.dragging.y ) * state.view.height / rect.height ) );
            state.dragging = point;
        } );
        state.canvas.on( 'mouse:up', function () { state.dragging = null; } );
        state.canvas.on( 'mouse:wheel', function ( event ) { if ( event.e.ctrlKey || event.e.metaKey ) { setZoom( state.zoom * ( event.e.deltaY > 0 ? 0.9 : 1.1 ) ); event.e.preventDefault(); } } );
        document.addEventListener( 'keydown', function ( event ) {
            if ( /INPUT|TEXTAREA|SELECT/.test( event.target.tagName ) || ( state.canvas.getActiveObject() && state.canvas.getActiveObject().isEditing ) || state.busy ) { return; }
            if ( event.key === 'Escape' ) { actions.closePanel(); return; }
            if ( event.ctrlKey || event.metaKey ) {
                if ( event.key.toLowerCase() === 'z' ) { event.preventDefault(); historyMove( event.shiftKey ? 1 : -1 ).catch( function () { announce( text.error ); } ); }
                if ( event.key.toLowerCase() === 'y' ) { event.preventDefault(); historyMove( 1 ).catch( function () { announce( text.error ); } ); }
                if ( event.key.toLowerCase() === 'd' ) { event.preventDefault(); actions.duplicate().catch( function () { announce( text.error ); } ); }
                return;
            }
            if ( event.key === 'Delete' || event.key === 'Backspace' ) { event.preventDefault(); actions.remove(); }
            if ( /^Arrow/.test( event.key ) && selected() ) {
                event.preventDefault(); mutate( function ( item ) { var step = event.shiftKey ? 10 : 1;
                    if ( event.key === 'ArrowLeft' ) { item.left -= step; } if ( event.key === 'ArrowRight' ) { item.left += step; }
                    if ( event.key === 'ArrowUp' ) { item.top -= step; } if ( event.key === 'ArrowDown' ) { item.top += step; }
                } );
            }
        } );
        window.addEventListener( 'beforeunload', function ( event ) { if ( state.pendingSave ) { event.preventDefault(); event.returnValue = text.leave; } } );
        document.addEventListener( 'visibilitychange', function () { if ( document.hidden && state.pendingSave ) { saveDraft(); } } );
        var pinch = null;
        function pair( e ) { var a = e.touches[0], b = e.touches[1]; return { x: (a.clientX + b.clientX) / 2, y: (a.clientY + b.clientY) / 2, distance: Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY) }; }
        dom.stage.addEventListener( 'touchstart', function ( e ) { if ( !state.busy && e.touches.length === 2 ) { pinch = pair(e); e.preventDefault(); } }, { passive: false } );
        dom.stage.addEventListener( 'touchmove', function ( e ) { if ( !state.busy && e.touches.length === 2 && pinch ) {
            e.preventDefault(); var next = pair(e), rect = state.canvas.upperCanvasEl.getBoundingClientRect();
            setZoom( state.zoom * next.distance / pinch.distance ); state.canvas.relativePan( new fabric.Point( (next.x - pinch.x) * state.view.width / rect.width, (next.y - pinch.y) * state.view.height / rect.height ) ); pinch = next;
        } }, { passive: false } );
        dom.stage.addEventListener( 'touchend', function () { pinch = null; } );
    }
    async function addFiles( files ) {
        if ( !files.length ) { return; } setBusy( true );
        try { for ( var file of files ) { await addImage( file ); } }
        catch ( error ) { announce( error.message || text.invalidFile ); }
        finally { setBusy( false ); }
    }
    function fitStage() {
        if ( ! state.canvas || ! dom.stage.clientWidth || $( '[data-workspace]' ).hidden ) { return; }
        var view = state.view, scale = Math.min( ( dom.stage.clientWidth - 16 ) / view.width, ( dom.stage.clientHeight - 16 ) / view.height, 1 );
        scale = Math.max( scale, 180 / Math.max( view.width, view.height ) );
        state.canvas.setDimensions( { width: Math.round( view.width * scale ) + 'px', height: Math.round( view.height * scale ) + 'px' }, { cssOnly: true } ); state.canvas.calcOffset(); state.canvas.requestRenderAll();
    }
    /** Crops the visible canvas to the product band; the document (and mockup contract) stays square. */
    function setupView() {
        var area = state.productionArea;
        var width = Math.min( CANVAS_SIZE, Math.round( Math.max( area.width * VIEW_MARGIN, CANVAS_SIZE / 2 ) ) );
        var height = Math.min( CANVAS_SIZE, Math.round( Math.max( area.height * VIEW_MARGIN, CANVAS_SIZE / 2 ) ) );
        state.view = { width: width, height: height }; state.baseViewport = [1, 0, 0, 1, -( CANVAS_SIZE - width ) / 2, -( CANVAS_SIZE - height ) / 2];
        state.canvas.setDimensions( { width: width, height: height }, { backstoreOnly: true } ); state.canvas.setViewportTransform( state.baseViewport.slice() );
        dom.root.style.setProperty( '--pe-view-ratio', String( width / height ) );
    }
    function openPanel( name ) {
        state.panel = name; dom.panel.hidden = ! name;
        $$( '[data-pane]' ).forEach( function ( pane ) { pane.hidden = pane.dataset.pane !== name; } );
        $$( '[data-panel]' ).forEach( function ( entry ) { entry.setAttribute( 'aria-expanded', String( entry.dataset.panel === name ) ); } );
        if ( name ) { $( '[data-panel-title]' ).textContent = $( '[data-panel="' + name + '"]' ).lastChild.textContent; }
        syncProperties();
        fitStage();
        if ( name && window.matchMedia( '(max-width: 1023px)' ).matches ) { window.requestAnimationFrame( function () { dom.stage.scrollIntoView( { block: 'start' } ); } ); }
    }
    function onSelection( event ) {
        var item = event.selected && event.selected[0]; if ( state.busy || ! item || item.petshopGuide ) { return; }
        state.selectedId = item.editorId; syncProperties(); renderLayers();
    }
    function selectObject( item ) { state.selectedId = item.editorId; state.canvas.setActiveObject( item ); syncProperties(); renderLayers(); state.canvas.requestRenderAll(); }
    function syncProperties() {
        var item = selected(); $( '[data-selection-tools]' ).hidden = !item || !!state.panel;
        button('editSelection').disabled = state.busy || !item;
        $( '[data-properties]' ).hidden = ! item; if ( ! item ) { return; }
        $( '[data-text-properties]' ).hidden = ! isText( item );
        $$( '[data-prop]' ).forEach( function ( input ) {
            input.disabled = !! item.editorLocked; if ( !isText(item) && input.closest('[data-text-properties]') ) { return; }
            var value = item.get( input.dataset.prop ); input.value = input.dataset.prop === 'angle' ? Math.round( value ) : value;
        } );
        $( '[data-hex]' ).value = isText( item ) ? item.fill : '#17676a'; $( '[data-hex]' ).disabled = !! item.editorLocked;
        $( '[data-font-size]' ).disabled = !! item.editorLocked;
        if ( isText( item ) ) { $( '[data-font-size]' ).value = ( item.fontSize * item.scaleY / state.printArea.height * product.heightMm ).toFixed(1); }
        $( '[data-width]' ).value = ( item.getScaledWidth() / state.printArea.width * product.widthMm ).toFixed(1); $( '[data-width]' ).disabled = !! item.editorLocked;
        button('bold').setAttribute('aria-pressed', String(item.fontWeight === 'bold')); button('italic').setAttribute('aria-pressed', String(item.fontStyle === 'italic'));
        button('lock').setAttribute('aria-pressed', String(!!item.editorLocked));
        button('lock').setAttribute('aria-label', item.editorLocked ? text.unlock : text.lock);
        $('#editor-tooltip-lock').textContent = item.editorLocked ? text.unlock : text.lock;
        ['bold', 'italic', 'centerX', 'centerY', 'proportions', 'forward', 'backward', 'remove', 'duplicate'].forEach( function ( key ) { button(key).disabled = !! item.editorLocked; } );
    }
    function renderLayers() {
        var list = $('[data-layers]'); list.replaceChildren();
        artObjects().slice().reverse().forEach( function ( item ) {
            var li = document.createElement('li'), select = document.createElement('button'), label = document.createElement('span'), lock = document.createElement('button');
            select.type = lock.type = 'button'; select.disabled = lock.disabled = state.busy; label.className = 'pe-layer-name'; label.textContent = isText(item) ? (item.text.trim() || text.text) : text.image + ' ' + state.assets[item.assetId].name;
            select.setAttribute('aria-label', text.select + ': ' + label.textContent); select.setAttribute('aria-pressed', String(item.editorId === state.selectedId)); select.appendChild(label);
            select.addEventListener('click', function () { if (!state.busy) { selectObject(item); } });
            lock.className = 'pe-icon-button'; lock.innerHTML = LOCK_ICON; lock.setAttribute('aria-label', item.editorLocked ? text.unlock : text.lock); lock.setAttribute('aria-pressed', String(!!item.editorLocked));
            lock.addEventListener('click', function () { if(state.busy) { return; } lockObject(item, !item.editorLocked); selectObject(item); commit(); }); li.append(select, lock); list.appendChild(li);
        } );
    }
    function renderImages() {
        var list = $('[data-image-list]'); list.replaceChildren();
        artObjects().filter( function ( item ) { return item.type === 'image'; } ).forEach( function ( item ) {
            var btn = document.createElement('button'), img = document.createElement('img'); btn.type = 'button'; btn.disabled = state.busy; img.src = state.assets[item.assetId].url; img.alt = state.assets[item.assetId].name;
            btn.appendChild(img); btn.addEventListener('click', function () { if(!state.busy) { selectObject(item); } }); list.appendChild(btn);
        } );
    }
    function changeProperty( input, live ) {
        if ( !input.checkValidity() || ( input.type === 'number' && input.value === '' ) ) { if ( !live ) { input.reportValidity(); syncProperties(); } return; }
        var value = input.type === 'number' ? Number(input.value) : input.value;
        if ( input.dataset.prop === 'fontFamily' && !product.fonts.includes(value) ) { return; }
        if ( input.dataset.prop === 'text' && !value.trim() ) { if ( !live ) { syncProperties(); } return; }
        apply( function ( item ) { item.set(input.dataset.prop, value); }, live );
    }
    /** Live changes only redraw; the matching `change` event commits them to history and the draft. */
    function apply( callback, live ) {
        if ( !live ) { mutate( callback ); return; }
        var item = selected(); if ( !item || item.editorLocked || state.busy ) { return; }
        callback( item ); item.setCoords(); state.canvas.requestRenderAll(); renderWarnings(); renderLayers(); updateButtons();
    }
    function decorate( item, id, locked ) {
        item.editorId = id || uuid(); item.set({ originX: 'center', originY: 'center', cornerSize: 14, transparentCorners: false, cornerColor: '#17676a', borderColor: '#17676a', lockScalingFlip: true, lockUniScaling: true, minScaleLimit: 0.01 });
        item.setControlsVisibility({ ml: false, mr: false, mt: false, mb: false }); lockObject(item, !!locked);
        if (state.maskImage) { item.clipPath = new fabric.Image(state.maskImage, { absolutePositioned: true, left: state.printArea.left, top: state.printArea.top, scaleX: state.printArea.width / state.maskImage.width, scaleY: state.printArea.height / state.maskImage.height }); }
        return item;
    }
    function addText() {
        if ( !product.allowText || state.busy ) { return; } var a = state.printArea;
        // New boxes start empty: the buyer types the text in the panel.
        var item = decorate( new fabric.Textbox('', { width: a.width * .65, fontFamily: product.fonts[0], fill: '#17676a', fontSize: a.height * .11, textAlign: 'center', left: a.left + a.width / 2, top: a.top + a.height / 2 }) );
        state.canvas.add(item); selectObject(item); commit(); openPanel('text'); $('[data-prop="text"]').focus(); $('[data-prop="text"]').select();
    }
    async function addImage( file ) {
        if ( !product.allowImage || !/^(image\/jpeg|image\/png|image\/webp)$/.test(file.type) || file.size > product.maxUploadBytes ) { throw new Error(text.invalidFile); }
        var bytes = Object.values(state.assets).reduce(function (sum, asset) { return sum + asset.blob.size; }, file.size);
        if ( bytes > product.maxAssetsBytes ) { throw new Error(text.limit); }
        var url = URL.createObjectURL(file), image;
        try { image = await loadImage(url); } catch (error) { URL.revokeObjectURL(url); throw new Error(text.invalidFile); }
        var pixels = Object.values(state.assets).reduce(function (sum, asset) { return sum + asset.width * asset.height; }, image.width * image.height);
        if ( image.width * image.height > product.maxMegapixels * 1000000 || pixels > product.maxMegapixels * 2000000 ) { URL.revokeObjectURL(url); throw new Error(text.limit); }
        var id = uuid(); state.assets[id] = { blob: file, url: url, name: file.name, width: image.width, height: image.height, token: '' };
        var item = decorate(new fabric.Image(image)), a = state.printArea; item.assetId = id;
        item.scale(Math.min(a.width * .6 / image.width, a.height * .6 / image.height)); item.set({ left: a.left + a.width / 2, top: a.top + a.height / 2 });
        state.canvas.add(item); selectObject(item); commit();
    }
    function designPayload() {
        var a = state.printArea;
        return { schema: 2, objects: artObjects().map(function (item) {
            var out = { id: item.editorId, type: isText(item) ? 'text' : 'image', left: (item.left - a.left) / a.width, top: (item.top - a.top) / a.height,
                width: item.width * item.scaleX / a.width, height: item.height * item.scaleY / a.height, angle: item.angle, locked: !!item.editorLocked };
            if ( isText(item) ) { Object.assign(out, { text: item.text, font: item.fontFamily, color: item.fill, fontSize: item.fontSize * item.scaleY / a.height, bold: item.fontWeight === 'bold', italic: item.fontStyle === 'italic', align: item.textAlign }); }
            else { out.assetId = item.assetId; } return out;
        }) };
    }
    async function restoreDocument( design ) {
        state.restoring = true;
        try {
            state.canvas.discardActiveObject(); artObjects().forEach(function (item) { state.canvas.remove(item); });
            for ( var source of design.objects ) {
                var a = state.printArea, item, options = { left: a.left + source.left * a.width, top: a.top + source.top * a.height, angle: source.angle };
                if ( source.type === 'text' ) {
                    item = new fabric.Textbox(source.text, Object.assign(options, { width: source.width * a.width, fontFamily: source.font, fontSize: source.fontSize * a.height, fill: source.color, textAlign: source.align, fontWeight: source.bold ? 'bold' : 'normal', fontStyle: source.italic ? 'italic' : 'normal' }));
                } else {
                    var asset = state.assets[source.assetId]; if ( !asset ) { throw new Error(text.error); }
                    var image = await loadImage(asset.url); item = new fabric.Image(image, options); item.assetId = source.assetId; item.set({ scaleX: source.width * a.width / image.width, scaleY: source.height * a.height / image.height });
                }
                decorate(item, source.id, source.locked); state.canvas.add(item);
            }
            raiseGuides(); state.selectedId = null;
        } finally { state.restoring = false; }
    }
    function commit( persist ) {
        if ( state.restoring ) { return; } raiseGuides(); artObjects().forEach(function (item) { item.setCoords(); });
        var json = JSON.stringify(designPayload());
        if ( state.history[state.historyIndex] !== json ) {
            state.history = state.history.slice(0, state.historyIndex + 1); state.history.push(json); if ( state.history.length > 50 ) { state.history.shift(); } state.historyIndex = state.history.length - 1;
            state.confirmed = null; state.requestId = null; if ( persist !== false ) { queueSave(); }
        }
        refresh();
    }
    function refresh() {
        state.canvas.requestRenderAll(); syncProperties(); renderLayers(); renderImages(); renderWarnings(); updateButtons();
        var empty = !artObjects().length;
        if ( empty && !dom.status.textContent ) { announce( text.empty ); } else if ( !empty && dom.status.textContent === text.empty ) { announce( '' ); }
    }
    function updateButtons() {
        button('undo').disabled = state.busy || state.historyIndex <= 0; button('redo').disabled = state.busy || state.historyIndex >= state.history.length - 1;
        button('review').disabled = state.busy || !printableObjects().length; button('cart').disabled = state.busy || !state.confirmed;
        button('reset').disabled = state.busy || !artObjects().length; $('[data-empty]').hidden = !!artObjects().length;
    }
    async function historyMove( delta ) {
        if ( state.busy ) { return; } var next = state.historyIndex + delta; if ( next < 0 || next >= state.history.length ) { return; } setBusy(true);
        try { await restoreDocument(JSON.parse(state.history[next])); state.historyIndex = next; state.confirmed = null; state.requestId = null; refresh(); queueSave(); } finally { setBusy(false); }
    }
    function renderWarnings() {
        dom.warnings.textContent = currentWarnings().join(' ');
    }
    function currentWarnings() {
        var low = artObjects().filter(function (item) {
            if ( item.type !== 'image' ) { return false; } var asset = state.assets[item.assetId];
            return asset.width < item.getScaledWidth() / state.printArea.width * product.widthMm / 25.4 * product.dpi || asset.height < item.getScaledHeight() / state.printArea.height * product.heightMm / 25.4 * product.dpi;
        }).map(function (item) { return state.assets[item.assetId].name; });
        var outside = textLeavesCut();
        return Array.from(new Set(low)).map(function (name) { return text.lowResolutionNamed.replace('%s', name); })
            .concat(outside ? [text.outsideWarning] : [], !outside && textLeavesSafety() ? [text.safetyWarning] : []);
    }
    function formatPrice( value ) {
        var c = config.currency, fixed = value.toFixed(c.decimals).split('.');
        var amount = fixed[0].replace(/\B(?=(\d{3})+(?!\d))/g, c.thousandSeparator) + (c.decimals > 0 ? c.decimalSeparator + fixed[1] : '');
        return c.format.replace('%1$s', c.symbol).replace('%2$s', amount);
    }
    // The pack (a WooCommerce variation) sets the unit price and the quantity limits; quantity counts packs.
    function currentPack() { var id = parseInt($('[data-pack]').value, 10); return config.packs.find(function (pack) { return pack.id === id; }) || null; }
    function selectPack() {
        var pack = currentPack(), quantity = $('[data-quantity]'); if ( !pack ) { return; }
        quantity.min = String(pack.min); if ( pack.max > 0 ) { quantity.max = String(pack.max); } else { quantity.removeAttribute('max'); }
        var value = parseInt(quantity.value, 10) || pack.min; quantity.value = String(Math.max(pack.min, pack.max > 0 ? Math.min(pack.max, value) : value));
        $('[data-pack-price]').textContent = formatPrice(pack.price); renderReviewSummary();
    }
    function observationValue() {
        var field = $('[data-observation]'), value = field.value.trim(), limits = config.observation, message = '';
        if ( value.length < limits.min ) { message = text.observationShort.replace('%d', limits.min); } else if ( value.length > limits.max ) { message = text.observationLong.replace('%d', limits.max); }
        field.setCustomValidity(message); $('[data-observation-error]').textContent = message; $('[data-observation-error]').hidden = !message;
        if ( message ) { field.setAttribute('aria-invalid', 'true'); field.focus(); announce(message); return null; }
        field.removeAttribute('aria-invalid'); return value;
    }
    function renderReviewSummary() {
        var quantity = Math.max(1, parseInt($('[data-quantity]').value, 10) || 1), warnings = currentWarnings(), box = $('[data-review-warnings]'), pack = currentPack();
        $('[data-review-pack]').textContent = pack ? pack.label : ''; $('[data-review-quantity]').textContent = String(quantity); $('[data-review-total]').textContent = pack ? formatPrice(pack.price * quantity) : '';
        box.querySelector('ul').replaceChildren.apply(box.querySelector('ul'), warnings.map(function (message) { var li = document.createElement('li'); li.textContent = message; return li; }));
        box.hidden = !warnings.length;
    }
    function setZoom( value ) { if(state.busy) { return; } state.zoom = Math.max(.5, Math.min(4, value)); state.canvas.zoomToPoint(new fabric.Point(state.view.width / 2, state.view.height / 2), state.zoom); $('[data-zoom]').textContent = Math.round(state.zoom * 100) + '%'; }
    function setBusy( value ) {
        state.busy = value; state.dragging = null; dom.root.setAttribute('aria-busy', String(value)); if ( state.canvas ) { state.canvas.skipTargetFind = value || state.pan; }
        button('edit').disabled = value; $('[data-quantity]').disabled = value; $('[data-pack]').disabled = value; $('[data-observation]').readOnly = value;
        $$('.pe-tools button, .pe-panel button, .pe-panel input, .pe-panel textarea, .pe-panel select, .pe-canvas-tools button, .pe-selection-tools button, .pe-empty button').forEach(function (input) { input.disabled = value; });
        if ( !value ) { button('addText').disabled = !product.allowText; $('[data-upload]').disabled = !product.allowImage; syncProperties(); } updateButtons();
    }
    async function request( payload ) {
        var response, body;
        try { response = await fetch(config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: payload }); }
        catch (error) { throw new Error(text.error); }
        try { body = await response.json(); } catch (error) { throw new Error(text.error); }
        if ( !response.ok || !body.success ) { throw new Error(body.data && body.data.message || text.error); } return body.data;
    }
    function form( action ) { var data = new FormData(); data.append('action', action); data.append('nonce', config.nonce); data.append('product_id', product.productId); return data; }
    async function review() {
        if ( state.busy || !printableObjects().length ) { return; } var design = designPayload();
        design.objects = design.objects.filter(function (item) { return item.type !== 'text' || item.text.trim() !== ''; }); var json = JSON.stringify(design);
        if ( product.productionWidthPx * product.productionHeightPx > product.maxMegapixels * 1000000 ) { throw new Error(text.limit); }
        if ( new Blob([json]).size > product.maxDesignBytes ) { throw new Error(text.limit); }
        setBusy(true); announce(text.uploading); state.canvas.discardActiveObject();
        try {
            await saveDraft(); var uploads = {}, ids = Array.from(new Set(design.objects.filter(function (item) { return item.type === 'image'; }).map(function (item) { return item.assetId; })));
            for ( var id of ids ) {
                var asset = state.assets[id];
                if ( !asset.token || asset.tokenExpires < Date.now() ) { var upload = form(config.uploadAction); upload.append('file', asset.blob, asset.name); var result = await request(upload); asset.token = result.token; asset.tokenExpires = Date.now() + 90 * 60000; }
                uploads[id] = asset.token;
            }
            // Artifacts are rendered from the full square document; the editor only shows a crop of it.
            var viewport = state.canvas.viewportTransform.slice(), artifacts;
            state.canvas.setDimensions({ width: CANVAS_SIZE, height: CANVAS_SIZE }, { backstoreOnly: true }); state.canvas.setViewportTransform([1,0,0,1,0,0]);
            try { artifacts = [await exportPreview(), await exportProduction()]; }
            finally { state.canvas.setDimensions({ width: state.view.width, height: state.view.height }, { backstoreOnly: true }); state.canvas.setViewportTransform(viewport); fitStage(); }
            var payload = form(config.draftAction); state.requestId = state.requestId || uuid();
            payload.append('design', json); payload.append('preview', artifacts[0]); payload.append('production', artifacts[1]); payload.append('uploads', JSON.stringify(uploads)); payload.append('request_id', state.requestId);
            state.confirmed = await request(payload); renderReviewSummary(); $('[data-review-image]').src = artifacts[0]; buildCarousel(artifacts[1]); $('[data-workspace]').hidden = true; $('[data-review]').hidden = false;
            button('review').hidden = true; button('cart').hidden = false; $('[data-review]').focus(); announce(text.ready);
        } finally { setBusy(false); }
    }
    // Review carousel: slide 1 is the flat preview; each valid product photo receives the art through 3 points.
    var carousel = { index: 0, slides: [], run: 0, failed: false }, photoSources = null;
    function preloadPhotos() {
        if ( !photoSources ) {
            photoSources = (product.photos || []).map(function (photo) { return Promise.all([loadImage(photo.url), loadImage(photo.cutoutUrl)]).catch(function () { return null; }); });
        }
        return photoSources;
    }
    function cutArea( productionUrl ) {
        return loadImage(productionUrl).then(function (image) {
            var canvas = document.createElement('canvas'); canvas.width = product.widthPx; canvas.height = product.heightPx;
            canvas.getContext('2d').drawImage(image, product.bleedInsetX, product.bleedInsetY, product.widthPx, product.heightPx, 0, 0, product.widthPx, product.heightPx);
            return canvas;
        });
    }
    // Art corners (top-left, top-right, bottom-center) go to the photo points; the art is opaque inside the cutout only.
    function composePhoto( photo, images, art ) {
        var width = images[0].naturalWidth, height = images[0].naturalHeight, w = art.width, h = art.height;
        var p = photo.points.map(function (point) { return [point[0] / 100 * width, point[1] / 100 * height]; });
        var a = (p[1][0] - p[0][0]) / w, b = (p[1][1] - p[0][1]) / w;
        var layer = document.createElement('canvas'), output = document.createElement('canvas'); layer.width = output.width = width; layer.height = output.height = height;
        var context = layer.getContext('2d'); context.fillStyle = '#ffffff'; context.fillRect(0, 0, width, height);
        context.setTransform(a, b, (p[2][0] - p[0][0] - a * w / 2) / h, (p[2][1] - p[0][1] - b * w / 2) / h, p[0][0], p[0][1]); context.drawImage(art, 0, 0);
        context.setTransform(1, 0, 0, 1, 0, 0); context.globalCompositeOperation = 'destination-in'; context.drawImage(images[1], 0, 0, width, height);
        var result = output.getContext('2d'); result.drawImage(images[0], 0, 0); result.drawImage(layer, 0, 0);
        return output;
    }
    function slideLabel( index, total ) { return text.slideOf.replace('%1$d', index + 1).replace('%2$d', total); }
    function showSlide( index, speak ) {
        var slides = carousel.slides, total = slides.length, dots = $('[data-carousel-dots]'), viewport = $('[data-carousel-viewport]');
        carousel.index = total ? (index + total) % total : 0;
        slides.forEach(function (slide, position) { slide.hidden = position !== carousel.index; slide.setAttribute('aria-label', slideLabel(position, total)); });
        $('[data-carousel-controls]').hidden = total < 2;
        if ( total < 2 ) { viewport.removeAttribute('tabindex'); } else { viewport.setAttribute('tabindex', '0'); }
        if ( dots.children.length !== total ) {
            var focused = dots.contains(document.activeElement);
            dots.replaceChildren.apply(dots, slides.map(function (slide, position) {
                var dot = document.createElement('button'); dot.type = 'button'; dot.className = 'pe-carousel__dot'; dot.textContent = String(position + 1);
                dot.setAttribute('aria-label', text.goToSlide.replace('%d', position + 1)); dot.addEventListener('click', function () { showSlide(position, true); }); return dot;
            }));
            if ( focused && dots.children[carousel.index] ) { dots.children[carousel.index].focus(); }
        }
        Array.from(dots.children).forEach(function (dot, position) { if ( position === carousel.index ) { dot.setAttribute('aria-current', 'true'); } else { dot.removeAttribute('aria-current'); } });
        if ( speak ) { $('[data-carousel-status]').textContent = slideLabel(carousel.index, total); }
    }
    function dropSlide( slide ) {
        var position = carousel.slides.indexOf(slide); if ( position < 0 ) { return; }
        carousel.slides.splice(position, 1); slide.remove();
        showSlide(carousel.index > position ? carousel.index - 1 : Math.min(carousel.index, carousel.slides.length - 1), false);
        if ( !carousel.failed ) { carousel.failed = true; $('[data-carousel-status]').textContent = text.photoUnavailable; }
    }
    function buildCarousel( productionUrl ) {
        var run = ++carousel.run, viewport = $('[data-carousel-viewport]'), first = viewport.querySelector('[data-slide]'), photos = product.photos || [];
        Array.from(viewport.children).forEach(function (child) { if ( child !== first ) { child.remove(); } });
        carousel.slides = [first]; carousel.failed = false; $('[data-carousel-status]').textContent = '';
        if ( photos.length ) {
            var sources = preloadPhotos(), art = cutArea(productionUrl);
            photos.forEach(function (photo, position) {
                var slide = document.createElement('div'); slide.className = 'pe-carousel__slide pe-carousel__slide--loading'; slide.setAttribute('data-slide', ''); slide.setAttribute('role', 'group');
                slide.setAttribute('aria-roledescription', first.getAttribute('aria-roledescription') || ''); slide.setAttribute('aria-busy', 'true'); slide.style.setProperty('--pe-ratio', String(photo.width / photo.height));
                var loader = document.createElement('span'); loader.className = 'pe-carousel__loader'; loader.textContent = text.photoLoading; slide.appendChild(loader);
                viewport.appendChild(slide); carousel.slides.push(slide);
                Promise.all([sources[position], art]).then(function (result) {
                    if ( run !== carousel.run ) { return; } if ( !result[0] ) { throw new Error(text.photoUnavailable); }
                    var canvas = composePhoto(photo, result[0], result[1]); canvas.className = 'pe-carousel__photo'; canvas.setAttribute('role', 'img'); canvas.setAttribute('aria-label', photo.alt);
                    slide.replaceChildren(canvas); slide.classList.remove('pe-carousel__slide--loading'); slide.removeAttribute('aria-busy');
                }).catch(function () { if ( run === carousel.run ) { dropSlide(slide); } });
            });
        }
        showSlide(0, false);
    }
    function bindCarousel() {
        var viewport = $('[data-carousel-viewport]'), swipe = null;
        $('[data-carousel-prev]').addEventListener('click', function () { showSlide(carousel.index - 1, true); });
        $('[data-carousel-next]').addEventListener('click', function () { showSlide(carousel.index + 1, true); });
        $('[data-carousel]').addEventListener('keydown', function (event) {
            if ( carousel.slides.length < 2 || (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') ) { return; }
            event.preventDefault(); showSlide(carousel.index + (event.key === 'ArrowRight' ? 1 : -1), true);
        });
        viewport.addEventListener('pointerdown', function (event) { swipe = { x: event.clientX, y: event.clientY }; });
        viewport.addEventListener('pointercancel', function () { swipe = null; });
        viewport.addEventListener('dragstart', function (event) { event.preventDefault(); });
        viewport.addEventListener('pointerup', function (event) {
            if ( !swipe ) { return; } var dx = event.clientX - swipe.x, dy = event.clientY - swipe.y; swipe = null;
            if ( carousel.slides.length > 1 && Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy) ) { showSlide(carousel.index + (dx < 0 ? 1 : -1), true); }
        });
    }
    async function addToCart() {
        if ( state.busy || !state.confirmed ) { return; } var quantity = $('[data-quantity]'), pack = currentPack();
        if ( !pack ) { $('[data-pack]').focus(); announce(text.packRequired); return; } if ( !quantity.checkValidity() ) { quantity.reportValidity(); return; }
        var observation = observationValue(); if ( observation === null ) { return; } setBusy(true);
        try { var payload = form(config.cartAction); payload.append('public_id', state.confirmed.publicId); payload.append('quantity', quantity.value); payload.append('variation_id', String(pack.id)); payload.append(config.observation.field, observation); var result = await request(payload); await deleteDraft(); state.pendingSave = false; window.location.assign(result.cartUrl); }
        catch (error) { setBusy(false); throw error; }
    }
    function mutate( callback ) { var item = selected(); if ( !item || item.editorLocked || state.busy ) { return; } callback(item); item.setCoords(); commit(); }
    var actions = {
        editSelection: function () { var item = selected(); if ( !item || state.busy ) { return; } openPanel(isText(item) ? 'text' : 'images'); button('closePanel').focus({ preventScroll: true }); },
        addText: addText, closePanel: function () { var previous = state.panel; openPanel(''); if ( previous ) { $('[data-panel="' + previous + '"]').focus(); } },
        bold: function () { mutate(function (item) { item.set('fontWeight', item.fontWeight === 'bold' ? 'normal' : 'bold'); }); },
        italic: function () { mutate(function (item) { item.set('fontStyle', item.fontStyle === 'italic' ? 'normal' : 'italic'); }); },
        remove: function () { mutate(function (item) { state.canvas.discardActiveObject(); state.canvas.remove(item); state.selectedId = null; }); },
        centerX: function () { mutate(function (item) { item.set('left', state.printArea.left + state.printArea.width / 2); }); },
        centerY: function () { mutate(function (item) { item.set('top', state.printArea.top + state.printArea.height / 2); }); },
        forward: function () { mutate(function (item) { state.canvas.moveTo(item, Math.min(artObjects().length - 1, artObjects().indexOf(item) + 1)); }); },
        backward: function () { mutate(function (item) { state.canvas.moveTo(item, Math.max(0, artObjects().indexOf(item) - 1)); }); },
        lock: function () { var item = selected(); if ( item && !state.busy ) { lockObject(item, !item.editorLocked); commit(); } },
        proportions: function () { mutate(function (item) { var scale = Math.min(item.scaleX, item.scaleY); item.set({ scaleX: scale, scaleY: scale }); }); },
        duplicate: async function () {
            var item = selected(); if ( !item || item.editorLocked || state.busy ) { return; }
            var design = designPayload(), source = design.objects.find(function (object) { return object.id === item.editorId; });
            var copy = Object.assign({}, source, { id: uuid(), left: source.left + .04, top: source.top + .04 }); design.objects.push(copy); setBusy(true);
            try { await restoreDocument(design); selectObject(artObjects().find(function (object) { return object.editorId === copy.id; })); commit(); } finally { setBusy(false); }
        },
        undo: function () { return historyMove(-1); }, redo: function () { return historyMove(1); },
        // Undoable, so no blocking confirmation: the status tells how to recover.
        reset: function () { if ( state.busy || !artObjects().length ) { return; } state.canvas.discardActiveObject(); artObjects().forEach(function (item) { state.canvas.remove(item); }); state.selectedId = null; commit(); announce(text.resetDone); },
        emptyText: function () { openPanel('text'); addText(); },
        emptyImage: function () { openPanel('images'); $('[data-upload]').click(); },
        zoomIn: function () { setZoom(state.zoom * 1.2); }, zoomOut: function () { setZoom(state.zoom / 1.2); },
        fit: function () { state.canvas.setViewportTransform(state.baseViewport.slice()); state.zoom = 1; $('[data-zoom]').textContent = '100%'; fitStage(); },
        pan: function () { state.pan = !state.pan; state.canvas.skipTargetFind = state.pan; state.canvas.defaultCursor = state.pan ? 'grab' : 'default'; button('pan').setAttribute('aria-pressed', String(state.pan)); dom.stage.classList.toggle('pe-panning', state.pan); if ( state.pan ) { state.canvas.discardActiveObject(); state.selectedId = null; syncProperties(); renderLayers(); state.canvas.requestRenderAll(); } announce(state.pan ? text.panMode : ''); },
        review: review, cart: addToCart,
        edit: function () { $('[data-review]').hidden = true; $('[data-workspace]').hidden = false; button('review').hidden = false; button('cart').hidden = true; announce(''); fitStage(); button('review').focus(); }
    };
    function openDraftDb() { return new Promise(function (resolve, reject) { var req = indexedDB.open('petshop-editor-session', 1); req.onupgradeneeded = function () { req.result.createObjectStore('drafts'); }; req.onsuccess = function () { resolve(req.result); }; req.onerror = function () { reject(req.error); }; }); }
    function draftOperation( mode, callback ) {
        if ( !state.db ) { return Promise.reject(new Error(text.storageError)); }
        return new Promise(function (resolve, reject) { var tx = state.db.transaction('drafts', mode), req = callback(tx.objectStore('drafts')); tx.oncomplete = function () { resolve(req && req.result); }; tx.onerror = function () { reject(tx.error); }; tx.onabort = function () { reject(tx.error); }; });
    }
    function readDraft() { return draftOperation('readonly', function (store) { return store.get(draftKey); }); }
    function deleteDraft() { return draftOperation('readwrite', function (store) { return store.delete(draftKey); }).catch(function () { dom.session.textContent = text.storageError; }); }
    function clearExpiredDrafts() { return draftOperation('readwrite', function (store) { var req = store.openCursor(); req.onsuccess = function () { var cursor = req.result; if ( cursor ) { if ( cursor.value.expires < Date.now() && cursor.key !== draftKey ) { cursor.delete(); } cursor.continue(); } }; return req; }); }
    function queueSave() { state.draftRevision++; state.pendingSave = true; dom.session.textContent = text.saving; clearTimeout(state.saveTimer); state.saveTimer = setTimeout(saveDraft, 350); }
    async function saveDraft() {
        clearTimeout(state.saveTimer); var assets = {}, design = designPayload(), revision = state.draftRevision;
        design.objects.forEach(function (item) { if ( item.assetId && state.assets[item.assetId] ) { var a = state.assets[item.assetId]; assets[item.assetId] = { blob: a.blob, name: a.name, width: a.width, height: a.height }; } });
        try { await draftOperation('readwrite', function (store) { return store.put({ assets: assets, design: design, configKey: configKey, expires: Date.now() + product.draftTtl * 1000 }, draftKey); }); if(revision === state.draftRevision) { state.pendingSave = false; dom.session.textContent = text.saved; } }
        catch (error) { if(revision === state.draftRevision) { state.pendingSave = true; dom.session.textContent = text.storageError; } }
    }

    // Rendering helpers are appended from the established cut/bleed implementation.

	function totalWidthMm() {
		return ( product.widthMm > 0 ? product.widthMm : 1 ) + ( 2 * ( product.bleedMm > 0 ? product.bleedMm : 0 ) );
	}

	function totalHeightMm() {
		return ( product.heightMm > 0 ? product.heightMm : 1 ) + ( 2 * ( product.bleedMm > 0 ? product.bleedMm : 0 ) );
	}

	function layoutAreas( areaWidth, areaHeight ) {
		var widthMm = product.widthMm > 0 ? product.widthMm : 1;
		var heightMm = product.heightMm > 0 ? product.heightMm : 1;
		var bleedMm = product.bleedMm > 0 ? product.bleedMm : 0;
		var safeMm = product.safeMarginMm > 0 ? product.safeMarginMm : 0;
		var totalW = widthMm + ( 2 * bleedMm );
		var totalH = heightMm + ( 2 * bleedMm );
		var production = {
			left: ( CANVAS_SIZE - areaWidth ) / 2,
			top: ( CANVAS_SIZE - areaHeight ) / 2,
			width: areaWidth,
			height: areaHeight,
		};
		var cut = {
			left: production.left + ( bleedMm / totalW ) * production.width,
			top: production.top + ( bleedMm / totalH ) * production.height,
			width: ( widthMm / totalW ) * production.width,
			height: ( heightMm / totalH ) * production.height,
		};

		state.productionArea = production;
		state.printArea = cut;
		state.safetyArea = {
			left: cut.left + ( safeMm / widthMm ) * cut.width,
			top: cut.top + ( safeMm / heightMm ) * cut.height,
			width: Math.max( 1, cut.width * ( 1 - ( 2 * safeMm ) / widthMm ) ),
			height: Math.max( 1, cut.height * ( 1 - ( 2 * safeMm ) / heightMm ) ),
		};
	}

	function contrastGuide( area ) {
		return [ makeGuide( area, '#111111', 4 ), makeGuide( area, '#ffffff', 2 ) ];
	}

	function makeGuide( area, stroke, width ) {
		var guide = new fabric.Rect( {
			left: area.left,
			top: area.top,
			width: area.width,
			height: area.height,
			fill: 'rgba(0,0,0,0)',
			stroke: stroke,
			strokeDashArray: [ 8, 6 ],
			strokeWidth: width,
			selectable: false,
			evented: false,
			hoverCursor: 'default',
			excludeFromExport: true,
		} );
		guide.petshopGuide = true;

		return guide;
	}

	function hideGuides() {
		state.guides.forEach( function ( guide ) {
			guide.visible = false;
		} );
	}

	function showGuides() {
		state.guides.forEach( function ( guide ) {
			guide.visible = true;
		} );
	}

	function setArtVisible( visible ) {
		artObjects().forEach( function ( object ) {
			object.visible = visible;
		} );
	}


    function cleanRaster(callback) {
        var canvas = state.canvas, bg = canvas.backgroundImage, overlay = canvas.overlayImage, color = canvas.backgroundColor;
        var clips = artObjects().map(function(item) { var clip = item.clipPath; item.clipPath = null; item.dirty = true; return [item, clip]; });
        hideGuides(); canvas.overlayImage = null;
        try { return callback(canvas); }
        finally { clips.forEach(function(entry) { entry[0].clipPath = entry[1]; entry[0].dirty = true; }); setArtVisible(true); canvas.backgroundImage = bg; canvas.overlayImage = overlay; canvas.backgroundColor = color; showGuides(); canvas.requestRenderAll(); }
    }
    function maskGuide(source, area, color) {
        // Padding keeps the outline of shape edges that touch the mask boundary (the bandana's top edge).
        var pad = 4, innerW = 512, innerH = Math.max(1, Math.round(512 * area.height / area.width));
        var mask = document.createElement('canvas'); mask.width = innerW + 2 * pad; mask.height = innerH + 2 * pad;
        mask.getContext('2d').drawImage(source, pad, pad, innerW, innerH);
        var outline = dilateAlpha(mask, 2), context = outline.getContext('2d'); context.globalCompositeOperation = 'destination-out'; context.drawImage(mask, 0, 0);
        context.globalCompositeOperation = 'source-in'; context.fillStyle = color; context.fillRect(0, 0, outline.width, outline.height);
        var scaleX = area.width / innerW, scaleY = area.height / innerH;
        var guide = new fabric.Image(outline, { left: area.left - pad * scaleX, top: area.top - pad * scaleY, scaleX: scaleX, scaleY: scaleY, selectable: false, evented: false, excludeFromExport: true }); guide.petshopGuide = true; return guide;
    }
    function exportPreview() {
        var layers = cleanRaster(function(canvas) {
            setArtVisible(false); canvas.renderAll();
            var mockup = canvas.toDataURL({ format: 'png', multiplier: 800 / CANVAS_SIZE });
            setArtVisible(true); canvas.backgroundImage = null; canvas.backgroundColor = 'rgba(0,0,0,0)'; canvas.renderAll();
            return [mockup, canvas.toDataURL({ format: 'png', multiplier: 800 / CANVAS_SIZE })];
        });
        return clipArtOntoMockup(layers[0], layers[1]);
    }
    function exportProduction() {
        var area = state.productionArea, width = product.productionWidthPx, height = product.productionHeightPx;
        if (width * height > product.maxMegapixels * 1000000) { return Promise.reject(new Error(text.limit)); }
        var cropped = cleanRaster(function(canvas) {
            canvas.backgroundImage = null; canvas.backgroundColor = 'rgba(0,0,0,0)'; canvas.renderAll();
            return canvas.toDataURL({ format: 'png', left: area.left, top: area.top, width: area.width, height: area.height, multiplier: width / area.width });
        });
        return rasterizeExact(cropped, width, height).then(applyMask);
    }

	function announceSafety() {
		if ( textLeavesSafety() ) {
			announce( text.safetyWarning );
			return;
		}
		if ( dom.status && dom.status.textContent === ( text.safetyWarning || '' ) ) {
			announce( '' );
		}
	}

	function textLeavesSafety() {
		var safe = product.safeMarginMm || 0;
		if ( safe <= 0 || ! state.printArea ) {
			return false;
		}

		return textLeavesArea( state.safetySample, safe );
	}

	function textLeavesCut() {
		return !! state.printArea && textLeavesArea( state.cutSample, 0 );
	}

	/** Checks the inked line boxes of each text, not its wrapping box, against the cut shape inset by insetMm. */
	function textLeavesArea( sample, insetMm ) {
		var insetX = insetMm / ( product.widthMm > 0 ? product.widthMm : 1 );
		var insetY = insetMm / ( product.heightMm > 0 ? product.heightMm : 1 );

		return artObjects().filter( isText ).some( function ( object ) {
			return textPoints( object ).some( function ( point ) {
				var x = ( point.x - state.printArea.left ) / state.printArea.width;
				var y = ( point.y - state.printArea.top ) / state.printArea.height;
				if ( ! sample ) {
					return x < insetX || y < insetY || x > 1 - insetX || y > 1 - insetY;
				}

				return sampleAlpha( sample, x, y ) < 128;
			} );
		} );
	}

	function textPoints( object ) {
		var matrix = object.calcTransformMatrix(), points = [], top = -object.height / 2, index;
		for ( index = 0; index < object._textLines.length; index++ ) {
			var lineHeight = object.getHeightOfLine( index ), lineWidth = object.getLineWidth( index );
			if ( lineWidth > 0 ) {
				var left = object.textAlign === 'right' ? object.width / 2 - lineWidth : ( object.textAlign === 'center' ? -lineWidth / 2 : -object.width / 2 );
				var glyphTop = top + lineHeight * 0.2, glyphBottom = top + lineHeight * 0.85;
				[ [ left, glyphTop ], [ left + lineWidth / 2, glyphTop ], [ left + lineWidth, glyphTop ], [ left, glyphBottom ], [ left + lineWidth / 2, glyphBottom ], [ left + lineWidth, glyphBottom ] ].forEach( function ( point ) {
					points.push( fabric.util.transformPoint( new fabric.Point( point[ 0 ], point[ 1 ] ), matrix ) );
				} );
			}
			top += lineHeight;
		}

		return points;
	}

	function sampleAlpha( canvas, x, y ) {
		if ( ! canvas || x < 0 || y < 0 || x > 1 || y > 1 ) {
			return 0;
		}
		var px = Math.min( canvas.width - 1, Math.max( 0, Math.round( x * ( canvas.width - 1 ) ) ) );
		var py = Math.min( canvas.height - 1, Math.max( 0, Math.round( y * ( canvas.height - 1 ) ) ) );
		var pixel = canvas.getContext( '2d' ).getImageData( px, py, 1, 1 ).data;

		return pixel[ 3 ];
	}

	function buildSafetySample( image, safe ) {
		var widthMm = product.widthMm > 0 ? product.widthMm : 1;
		var heightMm = product.heightMm > 0 ? product.heightMm : 1;
		var sampleW = 200;
		var sampleH = Math.max( 1, Math.round( sampleW * heightMm / widthMm ) );
		var canvas = document.createElement( 'canvas' );
		canvas.width = sampleW;
		canvas.height = sampleH;
		canvas.getContext( '2d' ).drawImage( image, 0, 0, sampleW, sampleH );
		if ( safe <= 0 ) {
			return canvas;
		}

		return erodeAlpha( canvas, ( safe / widthMm ) * sampleW );
	}

	function dilateAlpha( source, radius ) {
		var out = document.createElement( 'canvas' );
		out.width = source.width;
		out.height = source.height;
		var context = out.getContext( '2d' );
		var steps = Math.max( 8, Math.min( 24, Math.ceil( radius ) ) );
		var index;
		for ( index = 0; index < steps; index++ ) {
			var angle = ( Math.PI * 2 * index ) / steps;
			context.drawImage( source, Math.cos( angle ) * radius, Math.sin( angle ) * radius );
		}
		context.drawImage( source, 0, 0 );

		return out;
	}

	function erodeAlpha( source, radius ) {
		if ( radius < 0.5 ) {
			return source;
		}
		var out = document.createElement( 'canvas' );
		out.width = source.width;
		out.height = source.height;
		var context = out.getContext( '2d' );
		context.drawImage( source, 0, 0 );
		var steps = 12;
		var index;
		for ( index = 0; index < steps; index++ ) {
			var angle = ( Math.PI * 2 * index ) / steps;
			context.globalCompositeOperation = 'destination-in';
			context.drawImage( source, Math.cos( angle ) * radius, Math.sin( angle ) * radius );
		}

		return out;
	}

	function clipArtOntoMockup( mockupUrl, artUrl ) {
		return Promise.all( [ loadImage( mockupUrl ), loadImage( artUrl ) ] ).then( function ( images ) {
			var canvas = document.createElement( 'canvas' );
			canvas.width = images[ 0 ].width;
			canvas.height = images[ 0 ].height;
			var context = canvas.getContext( '2d' );
			context.drawImage( images[ 0 ], 0, 0 );

			return clipArtToCut( images[ 1 ] ).then( function ( clipped ) {
				context.drawImage( clipped, 0, 0 );

				return canvas.toDataURL( 'image/png' );
			} );
		} );
	}

	function clipArtToCut( artImage ) {
		var canvas = document.createElement( 'canvas' );
		canvas.width = artImage.width;
		canvas.height = artImage.height;
		var context = canvas.getContext( '2d' );
		context.drawImage( artImage, 0, 0 );
		var scale = artImage.width / CANVAS_SIZE;
		var area = state.printArea;
		context.globalCompositeOperation = 'destination-in';
		if ( product.maskUrl && state.maskImage ) {
			context.drawImage(
				state.maskImage,
				area.left * scale,
				area.top * scale,
				area.width * scale,
				area.height * scale
			);
		} else {
			context.fillStyle = '#ffffff';
			context.fillRect( area.left * scale, area.top * scale, area.width * scale, area.height * scale );
		}
		context.globalCompositeOperation = 'source-over';

		return Promise.resolve( canvas );
	}

	function loadImage( src ) {
		return new Promise( function ( resolve, reject ) {
			var image = new Image();
            image.crossOrigin = 'anonymous';
			image.onload = function () {
				resolve( image );
			};
			image.onerror = function () {
				reject( new Error( text.error ) );
			};
			image.src = src;
		} );
	}

	function rasterizeExact( dataUrl, width, height ) {
		return new Promise( function ( resolve, reject ) {
			var image = new Image();
            image.crossOrigin = 'anonymous';
			image.onload = function () {
				var canvas = document.createElement( 'canvas' );
				canvas.width = width;
				canvas.height = height;
				var context = canvas.getContext( '2d' );
				context.clearRect( 0, 0, width, height );
				context.drawImage( image, 0, 0, width, height );
				resolve( canvas );
			};
			image.onerror = function () {
				reject( new Error( text.error ) );
			};
			image.src = dataUrl;
		} );
	}

	function applyMask( canvas ) {
		if ( ! product.maskUrl ) {
			return Promise.resolve( canvas.toDataURL( 'image/png' ) );
		}

		return new Promise( function ( resolve, reject ) {
			var draw = function ( image ) {
				var layer = document.createElement( 'canvas' );
				layer.width = canvas.width;
				layer.height = canvas.height;
				var insetX = product.bleedInsetX || 0;
				var insetY = product.bleedInsetY || 0;
				var trimW = product.widthPx || canvas.width;
				var trimH = product.heightPx || canvas.height;
				layer.getContext( '2d' ).drawImage( image, insetX, insetY, trimW, trimH );
				var rightBleed = Math.max( 0, canvas.width - trimW - insetX );
				var bottomBleed = Math.max( 0, canvas.height - trimH - insetY );
				var radius = Math.max( insetX, insetY, rightBleed, bottomBleed );
				var dilated = radius > 0 ? dilateAlpha( layer, radius ) : layer;
				var context = canvas.getContext( '2d' );
				context.globalCompositeOperation = 'destination-in';
				context.drawImage( dilated, 0, 0 );
				context.globalCompositeOperation = 'source-over';
				resolve( canvas.toDataURL( 'image/png' ) );
			};

			if ( state.maskImage ) {
				draw( state.maskImage );
				return;
			}

			var mask = new Image();
			mask.crossOrigin = 'anonymous';
			mask.onload = function () {
				draw( mask );
			};
			mask.onerror = function () {
				reject( new Error( text.error ) );
			};
			mask.src = product.maskUrl;
		} );
	}


} )();
