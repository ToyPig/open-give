<?php
/**
 * Database tables and data access for donors and donations.
 *
 * Amounts are stored as integers in the currency's smallest unit (pence, cents),
 * the same way Stripe sends them.
 *
 * @package OpenGive
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates the tables and reads and writes donor and donation rows.
 */
class OpenGive_DB {

	const SCHEMA_VERSION = '1';

	/**
	 * Donors table name.
	 *
	 * @return string
	 */
	public static function donors_table() {
		global $wpdb;
		return $wpdb->prefix . 'opengive_donors';
	}

	/**
	 * Donations table name.
	 *
	 * @return string
	 */
	public static function donations_table() {
		global $wpdb;
		return $wpdb->prefix . 'opengive_donations';
	}

	/**
	 * Create or update the tables.
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$donors  = self::donors_table();
		$gifts   = self::donations_table();

		// Gift Aid (UK) is planned for a later version. The address columns and the
		// gift_aid_* columns are here from the start so no data has to be migrated.
		dbDelta(
			"CREATE TABLE {$donors} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				mode varchar(4) NOT NULL DEFAULT 'test',
				email varchar(190) NOT NULL DEFAULT '',
				first_name varchar(100) NOT NULL DEFAULT '',
				last_name varchar(100) NOT NULL DEFAULT '',
				address_line1 varchar(190) NOT NULL DEFAULT '',
				address_line2 varchar(190) NOT NULL DEFAULT '',
				city varchar(100) NOT NULL DEFAULT '',
				postcode varchar(20) NOT NULL DEFAULT '',
				country varchar(100) NOT NULL DEFAULT '',
				stripe_customer_id varchar(64) NOT NULL DEFAULT '',
				manage_token_hash varchar(64) NOT NULL DEFAULT '',
				manage_token_expires datetime DEFAULT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY mode_email (mode,email),
				KEY stripe_customer_id (stripe_customer_id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$gifts} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				donor_id bigint(20) unsigned NOT NULL DEFAULT 0,
				parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
				mode varchar(4) NOT NULL DEFAULT 'test',
				status varchar(20) NOT NULL DEFAULT 'pending',
				frequency varchar(10) NOT NULL DEFAULT 'once',
				currency varchar(3) NOT NULL DEFAULT '',
				amount bigint(20) unsigned NOT NULL DEFAULT 0,
				fee_amount bigint(20) unsigned NOT NULL DEFAULT 0,
				total_amount bigint(20) unsigned NOT NULL DEFAULT 0,
				stripe_session_id varchar(255) NOT NULL DEFAULT '',
				stripe_payment_intent_id varchar(64) NOT NULL DEFAULT '',
				stripe_subscription_id varchar(64) NOT NULL DEFAULT '',
				stripe_invoice_id varchar(64) NOT NULL DEFAULT '',
				subscription_status varchar(20) NOT NULL DEFAULT '',
				source_url varchar(255) NOT NULL DEFAULT '',
				gift_aid_eligible tinyint(1) NOT NULL DEFAULT 0,
				gift_aid_claimed tinyint(1) NOT NULL DEFAULT 0,
				gift_aid_claimed_at datetime DEFAULT NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY donor_id (donor_id),
				KEY mode_status (mode,status),
				KEY stripe_session_id (stripe_session_id(64)),
				KEY stripe_payment_intent_id (stripe_payment_intent_id),
				KEY stripe_subscription_id (stripe_subscription_id),
				KEY stripe_invoice_id (stripe_invoice_id)
			) {$charset};"
		);

		update_option( 'opengive_db_version', self::SCHEMA_VERSION, false );
	}

	/**
	 * Run install again when the schema version changes.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'opengive_db_version' ) !== self::SCHEMA_VERSION ) {
			self::install();
		}
	}

	/**
	 * Current time in MySQL format (UTC).
	 *
	 * @return string
	 */
	private static function now() {
		return current_time( 'mysql', true );
	}

	/**
	 * Find a donor by email in a mode.
	 *
	 * @param string $email Email address.
	 * @param string $mode  test or live.
	 * @return object|null
	 */
	public static function get_donor_by_email( $email, $mode ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE email = %s AND mode = %s", self::donors_table(), $email, $mode ) );
	}

	/**
	 * Find a donor by id.
	 *
	 * @param int $id Donor id.
	 * @return object|null
	 */
	public static function get_donor( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE id = %d", self::donors_table(), $id ) );
	}

	/**
	 * All donor rows with an email, across modes.
	 *
	 * @param string $email Email address.
	 * @return array
	 */
	public static function get_donors_by_email( $email ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE email = %s", self::donors_table(), $email ) );
	}

