/**
 * CartMeter — keeps every bar on the page in step with the cart.
 *
 * The bars are printed by PHP. When the cart changes (classic add to cart, cart page, checkout, Cart/Checkout/Mini-Cart
 * blocks), this asks ?wc-ajax=fspbar_refresh for the new inside and swaps it, sliding the fill to the new width.
 * A page served from a cache refreshes once when the visitor's cart is not the one the page was made with.
 *
 * Add-ons: listen for "fspbar:updated" on document (detail = the server's answer); call window.fspbar.refresh().
 */
( function () {
	'use strict';

	var config = window.fspbarConfig || {};
	var timer = null;
	var seq = 0;

	function bars() {
		return Array.prototype.slice.call( document.querySelectorAll( '[data-fspbar]' ) );
	}

	function cookieHash() {
		var match = document.cookie.match( /(?:^|;\s*)woocommerce_cart_hash=([^;]*)/ );
		return match ? decodeURIComponent( match[ 1 ] ) : '';
	}

	function apply( data ) {
		bars().forEach( function ( bar ) {
			var oldTrack = bar.querySelector( '.fspbar__track' );
			var from = oldTrack ? oldTrack.style.getPropertyValue( '--fspbar-p' ) : '0%';
			var own = data.places && data.places[ bar.getAttribute( 'data-fspbar' ) ];
			bar.setAttribute( 'data-state', data.state );
			bar.setAttribute( 'data-hash', data.hash || '' );
			bar.innerHTML = typeof own === 'string' ? own : data.html;
			var track = bar.querySelector( '.fspbar__track' );
			var fill = track && track.querySelector( '.fspbar__fill' );
			if ( fill ) {
				var to = track.style.getPropertyValue( '--fspbar-p' );
				if ( from && to && from !== to ) {
					track.style.setProperty( '--fspbar-p', from );
					void fill.offsetWidth; // Start from the old width so the fill slides.
					track.style.setProperty( '--fspbar-p', to );
				}
			}
		} );
		document.dispatchEvent( new window.CustomEvent( 'fspbar:updated', { detail: data } ) );
	}

	function refresh() {
		if ( ! config.url || ! bars().length || ! window.fetch ) {
			return;
		}
		var mine = ++seq;
		var places = [];
		var product = '';
		bars().forEach( function ( bar ) {
			var place = bar.getAttribute( 'data-fspbar' );
			if ( places.indexOf( place ) === -1 ) {
				places.push( place );
			}
			product = product || bar.getAttribute( 'data-product' ) || '';
		} );
		var url = config.url + ( config.url.indexOf( '?' ) === -1 ? '?' : '&' ) + 'places=' + encodeURIComponent( places.join( ',' ) ) +
			( product ? '&product=' + encodeURIComponent( product ) : '' ) + '&t=' + Date.now();
		window.fetch( url, { credentials: 'same-origin', headers: { Accept: 'application/json' } } )
			.then( function ( response ) {
				return response.ok ? response.json() : null;
			} )
			.then( function ( data ) {
				// Only the newest answer counts (the cart may have changed again meanwhile).
				if ( data && mine === seq && typeof data.html === 'string' ) {
					apply( data );
				}
			} )
			.catch( function () {} );
	}

	function schedule( delay ) {
		window.clearTimeout( timer );
		timer = window.setTimeout( refresh, typeof delay === 'number' ? delay : 200 );
		watchStore();
	}

	function checkHash() {
		var first = document.querySelector( '[data-fspbar]' );
		if ( first && ( first.getAttribute( 'data-hash' ) || '' ) !== cookieHash() ) {
			schedule( 0 );
		}
	}

	// Classic WooCommerce events (jQuery).
	var classicOn = false;
	function watchClassic() {
		if ( classicOn || ! window.jQuery ) {
			return;
		}
		classicOn = true;
		window.jQuery( document.body ).on(
			'added_to_cart removed_from_cart updated_cart_totals updated_wc_div updated_checkout updated_shipping_method wc_cart_emptied',
			function () {
				schedule();
			}
		);
	}

	// Cart, Checkout and Mini-Cart blocks keep the cart in the "wc/store/cart" data store.
	var storeOn = false;
	function watchStore() {
		var data = window.wp && window.wp.data;
		if ( storeOn || ! data || ! data.subscribe || ! data.select ) {
			return;
		}
		storeOn = true;
		var last = null;
		data.subscribe( function () {
			var cart = data.select( 'wc/store/cart' );
			if ( ! cart || ! cart.getCartTotals ) {
				return;
			}
			var totals = cart.getCartTotals() || {};
			var info = cart.getCartData ? cart.getCartData() || {} : {};
			var address = info.shippingAddress || {};
			var key = [
				totals.total_items, totals.total_items_tax, totals.total_discount, totals.total_discount_tax,
				info.itemsCount, ( info.coupons || [] ).length, address.country, address.state, address.postcode
			].join( '|' );
			if ( last !== null && key !== last ) {
				schedule( 300 );
			}
			last = key;
		} );
	}

	function start() {
		// Themes without wp_body_open: the top bar was printed in the footer.
		var moved = document.querySelector( '[data-fspbar-move="top"]' );
		if ( moved && document.body ) {
			document.body.insertBefore( moved, document.body.firstChild );
		}
		watchClassic();
		watchStore();
		checkHash();
	}

	[ 'wc-blocks_added_to_cart', 'wc-blocks_removed_from_cart' ].forEach( function ( name ) {
		document.addEventListener( name, function () {
			schedule();
		} );
	} );
	// Product buttons and the Mini-Cart block made with the Interactivity API tell the page this way.
	window.addEventListener( 'wc-blocks_store_sync_required', function () {
		schedule( 300 );
	} );
	window.addEventListener( 'load', function () {
		watchClassic();
		watchStore();
	} );
	// Back button: the page may come from the browser's memory with an old cart.
	window.addEventListener( 'pageshow', function ( event ) {
		if ( event.persisted ) {
			checkHash();
		}
	} );

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}

	window.fspbar = { refresh: refresh };
}() );
