/**
 * Cart Rescue — exit-intent popup.
 * Accessible: focus-trapped, Esc to close, aria-modal.
 */
( function () {
	'use strict';

	if ( typeof window.crExitIntent === 'undefined' ) {
		return;
	}
	var cfg = window.crExitIntent;
	var modal = document.getElementById( 'cr-exit-intent' );
	if ( ! modal ) {
		return;
	}

	var COOKIE = 'cr_exit_shown';
	var shown = false;
	var lastFocus = null;

	function hasCookie() {
		return document.cookie.split( ';' ).some( function ( c ) {
			return c.trim().indexOf( COOKIE + '=' ) === 0;
		} );
	}

	function setCookie() {
		var hours = parseInt( cfg.frequency, 10 ) || 24;
		var d = new Date();
		d.setTime( d.getTime() + hours * 3600 * 1000 );
		document.cookie = COOKIE + '=1; expires=' + d.toUTCString() + '; path=/; SameSite=Lax';
	}

	function focusable() {
		return modal.querySelectorAll( 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])' );
	}

	function open() {
		if ( shown || hasCookie() ) {
			return;
		}
		shown = true;
		lastFocus = document.activeElement;
		modal.hidden = false;
		setCookie();
		var f = focusable();
		if ( f.length ) {
			f[ 0 ].focus();
		}
		document.addEventListener( 'keydown', onKey );
	}

	function close() {
		modal.hidden = true;
		document.removeEventListener( 'keydown', onKey );
		if ( lastFocus && lastFocus.focus ) {
			lastFocus.focus();
		}
	}

	function onKey( e ) {
		if ( e.key === 'Escape' ) {
			close();
			return;
		}
		if ( e.key === 'Tab' ) {
			var f = focusable();
			if ( ! f.length ) {
				return;
			}
			var first = f[ 0 ];
			var last = f[ f.length - 1 ];
			if ( e.shiftKey && document.activeElement === first ) {
				e.preventDefault();
				last.focus();
			} else if ( ! e.shiftKey && document.activeElement === last ) {
				e.preventDefault();
				first.focus();
			}
		}
	}

	// Desktop: mouse leaves toward the top.
	document.addEventListener( 'mouseout', function ( e ) {
		if ( ! e.relatedTarget && e.clientY <= 0 ) {
			open();
		}
	} );

	// Mobile: rapid upward scroll.
	var lastY = window.scrollY;
	window.addEventListener( 'scroll', function () {
		var y = window.scrollY;
		if ( lastY - y > 60 && y < 200 ) {
			open();
		}
		lastY = y;
	}, { passive: true } );

	// Close controls.
	modal.addEventListener( 'click', function ( e ) {
		if ( e.target === modal || e.target.classList.contains( 'cr-exit-close' ) ) {
			close();
		}
	} );

	// Submit.
	var form = modal.querySelector( '.cr-exit-form' );
	var msg = modal.querySelector( '.cr-exit-message' );
	if ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var email = form.querySelector( 'input[type="email"]' ).value.trim();
			var hp = form.querySelector( 'input[name="cr_hp"]' );
			var body = new URLSearchParams();
			body.append( 'action', 'cr_capture' );
			body.append( 'nonce', cfg.nonce );
			body.append( 'email', email );
			body.append( 'source', 'exit_intent' );
			body.append( 'interacted', '1' );
			body.append( 'cr_hp', hp ? hp.value : '' );

			fetch( cfg.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body: body.toString()
			} ).then( function () {
				if ( msg ) {
					msg.textContent = 'Thanks! We saved your cart.';
				}
				setTimeout( close, 1500 );
			} ).catch( function () {} );
		} );
	}
} )();
