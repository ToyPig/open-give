<?php
/**
 * Stripe webhook endpoint: records completed donations, renewals, refunds and
 * subscription changes.
 *
 * @package OpenGive
 */

defined( 'ABSPATH' ) || exit;

/**
 * Receives and applies Stripe events.
 */
class OpenGive_Webhook {

	/**
	 * Events OpenGive acts on. Add these when creating the endpoint in Stripe.
	 *
	 * @var string[]
	 */
	const EVENTS = array(
		'checkout.session.completed',
		'checkout.session.async_payment_succeeded',
		'checkout.session.async_payment_failed',
		'invoice.paid',
		'customer.subscription.updated',
		'customer.subscription.deleted',
		'charge.refunded',
	);

	/**
	 * Hook up.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
	}

	/**
	 * The URL to paste into Stripe.
	 *
	 * @return string
	 */
	public static function url() {
		return rest_url( 'opengive/v1/webhook' );
	}

	/**
	 * Register the REST route.
	 */
	public static function register_route() {
		register_rest_route(
			'opengive/v1',
			'/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'receive' ),
				// Stripe cannot log in; every request is checked against the signing secret instead.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Last event received in a mode, for the settings page.
	 *
	 * @param string $mode test or live.
	 * @return array|null { time: int, type: string }
	 */
	public static function last_received( $mode ) {
		$last = get_option( 'opengive_last_webhook_' . $mode );
		return is_array( $last ) ? $last : null;
	}

	/**
	 * Handle a webhook request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function receive( WP_REST_Request $request ) {
		$payload = $request->get_body();
		$event   = json_decode( $payload, true );

		if ( ! is_array( $event ) || empty( $event['type'] ) || ! isset( $event['data']['object'] ) ) {
			return new WP_REST_Response( array( 'error' => 'Invalid payload' ), 400 );
		}

		$mode   = ! empty( $event['livemode'] ) ? 'live' : 'test';
		$secret = OpenGive_Settings::webhook_secret( $mode );

		if ( ! OpenGive_Stripe::verify_signature( $payload, (string) $request->get_header( 'stripe_signature' ), $secret ) ) {
			return new WP_REST_Response( array( 'error' => 'Invalid signature' ), 400 );
		}

		update_option(
			'opengive_last_webhook_' . $mode,
			array(
				'time' => time(),
				'type' => sanitize_text_field( $event['type'] ),
			),
			false
		);

		$object = $event['data']['object'];

		switch ( $event['type'] ) {
			case 'checkout.session.completed':
			case 'checkout.session.async_payment_succeeded':
				self::session_completed( $object, $mode, 'checkout.session.async_payment_succeeded' === $event['type'] );
				break;
			case 'checkout.session.async_payment_failed':
				self::session_failed( $object );
				break;
			case 'invoice.paid':
				self::invoice_paid( $object, $mode );
				break;
			case 'customer.subscription.updated':
			case 'customer.subscription.deleted':
				self::subscription_changed( $object );
				break;
			case 'charge.refunded':
				self::charge_refunded( $object );
				break;
		}

		/**
		 * Fires after OpenGive has handled a verified Stripe event.
		 *
		 * @param array  $event Stripe event.
		 * @param string $mode  test or live.
		 */
		do_action( 'opengive_webhook_event', $event, $mode );

		return new WP_REST_Response( array( 'received' => true ), 200 );
	}

	/**
	 * Read a Stripe id that may be expanded into an object.
	 *
	 * @param mixed $value String id or object with an id.
	 * @return string
	 */
	private static function id( $value ) {
		if ( is_array( $value ) && isset( $value['id'] ) ) {
			return (string) $value['id'];
		}
		return is_string( $value ) ? $value : '';
	}

	/**
	 * Find the pending donation for a Checkout Session.
	 *
	 * @param array $session Checkout Session.
	 * @return object|null
	 */
	private static function donation_for_session( array $session ) {
		$donation = OpenGive_DB::get_donation_by( 'stripe_session_id', $session['id'] );
		if ( ! $donation && ! empty( $session['metadata']['opengive_donation_id'] ) ) {
			$donation = OpenGive_DB::get_donation_by( 'id', (string) absint( $session['metadata']['opengive_donation_id'] ) );
			// Only trust the id if the session was created for that row.
			if ( $donation && '' !== $donation->stripe_session_id && $donation->stripe_session_id !== $session['id'] ) {
				$donation = null;
			}
		}
		return $donation;
	}

	/**
	 * A Checkout Session finished.
	 *
	 * @param array  $session Checkout Session.
	 * @param string $mode    test or live.
	 * @param bool   $async   The delayed payment succeeded.
	 */
	private static function session_completed( array $session, $mode, $async ) {
		$donation = self::donation_for_session( $session );
		if ( ! $donation ) {
			return;
		}

		$paid = $async || in_array( isset( $session['payment_status'] ) ? $session['payment_status'] : '', array( 'paid', 'no_payment_required' ), true );

		$fields = array(
			'stripe_session_id'        => $session['id'],
			'stripe_payment_intent_id' => self::id( isset( $session['payment_intent'] ) ? $session['payment_intent'] : '' ),
			'stripe_subscription_id'   => self::id( isset( $session['subscription'] ) ? $session['subscription'] : '' ),
			'stripe_invoice_id'        => self::id( isset( $session['invoice'] ) ? $session['invoice'] : '' ),
		);
		if ( isset( $session['amount_total'] ) && (int) $session['amount_total'] > 0 ) {
			$fields['total_amount'] = (int) $session['amount_total'];
		}
		if ( '' !== $fields['stripe_subscription_id'] && '' === $donation->subscription_status ) {
			$fields['subscription_status'] = 'active';
		}

		$newly_completed = false;
		if ( $paid && 'completed' !== $donation->status ) {
			$fields['status'] = 'completed';
			$newly_completed  = true;
		}

		OpenGive_DB::update_donation( $donation->id, array_filter( $fields, 'strlen' ) );

		// Keep the donor's Stripe customer so the portal link works.
		$customer = self::id( isset( $session['customer'] ) ? $session['customer'] : '' );
		$donor    = OpenGive_DB::get_donor( $donation->donor_id );
		if ( $donor ) {
			$update = array();
			if ( '' !== $customer && $customer !== $donor->stripe_customer_id ) {
				$update['stripe_customer_id'] = $customer;
			}
			if ( '' === $donor->first_name && ! empty( $session['customer_details']['name'] ) ) {
				$parts                = explode( ' ', trim( $session['customer_details']['name'] ), 2 );
				$update['first_name'] = sanitize_text_field( $parts[0] );
				$update['last_name']  = isset( $parts[1] ) ? sanitize_text_field( $parts[1] ) : '';
			}
			if ( $update ) {
				OpenGive_DB::update_donor( $donor->id, $update );
			}
		}

		if ( $newly_completed ) {
			$donation = OpenGive_DB::get_donation_by( 'id', (string) $donation->id );

			/**
			 * Fires when a donation is first confirmed as paid.
			 *
			 * @param object $donation Donation row.
			 */
			do_action( 'opengive_donation_completed', $donation );

			OpenGive_Emails::send_thank_you( $donation );
		}
	}

	/**
	 * A delayed payment for a Checkout Session failed.
	 *
	 * @param array $session Checkout Session.
	 */
	private static function session_failed( array $session ) {
		$donation = self::donation_for_session( $session );
		if ( $donation && 'completed' !== $donation->status ) {
			OpenGive_DB::update_donation( $donation->id, array( 'status' => 'failed' ) );
		}
	}

	/**
	 * Subscription id on an invoice, across Stripe API versions.
	 *
	 * @param array $invoice Invoice.
	 * @return string
	 */
	private static function invoice_subscription( array $invoice ) {
		if ( ! empty( $invoice['subscription'] ) ) {
			return self::id( $invoice['subscription'] );
		}
		if ( ! empty( $invoice['parent']['subscription_details']['subscription'] ) ) {
			return self::id( $invoice['parent']['subscription_details']['subscription'] );
		}
		return '';
	}

	/**
	 * Metadata of the subscription behind an invoice, across Stripe API versions.
	 *
	 * @param array $invoice Invoice.
	 * @return array
	 */
	private static function invoice_subscription_metadata( array $invoice ) {
		if ( ! empty( $invoice['parent']['subscription_details']['metadata'] ) ) {
			return (array) $invoice['parent']['subscription_details']['metadata'];
		}
		if ( ! empty( $invoice['subscription_details']['metadata'] ) ) {
			return (array) $invoice['subscription_details']['metadata'];
		}
		return array();
	}

	/**
	 * Payment intent of an invoice, across Stripe API versions.
	 *
	 * @param array $invoice Invoice.
	 * @return string
	 */
	private static function invoice_payment_intent( array $invoice ) {
		if ( ! empty( $invoice['payment_intent'] ) ) {
			return self::id( $invoice['payment_intent'] );
		}
		if ( ! empty( $invoice['payments']['data'] ) && is_array( $invoice['payments']['data'] ) ) {
			foreach ( $invoice['payments']['data'] as $payment ) {
				if ( ! empty( $payment['payment']['payment_intent'] ) ) {
					return self::id( $payment['payment']['payment_intent'] );
				}
			}
		}
		return '';
	}

	/**
	 * An invoice was paid: record renewals of recurring donations.
	 *
	 * The first payment of a subscription is recorded by checkout.session.completed.
	 *
	 * @param array  $invoice Invoice.
	 * @param string $mode    test or live.
	 */
	private static function invoice_paid( array $invoice, $mode ) {
		$reason       = isset( $invoice['billing_reason'] ) ? $invoice['billing_reason'] : '';
		$subscription = self::invoice_subscription( $invoice );
		$intent       = self::invoice_payment_intent( $invoice );

		if ( 'subscription_create' === $reason ) {
			// The first payment: only note its payment and invoice ids, so refunds can be matched.
			$metadata = self::invoice_subscription_metadata( $invoice );
			$donation = ! empty( $metadata['opengive_donation_id'] ) ? OpenGive_DB::get_donation_by( 'id', (string) absint( $metadata['opengive_donation_id'] ) ) : null;
			if ( $donation && ( '' === $donation->stripe_subscription_id || $donation->stripe_subscription_id === $subscription ) ) {
				OpenGive_DB::update_donation(
					$donation->id,
					array_filter(
						array(
							'stripe_invoice_id'        => $invoice['id'],
							'stripe_payment_intent_id' => $intent,
							'stripe_subscription_id'   => $subscription,
						),
						'strlen'
					)
				);
			}
			return;
		}

		if ( '' === $subscription || OpenGive_DB::get_donation_by( 'stripe_invoice_id', $invoice['id'] ) ) {
			return;
		}

		$first = OpenGive_DB::get_first_subscription_donation( $subscription );
		if ( ! $first ) {
			return;
		}

		$total = isset( $invoice['amount_paid'] ) ? (int) $invoice['amount_paid'] : (int) $first->total_amount;
		$fee   = min( (int) $first->fee_amount, $total );

		$id = OpenGive_DB::insert_donation(
			array(
				'donor_id'               => $first->donor_id,
				'parent_id'              => $first->id,
				'mode'                   => $mode,
				'status'                 => 'completed',
				'frequency'              => $first->frequency,
				'currency'               => strtoupper( isset( $invoice['currency'] ) ? $invoice['currency'] : $first->currency ),
				'amount'                 => $total - $fee,
				'fee_amount'             => $fee,
				'total_amount'           => $total,
				'stripe_subscription_id' => $subscription,
				'stripe_invoice_id'      => $invoice['id'],
				'stripe_payment_intent_id' => $intent,
				'subscription_status'    => $first->subscription_status,
				'source_url'             => $first->source_url,
			)
		);

		/** This action is documented in includes/class-opengive-webhook.php */
		do_action( 'opengive_donation_completed', OpenGive_DB::get_donation_by( 'id', (string) $id ) );
	}

	/**
	 * A subscription changed or ended.
	 *
	 * @param array $subscription Subscription.
	 */
	private static function subscription_changed( array $subscription ) {
		$status = isset( $subscription['status'] ) ? sanitize_key( $subscription['status'] ) : '';
		if ( 'active' === $status && ( ! empty( $subscription['cancel_at_period_end'] ) || ! empty( $subscription['cancel_at'] ) ) ) {
			$status = 'cancelling';
		}
		if ( '' !== $status ) {
			OpenGive_DB::set_subscription_status( $subscription['id'], $status );
		}
	}

	/**
	 * A charge was refunded in full or in part.
	 *
	 * @param array $charge Charge.
	 */
	private static function charge_refunded( array $charge ) {
		$donation = null;
		$intent   = self::id( isset( $charge['payment_intent'] ) ? $charge['payment_intent'] : '' );
		if ( '' !== $intent ) {
			$donation = OpenGive_DB::get_donation_by( 'stripe_payment_intent_id', $intent );
		}
		if ( ! $donation && ! empty( $charge['invoice'] ) ) {
			$donation = OpenGive_DB::get_donation_by( 'stripe_invoice_id', self::id( $charge['invoice'] ) );
		}
		if ( ! $donation ) {
			return;
		}

		$full = ! empty( $charge['refunded'] );
		OpenGive_DB::update_donation( $donation->id, array( 'status' => $full ? 'refunded' : 'partially_refunded' ) );
	}
}
