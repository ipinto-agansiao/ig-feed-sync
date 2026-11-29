/**
 * IG Feed Sync: slider (shortcode com slider="1").
 * Computador: data-igfs-cols publicações de cada vez; telemóvel: 1.
 */
( function () {
	'use strict';

	function init() {
		if ( typeof window.Swiper !== 'function' ) {
			return;
		}
		document.querySelectorAll( '.igfs__slider' ).forEach( function ( wrap ) {
			var el = wrap.querySelector( '.swiper' );
			if ( ! el || el.swiper ) {
				return;
			}
			var cols = parseInt( el.getAttribute( 'data-igfs-cols' ), 10 ) || 3;
			var gap = parseFloat( getComputedStyle( wrap ).getPropertyValue( '--igfs-gap' ) ) || 18;
			new window.Swiper( el, {
				slidesPerView: 1,
				spaceBetween: 10,
				watchOverflow: true,
				breakpoints: {
					768: { slidesPerView: cols, spaceBetween: gap },
				},
				navigation: {
					prevEl: wrap.querySelector( '.igfs__arrow--prev' ),
					nextEl: wrap.querySelector( '.igfs__arrow--next' ),
					disabledClass: 'igfs__arrow--off',
				},
				// Pontos como no Instagram: 3 inteiros e os das pontas mais pequenos.
				pagination: {
					el: wrap.querySelector( '.igfs__dots' ),
					clickable: true,
					dynamicBullets: true,
					dynamicMainBullets: 3,
				},
				a11y: false, // As setas já têm aria-label traduzido no PHP.
			} );
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
