/**
 * Cart Rescue — Blocks checkout capture via the wc/store/cart data store.
 */
( function () {
	'use strict';

	if ( typeof window.crCapture === 'undefined' || typeof window.wp === 'undefined' || ! wp.data ) {
		return;
	}

	var cfg = window.crCapture;
	var pageLoad = Date.now();
	var interacted = false;
	var lastHash = '';
	var timer = null;

	function markInteracted() {
		interacted = true;
	}
	[ 'mousemove', 'keydown', 'touchstart', 'scroll' ].forEach( function ( ev ) {
		window.addEventListener( ev, markInteracted, { capture: true, passive: true, once: true } );
	} );

	var EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

	function send( email, addr ) {
		var fields = {
			first_name: addr.first_name || '',
			last_name: addr.last_name || '',
			phone: addr.phone || '',
			country: addr.country || '',
			postcode: addr.postcode || '',
			city: addr.city || '',
			state: addr.state || '',
			address_1: addr.address_1 || '',
			address_2: addr.address_2 || '',
			company: addr.company || ''
		};
		var h = email + '|' + JSON.stringify( fields );
		if ( h === lastHash ) {
			return;
		}

		var body = new URLSearchParams();
		body.append( 'action', 'cr_capture' );
		body.append( 'nonce', cfg.nonce );
		body.append( 'email', email );
		body.append( 'source', 'blocks' );
		body.append( 'interacted', interacted ? '1' : '' );
		body.append( 't', ( ( Date.now() - pageLoad ) / 1000 ).toFixed( 1 ) );
		Object.keys( fields ).forEach( function ( k ) {
			body.append( 'fields[' + k + ']', fields[ k ] );
		} );

		fetch( cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		} ).then( function ( r ) {
			if ( r.ok ) {
				lastHash = h;
			}
		} ).catch( function () {} );
	}

	wp.data.subscribe( function () {
		var store = wp.data.select( 'wc/store/cart' );
		if ( ! store || ! store.getCustomerData ) {
			return;
		}
		var customer = store.getCustomerData();
		if ( ! customer || ! customer.billingAddress ) {
			return;
		}
		var email = customer.billingAddress.email || '';
		if ( ! email || ! EMAIL_RE.test( email ) ) {
			return;
		}
		if ( timer ) {
			clearTimeout( timer );
		}
		timer = setTimeout( function () {
			send( email, customer.billingAddress );
		}, 800 );
	} );
} )();
