<?php
/**
 * A small Stripe API client over the WordPress HTTP API.
 *
 * OpenGive only needs a handful of Stripe calls, so it talks to the API directly
 * instead of bundling the Stripe PHP library.
 *
 * @package OpenGive
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stripe API calls and webhook signature checks.
 */
class OpenGive_Stripe {

	const API = 'https://api.stripe.com/v1/';

	/**
	 * Send a request to Stripe.
	 *
	 * @param string      $method   GET or POST.
	 * @param string      $path     e.g. checkout/sessions.
	 * @param array       $params   Request parameters; nested arrays become a[b][c].
	 * @param string|null $mode     test or live; defaults to the current mode.
	 * @param string      $idem_key Optional idempotency key for POST requests.
	 * @return array|WP_Error Decoded response.
	 */
	public static function request( $method, $path, array $params = array(), $mode = null, $idem_key = '' ) {
		$key = OpenGive_Settings::secret_key( $mode );
		if ( '' === $key ) {
			return new WP_Error( 'opengive_no_key', __( 'Stripe is not connected yet. Add a secret key in Donations → Settings.', 'open-give' ) );
		}

		$headers = array(
			'Authorization' => 'Bearer ' . $key,
			'Content-Type'  => 'application/x-www-form-urlencoded',
		);
		if ( $idem_key ) {
			$headers['Idempotency-Key'] = $idem_key;
		}

		$url  = self::API . ltrim( $path, '/' );
		$args = array(
			'method'  => $method,
			'headers' => $headers,
			'timeout' => 30,
		);

		if ( 'GET' === $method ) {
			$url = $params ? $url . '?' . http_build_query( $params ) : $url;
		} else {
			$args['body'] = http_build_query( $params );
		}

		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 400 || ! is_array( $body ) ) {
			$message = isset( $body['error']['message'] ) ? $body['error']['message'] : __( 'Stripe returned an unexpected response.', 'open-give' );
			return new WP_Error( 'opengive_stripe_error', $message, array( 'status' => $code ) );
		}

		return $body;
	}

	/**
	 * Check a webhook payload against its Stripe-Signature header.
	 *
	 * @param string $payload   Raw request body.
	 * @param string $header    Stripe-Signature header.
	 * @param string $secret    Endpoint signing secret (whsec_...).
	 * @param int    $tolerance Seconds a signature stays valid.
	 * @return bool
	 */
	public static function verify_signature( $payload, $header, $secret, $tolerance = 300 ) {
		if ( '' === $secret || '' === $header ) {
			return false;
		}

		$timestamp  = 0;
		$signatures = array();
		foreach ( explode( ',', $header ) as $part ) {
			$pair = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $pair ) ) {
				continue;
			}
			if ( 't' === $pair[0] ) {
				$timestamp = (int) $pair[1];
			} elseif ( 'v1' === $pair[0] ) {
				$signatures[] = $pair[1];
			}
		}

		if ( ! $timestamp || ! $signatures || abs( time() - $timestamp ) > $tolerance ) {
			return false;
		}

		$expected = hash_hmac( 'sha256', $timestamp . '.' . $payload, $secret );
		foreach ( $signatures as $signature ) {
			if ( hash_equals( $expected, $signature ) ) {
				return true;
			}
		}
		return false;
	}
}
