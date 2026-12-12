/**
 * Plano 046: a galeria da página do produto abre em tela cheia ao clicar.
 *
 * O Blocksy abre o PhotoSwipe só pelo gatilho .woocommerce-product-gallery__trigger
 * quando ele existe. Este script dá nome acessível ao gatilho, aceita Espaço e
 * repassa ao gatilho o clique na foto, ignorando arrastes do carrossel.
 */
( function () {
	'use strict';

	var TRIGGER = '.woocommerce-product-gallery__trigger';
	var MEDIA = '.woocommerce-product-gallery .ct-media-container';
	var DRAG_TOLERANCE = 10;
	var label = ( window.petshopProductLightbox && window.petshopProductLightbox.open ) || '';
	var start = null;
	var pending = false;

	function decorate( root ) {
		( root || document ).querySelectorAll( TRIGGER ).forEach( function ( trigger ) {
			if ( trigger.dataset.petshopLightbox ) {
				return;
			}
			trigger.dataset.petshopLightbox = '1';
			trigger.setAttribute( 'role', 'button' );
			if ( label ) {
				trigger.setAttribute( 'aria-label', label );
				trigger.setAttribute( 'title', label );
			}
			trigger.closest( '.woocommerce-product-gallery' ).classList.add( 'petshop-has-lightbox' );
		} );
	}

	function triggerFor( media ) {
		var gallery = media.closest( '.woocommerce-product-gallery' );
		return gallery ? gallery.querySelector( TRIGGER ) : null;
	}

	document.addEventListener( 'pointerdown', function ( event ) {
		start = event.target.closest && event.target.closest( MEDIA ) ? { x: event.clientX, y: event.clientY } : null;
	}, true );

	document.addEventListener( 'click', function ( event ) {
		if ( ! event.target.closest ) {
			return;
		}
		// Gatilho clicado antes de o Blocksy ligá-lo: abre quando estiver pronto.
		var clickedTrigger = event.target.closest( TRIGGER );
		if ( clickedTrigger ) {
			if ( ! clickedTrigger.hasPhotoswipeListener ) {
				event.preventDefault();
				request( clickedTrigger );
			}
			return;
		}
		var media = event.target.closest( MEDIA );
		if ( ! media || media.closest( '.flexy-pills' ) || media.matches( '[data-media-id]' ) ) {
			return;
		}
		var trigger = triggerFor( media );
		if ( ! trigger ) {
			return;
		}
		event.preventDefault();
		var moved = start && ( Math.abs( event.clientX - start.x ) > DRAG_TOLERANCE || Math.abs( event.clientY - start.y ) > DRAG_TOLERANCE );
		start = null;
		if ( moved ) {
			return;
		}
		request( trigger );
	} );

	function isOpen() {
		var pswp = document.querySelector( '.pswp' );
		return !! pswp && pswp.classList.contains( 'pswp--open' );
	}

	/*
	 * O Blocksy carrega o módulo da galeria no primeiro clique, liga o gatilho
	 * (expando hasPhotoswipeListener) e repete o clique original. A trava evita
	 * abrir duas instâncias do PhotoSwipe; a espera vai até 3 s.
	 */
	function request( trigger ) {
		if ( pending || isOpen() ) {
			return;
		}
		pending = true;
		mount( trigger );
		openWhenReady( trigger, Date.now() );
	}

	/*
	 * O carregador do Blocksy monta a galeria em mouseover, clique (toque) ou
	 * focus no próprio contêiner. Pelo teclado o foco cai no gatilho, e focus
	 * não sobe na árvore: o evento é repassado ao contêiner.
	 */
	function mount( trigger ) {
		var gallery = trigger.closest( '.woocommerce-product-gallery' );
		if ( gallery && ! trigger.hasPhotoswipeListener ) {
			gallery.dispatchEvent( new FocusEvent( 'focus' ) );
		}
	}

	document.addEventListener( 'focusin', function ( event ) {
		if ( event.target.matches && event.target.matches( TRIGGER ) ) {
			mount( event.target );
		}
	} );

	function openWhenReady( trigger, startedAt ) {
		if ( trigger.hasPhotoswipeListener ) {
			pending = false;
			if ( ! isOpen() ) {
				trigger.click();
			}
			return;
		}
		if ( Date.now() - startedAt >= 3000 ) {
			pending = false;
			return;
		}
		window.setTimeout( function () {
			openWhenReady( trigger, startedAt );
		}, 50 );
	}

	document.addEventListener( 'keydown', function ( event ) {
		if ( ( event.key === ' ' || event.key === 'Spacebar' ) && event.target.matches && event.target.matches( TRIGGER ) ) {
			event.preventDefault();
			event.target.click();
		}
	} );

	decorate();
	new MutationObserver( function () {
		decorate();
	} ).observe( document.body, { childList: true, subtree: true } );
}() );
