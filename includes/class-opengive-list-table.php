<?php
/**
 * The admin donations list.
 *
 * @package OpenGive
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Lists donations with filters for mode, status and frequency.
 */
class OpenGive_List_Table extends WP_List_Table {

	/**
	 * Set up.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'donation',
				'plural'   => 'donations',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Filters from the request, shared with the CSV export.
	 *
	 * @return array
	 */
	public static function request_args() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$get = function ( $key ) {
			return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
		};
		// phpcs:enable

		$mode = $get( 'mode' );
		if ( ! in_array( $mode, array( 'test', 'live' ), true ) ) {
			$mode = OpenGive_Settings::mode();
		}

		$status = $get( 'status' );
		if ( ! array_key_exists( $status, self::statuses() ) ) {
			$status = '';
		}

		$frequency = $get( 'frequency' );
		if ( ! in_array( $frequency, array( 'once', 'recurring' ), true ) ) {
			$frequency = '';
		}

		return array(
			'mode'      => $mode,
			'status'    => $status,
			'frequency' => $frequency,
			'search'    => $get( 's' ),
			'orderby'   => $get( 'orderby' ),
			'order'     => $get( 'order' ),
		);
	}

	/**
	 * Status labels.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array(
			'completed'          => __( 'Completed', 'open-give' ),
			'pending'            => __( 'Pending', 'open-give' ),
			'failed'             => __( 'Failed', 'open-give' ),
			'refunded'           => __( 'Refunded', 'open-give' ),
			'partially_refunded' => __( 'Partly refunded', 'open-give' ),
		);
	}

	/**
	 * Mode being shown.
	 *
	 * @return string
	 */
	public function get_mode() {
		$args = self::request_args();
		return $args['mode'];
	}

	/**
	 * CSV export link with the current filters.
	 *
	 * @return string
	 */
	public function export_url() {
		$args = array_filter( self::request_args() );
		return wp_nonce_url( add_query_arg( array_merge( $args, array( 'action' => 'opengive_export' ) ), admin_url( 'admin-post.php' ) ), 'opengive_export' );
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'created_at'   => __( 'Date', 'open-give' ),
			'donor'        => __( 'Donor', 'open-give' ),
			'total_amount' => __( 'Amount', 'open-give' ),
			'frequency'    => __( 'Type', 'open-give' ),
			'status'       => __( 'Status', 'open-give' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'created_at'   => array( 'created_at', true ),
			'donor'        => array( 'donor', false ),
			'total_amount' => array( 'total_amount', false ),
			'status'       => array( 'status', false ),
		);
	}

	/**
	 * Load rows.
	 */
	public function prepare_items() {
		$per_page = $this->get_items_per_page( 'opengive_per_page', 20 );
		$args     = self::request_args();

		$args['per_page'] = $per_page;
		$args['page']     = $this->get_pagenum();

		$result = OpenGive_DB::query_donations( $args );

		$this->items           = $result['rows'];
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'created_at' );
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Status and type filters above the table.
	 *
	 * @param string $which top or bottom.
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		$args = self::request_args();
		?>
		<div class="alignleft actions">
			<label class="screen-reader-text" for="opengive-filter-status"><?php esc_html_e( 'Filter by status', 'open-give' ); ?></label>
			<select name="status" id="opengive-filter-status">
				<option value=""><?php esc_html_e( 'All except pending', 'open-give' ); ?></option>
				<?php foreach ( self::statuses() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $args['status'], $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="screen-reader-text" for="opengive-filter-frequency"><?php esc_html_e( 'Filter by type', 'open-give' ); ?></label>
			<select name="frequency" id="opengive-filter-frequency">
				<option value=""><?php esc_html_e( 'One-off and recurring', 'open-give' ); ?></option>
				<option value="once" <?php selected( $args['frequency'], 'once' ); ?>><?php esc_html_e( 'One-off', 'open-give' ); ?></option>
				<option value="recurring" <?php selected( $args['frequency'], 'recurring' ); ?>><?php esc_html_e( 'Recurring', 'open-give' ); ?></option>
			</select>
			<?php submit_button( __( 'Filter', 'open-give' ), '', 'filter_action', false ); ?>
		</div>
		<?php
	}

	/**
	 * Current search text.
	 *
	 * @return string
	 */
	public function search_term() {
		$args = self::request_args();
		return $args['search'];
	}

	/**
	 * Message when there are no rows.
	 */
	public function no_items() {
		esc_html_e( 'No donations yet.', 'open-give' );
	}

	/**
	 * Date column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_created_at( $item ) {
		$time = strtotime( $item->created_at . ' UTC' );
		return esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) );
	}

	/**
	 * Donor column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_donor( $item ) {
		$name = trim( $item->first_name . ' ' . $item->last_name );
		$html = '' !== $name ? '<strong>' . esc_html( $name ) . '</strong><br />' : '';
		if ( $item->email ) {
			$html .= '<a href="mailto:' . esc_attr( $item->email ) . '">' . esc_html( $item->email ) . '</a>';
		}
		return '' === $html ? '&mdash;' : $html;
	}

	/**
	 * Amount column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_total_amount( $item ) {
		$html = esc_html( OpenGive_Money::format( (int) $item->total_amount, $item->currency ) );
		if ( (int) $item->fee_amount > 0 ) {
			$html .= '<br /><span class="description">' . esc_html(
				sprintf(
					/* translators: %s: fee amount */
					__( 'includes %s fee', 'open-give' ),
					OpenGive_Money::format( (int) $item->fee_amount, $item->currency )
				)
			) . '</span>';
		}
		$link = $this->stripe_link( $item );
		if ( $link ) {
			$html .= '<div class="row-actions"><a href="' . esc_url( $link ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'View in Stripe', 'open-give' ) . '</a></div>';
		}
		return $html;
	}

	/**
	 * Stripe Dashboard link for a row.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	private function stripe_link( $item ) {
		$base = 'https://dashboard.stripe.com/' . ( 'test' === $item->mode ? 'test/' : '' );
		if ( $item->stripe_payment_intent_id ) {
			return $base . 'payments/' . rawurlencode( $item->stripe_payment_intent_id );
		}
		if ( $item->stripe_subscription_id ) {
			return $base . 'subscriptions/' . rawurlencode( $item->stripe_subscription_id );
		}
		return '';
	}

	/**
	 * Type column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_frequency( $item ) {
		$labels = OpenGive_Settings::frequency_labels();
		$label  = isset( $labels[ $item->frequency ] ) ? $labels[ $item->frequency ] : $item->frequency;
		if ( 'once' === $item->frequency ) {
			return esc_html( $label );
		}

		$html = esc_html( $label );
		if ( (int) $item->parent_id ) {
			$html .= ' <span class="description">' . esc_html__( '(renewal)', 'open-give' ) . '</span>';
		}

		$sub = array(
			'active'     => __( 'Active', 'open-give' ),
			'cancelling' => __( 'Cancels at period end', 'open-give' ),
			'canceled'   => __( 'Cancelled', 'open-give' ),
			'past_due'   => __( 'Payment overdue', 'open-give' ),
			'unpaid'     => __( 'Unpaid', 'open-give' ),
			'paused'     => __( 'Paused', 'open-give' ),
		);
		if ( isset( $sub[ $item->subscription_status ] ) ) {
			$html .= '<br /><span class="opengive-sub opengive-sub--' . esc_attr( $item->subscription_status ) . '">' . esc_html( $sub[ $item->subscription_status ] ) . '</span>';
		}
		return $html;
	}

	/**
	 * Status column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_status( $item ) {
		$labels = self::statuses();
		$label  = isset( $labels[ $item->status ] ) ? $labels[ $item->status ] : $item->status;
		return '<span class="opengive-badge opengive-badge--' . esc_attr( $item->status ) . '">' . esc_html( $label ) . '</span>';
	}
}
