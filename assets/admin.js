/**
 * OpenGive settings: copy the webhook URL.
 */
( function () {
	'use strict';
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-opengive-copy]' );
		if ( ! button ) {
			return;
		}
		var input = document.getElementById( button.getAttribute( 'data-opengive-copy' ) );
		if ( ! input ) {
			return;
		}
		var label = button.textContent;
		function done() {
			button.textContent = ( window.openGiveAdmin && window.openGiveAdmin.copied ) || 'Copied';
			setTimeout( function () {
				button.textContent = label;
			}, 2000 );
		}
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( input.value ).then( done );
		} else {
			input.select();
			document.execCommand( 'copy' );
			done();
		}
	} );
} )();
