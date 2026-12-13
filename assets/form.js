/**
 * OpenGive donation form: shows the custom amount field, keeps the fee label
 * up to date and checks the amount before sending the donor to Stripe.
 * The form also works without this script.
 */
( function () {
	'use strict';

	function parseAmount( value ) {
		var clean = String( value || '' ).replace( /[^0-9.]/g, '' );
		var number = parseFloat( clean );
		return isNaN( number ) ? 0 : number;
	}

	function formatMoney( value, fee ) {
		var fixed = value.toFixed( fee.decimals );
		if ( fee.decimals > 0 && /\.0+$/.test( fixed ) ) {
			fixed = fixed.replace( /\.0+$/, '' );
		}
		return fee.symbol + fixed;
	}

	function setup( form ) {
		var fee = {};
		try {
			fee = JSON.parse( form.getAttribute( 'data-fee' ) || '{}' );
		} catch ( e ) {}
		var min = parseAmount( form.getAttribute( 'data-min' ) );
		var radios = form.querySelectorAll( 'input[name="opengive_amount"]' );
		var custom = form.querySelector( 'input[name="opengive_custom_amount"]' );
		var customWrap = form.querySelector( '.opengive-custom' );
		var feeText = form.querySelector( '.opengive-fee__text' );
		var error = form.querySelector( '.opengive-error' );
		var button = form.querySelector( '.opengive-button' );
		var presets = [];

		Array.prototype.forEach.call( radios, function ( radio ) {
			if ( radio.value !== 'custom' ) {
				presets.push( parseAmount( radio.value ) );
			}
		} );

		function selected() {
			var checked = form.querySelector( 'input[name="opengive_amount"]:checked' );
			return checked ? checked.value : '';
		}

		function currentAmount() {
			var value = selected();
			if ( value === 'custom' || value === '' ) {
				return custom ? parseAmount( custom.value ) : 0;
			}
			return parseAmount( value );
		}

		function feeFor( amount ) {
			var factor = Math.pow( 10, fee.decimals || 0 );
			var minor = Math.round( amount * factor );
			var fixed = Math.round( parseAmount( fee.fixed ) * factor );
			var percent = parseAmount( fee.percent ) / 100;
			if ( minor <= 0 || percent >= 1 ) {
				return 0;
			}
			return ( Math.ceil( ( minor + fixed ) / ( 1 - percent ) ) - minor ) / factor;
		}

		function update() {
			if ( customWrap ) {
				customWrap.hidden = selected() !== 'custom';
			}
			if ( feeText ) {
				var extra = feeFor( currentAmount() );
				feeText.textContent = extra > 0
					? feeText.getAttribute( 'data-template' ).replace( '%s', formatMoney( extra, fee ) )
					: feeText.getAttribute( 'data-fallback' );
			}
		}

		function showError( message ) {
			if ( ! error ) {
				return;
			}
			error.textContent = message;
			error.hidden = ! message;
		}

		if ( feeText ) {
			feeText.setAttribute( 'data-fallback', feeText.textContent );
			feeText.setAttribute( 'data-template', form.getAttribute( 'data-fee-template' ) || 'Add %s to cover the card processing fee' );
		}

		form.addEventListener( 'change', update );
		if ( custom ) {
			custom.addEventListener( 'input', update );
			custom.addEventListener( 'focus', function () {
				var other = form.querySelector( 'input[name="opengive_amount"][value="custom"]' );
				if ( other && ! other.checked ) {
					other.checked = true;
					update();
				}
			} );
		}

		form.addEventListener( 'submit', function ( event ) {
			var amount = currentAmount();
			var isPreset = selected() !== 'custom' && presets.indexOf( amount ) !== -1;
			if ( amount <= 0 ) {
				event.preventDefault();
				showError( form.getAttribute( 'data-msg-amount' ) );
				return;
			}
			if ( ! isPreset && amount < min ) {
				event.preventDefault();
				showError( form.getAttribute( 'data-msg-min' ) );
				return;
			}
			showError( '' );
			if ( button ) {
				button.disabled = true;
				button.setAttribute( 'aria-busy', 'true' );
			}
		} );

		// Re-enable the button if the donor comes back with the browser's back button.
		window.addEventListener( 'pageshow', function () {
			if ( button ) {
				button.disabled = false;
				button.removeAttribute( 'aria-busy' );
			}
		} );

		update();
	}

	function init() {
		Array.prototype.forEach.call( document.querySelectorAll( '.opengive-form[data-fee]' ), setup );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
