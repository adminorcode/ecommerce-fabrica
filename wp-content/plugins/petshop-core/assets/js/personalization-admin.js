/**
 * Media library selectors for the product personalization tab.
 */
( function ( $ ) {
	'use strict';

	var settings = window.petshopPersonalizationAdmin || {};

	$( document ).on( 'click', '[data-petshop-media-select]', function ( event ) {
		event.preventDefault();

		var field = $( this ).closest( '[data-petshop-media-field]' );
		var input = field.find( '[data-petshop-media-input]' );
		var preview = field.find( '[data-petshop-media-preview]' );

		var frame = wp.media( {
			title: settings.title || '',
			button: { text: settings.button || '' },
			library: { type: 'image' },
			multiple: false,
		} );

		frame.on( 'select', function () {
			var attachment = frame.state().get( 'selection' ).first().toJSON();
			input.val( attachment.id );

			var url = attachment.url;
			if ( attachment.sizes && attachment.sizes.thumbnail ) {
				url = attachment.sizes.thumbnail.url;
			}

			preview.html(
				$( '<img>', {
					src: url,
					alt: attachment.alt || '',
					css: { maxWidth: '80px', height: 'auto', verticalAlign: 'middle' },
				} )
			);
		} );

		frame.open();
	} );

	$( document ).on( 'click', '[data-petshop-media-clear]', function ( event ) {
		event.preventDefault();

		var field = $( this ).closest( '[data-petshop-media-field]' );
		field.find( '[data-petshop-media-input]' ).val( '' );
		field.find( '[data-petshop-media-preview]' ).empty();
	} );
	/**
	 * Preview photos: up to 6 items, each a photo, a same-sized transparent cutout of the piece
	 * and 3 points (percent of the photo) for the art's top-left, top-right and bottom-center.
	 */
	var preview = settings.preview || {};
	var root = document.querySelector( '[data-petshop-preview-photos]' );
	if ( ! root ) {
		return;
	}
	var input = root.querySelector( '[data-preview-photos-input]' );
	var list = root.querySelector( '[data-preview-photos-list]' );
	var addButton = root.querySelector( '[data-preview-photos-add]' );
	var items = [];
	try {
		items = JSON.parse( root.getAttribute( 'data-items' ) || '[]' ) || [];
	} catch ( error ) {
		items = [];
	}
	var round = function ( value ) { return Math.round( Math.max( 0, Math.min( 100, value ) ) * 100 ) / 100; };
	var format = function ( template, value ) { return String( template || '' ).replace( '%d', value ); };

	function sync() {
		input.value = JSON.stringify( items.map( function ( item ) {
			return { photoId: item.photoId || 0, cutoutId: item.cutoutId || 0, points: item.points || [] };
		} ) );
		addButton.disabled = items.length >= ( preview.max || 6 );
	}

	function el( tag, attrs, text ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( key ) { node.setAttribute( key, attrs[ key ] ); } );
		if ( text ) { node.textContent = text; }
		return node;
	}

	function pick( item, key, urlKey, title, type ) {
		var frame = wp.media( { title: title, button: { text: settings.button || '' }, library: { type: type }, multiple: false } );
		frame.on( 'select', function () {
			var attachment = frame.state().get( 'selection' ).first().toJSON();
			item[ key ] = attachment.id;
			item[ urlKey ] = attachment.sizes && attachment.sizes.large ? attachment.sizes.large.url : attachment.url;
			render();
		} );
		frame.open();
	}

	function pointFromEvent( stage, event ) {
		var box = stage.getBoundingClientRect();
		return [ round( ( event.clientX - box.left ) / box.width * 100 ), round( ( event.clientY - box.top ) / box.height * 100 ) ];
	}

	function renderItem( item, index ) {
		item.points = item.points || [];
		var li = el( 'li', { 'class': 'petshop-preview-photo', 'data-preview-photo': String( index ) } );
		li.style.cssText = 'margin:0 12px 16px 162px;padding:12px;border:1px solid #dcdcde;border-radius:4px;background:#fff';
		var head = el( 'div', { style: 'display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:8px' } );
		head.appendChild( el( 'strong', { style: 'margin-right:auto' }, format( preview.item, index + 1 ) ) );
		[ [ 'up', -1 ], [ 'down', 1 ] ].forEach( function ( entry ) {
			var move = el( 'button', { type: 'button', 'class': 'button', 'data-preview-move': entry[ 0 ] }, preview[ entry[ 0 ] ] );
			move.disabled = index + entry[ 1 ] < 0 || index + entry[ 1 ] >= items.length;
			move.addEventListener( 'click', function () {
				var target = index + entry[ 1 ];
				items.splice( target, 0, items.splice( index, 1 )[ 0 ] );
				render();
				var again = list.querySelector( '[data-preview-photo="' + target + '"] [data-preview-move="' + entry[ 0 ] + '"]' );
				( again && ! again.disabled ? again : list.querySelector( '[data-preview-photo="' + target + '"] button' ) ).focus();
			} );
			head.appendChild( move );
		} );
		var remove = el( 'button', { type: 'button', 'class': 'button-link button-link-delete', 'data-preview-remove': '' }, preview.remove );
		remove.addEventListener( 'click', function () { items.splice( index, 1 ); render(); addButton.focus(); } );
		head.appendChild( remove );
		li.appendChild( head );

		var media = el( 'div', { style: 'display:flex;flex-wrap:wrap;gap:8px;margin-bottom:8px' } );
		var photoButton = el( 'button', { type: 'button', 'class': 'button', 'data-preview-select-photo': '' }, preview.selectPhoto );
		photoButton.addEventListener( 'click', function () { pick( item, 'photoId', 'photoUrl', preview.photoTitle, 'image' ); } );
		var cutoutButton = el( 'button', { type: 'button', 'class': 'button', 'data-preview-select-cutout': '' }, preview.selectCutout );
		cutoutButton.addEventListener( 'click', function () { pick( item, 'cutoutId', 'cutoutUrl', preview.cutoutTitle, 'image/png' ); } );
		media.appendChild( photoButton );
		media.appendChild( cutoutButton );
		li.appendChild( media );

		var hint = el( 'p', { 'class': 'description', 'data-preview-hint': '', 'aria-live': 'polite' } );
		if ( ! item.photoUrl || ! item.cutoutUrl ) {
			hint.textContent = preview.needMedia;
			li.appendChild( hint );
			if ( item.photoUrl ) {
				var only = el( 'img', { src: item.photoUrl, alt: '', style: 'display:block;max-width:100%;width:420px;height:auto' } );
				li.appendChild( only );
			}
			return li;
		}

		var stage = el( 'div', { 'data-preview-stage': '', style: 'position:relative;display:inline-block;max-width:100%;width:420px;cursor:crosshair;user-select:none;touch-action:none' } );
		stage.appendChild( el( 'img', { src: item.photoUrl, alt: '', draggable: 'false', style: 'display:block;width:100%;height:auto' } ) );
		stage.appendChild( el( 'img', { src: item.cutoutUrl, alt: '', draggable: 'false', 'data-preview-cutout': '', style: 'position:absolute;inset:0;width:100%;height:100%;opacity:.55;pointer-events:none' } ) );
		function updateHint() {
			hint.textContent = item.points.length < 3 ? ( preview.steps || [] )[ item.points.length ] || '' : preview.adjust;
		}
		item.points.forEach( function ( point, pointIndex ) {
			var marker = el( 'button', {
				type: 'button',
				'data-preview-point': String( pointIndex + 1 ),
				'aria-label': format( preview.point, pointIndex + 1 ),
				style: 'position:absolute;left:' + point[ 0 ] + '%;top:' + point[ 1 ] + '%;width:28px;height:28px;margin:-14px 0 0 -14px;border-radius:50%;border:2px solid #fff;background:#b32d2e;color:#fff;font-weight:700;line-height:24px;padding:0;text-align:center;cursor:move;box-shadow:0 0 0 1px #000;touch-action:none',
			}, String( pointIndex + 1 ) );
			marker.addEventListener( 'pointerdown', function ( event ) {
				event.preventDefault();
				event.stopPropagation();
				marker.setPointerCapture( event.pointerId );
				marker.focus();
			} );
			marker.addEventListener( 'pointermove', function ( event ) {
				if ( ! marker.hasPointerCapture( event.pointerId ) ) { return; }
				item.points[ pointIndex ] = pointFromEvent( stage, event );
				marker.style.left = item.points[ pointIndex ][ 0 ] + '%';
				marker.style.top = item.points[ pointIndex ][ 1 ] + '%';
				sync();
			} );
			marker.addEventListener( 'click', function ( event ) { event.stopPropagation(); } );
			marker.addEventListener( 'keydown', function ( event ) {
				var delta = { ArrowLeft: [ -1, 0 ], ArrowRight: [ 1, 0 ], ArrowUp: [ 0, -1 ], ArrowDown: [ 0, 1 ] }[ event.key ];
				if ( ! delta ) { return; }
				event.preventDefault();
				var step = event.shiftKey ? 2 : 0.25;
				item.points[ pointIndex ] = [ round( item.points[ pointIndex ][ 0 ] + delta[ 0 ] * step ), round( item.points[ pointIndex ][ 1 ] + delta[ 1 ] * step ) ];
				marker.style.left = item.points[ pointIndex ][ 0 ] + '%';
				marker.style.top = item.points[ pointIndex ][ 1 ] + '%';
				sync();
			} );
			stage.appendChild( marker );
		} );
		stage.addEventListener( 'click', function ( event ) {
			if ( item.points.length >= 3 ) { return; }
			item.points.push( pointFromEvent( stage, event ) );
			render();
			var marker = list.querySelector( '[data-preview-photo="' + index + '"] [data-preview-point="' + item.points.length + '"]' );
			if ( marker ) { marker.focus(); }
		} );
		updateHint();
		li.appendChild( hint );
		li.appendChild( stage );

		return li;
	}

	function render() {
		list.replaceChildren.apply( list, items.map( renderItem ) );
		sync();
	}

	addButton.addEventListener( 'click', function () {
		if ( items.length >= ( preview.max || 6 ) ) { return; }
		items.push( { photoId: 0, cutoutId: 0, points: [], photoUrl: '', cutoutUrl: '' } );
		render();
		var last = list.querySelector( '[data-preview-photo="' + ( items.length - 1 ) + '"] [data-preview-select-photo]' );
		if ( last ) { last.focus(); }
	} );

	render();
} )( window.jQuery );
