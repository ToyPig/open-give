<?php
/**
 * The donation form: shortcode, block and rendering.
 *
 * @package OpenGive
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the donation form for the block and the [opengive_form] shortcode.
 */
class OpenGive_Form {

	/**
	 * How many forms have been printed on this page, for unique ids.
	 *
	 * @var int
	 */
	private static $count = 0;

	/**
	 * Hook up.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register assets, the shortcodes and the blocks.
	 */
	public static function register() {
		wp_register_style( 'opengive-form', OPENGIVE_URL . 'assets/form.css', array(), OPENGIVE_VERSION );
		wp_register_script( 'opengive-form', OPENGIVE_URL . 'assets/form.js', array(), OPENGIVE_VERSION, true );

		add_shortcode( 'opengive_form', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'opengive_manage', array( 'OpenGive_Manage', 'shortcode' ) );

		register_block_type(
			OPENGIVE_DIR . '/blocks/donation-form',
			array( 'render_callback' => array( __CLASS__, 'render_block' ) )
		);
		register_block_type(
			OPENGIVE_DIR . '/blocks/manage-donation',
			array( 'render_callback' => array( 'OpenGive_Manage', 'render_block' ) )
		);

		wp_localize_script(
			'opengive-donation-form-editor-script',
			'openGiveEditor',
			array(
				'defaults'    => array(
					'amounts'          => OpenGive_Settings::get( 'amounts' ),
					'defaultAmount'    => OpenGive_Settings::get( 'default_amount' ),
					'minAmount'        => OpenGive_Settings::get( 'min_amount' ),
					'buttonText'       => OpenGive_Settings::get( 'button_text' ),
					'defaultFrequency' => OpenGive_Settings::get( 'default_frequency' ),
				),
				'frequencies' => OpenGive_Settings::frequency_labels(),
				'settingsUrl' => admin_url( 'admin.php?page=opengive-settings' ),
			)
		);
	}

	/**
	 * Shortcode handler.
	 *
	 * Attributes: amounts, default_amount, custom (yes|no), min, frequencies,
	 * default_frequency, cover_fee (yes|no), button_text, thank_you_page.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'amounts'           => '',
				'default_amount'    => '',
				'custom'            => '',
				'min'               => '',
				'frequencies'       => '',
				'default_frequency' => '',
				'cover_fee'         => '',
				'button_text'       => '',
				'thank_you_page'    => '',
			),
			$atts,
			'opengive_form'
		);

		return self::render( self::resolve_config( $atts ) );
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_block( $attributes ) {
		$map = array(
			'amounts'          => 'amounts',
			'defaultAmount'    => 'default_amount',
			'allowCustom'      => 'custom',
			'minAmount'        => 'min',
			'frequencies'      => 'frequencies',
			'defaultFrequency' => 'default_frequency',
			'coverFee'         => 'cover_fee',
			'buttonText'       => 'button_text',
			'thankYouPage'     => 'thank_you_page',
		);
		$atts = array();
		foreach ( $map as $from => $to ) {
			if ( isset( $attributes[ $from ] ) ) {
				$atts[ $to ] = is_array( $attributes[ $from ] ) ? implode( ',', $attributes[ $from ] ) : $attributes[ $from ];
			}
		}

		$wrapper = function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes( array( 'class' => 'opengive-block' ) ) : 'class="opengive-block"';

		return '<div ' . $wrapper . '>' . self::render( self::resolve_config( $atts ) ) . '</div>';
	}

	/**
	 * Merge per-form attributes over the saved defaults. Blank means use the default.
	 *
	 * @param array $atts Raw attributes.
	 * @return array Form config.
	 */
	public static function resolve_config( array $atts ) {
		$s   = OpenGive_Settings::all();
		$get = function ( $key ) use ( $atts ) {
			return isset( $atts[ $key ] ) ? trim( (string) $atts[ $key ] ) : '';
		};
		$yes = function ( $value, $fallback ) {
			if ( in_array( $value, array( 'yes', 'true', '1', 'on' ), true ) ) {
				return true;
			}
			if ( in_array( $value, array( 'no', 'false', '0', 'off' ), true ) ) {
				return false;
			}
			return (bool) $fallback;
		};

		$amounts = OpenGive_Money::parse_amount_list( '' !== $get( 'amounts' ) ? $get( 'amounts' ) : $s['amounts'] );
		if ( ! $amounts ) {
			$amounts = OpenGive_Money::parse_amount_list( $s['amounts'] );
		}

		$labels      = OpenGive_Settings::frequency_labels();
		$frequencies = array();
		if ( '' !== $get( 'frequencies' ) ) {
			$frequencies = array_values( array_intersect( array_keys( $labels ), array_map( 'trim', explode( ',', $get( 'frequencies' ) ) ) ) );
		}
		if ( ! $frequencies ) {
			$frequencies = $s['frequencies'];
		}

		$default_frequency = '' !== $get( 'default_frequency' ) ? $get( 'default_frequency' ) : $s['default_frequency'];
		if ( ! in_array( $default_frequency, $frequencies, true ) ) {
			$default_frequency = $frequencies[0];
		}

		$min = OpenGive_Money::clean_decimal( '' !== $get( 'min' ) ? $get( 'min' ) : $s['min_amount'] );

		$default_amount = OpenGive_Money::clean_decimal( '' !== $get( 'default_amount' ) ? $get( 'default_amount' ) : $s['default_amount'] );

		$button = '' !== $get( 'button_text' ) ? $get( 'button_text' ) : $s['button_text'];

		$thank_you_page = '' !== $get( 'thank_you_page' ) ? absint( $get( 'thank_you_page' ) ) : (int) $s['thank_you_page'];

		return array(
			'amounts'           => $amounts,
			'default_amount'    => $default_amount,
			'allow_custom'      => $yes( $get( 'custom' ), $s['allow_custom'] ),
			'min'               => '' === $min ? '1' : $min,
			'frequencies'       => $frequencies,
			'default_frequency' => $default_frequency,
			'cover_fee'         => $yes( $get( 'cover_fee' ), $s['cover_fee'] ),
			'button_text'       => sanitize_text_field( $button ),
			'thank_you_page'    => $thank_you_page,
		);
	}

