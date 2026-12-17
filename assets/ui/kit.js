/**
 * Prevel UI kit 2.0 behaviour. No jQuery, no globals besides the data attributes it reads.
 */
( function () {
	'use strict';

	function copyText( text ) {
		if ( navigator.clipboard && window.isSecureContext ) {
			return navigator.clipboard.writeText( text );
		}
		return new Promise( function ( resolve, reject ) {
			var area = document.createElement( 'textarea' );
			area.value = text;
			area.setAttribute( 'readonly', '' );
			area.style.position = 'fixed';
			area.style.opacity = '0';
			document.body.appendChild( area );
			area.select();
			try {
				document.execCommand( 'copy' ) ? resolve() : reject( new Error( 'copy failed' ) );
			} catch ( err ) {
				reject( err );
			} finally {
				document.body.removeChild( area );
			}
		} );
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-prpf-copy]' );
		if ( ! button ) {
			return;
		}
		var source = document.getElementById( button.getAttribute( 'data-prpf-copy' ) );
		if ( ! source ) {
			return;
		}
		var label = button.textContent;
		copyText( source.value || source.textContent ).then(
			function () {
				button.textContent = button.getAttribute( 'data-prpf-copied' ) || label;
				window.setTimeout( function () {
					button.textContent = label;
				}, 2000 );
			},
			function () {
				source.focus();
				if ( source.select ) {
					source.select();
				}
			}
		);
	} );
}() );
