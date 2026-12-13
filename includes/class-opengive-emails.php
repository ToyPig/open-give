<?php
/**
 * Emails to donors.
 *
 * @package OpenGive
 */

defined( 'ABSPATH' ) || exit;

/**
 * Thank-you and manage-link emails.
 */
class OpenGive_Emails {

	/**
	 * Fill in placeholders.
	 *
	 * @param string $text         Text with {placeholders}.
	 * @param array  $replacements placeholder => value.
	 * @return string
	 */
	public static function fill( $text, array $replacements ) {
		$pairs = array();
		foreach ( $replacements as $key => $value ) {
			$pairs[ '{' . $key . '}' ] = $value;
		}
		return strtr( $text, $pairs );
	}

	/**
	 * Lower-case frequency word for sentences ("your monthly donation").
	 *
	 * @param string $frequency once, month or year.
	 * @return string
	 */
	public static function frequency_word( $frequency ) {
		$words = array(
			'once'  => __( 'one-off', 'open-give' ),
			'month' => __( 'monthly', 'open-give' ),
			'year'  => __( 'annual', 'open-give' ),
		);
		return isset( $words[ $frequency ] ) ? $words[ $frequency ] : $frequency;
	}

	/**
	 * Send the thank-you email for a completed donation, if turned on.
	 *
	 * @param object $donation Donation row.
	 * @return bool Sent.
	 */
	public static function send_thank_you( $donation ) {
		if ( ! $donation || ! OpenGive_Settings::get( 'send_email' ) ) {
			return false;
		}

		$donor = OpenGive_DB::get_donor( $donation->donor_id );
		if ( ! $donor || ! is_email( $donor->email ) ) {
			return false;
		}

		$name = trim( $donor->first_name );
		if ( '' === $name ) {
			$name = __( 'friend', 'open-give' );
		}

		$replacements = array(
			'name'        => $name,
			'amount'      => html_entity_decode( OpenGive_Money::format( (int) $donation->total_amount, $donation->currency ), ENT_QUOTES, 'UTF-8' ),
			'frequency'   => self::frequency_word( $donation->frequency ),
			'manage_link' => OpenGive_Manage::page_url(),
			'site_name'   => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);

		$template = (string) OpenGive_Settings::get( 'email_body' );

		// With no manage page set, leave out the lines that offer the link.
		if ( '' === $replacements['manage_link'] ) {
			$template = preg_replace( '/^.*\{manage_link\}.*(\R|$)/m', '', $template );
			$template = preg_replace( '/(\R){3,}/', "\n\n", $template );
		}

		$subject = self::fill( (string) OpenGive_Settings::get( 'email_subject' ), $replacements );
		$body    = self::fill( $template, $replacements );

		/**
		 * Filter the thank-you email before it is sent.
		 *
		 * @param array  $email    { to, subject, body }.
		 * @param object $donation Donation row.
		 * @param object $donor    Donor row.
		 */
		$email = apply_filters(
			'opengive_thank_you_email',
			array(
				'to'      => $donor->email,
				'subject' => $subject,
				'body'    => $body,
			),
			$donation,
			$donor
		);

		return wp_mail( $email['to'], $email['subject'], $email['body'] );
	}

	/**
	 * Send a magic link that opens the Stripe customer portal.
	 *
	 * @param string $email Address.
	 * @param string $link  Magic link URL.
	 * @return bool
	 */
	public static function send_manage_link( $email, $link ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		/* translators: %s: site name */
		$subject = sprintf( __( 'Manage your donation to %s', 'open-give' ), $site );

		$body = sprintf(
			/* translators: 1: site name, 2: link */
			__( "Hello,\n\nUse this link to manage your donation to %1\$s. You can update your card, change or cancel a regular gift, and see your receipts.\n\n%2\$s\n\nThe link works for one hour. If you did not ask for it, you can ignore this email.\n\n%1\$s", 'open-give' ),
			$site,
			$link
		);

		return wp_mail( $email, $subject, $body );
	}
}
