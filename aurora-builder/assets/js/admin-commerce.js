/**
 * Litheme Commerce Operations admin interactions.
 * Vanilla JS only: clipboard copy, confirmations, submit guard and delivery toggles.
 */
( function () {
	'use strict';

	var config = window.LtCommerceAdmin || {};
	var strings = {
		copied: config.copied || '已复制',
		copyFailed: config.copyFailed || '复制失败'
	};

	function fallbackCopy( text ) {
		var textarea = document.createElement( 'textarea' );
		textarea.value = text;
		textarea.setAttribute( 'readonly', '' );
		textarea.style.position = 'fixed';
		textarea.style.top = '-9999px';
		textarea.style.left = '-9999px';
		textarea.style.opacity = '0';
		document.body.appendChild( textarea );
		textarea.select();
		textarea.setSelectionRange( 0, textarea.value.length );
		var ok = false;
		try {
			ok = document.execCommand( 'copy' );
		} catch ( error ) {
			ok = false;
		}
		document.body.removeChild( textarea );
		return ok;
	}

	function copyText( text ) {
		if ( navigator.clipboard && typeof navigator.clipboard.writeText === 'function' && window.isSecureContext ) {
			return navigator.clipboard.writeText( text ).then( function () {
				return true;
			} ).catch( function () {
				return fallbackCopy( text );
			} );
		}
		return Promise.resolve( fallbackCopy( text ) );
	}

	function setCopyFeedback( button, message, ok ) {
		if ( ! button.dataset.ltOriginalLabel ) {
			button.dataset.ltOriginalLabel = button.textContent;
		}
		window.clearTimeout( button._ltCopyTimer );
		button.textContent = message;
		button.classList.toggle( 'is-copied', ok );
		button._ltCopyTimer = window.setTimeout( function () {
			button.textContent = button.dataset.ltOriginalLabel || '复制';
			button.classList.remove( 'is-copied' );
		}, 1600 );
	}

	document.addEventListener( 'click', function ( event ) {
		var target = event.target;
		var button = target && target.closest ? target.closest( '[data-lt-copy]' ) : null;
		if ( ! button ) {
			return;
		}
		event.preventDefault();
		var text = button.getAttribute( 'data-lt-copy' ) || '';
		if ( ! text ) {
			return;
		}
		copyText( text ).then( function ( ok ) {
			setCopyFeedback( button, ok ? strings.copied : strings.copyFailed, ok );
		} );
	} );

	function resetSubmittingForms() {
		var forms = document.querySelectorAll( 'form[data-lt-submitting="1"]' );
		Array.prototype.forEach.call( forms, function ( form ) {
			delete form.dataset.ltSubmitting;
			form.classList.remove( 'lt-form--submitting' );
		} );
	}

	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		if ( ! form || form.tagName !== 'FORM' ) {
			return;
		}
		var confirmation = form.getAttribute( 'data-lt-confirm' );
		if ( confirmation && ! window.confirm( confirmation ) ) {
			event.preventDefault();
			return;
		}
		var method = ( form.getAttribute( 'method' ) || 'get' ).toLowerCase();
		if ( method !== 'post' ) {
			return;
		}
		if ( form.dataset.ltSubmitting === '1' ) {
			event.preventDefault();
			return;
		}
		form.dataset.ltSubmitting = '1';
		form.classList.add( 'lt-form--submitting' );
	}, true );

	window.addEventListener( 'pageshow', resetSubmittingForms );

	function syncDeliveryPanels( select ) {
		var form = select.closest( 'form' ) || select.closest( '.lt-commerce' );
		if ( ! form ) {
			return;
		}
		var panels = form.querySelectorAll( '[data-lt-delivery-panel]' );
		Array.prototype.forEach.call( panels, function ( panel ) {
			panel.hidden = panel.getAttribute( 'data-lt-delivery-panel' ) !== select.value;
		} );
	}

	var deliverySelects = document.querySelectorAll( '[data-lt-delivery-select]' );
	Array.prototype.forEach.call( deliverySelects, function ( select ) {
		syncDeliveryPanels( select );
		select.addEventListener( 'change', function () {
			syncDeliveryPanels( select );
		} );
	} );

	document.addEventListener( 'input', function ( event ) {
		var target = event.target;
		if ( ! target || ! target.matches || ! target.matches( 'input[type="color"][name="badge_color"]' ) ) {
			return;
		}
		var code = target.parentNode ? target.parentNode.querySelector( 'code' ) : null;
		if ( code ) {
			code.textContent = target.value;
		}
	} );
}() );
