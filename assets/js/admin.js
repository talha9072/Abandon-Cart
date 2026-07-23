/* global jQuery, crAdmin, Chart */
( function ( $ ) {
	'use strict';

	$( function () {
		initChart();
		initCopyLinks();
		initTemplateSort();
		initMergeInsert();
		initCouponToggle();
		initPreviewTest();
		initSendNow();
		initColorPicker();
		initMediaPicker();
		initWebhookTest();
	} );

	function initChart() {
		var canvas = document.getElementById( 'cr-chart' );
		if ( ! canvas || typeof Chart === 'undefined' || ! window.crChartData ) {
			return;
		}
		new Chart( canvas.getContext( '2d' ), {
			type: 'line',
			data: {
				labels: window.crChartData.labels,
				datasets: [
					{ label: window.crChartLabels.abandoned, data: window.crChartData.abandoned, borderColor: '#d97706', backgroundColor: 'rgba(217,119,6,0.1)', tension: 0.3, fill: true },
					{ label: window.crChartLabels.recovered, data: window.crChartData.recovered, borderColor: '#16a34a', backgroundColor: 'rgba(22,163,74,0.1)', tension: 0.3, fill: true }
				]
			},
			options: { responsive: true, plugins: { legend: { position: 'bottom' } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
		} );
	}

	function initCopyLinks() {
		$( document ).on( 'click', '.cr-copy-link', function ( e ) {
			e.preventDefault();
			var url = $( this ).data( 'url' );
			navigator.clipboard.writeText( url ).then( function () {
				alert( crAdmin.i18n.copied );
			} );
		} );
	}

	function initTemplateSort() {
		var $rows = $( '#cr-template-rows' );
		if ( ! $rows.length || ! $.fn.sortable ) {
			return;
		}
		$rows.sortable( {
			handle: '.cr-drag-handle',
			update: function () {
				var order = $rows.find( 'tr' ).map( function () {
					return $( this ).data( 'id' );
				} ).get();
				$.post( crAdmin.ajaxUrl, { action: 'cr_reorder_templates', nonce: crAdmin.nonce, order: order } );
			}
		} );
	}

	function initMergeInsert() {
		$( document ).on( 'click', '.cr-merge-insert', function () {
			var tag = $( this ).data( 'tag' );
			if ( window.tinymce && tinymce.get( 'cr_body' ) && ! tinymce.get( 'cr_body' ).isHidden() ) {
				tinymce.get( 'cr_body' ).execCommand( 'mceInsertContent', false, tag );
			} else {
				var $ta = $( '#cr_body' );
				var el = $ta[ 0 ];
				if ( el ) {
					var start = el.selectionStart;
					var val = $ta.val();
					$ta.val( val.slice( 0, start ) + tag + val.slice( el.selectionEnd ) );
				}
			}
		} );
	}

	function initCouponToggle() {
		var $mode = $( '#cr-coupon-mode' );
		if ( ! $mode.length ) {
			return;
		}
		function toggle() {
			var mode = $mode.val();
			$( '.cr-coupon-existing' ).toggle( mode === 'existing' );
			$( '.cr-coupon-generate' ).toggle( mode === 'generate' );
		}
		$mode.on( 'change', toggle );
		toggle();
	}

	function collectTemplate() {
		var body = '';
		if ( window.tinymce && tinymce.get( 'cr_body' ) && ! tinymce.get( 'cr_body' ).isHidden() ) {
			body = tinymce.get( 'cr_body' ).getContent();
		} else {
			body = $( '#cr_body' ).val();
		}
		return {
			subject: $( '#cr-subject' ).val(),
			preheader: $( '#cr-preheader' ).val(),
			body: body
		};
	}

	function initPreviewTest() {
		$( '.cr-preview-btn' ).on( 'click', function () {
			var data = collectTemplate();
			data.action = 'cr_preview_template';
			data.nonce = crAdmin.nonce;
			$.post( crAdmin.ajaxUrl, data, function ( res ) {
				if ( res.success ) {
					var frame = document.getElementById( 'cr-preview-frame' );
					frame.srcdoc = res.data.html;
					document.getElementById( 'cr-preview-modal' ).hidden = false;
				}
			} );
		} );

		$( document ).on( 'click', '.cr-modal-close, #cr-preview-modal', function ( e ) {
			if ( e.target === this ) {
				document.getElementById( 'cr-preview-modal' ).hidden = true;
			}
		} );

		$( '.cr-test-btn' ).on( 'click', function () {
			var to = prompt( crAdmin.i18n.testPrompt );
			if ( ! to ) {
				return;
			}
			var data = collectTemplate();
			data.action = 'cr_test_template';
			data.nonce = crAdmin.nonce;
			data.to = to;
			$.post( crAdmin.ajaxUrl, data, function ( res ) {
				alert( res.data.message );
			} );
		} );
	}

	function initSendNow() {
		$( '.cr-send-now-btn' ).on( 'click', function () {
			var $wrap = $( this ).closest( '.cr-send-now' );
			var $msg = $wrap.find( '.cr-send-now-msg' );
			$msg.text( crAdmin.i18n.sending );
			$.post( crAdmin.ajaxUrl, {
				action: 'cr_send_now',
				nonce: crAdmin.nonce,
				cart_id: $wrap.data( 'cart' ),
				template_id: $wrap.find( '.cr-send-template' ).val()
			}, function ( res ) {
				$msg.text( res.data.message );
			} );
		} );
	}

	function initColorPicker() {
		if ( $.fn.wpColorPicker ) {
			$( '.cr-color-field' ).wpColorPicker();
		}
	}

	function initMediaPicker() {
		$( document ).on( 'click', '.cr-media-btn', function ( e ) {
			e.preventDefault();
			var $input = $( this ).siblings( '.cr-media-field' );
			var frame = wp.media( { title: 'Select', multiple: false } );
			frame.on( 'select', function () {
				var att = frame.state().get( 'selection' ).first().toJSON();
				$input.val( att.url );
			} );
			frame.open();
		} );
	}

	function initWebhookTest() {
		$( document ).on( 'click', '.cr-webhook-test', function () {
			var url = $( this ).data( 'url' ) || $( this ).siblings( 'input' ).val();
			$.post( crAdmin.ajaxUrl, { action: 'cr_webhook_test', nonce: crAdmin.nonce, url: url }, function ( res ) {
				alert( res.data.message );
			} );
		} );
	}
} )( jQuery );
