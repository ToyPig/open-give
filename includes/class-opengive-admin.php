<?php
/**
 * Admin screens: the Donations menu, the donations list, CSV export and settings.
 *
 * @package OpenGive
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin menu and pages.
 */
class OpenGive_Admin {

	const CAP = 'manage_options';

	/**
	 * Hook up.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_opengive_export', array( __CLASS__, 'export_csv' ) );
		add_action( 'admin_post_opengive_archive', array( __CLASS__, 'download_archive' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( OPENGIVE_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Add the Donations menu.
	 */
	public static function menu() {
		add_menu_page(
			__( 'Donations', 'open-give' ),
			__( 'Donations', 'open-give' ),
			self::CAP,
			'opengive',
			array( __CLASS__, 'list_page' ),
			'dashicons-heart',
			26
		);
		add_submenu_page( 'opengive', __( 'Donations', 'open-give' ), __( 'All donations', 'open-give' ), self::CAP, 'opengive', array( __CLASS__, 'list_page' ) );
		add_submenu_page( 'opengive', __( 'Donation settings', 'open-give' ), __( 'Settings', 'open-give' ), self::CAP, 'opengive-settings', array( __CLASS__, 'settings_page' ) );
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=opengive-settings' ) ) . '">' . esc_html__( 'Settings', 'open-give' ) . '</a>' );
		return $links;
	}