	/**
	 * Sign a form config so the checkout handler can trust it.
	 *
	 * @param array $config Form config.
	 * @return array { config: string, sig: string }
	 */
	public static function sign_config( array $config ) {
		$encoded = base64_encode( wp_json_encode( $config ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		return array(
			'config' => $encoded,
			'sig'    => hash_hmac( 'sha256', $encoded, wp_salt( 'auth' ) . 'opengive' ),
		);
	}

	/**
	 * Read back a signed form config.
	 *
	 * @param string $encoded Encoded config.
	 * @param string $sig     Signature.
	 * @return array|null
	 */
	public static function verify_config( $encoded, $sig ) {
		$expected = hash_hmac( 'sha256', (string) $encoded, wp_salt( 'auth' ) . 'opengive' );
		if ( ! hash_equals( $expected, (string) $sig ) ) {
			return null;
		}
		$config = json_decode( base64_decode( (string) $encoded ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		return is_array( $config ) ? $config : null;
	}

	/**
	 * Notice shown above (or instead of) the form after a return from Stripe.
	 *
	 * @return string HTML.
	 */
	private static function notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only display flags.
		$state = isset( $_GET['opengive'] ) ? sanitize_key( wp_unslash( $_GET['opengive'] ) ) : '';
		$error = isset( $_GET['opengive_error'] ) ? sanitize_key( wp_unslash( $_GET['opengive_error'] ) ) : '';
		// phpcs:enable

		if ( 'thanks' === $state ) {
			$message = OpenGive_Settings::get( 'thank_you_message' );
			return '<div class="opengive-notice opengive-notice--success" role="status">' . wpautop( wp_kses_post( $message ) ) . '</div>';
		}
		if ( 'cancelled' === $state ) {
			return '<div class="opengive-notice" role="status"><p>' . esc_html__( 'Your donation was not completed, and you have not been charged.', 'open-give' ) . '</p></div>';
		}
		if ( $error ) {
			return '<div class="opengive-notice opengive-notice--error" role="alert"><p>' . esc_html( OpenGive_Checkout::error_message( $error ) ) . '</p></div>';
		}
		return '';
	}

	/**
	 * Render the form.
	 *
	 * @param array $config Resolved config.
	 * @return string HTML.
	 */
	public static function render( array $config ) {
		wp_enqueue_style( 'opengive-form' );
		wp_enqueue_script( 'opengive-form' );

		++self::$count;
		$id       = 'opengive-' . self::$count;
		$currency = OpenGive_Settings::get( 'currency' );
		$symbol   = OpenGive_Money::symbol( $currency );
		$labels   = OpenGive_Settings::frequency_labels();
		$signed   = self::sign_config( $config );
		$notice   = self::$count > 1 ? '' : self::notice();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display flag.
		if ( isset( $_GET['opengive'] ) && 'thanks' === $_GET['opengive'] && self::$count === 1 ) {
			return '<div class="opengive">' . $notice . '</div>';
		}

		$default_amount = $config['default_amount'];
		$is_preset      = in_array( $default_amount, $config['amounts'], true );
		$custom_value   = ( ! $is_preset && $config['allow_custom'] ) ? $default_amount : '';
		if ( ! $is_preset && ! $config['allow_custom'] ) {
			$default_amount = $config['amounts'][0];
			$is_preset      = true;
		}

		$fee_data = array(
			'percent'  => (string) OpenGive_Settings::get( 'fee_percent' ),
			'fixed'    => (string) OpenGive_Settings::get( 'fee_fixed' ),
			'decimals' => OpenGive_Money::decimals( $currency ),
			'symbol'   => $symbol,
		);

		ob_start();
		?>
		<div class="opengive">
			<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built. ?>
			<form class="opengive-form" id="<?php echo esc_attr( $id ); ?>" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-fee="<?php echo esc_attr( wp_json_encode( $fee_data ) ); ?>" data-min="<?php echo esc_attr( $config['min'] ); ?>"
				<?php /* translators: %s: fee amount, e.g. £0.58 */ ?>
				data-fee-template="<?php echo esc_attr__( 'Add %s to cover the card processing fee', 'open-give' ); ?>"
				data-msg-amount="<?php echo esc_attr( OpenGive_Checkout::error_message( 'amount' ) ); ?>"
				data-msg-min="<?php echo esc_attr( OpenGive_Checkout::error_message( 'minimum' ) ); ?>">
				<input type="hidden" name="action" value="opengive_checkout" />
				<input type="hidden" name="opengive_config" value="<?php echo esc_attr( $signed['config'] ); ?>" />
				<input type="hidden" name="opengive_sig" value="<?php echo esc_attr( $signed['sig'] ); ?>" />
				<input type="hidden" name="opengive_return" value="<?php echo esc_url( self::current_url() ); ?>" />

				<?php if ( count( $config['frequencies'] ) > 1 ) : ?>
					<fieldset class="opengive-frequency">
						<legend class="opengive-label"><?php esc_html_e( 'How often?', 'open-give' ); ?></legend>
						<div class="opengive-options">
							<?php foreach ( $config['frequencies'] as $frequency ) : ?>
								<label class="opengive-option">
									<input type="radio" name="opengive_frequency" value="<?php echo esc_attr( $frequency ); ?>" <?php checked( $frequency, $config['default_frequency'] ); ?> />
									<span><?php echo esc_html( $labels[ $frequency ] ); ?></span>
								</label>
							<?php endforeach; ?>
						</div>
					</fieldset>
				<?php else : ?>
					<input type="hidden" name="opengive_frequency" value="<?php echo esc_attr( $config['frequencies'][0] ); ?>" />
				<?php endif; ?>

				<fieldset class="opengive-amount">
					<legend class="opengive-label"><?php esc_html_e( 'Amount', 'open-give' ); ?></legend>
					<div class="opengive-options">
						<?php foreach ( $config['amounts'] as $amount ) : ?>
							<label class="opengive-option">
								<input type="radio" name="opengive_amount" value="<?php echo esc_attr( $amount ); ?>" <?php checked( $is_preset && $amount === $default_amount ); ?> />
								<span><?php echo esc_html( OpenGive_Money::format( OpenGive_Money::to_minor( $amount, $currency ), $currency, true ) ); ?></span>
							</label>
						<?php endforeach; ?>
						<?php if ( $config['allow_custom'] ) : ?>
							<label class="opengive-option opengive-option--other">
								<input type="radio" name="opengive_amount" value="custom" <?php checked( ! $is_preset ); ?> />
								<span><?php esc_html_e( 'Other', 'open-give' ); ?></span>
							</label>
						<?php endif; ?>
					</div>
					<?php if ( $config['allow_custom'] ) : ?>
						<p class="opengive-custom">
							<label for="<?php echo esc_attr( $id ); ?>-custom" class="opengive-label">
								<?php
								/* translators: %s: minimum amount, e.g. £5 */
								printf( esc_html__( 'Other amount (minimum %s)', 'open-give' ), esc_html( OpenGive_Money::format( OpenGive_Money::to_minor( $config['min'], $currency ), $currency, true ) ) );
								?>
							</label>
							<span class="opengive-money">
								<span class="opengive-money__symbol" aria-hidden="true"><?php echo esc_html( trim( $symbol ) ); ?></span>
								<input type="text" inputmode="decimal" id="<?php echo esc_attr( $id ); ?>-custom" name="opengive_custom_amount" value="<?php echo esc_attr( $custom_value ); ?>" autocomplete="off" />
							</span>
						</p>
					<?php endif; ?>
				</fieldset>

				<?php if ( $config['cover_fee'] ) : ?>
					<p class="opengive-fee">
						<label>
							<input type="checkbox" name="opengive_cover_fee" value="1" />
							<span class="opengive-fee__text"><?php esc_html_e( 'Add a little to cover the card processing fee', 'open-give' ); ?></span>
						</label>
					</p>
				<?php endif; ?>

				<fieldset class="opengive-details">
					<legend class="opengive-label"><?php esc_html_e( 'Your details', 'open-give' ); ?></legend>
					<?php if ( OpenGive_Settings::get( 'collect_name' ) ) : ?>
						<div class="opengive-row">
							<p class="opengive-field">
								<label for="<?php echo esc_attr( $id ); ?>-first"><?php esc_html_e( 'First name', 'open-give' ); ?></label>
								<input type="text" id="<?php echo esc_attr( $id ); ?>-first" name="opengive_first_name" autocomplete="given-name" required />
							</p>
							<p class="opengive-field">
								<label for="<?php echo esc_attr( $id ); ?>-last"><?php esc_html_e( 'Last name', 'open-give' ); ?></label>
								<input type="text" id="<?php echo esc_attr( $id ); ?>-last" name="opengive_last_name" autocomplete="family-name" required />
							</p>
						</div>
					<?php endif; ?>
					<p class="opengive-field">
						<label for="<?php echo esc_attr( $id ); ?>-email"><?php esc_html_e( 'Email', 'open-give' ); ?></label>
						<input type="email" id="<?php echo esc_attr( $id ); ?>-email" name="opengive_email" autocomplete="email" required />
					</p>
					<?php if ( OpenGive_Settings::get( 'collect_address' ) ) : ?>
						<p class="opengive-field">
							<label for="<?php echo esc_attr( $id ); ?>-line1"><?php esc_html_e( 'Address', 'open-give' ); ?> <span class="opengive-optional"><?php esc_html_e( '(optional)', 'open-give' ); ?></span></label>
							<input type="text" id="<?php echo esc_attr( $id ); ?>-line1" name="opengive_address_line1" autocomplete="address-line1" />
							<input type="text" aria-label="<?php esc_attr_e( 'Address line 2', 'open-give' ); ?>" name="opengive_address_line2" autocomplete="address-line2" />
						</p>
						<div class="opengive-row">
							<p class="opengive-field">
								<label for="<?php echo esc_attr( $id ); ?>-city"><?php esc_html_e( 'Town or city', 'open-give' ); ?></label>
								<input type="text" id="<?php echo esc_attr( $id ); ?>-city" name="opengive_city" autocomplete="address-level2" />
							</p>
							<p class="opengive-field">
								<label for="<?php echo esc_attr( $id ); ?>-postcode"><?php esc_html_e( 'Postcode', 'open-give' ); ?></label>
								<input type="text" id="<?php echo esc_attr( $id ); ?>-postcode" name="opengive_postcode" autocomplete="postal-code" />
							</p>
						</div>
						<p class="opengive-field">
							<label for="<?php echo esc_attr( $id ); ?>-country"><?php esc_html_e( 'Country', 'open-give' ); ?></label>
							<input type="text" id="<?php echo esc_attr( $id ); ?>-country" name="opengive_country" autocomplete="country-name" />
						</p>
					<?php endif; ?>
				</fieldset>

				<p class="opengive-hp" aria-hidden="true">
					<label><?php esc_html_e( 'Leave this empty', 'open-give' ); ?> <input type="text" name="opengive_website" tabindex="-1" autocomplete="off" /></label>
				</p>

				<p class="opengive-error" role="alert" hidden></p>

				<p class="opengive-submit">
					<button type="submit" class="opengive-button wp-element-button"><?php echo esc_html( $config['button_text'] ); ?></button>
				</p>
				<p class="opengive-secure"><?php esc_html_e( 'You will pay securely with Stripe.', 'open-give' ); ?></p>
			</form>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * URL of the page being viewed, without OpenGive's own query flags.
	 *
	 * @return string
	 */
	public static function current_url() {
		$url = is_singular() ? get_permalink() : home_url( add_query_arg( array() ) );
		return remove_query_arg( array( 'opengive', 'opengive_error', 'session_id' ), $url );
	}
}
