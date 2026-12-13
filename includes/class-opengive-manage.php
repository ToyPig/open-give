<?php
/**
 * "Manage my donation": a magic link by email that opens the Stripe customer portal.
 *
 * Donors have no accounts. They enter their email, receive a link that works for
 * an hour, and the link signs them into Stripe's portal, where they can update
 * their card, cancel a regular gift or download receipts.
 *
 * @package OpenGive
 */

defined( 'ABSPATH' ) || exit;

/**
 * Manage-my-donation form, magic links and portal redirects.
 */
class OpenGive_Manage {

	const TOKEN_LIFETIME = HOUR_IN_SECONDS;

	/**
	 * Hook up.
	 */
	public static function init() {
		add_action( 'admin_post_opengive_manage_request', array( __CLASS__, 'handle_request' ) );
		add_action( 'admin_post_nopriv_opengive_manage_request', array( __CLASS__, 'handle_request' ) );
		add_action( 'admin_post_opengive_portal', array( __CLASS__, 'handle_portal' ) );
		add_action( 'admin_post_nopriv_opengive_portal', array( __CLASS__, 'handle_portal' ) );
	}

	/**
	 * URL of the page that holds the manage form, or '' if none is set.
	 *
	 * @return string
	 */
	public static function page_url() {
		$page = (int) OpenGive_Settings::get( 'manage_page' );
		if ( $page && 'publish' === get_post_status( $page ) ) {
			return (string) get_permalink( $page );
		}
		return '';
	}

	/**
	 * Shortcode handler for [opengive_manage].
	 *
	 * @return string
	 */
	public static function shortcode() {
		return self::render();
	}

	/**
	 * Block render callback.
	 *
	 * @return string
	 */
	public static function render_block() {
		$wrapper = function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes( array( 'class' => 'opengive-block' ) ) : 'class="opengive-block"';
		return '<div ' . $wrapper . '>' . self::render() . '</div>';
	}

