<?php
/**
 * WordPress personal data exporter and eraser for donors.
 *
 * @package OpenGive
 */

defined( 'ABSPATH' ) || exit;

/**
 * Privacy tools integration.
 */
class OpenGive_Privacy {

	/**
	 * Hook up.
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
	}

	/**
	 * Register the exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['open-give'] = array(
			'exporter_friendly_name' => __( 'OpenGive donations', 'open-give' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['open-give'] = array(
			'eraser_friendly_name' => __( 'OpenGive donations', 'open-give' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Suggested privacy policy text.
	 */
	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<p>' . __( 'When you make a donation, we store your name, email address, postal address if you give it, and the amount and date of your gift. Card payments are handled by Stripe, and we never see or store your card details. We use your details to process your donation, send you a receipt, and let you manage a regular gift. We keep donation records for as long as we need them for our accounts.', 'open-give' ) . '</p>';
		wp_add_privacy_policy_content( 'OpenGive', wp_kses_post( wpautop( $text, false ) ) );
	}

	/**
	 * Export a donor's data.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (unused, all data fits in one page).
	 * @return array
	 */
	public static function export( $email, $page = 1 ) {
		unset( $page );
		$items  = array();
		$labels = OpenGive_Settings::frequency_labels();

		foreach ( OpenGive_DB::get_donors_by_email( strtolower( $email ) ) as $donor ) {
			$data = array(
				array(
					'name'  => __( 'Name', 'open-give' ),
					'value' => trim( $donor->first_name . ' ' . $donor->last_name ),
				),
				array(
					'name'  => __( 'Email', 'open-give' ),
					'value' => $donor->email,
				),
				array(
					'name'  => __( 'Address', 'open-give' ),
					'value' => implode( ', ', array_filter( array( $donor->address_line1, $donor->address_line2, $donor->city, $donor->postcode, $donor->country ) ) ),
				),
				array(
					'name'  => __( 'Mode', 'open-give' ),
					'value' => $donor->mode,
				),
			);
			$items[] = array(
				'group_id'    => 'opengive-donor',
				'group_label' => __( 'Donor details', 'open-give' ),
				'item_id'     => 'opengive-donor-' . $donor->id,
				'data'        => $data,
			);

			foreach ( OpenGive_DB::get_donations_for_donor( $donor->id ) as $donation ) {
				$items[] = array(
					'group_id'    => 'opengive-donations',
					'group_label' => __( 'Donations', 'open-give' ),
					'item_id'     => 'opengive-donation-' . $donation->id,
					'data'        => array(
						array(
							'name'  => __( 'Date', 'open-give' ),
							'value' => $donation->created_at,
						),
						array(
							'name'  => __( 'Amount', 'open-give' ),
							'value' => OpenGive_Money::format( (int) $donation->total_amount, $donation->currency ),
						),
						array(
							'name'  => __( 'Type', 'open-give' ),
							'value' => isset( $labels[ $donation->frequency ] ) ? $labels[ $donation->frequency ] : $donation->frequency,
						),
						array(
							'name'  => __( 'Status', 'open-give' ),
							'value' => $donation->status,
						),
					),
				);
			}
		}

		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Erase a donor's personal data, keeping anonymous amounts.
	 *
	 * @param string $email Email address.
	 * @param int    $page  Page (unused).
	 * @return array
	 */
	public static function erase( $email, $page = 1 ) {
		unset( $page );
		$removed  = false;
		$retained = false;
		$messages = array();

		foreach ( OpenGive_DB::get_donors_by_email( strtolower( $email ) ) as $donor ) {
			OpenGive_DB::update_donor(
				$donor->id,
				array(
					'email'                => 'erased-' . $donor->id . '@deleted.invalid',
					'first_name'           => '',
					'last_name'            => '',
					'address_line1'        => '',
					'address_line2'        => '',
					'city'                 => '',
					'postcode'             => '',
					'country'              => '',
					'manage_token_hash'    => '',
					'manage_token_expires' => null,
				)
			);
			$removed = true;

			if ( OpenGive_DB::get_donations_for_donor( $donor->id ) ) {
				$retained = true;
			}
		}

		if ( $retained ) {
			$messages[] = __( 'Donation amounts and dates were kept, without the donor\'s details, for financial records. Payment records also remain in Stripe and must be handled there.', 'open-give' );
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $messages,
			'done'           => true,
		);
	}
}