	/**
	 * Create a donor, or update the details of an existing one with the same email.
	 *
	 * Empty values never overwrite details already on file.
	 *
	 * @param array  $data Donor fields.
	 * @param string $mode test or live.
	 * @return int Donor id.
	 */
	public static function upsert_donor( array $data, $mode ) {
		global $wpdb;

		$allowed = array( 'first_name', 'last_name', 'address_line1', 'address_line2', 'city', 'postcode', 'country', 'stripe_customer_id' );
		$fields  = array();
		foreach ( $allowed as $key ) {
			if ( isset( $data[ $key ] ) && '' !== $data[ $key ] ) {
				$fields[ $key ] = $data[ $key ];
			}
		}

		$existing = self::get_donor_by_email( $data['email'], $mode );

		if ( $existing ) {
			if ( $fields ) {
				$fields['updated_at'] = self::now();
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->update( self::donors_table(), $fields, array( 'id' => $existing->id ) );
			}
			return (int) $existing->id;
		}

		$fields['email']      = $data['email'];
		$fields['mode']       = $mode;
		$fields['created_at'] = self::now();
		$fields['updated_at'] = self::now();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert( self::donors_table(), $fields );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Update a donor row.
	 *
	 * @param int   $id     Donor id.
	 * @param array $fields Columns to set.
	 */
	public static function update_donor( $id, array $fields ) {
		global $wpdb;
		$fields['updated_at'] = self::now();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( self::donors_table(), $fields, array( 'id' => (int) $id ) );
	}

	/**
	 * Insert a donation row.
	 *
	 * @param array $fields Columns.
	 * @return int Donation id.
	 */
	public static function insert_donation( array $fields ) {
		global $wpdb;
		$fields['created_at'] = isset( $fields['created_at'] ) ? $fields['created_at'] : self::now();
		$fields['updated_at'] = self::now();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert( self::donations_table(), $fields );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Update a donation row.
	 *
	 * @param int   $id     Donation id.
	 * @param array $fields Columns to set.
	 */
	public static function update_donation( $id, array $fields ) {
		global $wpdb;
		$fields['updated_at'] = self::now();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( self::donations_table(), $fields, array( 'id' => (int) $id ) );
	}

	/**
	 * Find one donation by a column value.
	 *
	 * @param string $column One of the stripe_* id columns or id.
	 * @param string $value  Value to match.
	 * @return object|null
	 */
	public static function get_donation_by( $column, $value ) {
		global $wpdb;
		$columns = array( 'id', 'stripe_session_id', 'stripe_payment_intent_id', 'stripe_invoice_id' );
		if ( ! in_array( $column, $columns, true ) || '' === (string) $value ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE %i = %s ORDER BY id ASC LIMIT 1", self::donations_table(), $column, $value ) );
	}

	/**
	 * The first donation of a subscription.
	 *
	 * @param string $subscription_id Stripe subscription id.
	 * @return object|null
	 */
	public static function get_first_subscription_donation( $subscription_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE stripe_subscription_id = %s AND parent_id = 0 ORDER BY id ASC LIMIT 1", self::donations_table(), $subscription_id ) );
	}

	/**
	 * Set the subscription status on every donation of a subscription.
	 *
	 * @param string $subscription_id Stripe subscription id.
	 * @param string $status          Stripe subscription status.
	 */
	public static function set_subscription_status( $subscription_id, $status ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			self::donations_table(),
			array(
				'subscription_status' => $status,
				'updated_at'          => self::now(),
			),
			array( 'stripe_subscription_id' => $subscription_id )
		);
	}

	/**
	 * Donations for a donor.
	 *
	 * @param int $donor_id Donor id.
	 * @return array
	 */
	public static function get_donations_for_donor( $donor_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE donor_id = %d ORDER BY id ASC", self::donations_table(), $donor_id ) );
	}

	/**
	 * Every donor, for the full archive.
	 *
	 * @return array
	 */
	public static function get_all_donors() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $wpdb->get_results( $wpdb->prepare( 'SELECT id, mode, email, first_name, last_name, address_line1, address_line2, city, postcode, country, stripe_customer_id, created_at, updated_at FROM %i ORDER BY id ASC', self::donors_table() ) );
	}

	/**
	 * Query donations with their donor, for the admin list and the CSV export.
	 *
	 * @param array $args mode, status, frequency, search, orderby, order, per_page, page.
	 * @return array { rows: array, total: int }
	 */
	public static function query_donations( array $args ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'mode'      => 'live',
				'status'    => '',
				'frequency' => '',
				'search'    => '',
				'orderby'   => 'created_at',
				'order'     => 'DESC',
				'per_page'  => 20,
				'page'      => 1,
			)
		);

		// The two table names come first, for the %i placeholders in $from below.
		$where  = array( 'g.mode = %s' );
		$params = array( self::donations_table(), self::donors_table(), $args['mode'] );

		// Pending rows are abandoned checkouts until Stripe confirms them, so they are hidden unless asked for.
		if ( 'all' === $args['status'] ) {
			$where[] = '1 = 1';
		} elseif ( '' !== $args['status'] ) {
			$where[]  = 'g.status = %s';
			$params[] = $args['status'];
		} else {
			$where[] = "g.status <> 'pending'";
		}

		if ( 'once' === $args['frequency'] ) {
			$where[] = "g.frequency = 'once'";
		} elseif ( 'recurring' === $args['frequency'] ) {
			$where[] = "g.frequency <> 'once'";
		}

		if ( '' !== $args['search'] ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '(d.email LIKE %s OR d.first_name LIKE %s OR d.last_name LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$orderable = array(
			'created_at'   => 'g.created_at',
			'total_amount' => 'g.total_amount',
			'donor'        => 'd.last_name',
			'status'       => 'g.status',
		);
		$orderby   = isset( $orderable[ $args['orderby'] ] ) ? $orderable[ $args['orderby'] ] : 'g.created_at';
		$order     = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';

		$where_sql = implode( ' AND ', $where );
		$from      = '%i g LEFT JOIN %i d ON d.id = g.donor_id';

		// Every value goes through placeholders; $orderby and $order come from the allow-lists above.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$from} WHERE {$where_sql}", $params ) );

		$sql = "SELECT g.*, d.email, d.first_name, d.last_name, d.address_line1, d.address_line2, d.city, d.postcode, d.country
			FROM {$from} WHERE {$where_sql} ORDER BY {$orderby} {$order}, g.id {$order}";

		if ( $args['per_page'] > 0 ) {
			$sql     .= ' LIMIT %d OFFSET %d';
			$params[] = (int) $args['per_page'];
			$params[] = (int) $args['per_page'] * ( max( 1, (int) $args['page'] ) - 1 );
		}

		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
		// phpcs:enable

		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}
}