	/**
	 * Render the "manage my donation" form.
	 *
	 * @return string
	 */
	public static function render() {
		wp_enqueue_style( 'opengive-form' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display flag.
		$state = isset( $_GET['opengive_manage'] ) ? sanitize_key( wp_unslash( $_GET['opengive_manage'] ) ) : '';

		$messages = array(
			'sent'    => array( 'success', __( 'If we have a donation under that email, a link to manage it is on its way. It works for one hour.', 'open-give' ) ),
			'expired' => array( 'error', __( 'That link has expired or has already been replaced. Enter your email to get a new one.', 'open-give' ) ),
			'email'   => array( 'error', __( 'Please enter a valid email address.', 'open-give' ) ),
			'stripe'  => array( 'error', __( 'We could not open the donation portal just now. Please try again in a moment.', 'open-give' ) ),
		);

		$return = OpenGive_Form::current_url();

		ob_start();
		?>
		<div class="opengive opengive-manage">
			<?php if ( isset( $messages[ $state ] ) ) : ?>
				<div class="opengive-notice opengive-notice--<?php echo esc_attr( $messages[ $state ][0] ); ?>" role="status"><p><?php echo esc_html( $messages[ $state ][1] ); ?></p></div>
			<?php endif; ?>
			<form class="opengive-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="opengive_manage_request" />
				<input type="hidden" name="opengive_return" value="<?php echo esc_url( remove_query_arg( 'opengive_manage', $return ) ); ?>" />
				<p class="opengive-field">
					<label for="opengive-manage-email"><?php esc_html_e( 'The email you donated with', 'open-give' ); ?></label>
					<input type="email" id="opengive-manage-email" name="opengive_email" autocomplete="email" required />
				</p>
				<p class="opengive-hp" aria-hidden="true">
					<label><?php esc_html_e( 'Leave this empty', 'open-give' ); ?> <input type="text" name="opengive_website" tabindex="-1" autocomplete="off" /></label>
				</p>
				<p class="opengive-submit">
					<button type="submit" class="opengive-button wp-element-button"><?php esc_html_e( 'Email me a link', 'open-give' ); ?></button>
				</p>
			</form>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Handle the email form: send a magic link if the donor exists.
	 *
	 * The reply is the same whether or not the email is known, so the form
	 * cannot be used to find out who has donated.
	 */
	public static function handle_request() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- public form; it can only send a link to the address on file.
		$return = isset( $_POST['opengive_return'] ) ? esc_url_raw( wp_unslash( $_POST['opengive_return'] ) ) : '';
		$return = wp_validate_redirect( $return, '' );
		$return = '' === $return ? home_url( '/' ) : $return;
		$email  = isset( $_POST['opengive_email'] ) ? strtolower( sanitize_email( wp_unslash( $_POST['opengive_email'] ) ) ) : '';
		$bot    = ! empty( $_POST['opengive_website'] );
		// phpcs:enable

		if ( ! is_email( $email ) ) {
			wp_safe_redirect( add_query_arg( 'opengive_manage', 'email', $return ) );
			exit;
		}

		$throttle = 'opengive_ml_' . md5( $email );
		if ( ! $bot && ! get_transient( $throttle ) ) {
			set_transient( $throttle, 1, MINUTE_IN_SECONDS );
			self::send_link( $email, $return );
		}

		wp_safe_redirect( add_query_arg( 'opengive_manage', 'sent', $return ) );
		exit;
	}

	/**
	 * Create a token for the donor and email the link.
	 *
	 * @param string $email      Address.
	 * @param string $return_url Page to come back to from the portal.
	 */
	private static function send_link( $email, $return_url ) {
		$donor = OpenGive_DB::get_donor_by_email( $email, OpenGive_Settings::mode() );
		if ( ! $donor || '' === $donor->stripe_customer_id ) {
			return;
		}

		$token = wp_generate_password( 40, false, false );
		OpenGive_DB::update_donor(
			$donor->id,
			array(
				'manage_token_hash'    => hash( 'sha256', $token ),
				'manage_token_expires' => gmdate( 'Y-m-d H:i:s', time() + self::TOKEN_LIFETIME ),
			)
		);

		$link = add_query_arg(
			array(
				'action' => 'opengive_portal',
				'donor'  => $donor->id,
				'token'  => $token,
				'return' => rawurlencode( $return_url ),
			),
			admin_url( 'admin-post.php' )
		);

		OpenGive_Emails::send_manage_link( $donor->email, $link );
	}

	/**
	 * Handle a magic link: check the token and send the donor to the Stripe portal.
	 *
	 * The token is not used up on the first visit, because some email providers
	 * open links to scan them. It stops working after an hour or when a new link is sent.
	 */
	public static function handle_portal() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the token is the credential.
		$donor_id = isset( $_GET['donor'] ) ? absint( $_GET['donor'] ) : 0;
		$token    = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		$return   = isset( $_GET['return'] ) ? esc_url_raw( wp_unslash( $_GET['return'] ) ) : '';
		// phpcs:enable

		$fallback = self::page_url() ? self::page_url() : home_url( '/' );
		$return   = wp_validate_redirect( $return, '' );
		$return   = '' === $return ? $fallback : $return;

		$donor = $donor_id ? OpenGive_DB::get_donor( $donor_id ) : null;

		$valid = $donor
			&& '' !== $token
			&& '' !== $donor->manage_token_hash
			&& hash_equals( $donor->manage_token_hash, hash( 'sha256', $token ) )
			&& $donor->manage_token_expires
			&& strtotime( $donor->manage_token_expires . ' UTC' ) > time();

		if ( ! $valid ) {
			wp_safe_redirect( add_query_arg( 'opengive_manage', 'expired', $return ) );
			exit;
		}

		$session = OpenGive_Stripe::request(
			'POST',
			'billing_portal/sessions',
			array(
				'customer'   => $donor->stripe_customer_id,
				'return_url' => $return,
			),
			$donor->mode
		);

		if ( is_wp_error( $session ) || empty( $session['url'] ) ) {
			wp_safe_redirect( add_query_arg( 'opengive_manage', 'stripe', $return ) );
			exit;
		}

		wp_redirect( $session['url'], 303 ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Stripe's hosted portal.
		exit;
	}
}
