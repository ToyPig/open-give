<?php
/**
 * Currency helpers: converting between decimal amounts and Stripe's smallest units,
 * formatting, and the processing fee calculation.
 *
 * @package OpenGive
 */

defined( 'ABSPATH' ) || exit;

/**
 * Money helpers.
 */
class OpenGive_Money {

	/**
	 * Currencies offered in the settings, with their symbols.
	 *
	 * @return array code => symbol
	 */
	public static function currencies() {
		return array(
			'GBP' => '£',
			'EUR' => '€',
			'USD' => '$',
			'CAD' => '$',
			'AUD' => '$',
			'NZD' => '$',
			'CHF' => 'CHF ',
			'SEK' => 'kr ',
			'NOK' => 'kr ',
			'DKK' => 'kr ',
			'PLN' => 'zł ',
			'ZAR' => 'R',
			'SGD' => '$',
			'HKD' => '$',
			'INR' => '₹',
			'JPY' => '¥',
		);
	}

	/**
	 * Currencies with no minor unit.
	 *
	 * @return string[]
	 */
	private static function zero_decimal() {
		return array( 'JPY', 'KRW', 'VND', 'CLP', 'ISK', 'UGX', 'XAF', 'XOF' );
	}

	/**
	 * Number of decimals for a currency.
	 *
	 * @param string $currency ISO code.
	 * @return int
	 */
	public static function decimals( $currency ) {
		return in_array( strtoupper( $currency ), self::zero_decimal(), true ) ? 0 : 2;
	}

	/**
	 * Symbol for a currency.
	 *
	 * @param string $currency ISO code.
	 * @return string
	 */
	public static function symbol( $currency ) {
		$list = self::currencies();
		$code = strtoupper( $currency );
		return isset( $list[ $code ] ) ? $list[ $code ] : $code . ' ';
	}

	/**
	 * Decimal amount (as typed by a person) to smallest units.
	 *
	 * @param string|float $amount   Amount, e.g. "25.50".
	 * @param string       $currency ISO code.
	 * @return int
	 */
	public static function to_minor( $amount, $currency ) {
		$factor = pow( 10, self::decimals( $currency ) );
		return (int) round( (float) $amount * $factor );
	}

	/**
	 * Smallest units to a formatted amount, e.g. 2550 GBP to £25.50.
	 *
	 * Whole amounts drop the decimals, so 2500 shows as £25.
	 *
	 * @param int    $minor    Amount in smallest units.
	 * @param string $currency ISO code.
	 * @param bool   $trim     Drop .00 on whole amounts.
	 * @return string
	 */
	public static function format( $minor, $currency, $trim = false ) {
		$decimals = self::decimals( $currency );
		$value    = $minor / pow( 10, $decimals );
		if ( $trim && 0 === ( (int) $minor % (int) pow( 10, $decimals ) ) ) {
			$decimals = 0;
		}
		return self::symbol( $currency ) . number_format_i18n( $value, $decimals );
	}

	/**
	 * Keep digits and one decimal point.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function clean_decimal( $value ) {
		$value = preg_replace( '/[^0-9.]/', '', (string) $value );
		if ( '' === $value || '.' === $value ) {
			return '';
		}
		$parts = explode( '.', $value, 2 );
		$out   = ltrim( $parts[0], '0' );
		$out   = '' === $out ? '0' : $out;
		if ( isset( $parts[1] ) && '' !== str_replace( '.', '', $parts[1] ) ) {
			$out .= '.' . substr( str_replace( '.', '', $parts[1] ), 0, 2 );
		}
		return $out;
	}

	/**
	 * Parse a comma separated list of amounts.
	 *
	 * @param string|array $list e.g. "10, 25, 50".
	 * @return string[] Positive amounts, without duplicates, in the given order.
	 */
	public static function parse_amount_list( $list ) {
		$items = is_array( $list ) ? $list : explode( ',', (string) $list );
		$out   = array();
		foreach ( $items as $item ) {
			$clean = self::clean_decimal( $item );
			if ( '' !== $clean && (float) $clean > 0 && ! in_array( $clean, $out, true ) ) {
				$out[] = $clean;
			}
		}
		return array_slice( $out, 0, 8 );
	}

	/**
	 * Fee to add so that, after Stripe takes its percentage and fixed fee,
	 * the charity receives the full gift.
	 *
	 * @param int    $amount   Gift in smallest units.
	 * @param string $currency ISO code.
	 * @return int Fee in smallest units.
	 */
	public static function fee_for( $amount, $currency ) {
		$percent = (float) OpenGive_Settings::get( 'fee_percent' ) / 100;
		$fixed   = self::to_minor( OpenGive_Settings::get( 'fee_fixed' ), $currency );

		if ( $percent <= 0 && $fixed <= 0 ) {
			return 0;
		}

		$total = (int) ceil( ( $amount + $fixed ) / ( 1 - $percent ) );
		return max( 0, $total - $amount );
	}
}
