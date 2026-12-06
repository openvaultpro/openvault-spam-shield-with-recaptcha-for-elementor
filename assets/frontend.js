( function () {
	'use strict';

	var cfg = window.OVRecaptchaE4 || {};
	var SEND_ACTION = 'elementor_pro_atomic_forms_send_form';
	var FORM_SEL = 'form[data-element_type="e-form"]';
	var widgets = new WeakMap();
	var v3Widget = null;

	/* -------------------------------------------------- On-demand loading of api.js
	 *
	 * Google's api.js weighs 343 KB and executing it costs hundreds of milliseconds of
	 * main thread. Loading it at startup charges that to every page for the sake of a
	 * form that is usually far below the fold — on the Dr. Megreli home page, twelve
	 * thousand pixels below it.
	 *
	 * This file still loads on every page, and has to: it is small, and it must wrap the
	 * submit fetch before a submit can happen. What gets deferred is the weight, until
	 * the form approaches the screen or somebody touches it. The protection is unchanged:
	 * by the time there is anything to send, api.js has long since loaded.
	 */

	var apiPromise = null;

	function loadApi() {
		if ( apiPromise ) { return apiPromise; }

		apiPromise = new Promise( function ( resolve ) {
			if ( typeof grecaptcha !== 'undefined' && grecaptcha.render ) { resolve(); return; }

			if ( ! cfg.apiUrl ) { resolve(); return; }

			// `ovRecaptchaE4Onload` is already defined below and is what api.js calls when
			// it finishes, so the explicit-render contract is untouched. The only thing that
			// changed is when the script gets asked for.
			var s = document.createElement( 'script' );
			s.src = cfg.apiUrl;
			s.async = true;
			s.defer = true;
			s.onload = function () { resolve(); };
			s.onerror = function () { resolve(); };
			document.head.appendChild( s );
		} );

		return apiPromise;
	}

	/**
	 * Starts the load on the first sign the visitor means to use the form.
	 *
	 * There used to be an IntersectionObserver here as well, with a generous margin, so api.js
	 * would be ready before the form reached the screen. It looked like the careful choice and it
	 * was the wrong one on the page that matters most: on /pedir-cita/ the form *is* the page, so
	 * the observer fired at once and charged the full 343 KB — 1,297ms of main thread, 960 of it
	 * scripting — to a visitor who had not touched anything. Total blocking time there was 746ms.
	 *
	 * Focus and pointerdown are enough, because the protection never depended on the preloading:
	 * getToken() awaits the load it starts, so a submit that beats api.js waits for it rather than
	 * going out unsigned.
	 */
	function watchForms() {
		var trigger = function () { loadApi(); };

		document.addEventListener( 'focusin', function ( e ) {
			if ( e.target && e.target.closest && e.target.closest( FORM_SEL ) ) { trigger(); }
		}, { passive: true } );

		document.addEventListener( 'pointerdown', function ( e ) {
			if ( e.target && e.target.closest && e.target.closest( FORM_SEL ) ) { trigger(); }
		}, { passive: true } );
	}

	function submitButton( form ) {
		return form ? form.querySelector( '.e-form-submit-button-base, button[type="submit"], input[type="submit"]' ) : null;
	}

	/**
	 * Google's notice under the submit button of each form. It goes in from here so that forms
	 * that arrive later (popups, AJAX loops) get it too. A form that already shows the notice,
	 * from a snippet or from reCAPTCHA Notice, is left alone.
	 */
	function addNotices() {
		if ( ! cfg.notice ) { return; }
		document.querySelectorAll( FORM_SEL ).forEach( function ( form ) {
			if ( form.querySelector( 'a[href*="policies.google.com"]' ) ) { return; }
			var next = form.nextElementSibling;
			if ( next && next.querySelector && next.querySelector( 'a[href*="policies.google.com"]' ) ) { return; }

			var note = document.createElement( 'p' );
			note.className = 'ov-recaptcha-e4-notice';
			note.innerHTML = cfg.notice;

			var submit = submitButton( form );
			if ( submit && submit.parentNode ) {
				submit.parentNode.insertBefore( note, submit.nextSibling );
			} else {
				form.appendChild( note );
			}
		} );
	}

	/** v3 needs one globally rendered invisible widget. */
	function renderV3Widget() {
		if ( 'v3' !== cfg.version || null !== v3Widget ) { return; }
		if ( typeof grecaptcha === 'undefined' || ! grecaptcha.render ) { return; }

		var holder = document.createElement( 'div' );
		holder.className = 'ov-recaptcha-e4-v3';

		document.body.appendChild( holder );

		try {
			v3Widget = grecaptcha.render( holder, {
				sitekey: cfg.siteKey,
				size: 'invisible'
			} );
		} catch ( e ) {
			v3Widget = null;
			if ( holder.parentNode ) { holder.parentNode.removeChild( holder ); }
		}
	}

	function v3Execute( resolve ) {
		var opts = { action: cfg.action || 'submit' };
		var p = null;

		try {
			p = ( null !== v3Widget )
				? grecaptcha.execute( v3Widget, opts )
				: grecaptcha.execute( cfg.siteKey, opts );
		} catch ( e ) {
			p = null;
		}

		if ( p && 'function' === typeof p.then ) {
			p.then( resolve ).catch( function () { resolve( '' ); } );
			return;
		}

		resolve( '' );
	}

	function getToken( form ) {
		// If a submit beats the loader — keyboard, autofill, a scripted submit — it waits
		// here. Without this, deferring the load would turn a fast submit into an empty
		// token, which the server rejects as spam.
		return loadApi().then( function () {
			return new Promise( function ( resolve ) {
				if ( typeof grecaptcha === 'undefined' ) { resolve( '' ); return; }

				if ( 'v3' === cfg.version ) {
					var run = function () {
						renderV3Widget();
						v3Execute( resolve );
					};
					if ( grecaptcha.ready ) { grecaptcha.ready( run ); } else { run(); }
					return;
				}

				var rec = widgets.get( form );

				// The widget is drawn when api.js lands; if the submit gets ahead of that
				// render, force it here rather than giving up.
				if ( ! rec ) {
					renderWidgets();
					rec = widgets.get( form );
				}

				if ( ! rec ) { resolve( '' ); return; }

				if ( 'v2_invisible' === cfg.version ) {
					rec.resolver = resolve;
					try { grecaptcha.reset( rec.id ); } catch ( e ) {}
					grecaptcha.execute( rec.id );
					return;
				}

				// v2 checkbox
				resolve( grecaptcha.getResponse( rec.id ) || '' );
			} );
		} );
	}

	// Intercept the atomic-form submit fetch and attach the token to its FormData.
	var origFetch = window.fetch;
	window.fetch = function ( input, init ) {
		try {
			if ( init && init.body instanceof FormData && SEND_ACTION === init.body.get( 'action' ) ) {
				var formId = init.body.get( 'form_id' );
				var form = document.querySelector( FORM_SEL + '[data-id="' + formId + '"]' );
				if ( form ) {
					var body = init.body;
					return getToken( form ).then( function ( token ) {
						body.append( 'g-recaptcha-response', token || '' );
						body.append( 'ov_recaptcha_version', cfg.version || '' );
						return origFetch( input, init );
					} );
				}
			}
		} catch ( e ) {}
		return origFetch( input, init );
	};

	function renderWidgets() {
		if ( typeof grecaptcha === 'undefined' || ! grecaptcha.render ) { return; }

		if ( 'v3' === cfg.version ) { renderV3Widget(); return; }

		document.querySelectorAll( FORM_SEL ).forEach( function ( form ) {
			if ( widgets.get( form ) ) { return; }

			var holder = document.createElement( 'div' );
			holder.className = 'ov-recaptcha-e4';
			holder.style.margin = '8px 0';
			holder.style.flexBasis = '100%';

			var submit = submitButton( form );
			if ( submit && submit.parentNode ) {
				submit.parentNode.insertBefore( holder, submit );
			} else {
				form.appendChild( holder );
			}

			var rec = {};
			var params = { sitekey: cfg.siteKey };

			if ( 'v2_invisible' === cfg.version ) {
				params.size = 'invisible';
				params.callback = function ( token ) {
					if ( rec.resolver ) { rec.resolver( token ); rec.resolver = null; }
				};
			} else {
				params.theme = cfg.theme || 'light';
				params.size = cfg.size || 'normal';
			}

			try {
				rec.id = grecaptcha.render( holder, params );
				widgets.set( form, rec );
			} catch ( e ) {}
		} );
	}

	// Explicit-render callback used by the Google api.js (?onload=ovRecaptchaE4Onload).
	window.ovRecaptchaE4Onload = function () { renderWidgets(); };

	document.addEventListener( 'DOMContentLoaded', function () {
		if ( typeof grecaptcha !== 'undefined' && grecaptcha.render ) { renderWidgets(); }
	} );
	// Watch for v4 forms injected after load (Elementor popups, AJAX loops, loop grids).
	var renderScheduled = false;
	function scheduleRender() {
		if ( renderScheduled ) { return; }
		renderScheduled = true;
		window.setTimeout( function () {
			renderScheduled = false;
			addNotices();
			renderWidgets();
		}, 50 );
	}
	if ( 'MutationObserver' in window ) {
		var mo = new MutationObserver( function ( mutations ) {
			for ( var i = 0; i < mutations.length; i++ ) {
				if ( mutations[ i ].addedNodes && mutations[ i ].addedNodes.length ) {
					scheduleRender();
					return;
				}
			}
		} );
		mo.observe( document.documentElement, { childList: true, subtree: true } );
	}

	addNotices();
	watchForms();
} )();
