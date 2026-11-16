/**
 * CartMeter — settings screen: tabs, rows that depend on other choices, unsaved-changes hint,
 * color picker and the live preview.
 *
 * Add-ons can change the preview: listen for "fspbar:preview" on document. detail: { doc, value, state, mode, money }.
 */
( function ( $ ) {
	'use strict';

	var form = document.querySelector( '[data-fspbar-settings]' );
	if ( ! form ) {
		return;
	}
	document.documentElement.classList.add( 'fspbar-js' );
	var data = window.fspbarAdmin || {};

	var tabs = Array.prototype.slice.call( document.querySelectorAll( '[data-fspbar-tab]' ) );
	var panels = Array.prototype.slice.call( document.querySelectorAll( '[data-fspbar-panel]' ) );
	var current = form.querySelector( '[data-fspbar-current-tab]' );
	var savebar = form.querySelector( '[data-fspbar-savebar]' );
	var dirty = false;

	// Tabs.

	function activate( id, focus ) {
		if ( ! tabs.some( function ( tab ) {
			return tab.getAttribute( 'data-fspbar-tab' ) === id;
		} ) ) {
			id = tabs.length ? tabs[ 0 ].getAttribute( 'data-fspbar-tab' ) : '';
		}
		tabs.forEach( function ( tab ) {
			var on = tab.getAttribute( 'data-fspbar-tab' ) === id;
			tab.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			tab.tabIndex = on ? 0 : -1;
			if ( on && focus ) {
				tab.focus();
			}
		} );
		panels.forEach( function ( panel ) {
			panel.hidden = panel.getAttribute( 'data-fspbar-panel' ) !== id;
		} );
		if ( current ) {
			current.value = id;
		}
		// Tabs that only show information (like Pro) do not need a save button.
		var panel = document.querySelector( '[data-fspbar-panel="' + id + '"]' );
		if ( savebar ) {
			savebar.hidden = !! ( panel && ! panel.querySelector( 'input:not([type=hidden]), select, textarea' ) );
		}
		// The preview only sits next to tabs that change the bar.
		var aside = document.querySelector( '[data-fspbar-preview]' );
		if ( aside ) {
			aside.hidden = ( data.previewTabs || [ 'goal', 'where', 'style' ] ).indexOf( id ) === -1;
		}
	}

	tabs.forEach( function ( tab, index ) {
		tab.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			var id = tab.getAttribute( 'data-fspbar-tab' );
			activate( id );
			if ( window.history.replaceState ) {
				window.history.replaceState( null, '', '#' + id );
			}
		} );
		tab.addEventListener( 'keydown', function ( event ) {
			var next = null;
			if ( event.key === 'ArrowRight' ) {
				next = tabs[ ( index + 1 ) % tabs.length ];
			} else if ( event.key === 'ArrowLeft' ) {
				next = tabs[ ( index - 1 + tabs.length ) % tabs.length ];
			}
			if ( next ) {
				event.preventDefault();
				next.click();
				next.focus();
			}
		} );
	} );

	activate( window.location.hash.replace( '#', '' ) );
	window.addEventListener( 'hashchange', function () {
		activate( window.location.hash.replace( '#', '' ) );
	} );

	// Reading values. Keys are setting names; add-on fields use "group:key" (e.g. "fspbar_pro:sticky").

	function field( key ) {
		var group = 'fspbar';
		var parts = key.split( ':' );
		if ( parts.length === 2 ) {
			group = parts[ 0 ];
			key = parts[ 1 ];
		}
		return form.querySelectorAll( '[name="' + group + '[' + key + ']"]' );
	}

	function value( key ) {
		var els = field( key );
		var result = '';
		Array.prototype.forEach.call( els, function ( el ) {
			if ( el.type === 'checkbox' ) {
				result = el.checked;
			} else if ( el.type === 'radio' ) {
				if ( el.checked ) {
					result = el.value;
				}
			} else if ( el.type !== 'hidden' || els.length === 1 ) {
				result = el.value;
			}
		} );
		return result;
	}

	// Rows shown only for a given choice: data-fspbar-show-when="key=value" (value "1" for switches that are on),
	// "key=a|b" for any of several values, "key!=value" for every other value.
	function applyConditions() {
		form.querySelectorAll( '[data-fspbar-show-when]' ).forEach( function ( row ) {
			var raw = row.getAttribute( 'data-fspbar-show-when' );
			var not = raw.indexOf( '!=' ) !== -1;
			var rule = raw.split( not ? '!=' : '=' );
			var v = value( rule[ 0 ] );
			var match = rule[ 1 ].split( '|' ).indexOf( v === true ? '1' : ( v === false ? '0' : String( v ) ) ) !== -1;
			row.hidden = not ? match : ! match;
		} );
	}

	// Unsaved changes.

	var hint = document.createElement( 'span' );
	hint.className = 'fspbar-savebar__dirty';
	hint.hidden = true;
	hint.textContent = data.unsaved || 'You have unsaved changes.';
	if ( savebar ) {
		savebar.appendChild( hint );
	}

	function changed() {
		dirty = true;
		hint.hidden = false;
		applyConditions();
		preview();
	}
	form.addEventListener( 'input', changed );
	form.addEventListener( 'change', changed );
	form.addEventListener( 'submit', function () {
		dirty = false;
	} );
	window.addEventListener( 'beforeunload', function ( event ) {
		if ( dirty ) {
			event.preventDefault();
			event.returnValue = '';
		}
	} );

	if ( $ && $.fn.wpColorPicker ) {
		$( '[data-fspbar-color]' ).wpColorPicker( {
			change: function () {
				window.setTimeout( changed, 0 );
			},
			clear: function () {
				window.setTimeout( changed, 0 );
			}
		} );
	}

	// Live preview.

	var frame = document.querySelector( '[data-fspbar-preview-frame]' );
	var iframe = document.querySelector( '[data-fspbar-preview-iframe]' );
	var doc = null;
	var p = data.preview || {};
	var money = p.money || { symbol: '$', format: '%1$s%2$s', decimals: 2, decimal: '.', thousand: ',' };
	var i18n = p.i18n || {};
	var state = 'progress';

	function esc( text ) {
		var div = document.createElement( 'div' );
		div.textContent = text == null ? '' : String( text );
		return div.innerHTML;
	}

	function textColor( hex ) {
		hex = String( hex || '' ).replace( '#', '' );
		if ( hex.length === 3 ) {
			hex = hex.replace( /(.)/g, '$1$1' );
		}
		if ( hex.length !== 6 ) {
			return '#ffffff';
		}
		var lum = [ 0, 2, 4 ].map( function ( i ) {
			var c = parseInt( hex.substr( i, 2 ), 16 ) / 255;
			return c <= 0.03928 ? c / 12.92 : Math.pow( ( c + 0.055 ) / 1.055, 2.4 );
		} );
		var l = 0.2126 * lum[ 0 ] + 0.7152 * lum[ 1 ] + 0.0722 * lum[ 2 ];
		return ( 1.05 / ( l + 0.05 ) ) >= ( ( l + 0.05 ) / 0.05 ) ? '#ffffff' : '#111111';
	}

	// A price in the shop's format, without ".00" on whole amounts (same as the shop).
	function price( amount ) {
		var whole = Math.abs( amount - Math.round( amount ) ) < 0.00001;
		var fixed = Number( amount ).toFixed( whole ? 0 : money.decimals ).split( '.' );
		var number = fixed[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, money.thousand ) + ( fixed[ 1 ] ? money.decimal + fixed[ 1 ] : '' );
		return String( money.format ).replace( '&nbsp;', ' ' ).replace( '%1$s', money.symbol ).replace( '%2$s', number );
	}

	// "3,000" / "49,90" typed in the amount box → a number.
	function parseAmount( raw ) {
		var s = String( raw || '' ).trim();
		if ( ! s ) {
			return 0;
		}
		s = s.split( money.decimal ).map( function ( part ) {
			return part.replace( /[^0-9]/g, '' );
		} );
		var n = parseFloat( s[ 0 ] + ( s.length > 1 ? '.' + s[ s.length - 1 ] : '' ) );
		return n > 0 ? n : 0;
	}

	function goal() {
		if ( value( 'goal_mode' ) === 'manual' ) {
			var own = parseAmount( value( 'goal_amount' ) );
			if ( own > 0 ) {
				return own;
			}
		}
		return p.goal || 50;
	}

	function fill( text, amounts ) {
		return esc( text )
			.split( '{goal}' ).join( '<strong>' + esc( price( amounts.goal ) ) + '</strong>' )
			.split( '{remaining}' ).join( '<strong>' + esc( price( amounts.remaining ) ) + '</strong>' );
	}

	function inner( s, amounts ) {
		var texts = p.texts || {};
		var text = s === 'empty' ? ( value( 'text_empty' ) || texts.empty ) : ( s === 'done' ? ( value( 'text_done' ) || texts.done ) : ( value( 'text_progress' ) || texts.progress ) );
		var html = '<div class="fspbar__inner"><p class="fspbar__text">' + ( s === 'done' ? p.icons.check : p.icons.truck ) + '<span class="fspbar__msg">' + fill( text, amounts ) + '</span></p>';
		if ( s !== 'empty' ) {
			html += '<div class="fspbar__track" role="progressbar" aria-label="' + esc( i18n.progress ) + '" style="--fspbar-p:' + amounts.percent + '%"><span class="fspbar__fill"></span></div>';
		}
		return html + '</div>';
	}

	// The preview page: a shop page with the top bar, or the cart page when the top bar is off (one bar per page).
	function page() {
		return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' +
			'<link rel="stylesheet" href="' + esc( p.css ) + '">' +
			'<style>' +
			'html,body{margin:0}body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#1d2327;background:#fff}' +
			'.pv-head{display:flex;align-items:center;height:56px;padding:0 20px;border-bottom:1px solid #eceef1;font-weight:700}' +
			'.pv-main{padding:20px;max-width:920px;margin:0 auto}' +
			'.pv-h{margin:4px 0 16px;font-size:24px;font-weight:600}' +
			'.pv-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}' +
			'@media(min-width:768px){.pv-main{padding:36px 20px}.pv-grid{grid-template-columns:repeat(4,1fr)}}' +
			'.pv-tile{aspect-ratio:1/1;border-radius:12px;background:#f1f2f4;margin:0 0 8px}' +
			'.pv-item{display:flex;align-items:center;gap:14px;padding:14px 0;border-top:1px solid #eceef1;border-bottom:1px solid #eceef1;margin:0 0 18px}' +
			'.pv-img{width:64px;height:64px;border-radius:10px;background:#f1f2f4}' +
			'.pv-name{flex:1;font-weight:600}.pv-price{color:#50575e}' +
			'.pv-line{height:10px;margin:0 0 12px;border-radius:5px;background:#eceef1}' +
			'.pv-note{margin:0 0 18px;padding:10px 14px;background:#fff8e5;color:#7a5200;font-size:13px;border-radius:8px}' +
			'</style></head><body>' +
			'<div id="pv-top"></div>' +
			'<div class="pv-head">' + esc( i18n.shop ) + '</div>' +
			'<div class="pv-main" id="pv-main"></div>' +
			'</body></html>';
	}

	function shopPage() {
		var tiles = '';
		for ( var i = 0; i < 4; i++ ) {
			tiles += '<div><div class="pv-tile"></div><div class="pv-line" style="width:' + ( 60 + ( ( i * 23 ) % 30 ) ) + '%"></div><div class="pv-line" style="width:35%"></div></div>';
		}
		return '<div class="pv-h">' + esc( i18n.shopTitle ) + '</div><div class="pv-grid">' + tiles + '</div>';
	}

	function cartPage( barHtml, total ) {
		return '<div class="pv-h">' + esc( i18n.cart ) + '</div>' + barHtml +
			( total === null ? '' : '<div class="pv-item"><div class="pv-img"></div><div class="pv-name">' + esc( i18n.item ) + '</div><div class="pv-price">' + esc( total ) + '</div></div>' ) +
			'<div class="pv-line" style="width:70%"></div><div class="pv-line" style="width:55%"></div>';
	}

	function mode() {
		return frame ? frame.getAttribute( 'data-mode' ) : 'phone';
	}

	function preview() {
		if ( ! doc ) {
			return;
		}
		var g = goal();
		var remaining = state === 'progress' ? Math.round( g * 0.42 * 100 ) / 100 : 0;
		if ( state === 'progress' && Math.abs( g - Math.round( g ) ) < 0.00001 ) {
			remaining = Math.round( g * 0.42 );
		}
		var amounts = { goal: g, remaining: remaining, percent: state === 'done' ? 100 : ( state === 'progress' ? 58 : 0 ) };
		var style = value( 'style' ) || 'light';
		var color = value( 'color' ) || p.color;
		var html = inner( state, amounts );

		function bar( place, extra ) {
			return '<div class="fspbar fspbar--' + place + ' fspbar--' + esc( style ) + ( extra || '' ) + '" data-state="' + state + '" style="--fspbar-color:' + esc( color ) + ';--fspbar-on-color:' + textColor( color ) + '">' + html + '</div>';
		}

		var top = doc.getElementById( 'pv-top' );
		var main = doc.getElementById( 'pv-main' );
		var topOn = !! value( 'place_top' );
		var cartOn = !! value( 'place_cart' );
		var note = function ( text ) {
			return '<div class="pv-note">' + esc( text ) + '</div>';
		};
		if ( topOn ) {
			top.innerHTML = bar( 'top', value( 'top_empty' ) ? '' : ' fspbar--hide-empty' );
			main.innerHTML = ( state === 'empty' && ! value( 'top_empty' ) ? note( i18n.emptyOff ) : '' ) + shopPage();
		} else {
			top.innerHTML = '';
			if ( state === 'empty' ) {
				main.innerHTML = cartPage( note( i18n.emptyOff ), null );
			} else {
				main.innerHTML = cartPage( cartOn ? bar( 'cart' ) : note( i18n.bothOff ), price( g - remaining ) );
			}
		}

		document.dispatchEvent( new window.CustomEvent( 'fspbar:preview', { detail: { doc: doc, value: value, state: state, mode: mode(), money: money, price: price, goal: g, fill: fill, esc: esc, parseAmount: parseAmount } } ) );
	}

	if ( frame && iframe ) {
		iframe.addEventListener( 'load', function () {
			doc = iframe.contentDocument;
			preview();
		} );
		iframe.srcdoc = page();
		document.querySelectorAll( '[data-fspbar-preview-mode]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				frame.setAttribute( 'data-mode', btn.getAttribute( 'data-fspbar-preview-mode' ) );
				document.querySelectorAll( '[data-fspbar-preview-mode]' ).forEach( function ( other ) {
					other.setAttribute( 'aria-pressed', other === btn ? 'true' : 'false' );
				} );
				preview();
			} );
		} );
		document.querySelectorAll( '[data-fspbar-preview-state]' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				state = btn.getAttribute( 'data-fspbar-preview-state' );
				document.querySelectorAll( '[data-fspbar-preview-state]' ).forEach( function ( other ) {
					other.setAttribute( 'aria-pressed', other === btn ? 'true' : 'false' );
				} );
				preview();
			} );
		} );
	}

	applyConditions();
	window.fspbarPreview = { update: preview, value: value, price: price };
}( window.jQuery ) );
