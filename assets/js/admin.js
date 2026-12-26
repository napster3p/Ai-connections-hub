/* AI Connections Hub admin */
( function () {
	'use strict';
	var cfg = window.aichubAdmin || {};
	var i18n = cfg.i18n || {};

	// Test an AI service.
	document.querySelectorAll( '.aichub-test' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var form = btn.closest( 'form' );
			var out = form.querySelector( '.aichub-test-result' );
			var slug = btn.getAttribute( 'data-service' );
			out.className = 'aichub-test-result';
			out.textContent = i18n.testing || 'Testing…';
			btn.disabled = true;
			var body = new FormData();
			body.append( 'action', 'aichub_test_service' );
			body.append( 'nonce', cfg.nonce );
			body.append( 'service', slug );
			fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( res ) {
					var data = res && res.data ? res.data : {};
					out.textContent = data.message || '';
					out.classList.add( res && res.success ? 'is-ok' : 'is-error' );
					if ( res && res.success && data.models ) {
						var list = document.getElementById( 'aichub-models-' + slug );
						if ( list ) {
							list.innerHTML = '';
							data.models.forEach( function ( m ) {
								var o = document.createElement( 'option' );
								o.value = m;
								list.appendChild( o );
							} );
						}
					}
				} )
				.catch( function () {
					out.textContent = i18n.failed || 'The test could not run.';
					out.classList.add( 'is-error' );
				} )
				.finally( function () { btn.disabled = false; } );
		} );
	} );

	// Copy buttons.
	document.querySelectorAll( '.aichub-copy' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var el = document.getElementById( btn.getAttribute( 'data-target' ) );
			if ( ! el ) {
				return;
			}
			var text = 'value' in el && el.tagName === 'INPUT' ? el.value : el.textContent;
			var done = function () {
				var old = btn.textContent;
				btn.textContent = i18n.copied || 'Copied';
				setTimeout( function () { btn.textContent = old; }, 1500 );
			};
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( text ).then( done );
			} else if ( el.select ) {
				el.select();
				document.execCommand( 'copy' );
				done();
			}
		} );
	} );

	// Copy an address, then let the link open as usual.
	document.querySelectorAll( '.aichub-copy-open' ).forEach( function ( link ) {
		link.addEventListener( 'click', function () {
			var el = document.getElementById( link.getAttribute( 'data-target' ) );
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( el.value );
			} else {
				el.select();
				document.execCommand( 'copy' );
			}
		} );
	} );

	// Set every row of the access matrix.
	document.querySelectorAll( '[data-aichub-setall]' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var want = parseInt( btn.getAttribute( 'data-aichub-setall' ), 10 );
			document.querySelectorAll( '.aichub-matrix tbody tr' ).forEach( function ( row ) {
				var radios = Array.prototype.slice.call( row.querySelectorAll( 'input[type="radio"]' ) );
				// Pick the wanted level, or the highest one this row allows.
				var pick = null;
				radios.forEach( function ( r ) {
					if ( ! r.disabled && parseInt( r.value, 10 ) <= want ) {
						pick = r;
					}
				} );
				if ( pick ) {
					pick.checked = true;
				}
			} );
		} );
	} );

	// Ask before destructive actions.
	document.querySelectorAll( 'form.aichub-confirm' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			if ( ! window.confirm( i18n.confirm || 'Are you sure?' ) ) {
				e.preventDefault();
			}
		} );
	} );
}() );