	/**
	 * Admin CSS and JS on OpenGive screens.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'opengive' ) ) {
			return;
		}
		wp_enqueue_style( 'opengive-admin', OPENGIVE_URL . 'assets/admin.css', array(), OPENGIVE_VERSION );
		wp_enqueue_script( 'opengive-admin', OPENGIVE_URL . 'assets/admin.js', array(), OPENGIVE_VERSION, true );
		wp_localize_script(
			'opengive-admin',
			'openGiveAdmin',
			array(
				'copied' => __( 'Copied', 'open-give' ),
			)
		);
	}

	/**
	 * The donations list.
	 */
	public static function list_page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}

		$table = new OpenGive_List_Table();
		$table->prepare_items();

		$mode = $table->get_mode();
		?>
		<div class="wrap opengive-admin">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Donations', 'open-give' ); ?></h1>
			<a href="<?php echo esc_url( $table->export_url() ); ?>" class="page-title-action"><?php esc_html_e( 'Export CSV', 'open-give' ); ?></a>
			<hr class="wp-header-end" />

			<?php if ( ! $table->has_items() && '' === $table->search_term() ) : ?>
				<div class="notice notice-info inline"><p>
					<?php
					printf(
						/* translators: %s: link to the setup steps */
						esc_html__( 'New to OpenGive? %s shows how to connect Stripe and add a donation form to your site.', 'open-give' ),
						'<a href="' . esc_url( admin_url( 'admin.php?page=opengive-settings#opengive-setup' ) ) . '">' . esc_html__( 'Getting started', 'open-give' ) . '</a>'
					);
					?>
				</p></div>
			<?php endif; ?>

			<ul class="subsubsub">
				<?php
				$links = array();
				foreach ( array(
					'live' => __( 'Live', 'open-give' ),
					'test' => __( 'Test', 'open-give' ),
				) as $key => $label ) {
					$links[] = sprintf(
						'<li><a href="%s"%s>%s</a></li>',
						esc_url( add_query_arg( 'mode', $key, admin_url( 'admin.php?page=opengive' ) ) ),
						$key === $mode ? ' class="current" aria-current="page"' : '',
						esc_html( $label )
					);
				}
				echo implode( ' | ', $links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				?>
			</ul>

			<form method="get">
				<input type="hidden" name="page" value="opengive" />
				<input type="hidden" name="mode" value="<?php echo esc_attr( $mode ); ?>" />
				<?php
				$table->search_box( __( 'Search donors', 'open-give' ), 'opengive-search' );
				$table->display();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Stream the filtered donations as CSV.
	 */
	public static function export_csv() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to export donations.', 'open-give' ), 403 );
		}
		check_admin_referer( 'opengive_export' );

		$args             = OpenGive_List_Table::request_args();
		$args['per_page'] = 0;
		$result           = OpenGive_DB::query_donations( $args );

		$filename = sprintf( 'donations-%s-%s.csv', $args['mode'], gmdate( 'Y-m-d' ) );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		$out = fopen( 'php://output', 'w' );
		// UTF-8 byte order mark so spreadsheet apps read accented names correctly.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

		fputcsv( $out, self::donation_csv_header() );
		foreach ( $result['rows'] as $row ) {
			fputcsv( $out, self::donation_csv_row( $row ) );
		}

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Column headings for the donations CSV.
	 *
	 * @return string[]
	 */
	private static function donation_csv_header() {
		return array( 'ID', 'Mode', 'Date (UTC)', 'First name', 'Last name', 'Email', 'Address line 1', 'Address line 2', 'Town or city', 'Postcode', 'Country', 'Frequency', 'Currency', 'Gift', 'Fee covered', 'Total', 'Status', 'Subscription status', 'Gift Aid eligible', 'Gift Aid claimed', 'Stripe payment', 'Stripe subscription', 'Renewal of' );
	}

	/**
	 * One donations CSV row.
	 *
	 * @param object $row Donation joined with donor.
	 * @return string[]
	 */
	private static function donation_csv_row( $row ) {
		$labels   = OpenGive_Settings::frequency_labels();
		$decimals = OpenGive_Money::decimals( $row->currency );
		$div      = pow( 10, $decimals );
		$cells    = array(
			$row->id,
			$row->mode,
			$row->created_at,
			$row->first_name,
			$row->last_name,
			$row->email,
			$row->address_line1,
			$row->address_line2,
			$row->city,
			$row->postcode,
			$row->country,
			isset( $labels[ $row->frequency ] ) ? $labels[ $row->frequency ] : $row->frequency,
			$row->currency,
			number_format( $row->amount / $div, $decimals, '.', '' ),
			number_format( $row->fee_amount / $div, $decimals, '.', '' ),
			number_format( $row->total_amount / $div, $decimals, '.', '' ),
			$row->status,
			$row->subscription_status,
			$row->gift_aid_eligible ? 'yes' : 'no',
			$row->gift_aid_claimed ? 'yes' : 'no',
			$row->stripe_payment_intent_id ? $row->stripe_payment_intent_id : $row->stripe_invoice_id,
			$row->stripe_subscription_id,
			$row->parent_id ? $row->parent_id : '',
		);
		return array_map( array( __CLASS__, 'csv_safe' ), $cells );
	}

	/**
	 * Write rows to a CSV file.
	 *
	 * @param string $path   File path.
	 * @param array  $header Column headings.
	 * @param array  $rows   Rows of cells.
	 */
	private static function write_csv( $path, array $header, array $rows ) {
		$out = fopen( $path, 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		fputcsv( $out, $header );
		foreach ( $rows as $row ) {
			fputcsv( $out, $row );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	}

	/**
	 * Download a zip of every donor and donation, in both modes, for safekeeping.
	 */
	public static function download_archive() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to export donations.', 'open-give' ), 403 );
		}
		check_admin_referer( 'opengive_archive' );

		if ( ! class_exists( 'ZipArchive' ) ) {
			wp_die( esc_html__( 'This server cannot create zip files (the PHP zip extension is missing). Use Export CSV on the Donations screen instead, once for test mode and once for live mode.', 'open-give' ) );
		}

		$donors = array();
		foreach ( OpenGive_DB::get_all_donors() as $donor ) {
			$donors[] = array_map( array( __CLASS__, 'csv_safe' ), array_values( (array) $donor ) );
		}

		$donations = array();
		foreach ( array( 'live', 'test' ) as $mode ) {
			$result = OpenGive_DB::query_donations(
				array(
					'mode'     => $mode,
					'status'   => 'all',
					'orderby'  => 'created_at',
					'order'    => 'ASC',
					'per_page' => 0,
				)
			);
			foreach ( $result['rows'] as $row ) {
				$donations[] = self::donation_csv_row( $row );
			}
		}

		$donors_csv    = wp_tempnam( 'opengive-donors' );
		$donations_csv = wp_tempnam( 'opengive-donations' );
		$zip_path      = wp_tempnam( 'opengive-archive' );

		self::write_csv( $donors_csv, array( 'ID', 'Mode', 'Email', 'First name', 'Last name', 'Address line 1', 'Address line 2', 'Town or city', 'Postcode', 'Country', 'Stripe customer', 'Created (UTC)', 'Updated (UTC)' ), $donors );
		self::write_csv( $donations_csv, self::donation_csv_header(), $donations );

		$date   = gmdate( 'Y-m-d' );
		$folder = 'opengive-archive-' . $date;

		$zip = new ZipArchive();
		if ( true !== $zip->open( $zip_path, ZipArchive::OVERWRITE ) ) {
			wp_delete_file( $donors_csv );
			wp_delete_file( $donations_csv );
			wp_die( esc_html__( 'The archive could not be created. Please try again.', 'open-give' ) );
		}
		$zip->addFile( $donors_csv, $folder . '/donors.csv' );
		$zip->addFile( $donations_csv, $folder . '/donations.csv' );
		$zip->addFromString( $folder . '/README.txt', self::archive_readme( count( $donors ), count( $donations ) ) );
		$zip->close();

		wp_delete_file( $donors_csv );
		wp_delete_file( $donations_csv );

		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $folder . '.zip"' );
		header( 'Content-Length: ' . filesize( $zip_path ) );
		readfile( $zip_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		wp_delete_file( $zip_path );
		exit;
	}

	/**
	 * Text of the README inside the archive.
	 *
	 * @param int $donor_count    Donors.
	 * @param int $donation_count Donations.
	 * @return string
	 */
	private static function archive_readme( $donor_count, $donation_count ) {
		$lines = array(
			'OpenGive donation records',
			'',
			'Site: ' . home_url( '/' ),
			'Created: ' . gmdate( 'Y-m-d H:i' ) . ' UTC',
			'Donors: ' . $donor_count,
			'Donations: ' . $donation_count,
			'',
			'donors.csv     One row per donor, per mode (test or live).',
			'donations.csv  Every donation in both modes and every status, with the donor\'s details.',
			'',
			'Amounts are in the currency shown, with the fee the donor chose to cover in "Fee covered".',
			'"Total" is what the donor paid. Rows with "Renewal of" are later payments of a regular gift.',
			'Status "pending" means the donor started a checkout that Stripe never confirmed.',
			'Test mode rows are not real money.',
			'',
			'This file contains personal data. Store it securely and delete it when you no longer need it.',
			'Charities in the UK usually keep donation and Gift Aid records for six years.',
			'Stripe keeps its own copy of every payment in your Stripe Dashboard.',
		);
		return implode( "\r\n", $lines ) . "\r\n";
	}

	/**
	 * Stop spreadsheet apps from running donor-supplied text as a formula.
	 *
	 * @param mixed $value Cell value.
	 * @return string
	 */
	public static function csv_safe( $value ) {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) && ! is_numeric( $value ) ) {
			$value = "'" . $value;
		}
		return $value;
	}

	/**
	 * Field name helper.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private static function name( $key ) {
		return OpenGive_Settings::OPTION . '[' . $key . ']';
	}

	/**
	 * A checkbox setting.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 */
	private static function checkbox( $key, $label ) {
		printf(
			'<label><input type="checkbox" name="%s" value="1" %s /> %s</label>',
			esc_attr( self::name( $key ) ),
			checked( (int) OpenGive_Settings::get( $key ), 1, false ),
			esc_html( $label )
		);
	}

	/**
	 * A secret setting: never printed back, blank keeps the saved value.
	 *
	 * @param string $key         Setting key.
	 * @param string $placeholder Placeholder when empty.
	 */
	private static function secret( $key, $placeholder ) {
		$saved = (string) OpenGive_Settings::get( $key );
		$hint  = '' === $saved
			? $placeholder
			/* translators: %s: last four characters */
			: sprintf( __( 'Saved, ending in %s. Leave blank to keep it.', 'open-give' ), substr( $saved, -4 ) );
		printf(
			'<input type="password" class="regular-text code" name="%s" value="" placeholder="%s" autocomplete="off" spellcheck="false" />',
			esc_attr( self::name( $key ) ),
			esc_attr( $hint )
		);
		if ( '' !== $saved ) {
			printf(
				' <label class="opengive-clear"><input type="checkbox" name="%s" value="1" /> %s</label>',
				esc_attr( self::name( 'clear_' . $key ) ),
				esc_html__( 'Remove', 'open-give' )
			);
		}
	}

	/**
	 * Status line for the webhook in a mode.
	 *
	 * @param string $mode test or live.
	 */
	private static function webhook_status( $mode ) {
		$last = OpenGive_Webhook::last_received( $mode );
		if ( ! $last ) {
			echo '<span class="opengive-status opengive-status--waiting">' . esc_html__( 'No events received yet', 'open-give' ) . '</span>';
			return;
		}
		printf(
			'<span class="opengive-status opengive-status--ok">%s</span>',
			esc_html(
				sprintf(
					/* translators: 1: event type, 2: time ago */
					__( 'Last event: %1$s, %2$s ago', 'open-give' ),
					$last['type'],
					human_time_diff( (int) $last['time'] )
				)
			)
		);
	}

	/**
	 * Page picker.
	 *
	 * @param string $key   Setting key.
	 * @param string $empty Label for "none".
	 */
	private static function page_select( $key, $empty ) {
		wp_dropdown_pages(
			array(
				'name'              => esc_attr( self::name( $key ) ),
				'selected'          => (int) OpenGive_Settings::get( $key ),
				'show_option_none'  => esc_html( $empty ),
				'option_none_value' => '0',
				// Drafts too, so a page made with the setup shortcut stays selected before it is published.
				'post_status'       => array( 'publish', 'draft' ),
			)
		);
	}

	/**
	 * The settings page.
	 */
	public static function settings_page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}

		$s           = OpenGive_Settings::all();
		$labels      = OpenGive_Settings::frequency_labels();
		$webhook_url = OpenGive_Webhook::url();
		?>
		<div class="wrap opengive-admin">
			<h1><?php esc_html_e( 'Donation settings', 'open-give' ); ?></h1>
			<?php settings_errors( OpenGive_Settings::OPTION ); ?>
			<?php OpenGive_Setup::render(); ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'opengive_settings' ); ?>

				<h2 class="title"><?php esc_html_e( 'Stripe', 'open-give' ); ?></h2>
				<p class="description">
					<?php
					printf(
						/* translators: %s: link to Stripe API keys */
						esc_html__( 'Find your keys in the Stripe Dashboard under %s.', 'open-give' ),
						'<a href="https://dashboard.stripe.com/apikeys" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Developers → API keys', 'open-give' ) . '</a>'
					);
					?>
				</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Mode', 'open-give' ); ?></th>
						<td>
							<fieldset>
								<label><input type="radio" name="<?php echo esc_attr( self::name( 'mode' ) ); ?>" value="test" <?php checked( $s['mode'], 'test' ); ?> /> <?php esc_html_e( 'Test: no real money moves', 'open-give' ); ?></label><br />
								<label><input type="radio" name="<?php echo esc_attr( self::name( 'mode' ) ); ?>" value="live" <?php checked( $s['mode'], 'live' ); ?> /> <?php esc_html_e( 'Live: take real donations', 'open-give' ); ?></label>
							</fieldset>
						</td>
					</tr>
					<?php
					foreach ( array(
						'test' => __( 'Test', 'open-give' ),
						'live' => __( 'Live', 'open-give' ),
					) as $mode => $mode_label ) :
						?>
						<tr class="opengive-mode-row">
							<th scope="row"><?php echo esc_html( sprintf( /* translators: %s: Test or Live */ __( '%s secret key', 'open-give' ), $mode_label ) ); ?></th>
							<td><?php self::secret( $mode . '_secret_key', 'sk_' . $mode . '_…' ); ?></td>
						</tr>
						<tr class="opengive-mode-row">
							<th scope="row"><?php echo esc_html( sprintf( /* translators: %s: Test or Live */ __( '%s webhook signing secret', 'open-give' ), $mode_label ) ); ?></th>
							<td>
								<?php self::secret( $mode . '_webhook_secret', 'whsec_…' ); ?>
								<p class="description"><?php self::webhook_status( $mode ); ?></p>
							</td>
						</tr>
					<?php endforeach; ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Webhook URL', 'open-give' ); ?></th>
						<td>
							<div class="opengive-copy">
								<input type="text" class="regular-text code" readonly value="<?php echo esc_attr( $webhook_url ); ?>" id="opengive-webhook-url" />
								<button type="button" class="button" data-opengive-copy="opengive-webhook-url"><?php esc_html_e( 'Copy', 'open-give' ); ?></button>
							</div>
							<p class="description">
								<?php
								printf(
									/* translators: %s: link to Stripe webhooks */
									esc_html__( 'In Stripe, open %s, add an endpoint with this URL, and choose these events:', 'open-give' ),
									'<a href="https://dashboard.stripe.com/webhooks" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Developers → Webhooks', 'open-give' ) . '</a>'
								);
								?>
								<code><?php echo esc_html( implode( ', ', OpenGive_Webhook::EVENTS ) ); ?></code>.
								<?php esc_html_e( 'Then paste its signing secret above. Do this once in test mode and once in live mode.', 'open-give' ); ?>
							</p>
							<p class="description">
								<?php
								printf(
									/* translators: %s: link to Stripe customer portal settings */
									esc_html__( 'For "Manage my donation" to work, save your %s once in each mode.', 'open-give' ),
									'<a href="https://dashboard.stripe.com/settings/billing/portal" target="_blank" rel="noopener noreferrer">' . esc_html__( 'customer portal settings', 'open-give' ) . '</a>'
								);
								?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="opengive-currency"><?php esc_html_e( 'Currency', 'open-give' ); ?></label></th>
						<td>
							<select id="opengive-currency" name="<?php echo esc_attr( self::name( 'currency' ) ); ?>">
								<?php foreach ( OpenGive_Money::currencies() as $code => $symbol ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $s['currency'], $code ); ?>><?php echo esc_html( $code . ' (' . trim( $symbol ) . ')' ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
				</table>

				<h2 class="title"><?php esc_html_e( 'Form defaults', 'open-give' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Each donation block or shortcode can override these.', 'open-give' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="opengive-amounts"><?php esc_html_e( 'Preset amounts', 'open-give' ); ?></label></th>
						<td>
							<input type="text" class="regular-text" id="opengive-amounts" name="<?php echo esc_attr( self::name( 'amounts' ) ); ?>" value="<?php echo esc_attr( $s['amounts'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Separate with commas, up to eight.', 'open-give' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="opengive-default-amount"><?php esc_html_e( 'Selected amount', 'open-give' ); ?></label></th>
						<td><input type="text" class="small-text" id="opengive-default-amount" name="<?php echo esc_attr( self::name( 'default_amount' ) ); ?>" value="<?php echo esc_attr( $s['default_amount'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Custom amount', 'open-give' ); ?></th>
						<td>
							<?php self::checkbox( 'allow_custom', __( 'Let donors enter their own amount', 'open-give' ) ); ?>
							<p>
								<label for="opengive-min"><?php esc_html_e( 'Minimum', 'open-give' ); ?></label>
								<input type="text" class="small-text" id="opengive-min" name="<?php echo esc_attr( self::name( 'min_amount' ) ); ?>" value="<?php echo esc_attr( $s['min_amount'] ); ?>" />
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Frequency', 'open-give' ); ?></th>
						<td>
							<fieldset>
								<?php foreach ( $labels as $key => $label ) : ?>
									<label><input type="checkbox" name="<?php echo esc_attr( self::name( 'frequencies' ) ); ?>[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, (array) $s['frequencies'], true ) ); ?> /> <?php echo esc_html( $label ); ?></label><br />
								<?php endforeach; ?>
							</fieldset>
							<p>
								<label for="opengive-default-frequency"><?php esc_html_e( 'Selected first', 'open-give' ); ?></label>
								<select id="opengive-default-frequency" name="<?php echo esc_attr( self::name( 'default_frequency' ) ); ?>">
									<?php foreach ( $labels as $key => $label ) : ?>
										<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $s['default_frequency'], $key ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Processing fee', 'open-give' ); ?></th>
						<td>
							<?php self::checkbox( 'cover_fee', __( 'Offer donors a box to cover the card processing fee', 'open-give' ) ); ?>
							<p>
								<label for="opengive-fee-percent"><?php esc_html_e( 'Fee', 'open-give' ); ?></label>
								<input type="text" class="small-text" id="opengive-fee-percent" name="<?php echo esc_attr( self::name( 'fee_percent' ) ); ?>" value="<?php echo esc_attr( $s['fee_percent'] ); ?>" /> %
								+
								<input type="text" class="small-text" aria-label="<?php esc_attr_e( 'Fixed fee', 'open-give' ); ?>" name="<?php echo esc_attr( self::name( 'fee_fixed' ) ); ?>" value="<?php echo esc_attr( $s['fee_fixed'] ); ?>" />
							</p>
							<p class="description"><?php esc_html_e( 'Match your Stripe pricing. The amount added is worked out so that your organisation receives the full gift.', 'open-give' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="opengive-button"><?php esc_html_e( 'Button text', 'open-give' ); ?></label></th>
						<td><input type="text" class="regular-text" id="opengive-button" name="<?php echo esc_attr( self::name( 'button_text' ) ); ?>" value="<?php echo esc_attr( $s['button_text'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'After donating', 'open-give' ); ?></th>
						<td>
							<p><?php self::page_select( 'thank_you_page', __( 'Stay on the same page and show the message below', 'open-give' ) ); ?></p>
							<p><label for="opengive-thanks"><?php esc_html_e( 'Thank-you message', 'open-give' ); ?></label></p>
							<textarea id="opengive-thanks" class="large-text" rows="3" name="<?php echo esc_attr( self::name( 'thank_you_message' ) ); ?>"><?php echo esc_textarea( $s['thank_you_message'] ); ?></textarea>
						</td>
					</tr>
				</table>

				<h2 class="title"><?php esc_html_e( 'Donor experience', 'open-give' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Details to collect', 'open-give' ); ?></th>
						<td>
							<fieldset>
								<?php self::checkbox( 'collect_name', __( 'Name (required)', 'open-give' ) ); ?><br />
								<?php self::checkbox( 'collect_address', __( 'Postal address (optional for the donor)', 'open-give' ) ); ?>
							</fieldset>
							<p class="description"><?php esc_html_e( 'Email is always asked for, so donors can get a receipt and manage their gift.', 'open-give' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Manage my donation page', 'open-give' ); ?></th>
						<td>
							<?php self::page_select( 'manage_page', __( 'None', 'open-give' ) ); ?>
							<p class="description"><?php esc_html_e( 'A page with the "Manage my donation" block or the [opengive_manage] shortcode. Donors enter their email and get a link to Stripe, where they can update their card or cancel. It is linked from the thank-you email.', 'open-give' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Thank-you email', 'open-give' ); ?></th>
						<td>
							<?php self::checkbox( 'send_email', __( 'Email donors when their donation goes through', 'open-give' ) ); ?>
							<p><label for="opengive-email-subject"><?php esc_html_e( 'Subject', 'open-give' ); ?></label><br />
							<input type="text" class="large-text" id="opengive-email-subject" name="<?php echo esc_attr( self::name( 'email_subject' ) ); ?>" value="<?php echo esc_attr( $s['email_subject'] ); ?>" /></p>
							<p><label for="opengive-email-body"><?php esc_html_e( 'Message', 'open-give' ); ?></label><br />
							<textarea id="opengive-email-body" class="large-text" rows="9" name="<?php echo esc_attr( self::name( 'email_body' ) ); ?>"><?php echo esc_textarea( $s['email_body'] ); ?></textarea></p>
							<p class="description"><?php esc_html_e( 'Placeholders: {name}, {amount}, {frequency}, {manage_link}, {site_name}. Lines with {manage_link} are left out when no manage page is set. Stripe also sends its own receipt if receipts are turned on in your Stripe settings.', 'open-give' ); ?></p>
						</td>
					</tr>
				</table>

				<h2 class="title"><?php esc_html_e( 'Data and privacy', 'open-give' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Archive', 'open-give' ); ?></th>
						<td>
							<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=opengive_archive' ), 'opengive_archive' ) ); ?>"><?php esc_html_e( 'Download full archive', 'open-give' ); ?></a></p>
							<p class="description"><?php esc_html_e( 'A zip of every donor and donation, in test and live mode, as CSV files. Use it to keep your records when closing a site. It contains personal data, so store it securely. UK charities usually keep donation and Gift Aid records for six years.', 'open-give' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'On uninstall', 'open-give' ); ?></th>
						<td>
							<?php self::checkbox( 'delete_data', __( 'Delete all donors, donations and settings when the plugin is deleted', 'open-give' ) ); ?>
							<?php if ( OpenGive_Settings::get( 'delete_data' ) ) : ?>
								<div class="notice notice-warning inline"><p><?php esc_html_e( 'Your donation records will be deleted when you delete this plugin. Download the full archive above first, so you still have them.', 'open-give' ); ?></p></div>
							<?php else : ?>
								<p class="description"><?php esc_html_e( 'Leave this off unless you have downloaded the full archive. Stripe keeps its own copy of every payment.', 'open-give' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Personal data requests', 'open-give' ); ?></th>
						<td>
							<p class="description">
								<?php
								printf(
									/* translators: 1: export tool link, 2: erase tool link */
									esc_html__( 'Donor records are included in WordPress\'s %1$s and %2$s tools. Erasing removes a donor\'s name, email and address, and keeps the anonymous amounts for your accounts.', 'open-give' ),
									'<a href="' . esc_url( admin_url( 'export-personal-data.php' ) ) . '">' . esc_html__( 'Export Personal Data', 'open-give' ) . '</a>',
									'<a href="' . esc_url( admin_url( 'erase-personal-data.php' ) ) . '">' . esc_html__( 'Erase Personal Data', 'open-give' ) . '</a>'
								);
								?>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
