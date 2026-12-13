<?php
/**
 * Turns a submitted donation form into a Stripe Checkout Session.
 *
 * @package OpenGive
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles the form post and sends the donor to Stripe Checkout.
 */
class OpenGive_Checkout {

	/**
	 * Hook up.
	 */
	public static function init() {
		add_action( 'admin_post_opengive_checkout', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_opengive_checkout', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Text for an error code passed back to the form.
	 *
	 * @param string $code Error code.
	 * @return string
	 */
	public static function error_message( $code ) {
		$messages = array(
			'amount'    => __( 'Please choose or enter an amount.', 'open-give' ),
			'minimum'   => __( 'That amount is below the minimum for this form.', 'open-give' ),
			'email'     => __( 'Please enter a valid email address.', 'open-give' ),
			'name'      => __( 'Please enter your name.', 'open-give' ),
			'form'      => __( 'This form has expired. Please refresh the page and try again.', 'open-give' ),
			'stripe'    => __( 'We could not start the payment just now. Please try again in a moment.', 'open-give' ),
			'frequency' => __( 'Please choose how often to give.', 'open-give' ),
		);
		return isset( $messages[ $code ] ) ? $messages[ $code ] : $messages['stripe'];
	}

	/**
	 * Send the donor back to the form with an error.
	 *
	 * @param string $return_url Form page.
	 * @param string $code       Error code.
	 */
	private static function fail( $return_url, $code ) {
		wp_safe_redirect( add_query_arg( 'opengive_error', $code, $return_url ) . '#opengive-1' );
		exit;
	}

	/**
	 * Read a text field from the post.
	 *
	 * @param string $key Field name.
	 * @return string
	 */
	private static function field( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- public donation form; see handle().
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	/**
	 * Handle the form post.
	 *
	 * The form is public and is often served from a page cache, so a nonce would
	 * go stale. Instead the form's settings are signed with an HMAC, every value
	 * is checked again here, and all the form can do is open a Stripe payment page.
	 */
	public static function handle() {
		$return_url = wp_validate_redirect( esc_url_raw( self::field( 'opengive_return' ) ), '' );
		if ( '' === $return_url ) {
			$return_url = home_url( '/' );
		}

		// Honeypot: quietly send bots back.
		if ( '' !== self::field( 'opengive_website' ) ) {
			wp_safe_redirect( $return_url );
			exit;
		}

		$config = OpenGive_Form::verify_config( self::field( 'opengive_config' ), self::field( 'opengive_sig' ) );
		if ( ! $config ) {
			self::fail( $return_url, 'form' );
		}

		$currency = OpenGive_Settings::get( 'currency' );
		$mode     = OpenGive_Settings::mode();

		if ( '' === OpenGive_Settings::secret_key( $mode ) ) {
			self::fail( $return_url, 'stripe' );
		}

		$frequency = sanitize_key( self::field( 'opengive_frequency' ) );
		if ( ! in_array( $frequency, $config['frequencies'], true ) ) {
			self::fail( $return_url, 'frequency' );
		}

		$choice = self::field( 'opengive_amount' );
		if ( 'custom' === $choice || '' === $choice ) {
			if ( empty( $config['allow_custom'] ) ) {
				self::fail( $return_url, 'amount' );
			}
			$amount = OpenGive_Money::clean_decimal( self::field( 'opengive_custom_amount' ) );
		} else {
			$amount = OpenGive_Money::clean_decimal( $choice );
			if ( ! in_array( $amount, $config['amounts'], true ) && empty( $config['allow_custom'] ) ) {
				self::fail( $return_url, 'amount' );
			}
		}

		$amount_minor = '' === $amount ? 0 : OpenGive_Money::to_minor( $amount, $currency );
		if ( $amount_minor <= 0 ) {
			self::fail( $return_url, 'amount' );
		}
		if ( $amount_minor < OpenGive_Money::to_minor( $config['min'], $currency ) && ! in_array( $amount, $config['amounts'], true ) ) {
			self::fail( $return_url, 'minimum' );
		}
		// Stripe's upper limit for a single charge is 99,999,999 in smallest units.
		if ( $amount_minor > 99999999 ) {
			self::fail( $return_url, 'amount' );
		}

		$fee_minor = ( ! empty( $config['cover_fee'] ) && '1' === self::field( 'opengive_cover_fee' ) ) ? OpenGive_Money::fee_for( $amount_minor, $currency ) : 0;
		$total     = $amount_minor + $fee_minor;

		$email = sanitize_email( self::field( 'opengive_email' ) );
		if ( ! is_email( $email ) ) {
			self::fail( $return_url, 'email' );
		}

		$donor_data = array(
			'email'         => strtolower( $email ),
			'first_name'    => self::field( 'opengive_first_name' ),
			'last_name'     => self::field( 'opengive_last_name' ),
			'address_line1' => self::field( 'opengive_address_line1' ),
			'address_line2' => self::field( 'opengive_address_line2' ),
			'city'          => self::field( 'opengive_city' ),
			'postcode'      => strtoupper( self::field( 'opengive_postcode' ) ),
			'country'       => self::field( 'opengive_country' ),
		);
		if ( OpenGive_Settings::get( 'collect_name' ) && ( '' === $donor_data['first_name'] || '' === $donor_data['last_name'] ) ) {
			self::fail( $return_url, 'name' );
		}

		$donor_id = OpenGive_DB::upsert_donor( $donor_data, $mode );
		$donor    = OpenGive_DB::get_donor( $donor_id );

		$donation_id = OpenGive_DB::insert_donation(
			array(
				'donor_id'     => $donor_id,
				'mode'         => $mode,
				'status'       => 'pending',
				'frequency'    => $frequency,
				'currency'     => $currency,
				'amount'       => $amount_minor,
				'fee_amount'   => $fee_minor,
				'total_amount' => $total,
				'source_url'   => substr( $return_url, 0, 255 ),
			)
		);

		$session = OpenGive_Stripe::request(
			'POST',
			'checkout/sessions',
			self::session_params( $donation_id, $frequency, $currency, $total, $donor, $config, $return_url ),
			$mode,
			'opengive-session-' . $donation_id . '-' . wp_hash( (string) $donation_id . $mode )
		);

		if ( is_wp_error( $session ) || empty( $session['url'] ) ) {
			OpenGive_DB::update_donation( $donation_id, array( 'status' => 'failed' ) );
			self::fail( $return_url, 'stripe' );
		}

		OpenGive_DB::update_donation( $donation_id, array( 'stripe_session_id' => $session['id'] ) );

		// Stripe's hosted page is on another domain, so wp_safe_redirect would refuse it.
		wp_redirect( $session['url'], 303 ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	/**
	 * Build the Checkout Session parameters.
	 *
	 * @param int    $donation_id Pending donation id.
	 * @param string $frequency   once, month or year.
	 * @param string $currency    ISO code.
	 * @param int    $total       Total to charge, smallest units.
	 * @param object $donor       Donor row.
	 * @param array  $config      Form config.
	 * @param string $return_url  Form page.
	 * @return array
	 */
	private static function session_params( $donation_id, $frequency, $currency, $total, $donor, array $config, $return_url ) {
		$labels = OpenGive_Settings::frequency_labels();

		if ( ! empty( $config['thank_you_page'] ) && get_permalink( $config['thank_you_page'] ) ) {
			$success = add_query_arg( 'opengive', 'thanks', get_permalink( $config['thank_you_page'] ) );
		} else {
			$success = add_query_arg( 'opengive', 'thanks', $return_url );
		}
		// Stripe fills in {CHECKOUT_SESSION_ID}; add_query_arg would encode the braces.
		$success .= ( false === strpos( $success, '?' ) ? '?' : '&' ) . 'session_id={CHECKOUT_SESSION_ID}';

		$site     = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$name     = 'once' === $frequency
			/* translators: %s: site name */
			? sprintf( __( 'Donation to %s', 'open-give' ), $site )
			/* translators: 1: Monthly or Annual, 2: site name */
			: sprintf( __( '%1$s donation to %2$s', 'open-give' ), $labels[ $frequency ], $site );
		$metadata = array(
			'opengive_donation_id' => $donation_id,
			'opengive_frequency'   => $frequency,
		);

		$price_data = array(
			'currency'     => strtolower( $currency ),
			'unit_amount'  => $total,
			'product_data' => array( 'name' => $name ),
		);

		$params = array(
			'success_url'         => $success,
			'cancel_url'          => add_query_arg( 'opengive', 'cancelled', $return_url ),
			'client_reference_id' => (string) $donation_id,
			'metadata'            => $metadata,
			'submit_type'         => 'donate',
			'line_items'          => array(
				array(
					'quantity'   => 1,
					'price_data' => $price_data,
				),
			),
		);

		if ( $donor && $donor->stripe_customer_id ) {
			$params['customer'] = $donor->stripe_customer_id;
		} elseif ( $donor ) {
			$params['customer_email'] = $donor->email;
		}

		if ( 'once' === $frequency ) {
			$params['mode']                = 'payment';
			$params['payment_intent_data'] = array(
				'metadata'    => $metadata,
				'description' => $name,
			);
			if ( empty( $params['customer'] ) ) {
				// A Stripe customer lets one-off donors use the "manage my donation" link later.
				$params['customer_creation'] = 'always';
			}
		} else {
			// submit_type is only allowed in payment mode.
			unset( $params['submit_type'] );
			$params['mode']                                    = 'subscription';
			$params['line_items'][0]['price_data']['recurring'] = array( 'interval' => $frequency );
			$params['subscription_data']                       = array(
				'metadata'    => $metadata,
				'description' => $name,
			);
		}

		/**
		 * Filter the Stripe Checkout Session parameters before the session is created.
		 *
		 * @param array $params      Parameters sent to Stripe.
		 * @param int   $donation_id Pending donation id.
		 */
		return apply_filters( 'opengive_checkout_session_params', $params, $donation_id );
	}
}
