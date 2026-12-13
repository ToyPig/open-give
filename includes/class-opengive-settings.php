<?php
/**
 * Plugin settings, stored in one option.
 *
 * @package OpenGive
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads, defaults and sanitizes the opengive_settings option.
 */
class OpenGive_Settings {

	const OPTION = 'opengive_settings';

	/**
	 * Settings that hold secrets: a blank submission keeps the saved value.
	 *
	 * @var string[]
	 */
	const SECRETS = array( 'test_secret_key', 'test_webhook_secret', 'live_secret_key', 'live_webhook_secret' );

	/**
	 * Cached settings for this request.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Hook up.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
	}

	/**
	 * Register the option with the Settings API.
	 */
	public static function register() {
		register_setting(
			'opengive_settings',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Forget the cached copy.
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// Stripe.
			'mode'                => 'test',
			'test_secret_key'     => '',
			'test_webhook_secret' => '',
			'live_secret_key'     => '',
			'live_webhook_secret' => '',
			'currency'            => 'GBP',

			// Form defaults.
			'amounts'             => '10, 25, 50, 100',
			'default_amount'      => '25',
			'allow_custom'        => 1,
			'min_amount'          => '5',
			'frequencies'         => array( 'once', 'month', 'year' ),
			'default_frequency'   => 'once',
			'cover_fee'           => 1,
			'fee_percent'         => '1.5',
			'fee_fixed'           => '0.20',
			'button_text'         => __( 'Donate', 'open-give' ),
			'thank_you_page'      => 0,
			'thank_you_message'   => __( 'Thank you for your donation. A receipt is on its way to your inbox.', 'open-give' ),

			// Donor experience.
			'collect_name'        => 1,
			'collect_address'     => 0,
			'manage_page'         => 0,
			'send_email'          => 1,
			'email_subject'       => __( 'Thank you for your donation', 'open-give' ),
			'email_body'          => __( "Dear {name},\n\nThank you for your {frequency} donation of {amount}. Your support means a great deal.\n\nYou can manage your donation at any time here: {manage_link}\n\nWith thanks,\n{site_name}", 'open-give' ),

			// Data and privacy.
			'delete_data'         => 0,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting name.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Current Stripe mode.
	 *
	 * @return string test or live.
	 */
	public static function mode() {
		return 'live' === self::get( 'mode' ) ? 'live' : 'test';
	}

	/**
	 * Secret key for a mode.
	 *
	 * @param string|null $mode test or live; defaults to the current mode.
	 * @return string
	 */
	public static function secret_key( $mode = null ) {
		$mode = $mode ? $mode : self::mode();
		return (string) self::get( $mode . '_secret_key' );
	}

	/**
	 * Webhook signing secret for a mode.
	 *
	 * @param string $mode test or live.
	 * @return string
	 */
	public static function webhook_secret( $mode ) {
		return (string) self::get( $mode . '_webhook_secret' );
	}

	/**
	 * Labels for the donation frequencies.
	 *
	 * @return array
	 */
	public static function frequency_labels() {
		return array(
			'once'  => __( 'One-off', 'open-give' ),
			'month' => __( 'Monthly', 'open-give' ),
			'year'  => __( 'Annual', 'open-give' ),
		);
	}

	/**
	 * Sanitize a submitted settings array.
	 *
	 * @param mixed $input Submitted values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? wp_unslash( $input ) : array();
		$current  = self::all();
		$defaults = self::defaults();
		$out      = array();

		$out['mode'] = ( isset( $input['mode'] ) && 'live' === $input['mode'] ) ? 'live' : 'test';

		foreach ( self::SECRETS as $key ) {
			$value       = isset( $input[ $key ] ) ? trim( sanitize_text_field( $input[ $key ] ) ) : '';
			$out[ $key ] = '' === $value ? $current[ $key ] : $value;

			if ( ! empty( $input[ 'clear_' . $key ] ) ) {
				$out[ $key ] = '';
			}
		}

		foreach ( array( 'test', 'live' ) as $mode ) {
			$key = $out[ $mode . '_secret_key' ];
			if ( '' !== $key && ! preg_match( '/^(sk|rk)_' . $mode . '_/', $key ) ) {
				add_settings_error(
					self::OPTION,
					$mode . '_secret_key',
					/* translators: %1$s: test or live */
					sprintf( __( 'The %1$s secret key should start with sk_%1$s_ or rk_%1$s_. Please check it.', 'open-give' ), $mode )
				);
			}
		}

		$currency        = isset( $input['currency'] ) ? strtoupper( sanitize_text_field( $input['currency'] ) ) : '';
		$out['currency'] = array_key_exists( $currency, OpenGive_Money::currencies() ) ? $currency : $defaults['currency'];

		$amounts = isset( $input['amounts'] ) ? OpenGive_Money::parse_amount_list( $input['amounts'] ) : array();
		if ( ! $amounts ) {
			$amounts = OpenGive_Money::parse_amount_list( $defaults['amounts'] );
		}
		$out['amounts'] = implode( ', ', $amounts );

		$out['default_amount'] = isset( $input['default_amount'] ) ? OpenGive_Money::clean_decimal( $input['default_amount'] ) : '';
		$out['allow_custom']   = empty( $input['allow_custom'] ) ? 0 : 1;
		$out['min_amount']     = isset( $input['min_amount'] ) ? OpenGive_Money::clean_decimal( $input['min_amount'] ) : '';
		if ( '' === $out['min_amount'] ) {
			$out['min_amount'] = '1';
		}

		$labels             = self::frequency_labels();
		$frequencies        = isset( $input['frequencies'] ) ? array_values( array_intersect( array_keys( $labels ), (array) $input['frequencies'] ) ) : array();
		$out['frequencies'] = $frequencies ? $frequencies : array( 'once' );

		$default_frequency        = isset( $input['default_frequency'] ) ? sanitize_key( $input['default_frequency'] ) : 'once';
		$out['default_frequency'] = in_array( $default_frequency, $out['frequencies'], true ) ? $default_frequency : $out['frequencies'][0];

		$out['cover_fee']   = empty( $input['cover_fee'] ) ? 0 : 1;
		$out['fee_percent'] = isset( $input['fee_percent'] ) ? OpenGive_Money::clean_decimal( $input['fee_percent'] ) : '0';
		$out['fee_fixed']   = isset( $input['fee_fixed'] ) ? OpenGive_Money::clean_decimal( $input['fee_fixed'] ) : '0';
		if ( (float) $out['fee_percent'] >= 50 ) {
			$out['fee_percent'] = $defaults['fee_percent'];
		}

		$out['button_text'] = isset( $input['button_text'] ) ? sanitize_text_field( $input['button_text'] ) : '';
		if ( '' === $out['button_text'] ) {
			$out['button_text'] = $defaults['button_text'];
		}

		$out['thank_you_page']    = isset( $input['thank_you_page'] ) ? absint( $input['thank_you_page'] ) : 0;
		$out['thank_you_message'] = isset( $input['thank_you_message'] ) ? wp_kses_post( $input['thank_you_message'] ) : '';

		$out['collect_name']    = empty( $input['collect_name'] ) ? 0 : 1;
		$out['collect_address'] = empty( $input['collect_address'] ) ? 0 : 1;
		$out['manage_page']     = isset( $input['manage_page'] ) ? absint( $input['manage_page'] ) : 0;
		$out['send_email']      = empty( $input['send_email'] ) ? 0 : 1;
		$out['email_subject']   = isset( $input['email_subject'] ) ? sanitize_text_field( $input['email_subject'] ) : '';
		$out['email_body']      = isset( $input['email_body'] ) ? sanitize_textarea_field( $input['email_body'] ) : '';

		$out['delete_data'] = empty( $input['delete_data'] ) ? 0 : 1;

		return $out;
	}
}
