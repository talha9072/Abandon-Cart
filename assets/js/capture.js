/**
 * Cart Rescue — classic checkout capture.
 * Vanilla JS, no jQuery. Tiny and fast.
 */
( function () {
	'use strict';

	if ( typeof window.crCapture === 'undefined' ) {
		return;
	}

	var cfg = window.crCapture;
	var pageLoad = Date.now();
	var interacted = false;
	var lastHash = '';
	var timer = null;

	// Human-interaction proof.
	function markInteracted() {
		interacted = true;
		[ 'mousemove', 'keydown', 'touchstart', 'scroll' ].forEach( function ( ev ) {
			window.removeEventListener( ev, markInteracted, true );
		} );
	}
	[ 'mousemove', 'keydown', 'touchstart', 'scroll' ].forEach( function ( ev ) {
		window.addEventListener( ev, markInteracted, { capture: true, passive: true } );
	} );

	var EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

	function field( id ) {
		var el = document.getElementById( id );
		return el ? el.value.trim() : '';
	}

	function collect() {
		return {
			first_name: field( 'billing_first_name' ),
			last_name: field( 'billing_last_name' ),
			phone: field( 'billing_phone' ),
			country: field( 'billing_country' ),
			postcode: field( 'billing_postcode' ),
			city: field( 'billing_city' ),
			state: field( 'billing_state' ),
			address_1: field( 'billing_address_1' ),
			address_2: field( 'billing_address_2' ),
			company: field( 'billing_company' )
		};
	}

	function hashOf( email, fields ) {
		return email + '|' + JSON.stringify( fields );
	}

	function send() {
		var email = field( 'billing_email' );
		if ( ! email || ! EMAIL_RE.test( email ) ) {
			return;
		}
		var fields = collect();
		var h = hashOf( email, fields );
		if ( h === lastHash ) {
			return;
		}

		var body = new URLSearchParams();
		body.append( 'action', 'cr_capture' );
		body.append( 'nonce', cfg.nonce );
		body.append( 'email', email );
		body.append( 'source', 'classic' );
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

	function debounced() {
		if ( timer ) {
			clearTimeout( timer );
		}
		timer = setTimeout( send, 800 );
	}

	function attach() {
		var emailEl = document.getElementById( 'billing_email' );
		if ( emailEl ) {
			emailEl.addEventListener( 'change', debounced );
			emailEl.addEventListener( 'blur', debounced );
		}
		[ 'billing_first_name', 'billing_last_name', 'billing_phone', 'billing_country', 'billing_postcode' ].forEach( function ( id ) {
			var el = document.getElementById( id );
			if ( el ) {
				el.addEventListener( 'change', debounced );
				el.addEventListener( 'blur', debounced );
			}
		} );
	}

	if ( document.readyState !== 'loading' ) {
		attach();
	} else {
		document.addEventListener( 'DOMContentLoaded', attach );
	}
	// Re-attach after WooCommerce AJAX checkout refreshes.
	document.body.addEventListener( 'updated_checkout', attach );
} )();
