<?php
/**
 * The "Getting started" checklist at the top of Donations → Settings.
 *
 * Each step ticks itself off by looking at the site, so the box shows what is
 * left to do and folds away once the essentials are done.
 *
 * @package OpenGive
 */

defined( 'ABSPATH' ) || exit;

/**
 * Setup checklist and page shortcuts.
 */
class OpenGive_Setup {

	/**
	 * Hook up.
	 */
	public static function init() {
		add_action( 'admin_post_opengive_create_page', array( __CLASS__, 'create_page' ) );
	}

	/**
	 * Published or draft pages and posts that hold a block or shortcode.
	 *
	 * @param string $block     Block name, e.g. opengive/donation-form.
	 * @param string $shortcode Shortcode tag, e.g. opengive_form.
	 * @return array Post objects (ID, post_title, post_status), published first.
	 */
	public static function find_pages( $block, $shortcode ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title, post_status FROM %i
				WHERE post_status IN ('publish','draft','pending','private','future')
				AND post_type NOT IN ('revision','wp_template','wp_template_part','wp_navigation')
				AND ( post_content LIKE %s OR post_content LIKE %s )
				ORDER BY post_status = 'publish' DESC, ID ASC
				LIMIT 5",
				$wpdb->posts,
				'%' . $wpdb->esc_like( '<!-- wp:' . $block ) . '%',
				'%' . $wpdb->esc_like( '[' . $shortcode ) . '%'
			)
		);
	}

	/**
	 * Whether any completed donation exists in a mode.
	 *
	 * @param string $mode test or live.
	 * @return bool
	 */
	private static function has_completed_donation( $mode ) {
		$result = OpenGive_DB::query_donations(
			array(
				'mode'     => $mode,
				'status'   => 'completed',
				'per_page' => 1,
			)
		);
		return $result['total'] > 0;
	}

	/**
	 * Link that creates a draft page holding a block.
	 *
	 * @param string $type donate or manage.
	 * @return string
	 */
	private static function create_url( $type ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=opengive_create_page&type=' . $type ), 'opengive_create_page' );
	}

	/**
	 * Create a draft page with the donation form or the manage block, then open it in the editor.
	 */
	public static function create_page() {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'publish_pages' ) ) {
			wp_die( esc_html__( 'You are not allowed to create pages.', 'open-give' ), 403 );
		}
		check_admin_referer( 'opengive_create_page' );

		$type = isset( $_GET['type'] ) && 'manage' === sanitize_key( wp_unslash( $_GET['type'] ) ) ? 'manage' : 'donate';

		if ( 'manage' === $type ) {
			$title   = __( 'Manage my donation', 'open-give' );
			$content = '<!-- wp:paragraph --><p>' . esc_html__( 'Enter the email you donated with and we will send you a link to update your card or cancel a regular gift.', 'open-give' ) . '</p><!-- /wp:paragraph -->' . "\n\n" . '<!-- wp:opengive/manage-donation /-->';
		} else {
			$title   = __( 'Donate', 'open-give' );
			$content = '<!-- wp:opengive/donation-form /-->';
		}

		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => $title,
				'post_content' => $content,
			),
			true
		);

		if ( is_wp_error( $page_id ) ) {
			wp_die( esc_html( $page_id->get_error_message() ) );
		}

		if ( 'manage' === $type ) {
			// The registered sanitize callback runs on this update and keeps the saved keys.
			$settings                = OpenGive_Settings::all();
			$settings['manage_page'] = $page_id;
			update_option( OpenGive_Settings::OPTION, wp_slash( $settings ) );
		}

		wp_safe_redirect( admin_url( 'post.php?post=' . (int) $page_id . '&action=edit' ) );
		exit;
	}

	/**
	 * One checklist line.
	 *
	 * @param bool   $done  Step done.
	 * @param string $label Step text (escaped HTML allowed).
	 * @param string $extra Extra HTML under the step.
	 * @param bool   $optional Optional step.
	 */
	private static function item( $done, $label, $extra = '', $optional = false ) {
		$class = $done ? 'is-done' : ( $optional ? 'is-optional' : 'is-todo' );
		$state = $done ? __( 'Done', 'open-give' ) : ( $optional ? __( 'Optional', 'open-give' ) : __( 'To do', 'open-give' ) );
		echo '<li class="opengive-step ' . esc_attr( $class ) . '"><span class="opengive-step__mark" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html( $state ) . ': </span>';
		echo wp_kses_post( $label );
		if ( $extra ) {
			echo '<div class="opengive-step__extra">' . $extra . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts below.
		}
		echo '</li>';
	}

	/**
	 * A page link with its status, e.g. "Donate (draft)".
	 *
	 * @param object $page Page row.
	 * @return string HTML.
	 */
	private static function page_link( $page ) {
		$title = '' !== $page->post_title ? $page->post_title : __( '(no title)', 'open-give' );
		$html  = '<a href="' . esc_url( get_edit_post_link( $page->ID ) ) . '">' . esc_html( $title ) . '</a>';
		if ( 'publish' !== $page->post_status ) {
			$html .= ' <em>(' . esc_html__( 'not published yet', 'open-give' ) . ')</em>';
		}
		return $html;
	}

	/**
	 * Print the checklist.
	 */
	public static function render() {
		$mode        = OpenGive_Settings::mode();
		$has_key     = '' !== OpenGive_Settings::secret_key( $mode );
		$has_secret  = '' !== OpenGive_Settings::webhook_secret( $mode );
		$has_event   = null !== OpenGive_Webhook::last_received( $mode );
		$form_pages  = self::find_pages( 'opengive/donation-form', 'opengive_form' );
		$form_live   = $form_pages && 'publish' === $form_pages[0]->post_status;
		$manage_url  = OpenGive_Manage::page_url();
		$tested      = self::has_completed_donation( 'test' );
		$live_ready  = 'live' === $mode && $has_key && $has_secret;
		$essentials  = $has_key && $has_secret && $has_event && $form_live && ( $tested || $live_ready );
		$mode_label  = 'live' === $mode ? __( 'live', 'open-give' ) : __( 'test', 'open-give' );
		$stripe_base = 'https://dashboard.stripe.com/' . ( 'test' === $mode ? 'test/' : '' );
		?>
		<details class="opengive-setup" id="opengive-setup" <?php echo $essentials ? '' : 'open'; ?>>
			<summary>
				<strong><?php esc_html_e( 'Getting started', 'open-give' ); ?></strong>
				<span class="opengive-setup__summary">
					<?php echo $essentials ? esc_html__( 'All set. Show the setup steps again.', 'open-give' ) : esc_html__( 'A few steps to start taking donations.', 'open-give' ); ?>
				</span>
			</summary>
			<ol class="opengive-steps">
				<?php
				// 1. Stripe.
				$extra  = '<ul>';
				$extra .= '<li class="' . ( $has_key ? 'is-done' : '' ) . '">' . sprintf(
					/* translators: 1: test or live, 2: link to Stripe API keys */
					esc_html__( 'Paste your %1$s secret key below. Find it in %2$s.', 'open-give' ),
					esc_html( $mode_label ),
					'<a href="' . esc_url( $stripe_base . 'apikeys' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Stripe → API keys', 'open-give' ) . '</a>'
				) . '</li>';
				$extra .= '<li class="' . ( $has_secret && $has_event ? 'is-done' : '' ) . '">' . sprintf(
					/* translators: %s: link to Stripe webhooks */
					esc_html__( 'Add a webhook in %s using the webhook URL below, paste its signing secret below, and send a test event.', 'open-give' ),
					'<a href="' . esc_url( $stripe_base . 'webhooks' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Stripe → Webhooks', 'open-give' ) . '</a>'
				) . ( $has_secret && ! $has_event ? ' <em>' . esc_html__( 'Waiting for the first event.', 'open-give' ) . '</em>' : '' ) . '</li>';
				$extra .= '<li>' . sprintf(
					/* translators: %s: link to Stripe customer portal settings */
					esc_html__( 'Save your %s once, so donors can manage their gifts.', 'open-give' ),
					'<a href="' . esc_url( $stripe_base . 'settings/billing/portal' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'customer portal settings', 'open-give' ) . '</a>'
				) . '</li>';
				$extra .= '</ul>';
				self::item(
					$has_key && $has_secret && $has_event,
					/* translators: %s: test or live */
					sprintf( esc_html__( 'Connect Stripe (%s mode)', 'open-give' ), esc_html( $mode_label ) ),
					$extra
				);

				// 2. Donation form.
				if ( $form_pages ) {
					$links = array();
					foreach ( $form_pages as $page ) {
						$links[] = self::page_link( $page );
					}
					/* translators: %s: list of page links */
					$extra = sprintf( esc_html__( 'Your form is on: %s', 'open-give' ), implode( ', ', $links ) );
				} else {
					$extra  = '<p>' . esc_html__( 'In the page editor, add the "Donation form" block (search for "donate"). With a classic theme or a page builder, paste this shortcode instead:', 'open-give' ) . '</p>';
					$extra .= '<div class="opengive-copy"><input type="text" class="regular-text code" readonly value="[opengive_form]" id="opengive-shortcode" /> <button type="button" class="button" data-opengive-copy="opengive-shortcode">' . esc_html__( 'Copy', 'open-give' ) . '</button></div>';
					$extra .= '<p><a class="button button-primary" href="' . esc_url( self::create_url( 'donate' ) ) . '">' . esc_html__( 'Create a Donate page', 'open-give' ) . '</a></p>';
				}
				self::item( $form_live, esc_html__( 'Add the donation form to a page', 'open-give' ), $extra );

				// 3. Manage page.
				if ( $manage_url ) {
					$extra = '<a href="' . esc_url( $manage_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $manage_url ) . '</a>';
				} else {
					$extra  = '<p>' . esc_html__( 'Lets donors update their card or cancel a regular gift by email link. Add the "Manage my donation" block or [opengive_manage] to a page, publish it, and choose it under Donor experience below.', 'open-give' ) . '</p>';
					$extra .= '<p><a class="button" href="' . esc_url( self::create_url( 'manage' ) ) . '">' . esc_html__( 'Create a Manage my donation page', 'open-give' ) . '</a></p>';
				}
				self::item( (bool) $manage_url, esc_html__( 'Add a "Manage my donation" page', 'open-give' ), $extra, true );

				// 4. Test donation.
				self::item(
					$tested,
					esc_html__( 'Make a test donation', 'open-give' ),
					esc_html__( 'In test mode, give on your form with card 4242 4242 4242 4242, any future expiry date and any CVC. It shows up under Donations → Test once Stripe confirms it.', 'open-give' )
				);

				// 5. Go live.
				self::item(
					$live_ready,
					esc_html__( 'Go live', 'open-give' ),
					esc_html__( 'Repeat step 1 with your live key and a live webhook, then set Mode to Live below.', 'open-give' )
				);
				?>
			</ol>
		</details>
		<?php
	}
}
