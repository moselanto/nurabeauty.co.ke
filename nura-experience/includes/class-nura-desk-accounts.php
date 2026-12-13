<?php
/**
 * NURA Desk - Accounts: expenses, sales and profit (NURA Experience 1.83.0; buying prices 1.84.0).
 *
 * A simple, accountant-friendly book for the studio:
 *  - Record every shilling going out (rent, renovation, stock, salaries, M-Pesa charges...)
 *    and any income that does not come through the shop (e.g. a cash installation).
 *  - Sales come in automatically from WooCommerce (website orders and Point of sale), so they
 *    are never typed twice.
 *  - A Profit & Loss statement in the international layout (Revenue - Cost of sales =
 *    Gross profit - Operating expenses - One-off setup costs = Net profit), for any period.
 *  - Money that is NOT a cost is kept out of profit and shown separately: refundable rent
 *    deposits, furniture & equipment, owner capital and owner drawings.
 *  - Receipts (photo/PDF) attached to entries, CSV export for an accountant, soft delete with
 *    an audit trail (who added / edited / removed).
 *
 * 1.84.0: a private "Buying price" on every product and colour/variation. The cost of each wig
 *  is saved on the order line when it is sold, so Cost of sales = what the wigs you actually sold
 *  cost you (not what you bought this month), and a "Profit by product" table shows each wig.
 *  Stock purchases are now recorded as stock (inventory) and kept out of profit, so nothing is
 *  counted twice. Sourced (out-of-stock) sales use the supplier cost from Sourced sales.
 *
 * Storage: {prefix}nurax_ledger. Owner-only (manage_options); filter nurax_accounts_cap.
 *
 * @package NURA_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NURAX_Desk_Accounts {

	const DBV     = '1.2.0'; // 1.1.0 (plugin 1.86.0): cover_from / cover_months. 1.2.0 (plugin 1.105.0): vouchers (txn) + change history table.
	const DBV_OPT = 'nurax_ledger_db';
	const PAGE    = 'nurax-accounts';

	public static function cap() {
		return (string) apply_filters( 'nurax_accounts_cap', 'manage_options' );
	}

	public static function hooks() {
		add_action( 'init', array( __CLASS__, 'maybe_install' ), 6 );
		add_action( 'admin_post_nurax_acc_save', array( __CLASS__, 'h_save' ) );
		add_action( 'admin_post_nurax_acc_delete', array( __CLASS__, 'h_delete' ) );
		add_action( 'admin_post_nurax_acc_csv', array( __CLASS__, 'h_csv' ) );
		add_action( 'admin_post_nurax_acc_sale', array( __CLASS__, 'h_sale' ) );
		add_action( 'admin_init', array( __CLASS__, 'fix_1452_orders' ) ); // 1.145.2 one-time.
		add_action( 'admin_init', array( __CLASS__, 'fix_1453_books' ), 20 ); // 1.145.3 one-time, after the 1.145.2 order switch.
		add_action( 'admin_init', array( __CLASS__, 'fix_1454_sales' ), 30 ); // 1.145.4 one-time backdated till sales (runs only once products are filled in).
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'bust' ) );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'bust' ) );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'bust' ) );
		// 1.84.0: buying price on products and variations.
		add_action( 'woocommerce_product_options_pricing', array( __CLASS__, 'cost_field' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'cost_save' ) );
		add_action( 'woocommerce_variation_options_pricing', array( __CLASS__, 'cost_field_var' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'cost_save_var' ), 10, 2 );
		add_action( 'woocommerce_new_order_item', array( __CLASS__, 'snapshot_cost' ), 10, 3 );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'nurax_ledger';
	}

	public static function maybe_install() {
		if ( self::DBV === get_option( self::DBV_OPT ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::table();
		$c = $wpdb->get_charset_collate();
		dbDelta( "CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			entry_date date NOT NULL,
			category varchar(30) NOT NULL DEFAULT 'other',
			description varchar(190) NOT NULL DEFAULT '',
			amount decimal(14,2) NOT NULL DEFAULT 0,
			method varchar(16) NOT NULL DEFAULT 'mpesa',
			ref varchar(60) NOT NULL DEFAULT '',
			payee varchar(120) NOT NULL DEFAULT '',
			note varchar(255) NOT NULL DEFAULT '',
			receipt_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created datetime NOT NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			updated datetime NULL DEFAULT NULL,
			updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
			deleted tinyint(1) NOT NULL DEFAULT 0,
			deleted_by bigint(20) unsigned NOT NULL DEFAULT 0,
			cover_from date NULL DEFAULT NULL,
			cover_months smallint(5) unsigned NOT NULL DEFAULT 0,
			txn varchar(20) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY entry_date (entry_date),
			KEY category (category),
			KEY deleted (deleted),
			KEY txn (txn),
			KEY ref (ref)
		) {$c};" );
		$l = self::log_table();
		dbDelta( "CREATE TABLE {$l} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			entry_id bigint(20) unsigned NOT NULL DEFAULT 0,
			txn varchar(20) NOT NULL DEFAULT '',
			action varchar(12) NOT NULL DEFAULT '',
			changes text NULL,
			reason varchar(255) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY txn (txn),
			KEY entry_id (entry_id)
		) {$c};" );
		update_option( self::DBV_OPT, self::DBV, false );
		self::seed();
		self::migrate_advance();
		self::migrate_txn();
	}

	/* ------------------------------------------------------------ vouchers (1.105.0)
	 * One payment = one voucher (PV-0001 money paid out, RV-0001 money received), the way
	 * accounting systems record a split transaction: the voucher holds the date, payment method,
	 * M-Pesa / bank reference, payee and receipt; each item on the receipt is a line with its own
	 * category, description and amount. Lines of one voucher always share the reference, so one
	 * M-Pesa code is never typed twice and never double counted. Every add / edit / removal is kept
	 * in nurax_ledger_log (who, when, old -> new, reason) - nothing is ever hard-deleted.
	 */
	public static function log_table() {
		global $wpdb;
		return $wpdb->prefix . 'nurax_ledger_log';
	}

	/** M-Pesa / bank references are compared without spaces and in capitals (sk l4x7 = SKL4X7). */
	public static function norm_ref( $r ) {
		return strtoupper( preg_replace( '/\s+/', '', (string) $r ) );
	}

	public static function is_in( $cat ) {
		return 'income' === self::group_of( $cat ) || 'capital' === $cat || 'float_back' === $cat || 'cash_deposit' === $cat || 'held_in' === $cat || 'paystack_payout' === $cat;
	}

	public static function next_txn( $in ) {
		global $wpdb;
		$key = $in ? 'nurax_ledger_seq_rv' : 'nurax_ledger_seq_pv';
		$n   = (int) get_option( $key, 0 );
		do {
			$n++;
			$no  = ( $in ? 'RV-' : 'PV-' ) . str_pad( (string) $n, 4, '0', STR_PAD_LEFT );
			$hit = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::table() . ' WHERE txn = %s', $no ) ); // phpcs:ignore WordPress.DB
		} while ( $hit );
		update_option( $key, $n, false );
		return $no;
	}

	/**
	 * Give every existing record a voucher number, in date order. Records already sharing the same
	 * reference, date, payment method and payee (items bought on one M-Pesa payment) are put on one
	 * voucher. Runs once.
	 */
	private static function migrate_txn() {
		if ( get_option( 'nurax_ledger_m_txn' ) ) {
			return;
		}
		global $wpdb;
		$rows   = (array) $wpdb->get_results( 'SELECT id, entry_date, category, method, ref, payee FROM ' . self::table() . " WHERE txn = '' ORDER BY entry_date ASC, id ASC" ); // phpcs:ignore WordPress.DB
		$groups = array();
		foreach ( $rows as $e ) {
			$ref = self::norm_ref( $e->ref );
			$k   = '' !== $ref ? $e->entry_date . '|' . $e->method . '|' . $ref . '|' . strtolower( trim( $e->payee ) ) : 'id' . $e->id;
			if ( ! isset( $groups[ $k ] ) ) {
				$groups[ $k ] = array( 'in' => self::is_in( $e->category ), 'ids' => array() );
			}
			$groups[ $k ]['ids'][] = (int) $e->id;
		}
		foreach ( $groups as $g ) {
			$no = self::next_txn( $g['in'] );
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET txn = %s WHERE id IN (' . implode( ',', array_map( 'intval', $g['ids'] ) ) . ')', $no ) ); // phpcs:ignore WordPress.DB
		}
		update_option( 'nurax_ledger_m_txn', time(), false );
	}

	public static function audit( $entry_id, $txn, $action, $changes = array(), $reason = '' ) {
		global $wpdb;
		$wpdb->insert( self::log_table(), array( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'entry_id' => (int) $entry_id,
			'txn'      => (string) $txn,
			'action'   => $action,
			'changes'  => $changes ? wp_json_encode( $changes ) : '',
			'reason'   => mb_substr( (string) $reason, 0, 255 ),
			'user_id'  => get_current_user_id(),
			'at'       => current_time( 'mysql' ),
		) );
	}

	/** Lines of a voucher (or of a single legacy record), oldest first. */
	public static function voucher( $txn ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE txn = %s AND deleted = 0 ORDER BY id ASC', $txn ) ); // phpcs:ignore WordPress.DB
	}

	/**
	 * 1.86.0: the owner confirmed the 2-month "deposit" is NOT refundable - it is two months of
	 * rent paid in advance that the shop then "sits on" (uses as rent). Move the seeded entry from
	 * 'Deposits paid (refundable)' to 'Rent paid in advance'. Months stay unset until the owner
	 * picks them, so it is not counted as rent in the wrong month.
	 */
	private static function migrate_advance() {
		if ( get_option( 'nurax_ledger_m_advance' ) ) {
			return;
		}
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . " SET category = 'prepaid', description = %s, cover_months = 2, note = %s WHERE category = 'deposit' AND created_by = 0 AND description = %s", 'Rent paid in advance - 2 months (non-refundable, used as rent)', 'Two months of rent paid ahead. Set the months it covers (e.g. the last two months of the lease) so it is counted as rent in those months.', 'Rent deposit - 2 months (refundable)' ) ); // phpcs:ignore WordPress.DB
		update_option( 'nurax_ledger_m_advance', time(), false );
	}

	/** The owner's first entries (2 Nov 2026 brief). Added once; editable / removable like any entry. */
	private static function seed() {
		if ( get_option( 'nurax_ledger_seeded' ) ) {
			return;
		}
		global $wpdb;
		$now  = current_time( 'mysql' );
		$note = 'Added at set-up from the owner\'s brief - please check the date and payment details.';
		foreach ( array(
			array( 'rent', 'Shop rent - Stanbank House, 2nd Floor, Room 20 (first month)', 22000 ),
			array( 'deposit', 'Rent deposit - 2 months (refundable)', 44000 ), // converted to 'prepaid' by migrate_advance().
			array( 'legal', 'Lease agreement fee', 3000 ),
		) as $r ) {
			$wpdb->insert( self::table(), array( 'entry_date' => '2026-11-01', 'category' => $r[0], 'description' => $r[1], 'amount' => $r[2], 'method' => 'mpesa', 'note' => $note, 'created' => $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		update_option( 'nurax_ledger_seeded', time(), false );
	}

	/**
	 * key => [ label, group, hint ]. Groups:
	 *  stock - stock bought; inventory until sold (cost then comes from the buying price)
	 *  cogs  - extra cost of sales not in the buying price (freight, free packaging)
	 *  opex  - operating expenses (the running costs of the shop)
	 *  setup - one-off start-up costs (renovation, lease fees, licences)
	 *  income - other income (not through the website or the till)
	 *  asset - money you still own: refundable deposits, furniture & equipment
	 *  owner - owner's capital in / drawings out
	 */
	public static function categories() {
		return apply_filters( 'nurax_ledger_categories', array(
			'stock'      => array( 'Stock bought (wigs, hair, products)', 'stock', 'Goes into stock. It becomes a cost only when the wig is sold, using its buying price.' ),
			'freight'    => array( 'Import, freight & customs', 'cogs', 'Shipping in, clearing, duty - only if NOT already in the buying price.' ),
			'packaging'  => array( 'Packaging & free accessories', 'cogs', 'Boxes, bags, wig caps given free with sales.' ),
			'rent'       => array( 'Rent', 'opex', 'Monthly shop rent.' ),
			'salaries'   => array( 'Salaries & wages', 'opex', 'Staff pay, stylists, casuals.' ),
			'utilities'  => array( 'Electricity, water & internet', 'opex', 'KPLC tokens, water, Wi-Fi, airtime.' ),
			'marketing'  => array( 'Marketing & advertising', 'opex', 'Meta/Google ads, influencers, printing.' ),
			'delivery'   => array( 'Delivery & transport', 'opex', 'Riders, matatu/bus parcels, fuel.' ),
			'fees'       => array( 'M-Pesa, bank & card charges', 'opex', 'Transaction and gateway fees.' ),
			'software'   => array( 'Website, software & subscriptions', 'opex', 'Hosting, domain, plugins, apps.' ),
			'repairs'    => array( 'Repairs & maintenance', 'opex', 'Fixes in the shop.' ),
			'supplies'   => array( 'Shop supplies & cleaning', 'opex', 'Stationery, cleaning, tea, small items.' ),
			'insurance'  => array( 'Insurance', 'opex', 'Shop or stock insurance.' ),
			'tax'        => array( 'Taxes & government charges', 'opex', 'Turnover tax, county levies (not your own drawings).' ),
			'other'      => array( 'Other expense', 'opex', 'Anything that does not fit above.' ),
			'renovation' => array( 'Shop renovation & fit-out', 'setup', 'Painting, shelving, lighting, signage, branding.' ),
			'legal'      => array( 'Legal, lease & registration fees', 'setup', 'Lease agreement, business registration.' ),
			'licences'   => array( 'Licences & permits', 'setup', 'County single business permit, fire, health.' ),
			'income'     => array( 'Other income', 'income', 'Cash/M-Pesa income not rung up at the till (e.g. a service).' ),
			'prepaid'    => array( 'Rent paid in advance (non-refundable)', 'prepaid', 'Months of rent paid ahead, e.g. a 2-month advance you later sit on. Becomes rent in the months it covers.' ),
			'deposit'    => array( 'Deposits paid (refundable)', 'asset', 'Only money you will get back (e.g. KPLC/water deposit) - not a cost.' ),
			'equipment'  => array( 'Furniture & equipment', 'asset', 'Chairs, mirrors, wig heads, POS phone, steamers - kept for years.' ),
			'float'      => array( 'Staff float given (money sent to staff to spend)', 'float', 'Money sent to staff to spend for the shop. Record what they spend with payment method Staff float and the same payee. Not a cost.' ),
			'float_back' => array( 'Staff float returned to the shop', 'float', 'Unspent float money a staff member sends back.' ),
			// 1.141.0: shop cash paid into the till or bank - money moving between the shop's own accounts.
			'cash_deposit' => array( 'Cash deposited to the till', 'transfer', 'Shop cash paid into the M-Pesa till (Paid by: M-Pesa) or the bank (Paid by: Bank transfer). Moves money from cash on hand - not income, not a cost.' ),
			// 1.145.2: Paystack paying website money out to the till; and correcting a sale booked to the till that was really paid elsewhere.
			'paystack_payout' => array( 'Paystack payout to the till', 'transfer', 'Paystack sends website (card / online M-Pesa) money to the till. Moves money from Paystack to the till - not income, not a cost.' ),
			'till_correction' => array( 'Correction: sale money not received in the till', 'transfer', 'A sale was booked to the till but (part of) the money went elsewhere. Paid by = where it really went (Cash, Shop M-Pesa number, Owner\'s own money). Not income, not a cost.' ),
			// 1.142.0: money that belongs to someone else passing through the till (client overpayments, a makeup artist's fee).
			'held_in'    => array( 'Money received for someone else (not ours)', 'held', 'Money paid into the till or bank that belongs to someone else, e.g. a makeup artist\'s fee or a client\'s overpayment. Not income. Record it going out with "Money passed on or refunded (not ours)".' ),
			'held_out'   => array( 'Money passed on or refunded (not ours)', 'held', 'Paying out money that was never the shop\'s: change returned to a client who overpaid, a fee passed on to a makeup artist. Not a cost.' ),
			'capital'    => array( 'Owner capital in', 'owner', 'Money the owner puts into the business.' ),
			'drawings'   => array( 'Owner drawings out', 'owner', 'Money the owner takes out for personal use.' ),
		) );
	}

	public static function groups() {
		return array(
			'stock'  => 'Stock bought (inventory - not in profit)',
			'cogs'   => 'Cost of sales (extras)',
			'opex'   => 'Operating expenses',
			'setup'  => 'One-off setup costs',
			'income' => 'Other income',
			'prepaid' => 'Paid in advance (becomes a cost month by month)',
			'asset'  => 'Assets & refundable deposits (not in profit)',
			'owner'  => 'Owner capital & drawings (not in profit)',
			'float'  => 'Staff float (not in profit)',
			'transfer' => 'Money moved between the shop\'s own accounts (not in profit)',
			'held'     => 'Money held for others - passed on or refunded (not in profit)',
		);
	}

	public static function methods() {
		return array( 'mpesa' => 'M-Pesa', 'shopnum' => 'Shop M-Pesa number', 'cash' => 'Cash', 'bank' => 'Bank transfer', 'card' => 'Card', 'owner' => 'Owner\'s own money', 'other' => 'Other', 'float' => 'Staff float (money already given)' ); // 1.145.2: shopnum, owner.
	}

	public static function group_of( $cat ) {
		$c = self::categories();
		return isset( $c[ $cat ] ) ? $c[ $cat ][1] : 'opex';
	}

	/* ------------------------------------------------------------ periods */

	/**
	 * 1.100.0: comparative period. A whole calendar month compares with the previous
	 * month, a quarter with the previous quarter, a year with the previous year;
	 * any other range with the same number of days immediately before it.
	 */
	public static function prior_period( $from, $to ) {
		$f = strtotime( $from );
		$t = strtotime( $to );
		if ( '2000-01-01' === $from ) {
			return array( '1999-01-01', '1999-12-31', 'Prior period' );
		}
		$whole_months = ( '01' === gmdate( 'd', $f ) && gmdate( 'Y-m-t', $t ) === $to );
		if ( $whole_months ) {
			$months = ( (int) gmdate( 'Y', $t ) - (int) gmdate( 'Y', $f ) ) * 12 + (int) gmdate( 'n', $t ) - (int) gmdate( 'n', $f ) + 1;
			$pf     = gmdate( 'Y-m-01', gmmktime( 0, 0, 0, (int) gmdate( 'n', $f ) - $months, 1, (int) gmdate( 'Y', $f ) ) );
			$pt     = gmdate( 'Y-m-t', gmmktime( 0, 0, 0, (int) gmdate( 'n', $f ) - 1, 1, (int) gmdate( 'Y', $f ) ) );
			$label  = 1 === $months ? gmdate( 'F Y', strtotime( $pf ) ) : ( 12 === $months ? 'Year ' . gmdate( 'Y', strtotime( $pf ) ) : gmdate( 'M Y', strtotime( $pf ) ) . ' - ' . gmdate( 'M Y', strtotime( $pt ) ) );
			return array( $pf, $pt, $label );
		}
		$days = (int) round( ( $t - $f ) / DAY_IN_SECONDS ) + 1;
		$pt   = gmdate( 'Y-m-d', $f - DAY_IN_SECONDS );
		$pf   = gmdate( 'Y-m-d', $f - $days * DAY_IN_SECONDS );
		return array( $pf, $pt, gmdate( 'j M', strtotime( $pf ) ) . ' - ' . gmdate( 'j M Y', strtotime( $pt ) ) );
	}

	/** [ from, to, label ] for a preset or custom range (Y-m-d, inclusive). */
	public static function period( $p, $from = '', $to = '' ) {
		$ts = current_time( 'timestamp' );
		$y  = (int) gmdate( 'Y', $ts );
		$m  = (int) gmdate( 'n', $ts );
		switch ( $p ) {
			case 'last_month':
				$f = gmdate( 'Y-m-01', gmmktime( 0, 0, 0, $m - 1, 1, $y ) );
				return array( $f, gmdate( 'Y-m-t', strtotime( $f ) ), gmdate( 'F Y', strtotime( $f ) ) );
			case 'quarter':
				$q = (int) ceil( $m / 3 );
				$f = gmdate( 'Y-m-d', gmmktime( 0, 0, 0, ( $q - 1 ) * 3 + 1, 1, $y ) );
				return array( $f, gmdate( 'Y-m-t', gmmktime( 0, 0, 0, $q * 3, 1, $y ) ), 'Q' . $q . ' ' . $y );
			case 'year':
				return array( $y . '-01-01', $y . '-12-31', (string) $y );
			case 'all':
				return array( '2000-01-01', '2099-12-31', 'All time' );
			case 'custom':
				$f = NURAX_Desk::valid_date( $from );
				$t = NURAX_Desk::valid_date( $to );
				if ( $f && $t && $f <= $t ) {
					return array( $f, $t, date_i18n( 'j M Y', strtotime( $f ) ) . ' - ' . date_i18n( 'j M Y', strtotime( $t ) ) );
				}
				// fall through to this month
			default:
				return array( gmdate( 'Y-m-01', $ts ), gmdate( 'Y-m-t', $ts ), gmdate( 'F Y', $ts ) );
		}
	}

	/* ------------------------------------------------------------ data */

	public static function entries( $from, $to, $cat = '', $q = '' ) {
		global $wpdb;
		$t   = self::table();
		$sql = "SELECT * FROM {$t} WHERE deleted = 0 AND entry_date BETWEEN %s AND %s";
		$a   = array( $from, $to );
		if ( $cat ) {
			if ( isset( self::groups()[ $cat ] ) ) {
				$keys = array_keys( array_filter( self::categories(), function ( $c ) use ( $cat ) {
					return $c[1] === $cat;
				} ) );
				$sql .= ' AND category IN (' . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ')';
				$a    = array_merge( $a, $keys );
			} else {
				$sql .= ' AND category = %s';
				$a[]  = $cat;
			}
		}
		if ( '' !== $q ) {
			$like = '%' . $wpdb->esc_like( $q ) . '%';
			$sql .= ' AND ( description LIKE %s OR payee LIKE %s OR ref LIKE %s OR note LIKE %s OR txn LIKE %s )';
			array_push( $a, $like, $like, $like, $like, $like );
		}
		$sql .= ' ORDER BY entry_date DESC, id DESC';
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $a ) ); // phpcs:ignore WordPress.DB
	}

	public static function bust() {
		global $wpdb;
		// 1.107.0: with a persistent object cache (LiteSpeed / Redis) transients are not in the options
		// table, so deleting rows there left old figures on screen. Bump a generation number instead -
		// every cache key includes it, so all cached figures are dropped at once.
		update_option( 'nurax_acc_gen', (int) get_option( 'nurax_acc_gen', 0 ) + 1, false );
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_nurax\\_acc\\_%' OR option_name LIKE '\\_transient\\_timeout\\_nurax\\_acc\\_%'" ); // phpcs:ignore WordPress.DB
	}

	/* ------------------------------------------------------------ buying price (1.84.0) */

	public static function can_see_cost() {
		return current_user_can( self::cap() ) || ( class_exists( 'NURAX_Staff' ) && current_user_can( NURAX_Desk::CAP ) && NURAX_Staff::can( 'see_totals' ) );
	}

	public static function cost_field() {
		if ( ! self::can_see_cost() ) {
			return;
		}
		woocommerce_wp_text_input( array(
			'id'          => '_nura_cost',
			'label'       => 'Buying price (KSh)',
			'data_type'   => 'price',
			'desc_tip'    => true,
			'description' => 'What one unit cost you, including transport to the shop. Private - customers never see it. Used for profit in NURA Desk > Accounts. For colours/variations, set it on each variation.',
		) );
	}

	public static function cost_save( $product ) {
		if ( self::can_see_cost() && isset( $_POST['_nura_cost'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$v = wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['_nura_cost'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
			'' === $v ? $product->delete_meta_data( '_nura_cost' ) : $product->update_meta_data( '_nura_cost', $v );
		}
	}

	public static function cost_field_var( $loop, $data, $variation ) {
		if ( ! self::can_see_cost() ) {
			return;
		}
		woocommerce_wp_text_input( array(
			'id'            => '_nura_cost' . $loop,
			'name'          => '_nura_cost[' . $loop . ']',
			'value'         => get_post_meta( $variation->ID, '_nura_cost', true ),
			'label'         => 'Buying price (KSh)',
			'data_type'     => 'price',
			'wrapper_class' => 'form-row form-row-full',
			'desc_tip'      => true,
			'description'   => 'Private. Leave empty to use the main product\'s buying price.',
		) );
	}

	public static function cost_save_var( $variation_id, $i ) {
		if ( self::can_see_cost() && isset( $_POST['_nura_cost'][ $i ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$v = wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['_nura_cost'][ $i ] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
			'' === $v ? delete_post_meta( $variation_id, '_nura_cost' ) : update_post_meta( $variation_id, '_nura_cost', $v );
		}
	}

	/** Current buying price for a product/variation (variation first, then the main product). */
	public static function current_cost( $product_id, $variation_id = 0 ) {
		foreach ( array( (int) $variation_id, (int) $product_id ) as $id ) {
			if ( $id ) {
				$v = get_post_meta( $id, '_nura_cost', true );
				if ( '' !== $v && is_numeric( $v ) && (float) $v > 0 ) {
					return (float) $v;
				}
			}
		}
		return null;
	}

	/** Save the buying price on the order line at the moment of sale, so later price edits never change past profit. */
	public static function snapshot_cost( $item_id, $item, $order_id ) {
		if ( ! $item instanceof WC_Order_Item_Product || '' !== (string) wc_get_order_item_meta( $item_id, '_nura_cost', true ) ) {
			return;
		}
		$c = self::current_cost( $item->get_product_id(), $item->get_variation_id() );
		if ( null !== $c ) {
			wc_update_order_item_meta( $item_id, '_nura_cost', $c );
		}
	}

	/** WooCommerce sales (website + Point of sale) paid in the period, plus cost of each item sold. */
	/**
	 * 1.106.0: is a WooCommerce order a sale? Only money actually received counts (IFRS 15: revenue
	 * when the goods are handed over and paid). The owner can mark any order on the Profit & Loss tab:
	 *  paid    - sold and paid (counted)
	 *  pending - ordered but not paid yet, e.g. WhatsApp / cash-on-delivery customer who has not paid
	 *  test    - a test order by the owner (never counted)
	 * Without a mark: Completed = paid; Processing paid online = paid; Processing cash on delivery,
	 * Pending payment and On hold = pending.
	 */
	public static function sale_state( $o ) {
		$set = (string) $o->get_meta( '_nura_sale', true );
		if ( in_array( $set, array( 'paid', 'pending', 'test' ), true ) ) {
			return $set;
		}
		$st = $o->get_status();
		if ( 'completed' === $st ) {
			return 'paid';
		}
		if ( 'processing' === $st && 'cod' !== $o->get_payment_method() && $o->get_date_paid() ) {
			return 'paid';
		}
		return 'pending';
	}

	public static function h_sale() {
		self::guard( 'nurax_acc_sale' );
		$id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$to = isset( $_POST['to'] ) ? sanitize_key( wp_unslash( $_POST['to'] ) ) : '';
		$o  = $id && function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
		$lb = array( 'paid' => 'Sold - paid', 'pending' => 'Not paid yet (pending)', 'test' => 'Test order (not a sale)', 'auto' => 'Automatic (from order status)' );
		if ( $o && isset( $lb[ $to ] ) ) {
			$extra = '';
			if ( 'paid' === $to ) {
				// 1.112.0: record how and when the money came in, so the sale posts to the right cash account and date in the Book of Accounts.
				$meth = isset( $_POST['method'] ) ? sanitize_key( wp_unslash( $_POST['method'] ) ) : 'mpesa';
				$meth = isset( self::methods()[ $meth ] ) ? $meth : 'mpesa';
				$ref  = isset( $_POST['ref'] ) ? mb_substr( strtoupper( preg_replace( '/[^A-Za-z0-9\- ]/', '', sanitize_text_field( wp_unslash( $_POST['ref'] ) ) ) ), 0, 40 ) : '';
				$on   = isset( $_POST['paid_on'] ) ? NURAX_Desk::valid_date( sanitize_text_field( wp_unslash( $_POST['paid_on'] ) ) ) : '';
				$on   = $on ? $on : current_time( 'Y-m-d' );
				if ( '' !== $ref && method_exists( 'NURAX_Desk', 'ref_used' ) ) {
					$used = NURAX_Desk::ref_used( $ref, $o->get_id() );
					if ( '' !== $used ) {
						if ( class_exists( 'NURAX_Staff' ) && method_exists( 'NURAX_Staff', 'log' ) ) {
							NURAX_Staff::log( 'blocked', 'Blocked: payment code ' . $ref . ' already used on ' . $used . ' (order #' . $o->get_order_number() . ' not marked as sold)', array( 'level' => 'warn' ) );
						}
						self::back( array( 'nd_msg' => 'refused', 'tab' => 'overview', 'nd_err' => 'Payment code ' . $ref . ' is already used on ' . $used . '. Check the code with the customer.' ) );
					}
				}
				$o->update_meta_data( '_nura_paid_method', $meth );
				$o->update_meta_data( '_nura_paid_ref', $ref );
				$o->update_meta_data( '_nura_paid_on', $on );
				if ( '' !== $ref && ! $o->get_transaction_id() ) {
					$o->set_transaction_id( $ref );
				}
				if ( ! $o->get_date_paid() ) {
					$o->set_date_paid( strtotime( $on . ' 12:00:00' ) );
				}
				$extra = ' (' . self::methods()[ $meth ] . ( $ref ? ' ' . $ref : '' ) . ', paid ' . $on . ')';
			} else {
				$o->delete_meta_data( '_nura_paid_method' );
				$o->delete_meta_data( '_nura_paid_ref' );
				$o->delete_meta_data( '_nura_paid_on' );
			}
			if ( 'auto' === $to ) {
				$o->delete_meta_data( '_nura_sale' );
			} else {
				$o->update_meta_data( '_nura_sale', $to );
			}
			$o->save();
			$u = wp_get_current_user();
			$o->add_order_note( 'Accounts: marked as ' . $lb[ $to ] . $extra . ' by ' . ( $u && $u->ID ? $u->display_name : 'owner' ) . '.' );
			self::bust();
			if ( class_exists( 'NURAX_Staff' ) && method_exists( 'NURAX_Staff', 'log' ) ) {
				NURAX_Staff::log( 'accounts', 'Order #' . $o->get_order_number() . ' marked as ' . $lb[ $to ] . $extra );
			}
		}
		self::back( array( 'nd_msg' => 'saved', 'tab' => 'overview' ) );
	}

	/** Orders of the period with their sale state and one-click marks (Profit & Loss tab). */
	private static function render_orders( $r, $keep ) {
		$s    = $r['sales'];
		$hid  = '';
		foreach ( array_merge( $keep, array( 'tab' => 'overview' ) ) as $k => $v ) {
			$hid .= '<input type="hidden" name="_' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		$wa_n = 0;
		$wa_v = 0.0;
		if ( class_exists( 'NURAX_Desk_Orders' ) ) {
			$q = get_posts( array( 'post_type' => NURAX_Desk_Orders::CPT, 'post_status' => 'private', 'numberposts' => 500, 'fields' => 'ids' ) );
			foreach ( $q as $pid ) {
				if ( ! in_array( NURAX_Desk_Orders::status( $pid ), array( 'cancelled', 'test' ), true ) && ! NURAX_Desk_Orders::is_paid( $pid ) ) {
					$d = NURAX_Desk_Orders::data( $pid );
					$wa_n++;
					$wa_v += (float) $d['total'];
				}
			}
		}
		echo '<section class="nd-card na-orders"><header class="nd-card__h"><h2>Orders: sold or not paid yet</h2></header>';
		if ( isset( $_GET['nd_err'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="na-alert">' . esc_html( sanitize_text_field( wp_unslash( $_GET['nd_err'] ) ) ) . '</div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		echo '<p class="na-muted">Only paid orders count as sales. Mark each order: <strong>Sold</strong> when the money is received, <strong>Not paid</strong> while you wait (e.g. a WhatsApp or cash-on-delivery customer), <strong>Test</strong> for your own test orders.</p>';
		if ( ! $s['list'] ) {
			echo '<p class="nd-empty">No website or till orders in this period.</p>';
		} else {
			$tag = array( 'paid' => array( 'completed', 'Sold - counted' ), 'pending' => array( 'request', 'Not paid - not counted' ), 'test' => array( 'muted', 'Test - not counted' ) );
			echo '<div class="nd-table-wrap"><table class="nd-table na-tbl"><thead><tr><th>Order</th><th>Customer</th><th>Payment</th><th class="na-r">Total</th><th>In the accounts</th><th></th></tr></thead><tbody>';
			foreach ( $s['list'] as $o ) {
				echo '<tr><td class="na-nowrap"><a href="' . esc_url( admin_url( 'post.php?post=' . (int) $o['id'] . '&action=edit' ) ) . '">#' . esc_html( $o['no'] ) . '</a><small>' . esc_html( $o['date'] ? date_i18n( 'j M Y', strtotime( $o['date'] ) ) : '' ) . ' - ' . esc_html( function_exists( 'wc_get_order_status_name' ) ? wc_get_order_status_name( $o['status'] ) : $o['status'] ) . '</small></td>';
				echo '<td>' . esc_html( $o['name'] ) . '</td><td>' . esc_html( $o['method'] ) . '</td><td class="na-r">' . esc_html( NURAX_Desk::money( $o['total'] ) ) . '</td>';
				echo '<td>' . NURAX_Desk::badge( $tag[ $o['state'] ][0], $tag[ $o['state'] ][1] ) . ( $o['set'] ? '' : '<small class="na-muted">automatic</small>' ) . '</td><td class="na-acts">'; // phpcs:ignore WordPress.Security.EscapeOutput
				foreach ( array( 'paid' => 'Sold', 'pending' => 'Not paid', 'test' => 'Test' ) as $to => $lab ) {
					if ( $to === $o['state'] ) {
						continue;
					}
					if ( 'paid' === $to ) {
						// 1.112.0: Sold asks how and when the customer paid (posts to the right cash account in the Book of Accounts).
						echo '<details class="na-paid"><summary class="nd-btn nd-btn--primary nd-btn--sm">Sold - record payment</summary><form method="post" class="na-paid__f" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
						wp_nonce_field( 'nurax_acc_sale' );
						echo '<input type="hidden" name="action" value="nurax_acc_sale"><input type="hidden" name="order_id" value="' . (int) $o['id'] . '"><input type="hidden" name="to" value="paid">' . $hid; // phpcs:ignore WordPress.Security.EscapeOutput
						echo '<label>Paid by <select name="method">';
						foreach ( self::methods() as $mk => $ml ) {
							echo '<option value="' . esc_attr( $mk ) . '">' . esc_html( $ml ) . '</option>';
						}
						echo '</select></label><label>M-Pesa / bank code <input type="text" name="ref" maxlength="40" placeholder="e.g. SKL4ABC123" autocomplete="off"></label><label>Date paid <input type="date" name="paid_on" value="' . esc_attr( current_time( 'Y-m-d' ) ) . '" max="' . esc_attr( current_time( 'Y-m-d' ) ) . '"></label><button class="nd-btn nd-btn--primary nd-btn--sm">Save as sold</button></form></details>';
						continue;
					}
					echo '<form method="post" class="nd-inline" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
					wp_nonce_field( 'nurax_acc_sale' );
					echo '<input type="hidden" name="action" value="nurax_acc_sale"><input type="hidden" name="order_id" value="' . (int) $o['id'] . '"><input type="hidden" name="to" value="' . esc_attr( $to ) . '">' . $hid . '<button class="nd-btn nd-btn--ghost nd-btn--sm">' . esc_html( $lab ) . '</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput
				}
				echo '</td></tr>';
			}
			echo '</tbody></table></div>';
			echo '<p class="na-muted">' . esc_html( 'Not paid yet: ' . (int) $s['awaiting_n'] . ' order(s), ' . NURAX_Desk::money( $s['awaiting'] ) . ' (not in sales).' . ( $s['tests'] ? ' Test orders: ' . (int) $s['tests'] . '.' : '' ) ) . '</p>';
		}
		if ( $wa_n ) {
			echo '<p class="na-muted">WhatsApp orders not paid yet: ' . (int) $wa_n . ' (' . esc_html( NURAX_Desk::money( $wa_v ) ) . ') - never counted as sales. <a href="' . esc_url( NURAX_Desk::url( NURAX_Desk::P_ORDERS, array() ) ) . '">Open WhatsApp orders</a> to mark them paid, cancelled or Test.</p>';
		}
		echo '</section>';
	}

	/**
	 * 1.143.0: buying cost of sourced items that are not catalogue product lines - custom (fee) lines the
	 * till marked "sourced", and Sourcing rows for this sale that no order line carries (for example a
	 * sourced wig recorded on NURA Desk > Sourcing after the sale). Each: name, qty, rev, cost.
	 */
	public static function extra_sourced( $o ) {
		$out    = array();
		$linked = false;
		foreach ( $o->get_items( 'line_item' ) as $it ) {
			$sv = $it->get_meta( '_nura_sourced', true );
			if ( is_array( $sv ) && ! empty( $sv['cost'] ) ) {
				$linked = true;
			}
		}
		foreach ( $o->get_items( 'fee' ) as $it ) {
			$sv = $it->get_meta( '_nura_sourced', true );
			if ( is_array( $sv ) && ! empty( $sv['cost'] ) ) {
				$q      = max( 1, (int) ( isset( $sv['qty'] ) ? $sv['qty'] : 1 ) );
				$out[]  = array( 'name' => $it->get_name(), 'qty' => $q, 'rev' => (float) $it->get_total(), 'cost' => (float) $sv['cost'] * $q );
				$linked = true;
			}
		}
		if ( ! $linked && class_exists( 'NURAX_Desk_Source' ) && NURAX_Desk_Source::ready() ) {
			global $wpdb;
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT item, qty, unit_cost, unit_price FROM ' . NURAX_Desk_Source::table() . ' WHERE order_id = %d', $o->get_id() ) ) as $r ) { // phpcs:ignore WordPress.DB
				$q     = max( 1, (int) $r->qty );
				$out[] = array( 'name' => (string) $r->item, 'qty' => $q, 'rev' => (float) $r->unit_price * $q, 'cost' => (float) $r->unit_cost * $q );
			}
		}
		return $out;
	}

	public static function sales( $from, $to ) {
		$key = 'nurax_acc_v4_' . md5( $from . $to . '|' . (int) get_option( 'nurax_acc_gen', 0 ) );
		$hit = get_transient( $key );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$out = array( 'online' => 0.0, 'pos' => 0.0, 'whatsapp' => 0.0, 'wa_orders' => 0, 'shipping' => 0.0, 'refunds' => 0.0, 'orders' => 0, 'cost' => 0.0, 'units' => 0, 'missing' => 0, 'missing_rev' => 0.0, 'products' => array(), 'list' => array(), 'awaiting' => 0.0, 'awaiting_n' => 0, 'tests' => 0, 'card_fees' => 0.0 );
		if ( function_exists( 'wc_get_orders' ) ) {
			$ids = wc_get_orders( array(
				'type'         => 'shop_order',
				'status'       => array( 'wc-processing', 'wc-completed', 'wc-pending', 'wc-on-hold' ),
				'date_created' => $from . '...' . $to . ' 23:59:59',
				'limit'        => -1,
				'return'       => 'ids',
			) );
			foreach ( (array) $ids as $id ) {
				$o = wc_get_order( $id );
				if ( ! $o ) {
					continue;
				}
				$state = self::sale_state( $o );
				$out['list'][] = array( 'id' => $o->get_id(), 'no' => $o->get_order_number(), 'date' => $o->get_date_created() ? $o->get_date_created()->date( 'Y-m-d' ) : '', 'name' => trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ), 'total' => (float) $o->get_total(), 'method' => $o->get_payment_method_title(), 'status' => $o->get_status(), 'state' => $state, 'set' => (string) $o->get_meta( '_nura_sale', true ) );
				if ( 'paid' !== $state ) {
					if ( 'test' === $state ) {
						$out['tests']++;
					} else {
						$out['awaiting']   += (float) $o->get_total();
						$out['awaiting_n']++;
					}
					continue; // 1.106.0: only paid orders are sales.
				}
				$net = (float) $o->get_total() - (float) $o->get_shipping_total() - (float) $o->get_shipping_tax();
				// 1.115.0: card processing fee charged to the customer is its own income line (4110).
				$cfee = class_exists( 'NURAX_Paystack_Split' ) ? NURAX_Paystack_Split::order_fee( $o ) : 0.0;
				$net -= $cfee;
				$out['card_fees'] += $cfee;
				if ( 'nura_pos' === $o->get_created_via() ) {
					$out['pos'] += $net;
				} else {
					$out['online'] += $net;
				}
				$out['shipping'] += (float) $o->get_shipping_total() + (float) $o->get_shipping_tax();
				$out['refunds']  += (float) $o->get_total_refunded();
				$out['orders']++;
				foreach ( $o->get_items( 'line_item' ) as $iid => $it ) {
					$qty = (int) $it->get_quantity() + (int) $o->get_qty_refunded_for_item( $iid ); // refunded qty is negative
					if ( $qty <= 0 ) {
						continue;
					}
					$rev = (float) $it->get_total() - (float) $o->get_total_refunded_for_item( $iid );
					$src = $it->get_meta( '_nura_sourced', true );
					$how = 'sold';
					if ( is_array( $src ) && ! empty( $src['cost'] ) ) {
						$unit = (float) $src['cost'];
						$how  = 'sourced';
					} elseif ( '' !== (string) $it->get_meta( '_nura_cost', true ) ) {
						$unit = (float) $it->get_meta( '_nura_cost', true );
					} else {
						$unit = self::current_cost( $it->get_product_id(), $it->get_variation_id() );
					}
					$pid = (int) $it->get_product_id();
					$k   = $pid ? $pid : 'x' . md5( $it->get_name() );
					if ( ! isset( $out['products'][ $k ] ) ) {
						$p = $pid ? wc_get_product( $pid ) : null;
						$out['products'][ $k ] = array( 'name' => $p ? $p->get_name() : $it->get_name(), 'id' => $pid, 'qty' => 0, 'rev' => 0.0, 'cost' => 0.0, 'missing' => 0, 'sourced' => 0 );
					}
					$row = &$out['products'][ $k ];
					$row['qty'] += $qty;
					$row['rev'] += $rev;
					$out['units'] += $qty;
					if ( null === $unit ) {
						$row['missing']      += $qty;
						$out['missing']      += $qty;
						$out['missing_rev']  += $rev;
					} else {
						$row['cost'] += $unit * $qty;
						$out['cost'] += $unit * $qty;
						if ( 'sourced' === $how ) {
							$row['sourced'] += $qty;
						}
					}
					unset( $row );
				}
				// 1.143.0: sourced custom lines and Sourcing rows carry their buying cost into profit.
				foreach ( self::extra_sourced( $o ) as $x ) {
					$k = 'src' . md5( $x['name'] );
					if ( ! isset( $out['products'][ $k ] ) ) {
						$out['products'][ $k ] = array( 'name' => $x['name'], 'id' => 0, 'qty' => 0, 'rev' => 0.0, 'cost' => 0.0, 'missing' => 0, 'sourced' => 0 );
					}
					$out['products'][ $k ]['qty']     += $x['qty'];
					$out['products'][ $k ]['rev']     += $x['rev'];
					$out['products'][ $k ]['cost']    += $x['cost'];
					$out['products'][ $k ]['sourced'] += $x['qty'];
					$out['units']                     += $x['qty'];
					$out['cost']                      += $x['cost'];
				}
			}
		}
		// 1.112.0: WhatsApp orders marked paid (and not billed through the till, which is already a website/till order).
		foreach ( self::wa_list( $to ) as $w ) {
			if ( ! $w['paid'] || $w['paid_on'] < $from || $w['paid_on'] > $to ) {
				continue;
			}
			$out['whatsapp'] += $w['total'];
			$out['wa_orders']++;
			$out['orders']++;
			foreach ( $w['items'] as $it ) {
				$k = $it['id'] ? (int) $it['id'] : 'x' . md5( $it['name'] );
				if ( ! isset( $out['products'][ $k ] ) ) {
					$out['products'][ $k ] = array( 'name' => $it['name'], 'id' => (int) $it['id'], 'qty' => 0, 'rev' => 0.0, 'cost' => 0.0, 'missing' => 0, 'sourced' => 0 );
				}
				$out['products'][ $k ]['qty'] += $it['qty'];
				$out['products'][ $k ]['rev'] += $it['line'];
				$out['units']                 += $it['qty'];
				if ( null === $it['unit'] ) {
					$out['products'][ $k ]['missing'] += $it['qty'];
					$out['missing']                   += $it['qty'];
					$out['missing_rev']               += $it['line'];
				} else {
					$out['products'][ $k ]['cost'] += $it['unit'] * $it['qty'];
					$out['cost']                   += $it['unit'] * $it['qty'];
				}
			}
		}
		uasort( $out['products'], function ( $a, $b ) {
			return $b['rev'] <=> $a['rev'];
		} );
		set_transient( $key, $out, 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	/**
	 * Rent paid in advance: how much is used up as rent inside [from, to], and the balance still
	 * to use at the end of the period. Months not yet set = nothing used (balance only).
	 */
	public static function cover_text( $e ) {
		$n = max( 1, (int) $e->cover_months );
		if ( empty( $e->cover_from ) || '0000-00-00' === $e->cover_from ) {
			return $n . ' month(s) of rent paid ahead - months not set yet (set them to count it as rent)';
		}
		$a = strtotime( $e->cover_from );
		$b = strtotime( '+' . ( $n - 1 ) . ' months', $a );
		return 'Counts as rent: ' . date_i18n( 'M Y', $a ) . ( $n > 1 ? ' - ' . date_i18n( 'M Y', $b ) : '' ) . ' (' . NURAX_Desk::money( (float) $e->amount / $n ) . ' a month)';
	}

	public static function advance( $from, $to ) {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT amount, entry_date, cover_from, cover_months FROM ' . self::table() . " WHERE deleted = 0 AND category = 'prepaid' AND entry_date <= %s", $to ) ); // phpcs:ignore WordPress.DB
		$used = 0.0;
		$bal  = 0.0;
		$unset = 0;
		$pf   = strtotime( $from );
		$pt   = strtotime( $to . ' 23:59:59' );
		foreach ( $rows as $e ) {
			$amt = (float) $e->amount;
			$n   = max( 1, (int) $e->cover_months );
			if ( empty( $e->cover_from ) || '0000-00-00' === $e->cover_from ) {
				$bal += $amt;
				$unset++;
				continue;
			}
			$per    = $amt / $n;
			$before = 0.0;
			for ( $k = 0; $k < $n; $k++ ) {
				$ms   = strtotime( '+' . $k . ' months', strtotime( gmdate( 'Y-m-01', strtotime( $e->cover_from ) ) ) );
				$me   = strtotime( gmdate( 'Y-m-t 23:59:59', $ms ) );
				$days = ( $me - $ms + 1 ) / 86400;
				$a    = max( $ms, $pf );
				$b    = min( $me, $pt );
				if ( $b > $a ) {
					$used += $per * ( ( $b - $a + 1 ) / 86400 ) / $days;
				}
				if ( $me <= $pt ) {
					$before += $per;
				} elseif ( $ms <= $pt ) {
					$before += $per * ( ( $pt - $ms + 1 ) / 86400 ) / $days;
				}
			}
			$bal += max( 0, $amt - $before );
		}
		return array( 'used' => round( $used, 2 ), 'balance' => round( $bal, 2 ), 'unset' => $unset );
	}

	/** Profit & Loss for a period. */
	public static function pnl( $from, $to ) {
		$s    = self::sales( $from, $to );
		$cats = self::categories();
		$by   = array();
		foreach ( self::entries( $from, $to ) as $e ) {
			$by[ $e->category ] = ( isset( $by[ $e->category ] ) ? $by[ $e->category ] : 0 ) + (float) $e->amount;
		}
		$sum = function ( $group ) use ( &$by, &$cats ) {
			$t = 0;
			foreach ( $by as $k => $v ) {
				if ( isset( $cats[ $k ] ) && $cats[ $k ][1] === $group ) {
					$t += $v;
				}
			}
			return $t;
		};
		// 1.86.0: rent paid in advance becomes rent in the months it covers (straight-line by day).
		$adv = self::advance( $from, $to );
		if ( $adv['used'] > 0 ) {
			$by['rent_advance'] = $adv['used'];
			$cats['rent_advance'] = array( 'Rent (from rent paid in advance)', 'opex', '' );
		}
		$r = array( 'sales' => $s, 'by' => $by, 'advance' => $adv );
		$r['other_income'] = $sum( 'income' );
		$r['revenue']      = $s['online'] + $s['pos'] + $s['whatsapp'] + $s['shipping'] + ( isset( $s['card_fees'] ) ? $s['card_fees'] : 0 ) + $r['other_income'] - $s['refunds'];
		$r['cogs_items']   = $s['cost'];
		$r['cogs_extra']   = $sum( 'cogs' );
		$r['cogs']         = $r['cogs_items'] + $r['cogs_extra'];
		$r['stock']        = $sum( 'stock' );
		$r['gross']        = $r['revenue'] - $r['cogs'];
		$r['opex']         = $sum( 'opex' );
		$r['setup']        = $sum( 'setup' );
		$r['operating']    = $r['gross'] - $r['opex'];
		$r['net']          = $r['operating'] - $r['setup'];
		$r['asset']        = $sum( 'asset' );
		$r['capital']      = isset( $by['capital'] ) ? $by['capital'] : 0;
		$r['drawings']     = isset( $by['drawings'] ) ? $by['drawings'] : 0;
		$r['prepaid_paid'] = $sum( 'prepaid' );
		$r['spent']        = $r['stock'] + $r['cogs_extra'] + ( $r['opex'] - ( isset( $by['rent_advance'] ) ? $by['rent_advance'] : 0 ) ) + $r['setup'] + $r['asset'] + $r['prepaid_paid'];
		return $r;
	}

	/* ------------------------------------------------------------ book of accounts (1.112.0) */

	/** Payment method key -> cash account code. */
	public static function cash_code( $m ) {
		$map = array( 'cash' => 1010, 'mpesa' => 1020, 'shopnum' => 1025, 'bank' => 1030, 'card' => 1040, 'other' => 1010, 'float' => 1250, 'owner' => 3000 ); // 1.145.2: shop number 1025, owner's own money = owner capital 3000.
		return isset( $map[ $m ] ) ? $map[ $m ] : 1020;
	}

	/** How a WooCommerce order was paid (owner's mark first, then the gateway). */
	public static function order_method( $o ) {
		$m = (string) $o->get_meta( '_nura_paid_method', true );
		if ( isset( self::methods()[ $m ] ) ) {
			return $m;
		}
		$g = (string) $o->get_payment_method();
		if ( 0 === strpos( $g, 'nura_pos_' ) ) {
			$k = substr( $g, 9 );
			return isset( self::methods()[ $k ] ) ? $k : 'mpesa';
		}
		if ( false !== strpos( $g, 'paystack' ) || false !== strpos( $g, 'card' ) || false !== strpos( $g, 'stripe' ) ) {
			return 'card';
		}
		if ( 'bacs' === $g ) {
			return 'bank';
		}
		if ( 'cod' === $g ) {
			return 'cash';
		}
		return 'mpesa';
	}

	/** Date the money came in for a paid order (Y-m-d). */
	public static function paid_on( $o ) {
		$d = (string) $o->get_meta( '_nura_paid_on', true );
		if ( NURAX_Desk::valid_date( $d ) ) {
			return $d;
		}
		if ( $o->get_date_paid() ) {
			return $o->get_date_paid()->date( 'Y-m-d' );
		}
		if ( $o->get_date_completed() ) {
			return $o->get_date_completed()->date( 'Y-m-d' );
		}
		return $o->get_date_created() ? $o->get_date_created()->date( 'Y-m-d' ) : current_time( 'Y-m-d' );
	}

	/**
	 * WhatsApp orders up to $to that were NOT billed through the till (a till bill is already a
	 * WooCommerce order, so it is never counted twice). Cancelled orders are left out.
	 */
	public static function wa_list( $to ) {
		static $cache = array();
		if ( isset( $cache[ $to ] ) ) {
			return $cache[ $to ];
		}
		$out = array();
		if ( ! class_exists( 'NURAX_Desk_Orders' ) ) {
			return $out;
		}
		$billed = array();
		if ( function_exists( 'wc_get_orders' ) ) {
			foreach ( (array) wc_get_orders( array( 'limit' => -1, 'return' => 'objects', 'meta_query' => array( array( 'key' => '_nura_wa_order', 'compare' => 'EXISTS' ) ) ) ) as $wo ) { // phpcs:ignore WordPress.DB.SlowDBQuery
				$billed[ (int) $wo->get_meta( '_nura_wa_order' ) ] = true;
			}
		}
		$ids = get_posts( array( 'post_type' => NURAX_Desk_Orders::CPT, 'post_status' => 'private', 'numberposts' => -1, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'ASC' ) );
		foreach ( $ids as $pid ) {
			if ( isset( $billed[ $pid ] ) || in_array( NURAX_Desk_Orders::status( $pid ), array( 'cancelled', 'test' ), true ) ) { // 1.113.3: test orders never count.
				continue;
			}
			$d       = NURAX_Desk_Orders::data( $pid );
			$ordered = get_the_date( 'Y-m-d', $pid );
			if ( $ordered > $to ) {
				continue;
			}
			$paid = NURAX_Desk_Orders::is_paid( $pid );
			$pat  = substr( (string) get_post_meta( $pid, '_nwo_paid_at', true ), 0, 10 );
			$pay  = strtolower( (string) $d['payment'] );
			$meth = false !== strpos( $pay, 'paystack' ) || false !== strpos( $pay, 'card' ) ? 'card' : ( false !== strpos( $pay, 'cash' ) ? 'cash' : ( false !== strpos( $pay, 'bank' ) ? 'bank' : 'mpesa' ) );
			$ref  = (string) get_post_meta( $pid, '_nwo_pay_ref', true );
			$items = array();
			foreach ( (array) $d['items'] as $it ) {
				$items[] = array(
					'id'   => isset( $it['id'] ) ? (int) $it['id'] : 0,
					'name' => isset( $it['name'] ) ? (string) $it['name'] : 'Item',
					'qty'  => isset( $it['qty'] ) ? max( 1, (int) $it['qty'] ) : 1,
					'line' => isset( $it['line'] ) ? (float) $it['line'] : 0.0,
					'unit' => ! empty( $it['id'] ) ? self::current_cost( (int) $it['id'] ) : null,
				);
			}
			$out[] = array(
				'id'      => $pid,
				'no'      => $d['ref'] ? $d['ref'] : 'WA-' . $pid,
				'ordered' => $ordered,
				'paid'    => $paid,
				'paid_on' => $paid ? ( NURAX_Desk::valid_date( $pat ) ? $pat : $ordered ) : '',
				'name'    => (string) $d['name'],
				'total'   => (float) $d['total'],
				'method'  => $meth,
				'ref'     => $ref ? $ref : (string) $d['mpesa_code'],
				'status'  => NURAX_Desk_Orders::statuses()[ NURAX_Desk_Orders::status( $pid ) ],
				'items'   => $items,
			);
		}
		$cache[ $to ] = $out;
		return $out;
	}

	/** Chart of accounts: code => [ name, class ]. Expense codes follow the categories. */
	public static function book_accounts() {
		$a = array(
			1010 => array( 'Cash on hand', 'asset' ),
			1020 => array( 'M-Pesa till', 'asset' ),
			1025 => array( 'Shop M-Pesa number', 'asset' ),
			1030 => array( 'Bank account', 'asset' ),
			1040 => array( 'Paystack (card and online M-Pesa)', 'asset' ),
			1100 => array( 'Inventory - wigs, hair and products', 'asset' ),
			1200 => array( 'Rent paid in advance', 'asset' ),
			1250 => array( 'Staff float (money held by staff)', 'asset' ),
			1300 => array( 'Refundable deposits', 'asset' ),
			1500 => array( 'Furniture and equipment (at cost)', 'asset' ),
			2000 => array( 'Amounts owed and customer deposits', 'liability' ),
			2150 => array( 'Money held for others (to pass on or refund)', 'liability' ),
			3000 => array( 'Owner capital', 'equity' ),
			3100 => array( 'Owner drawings', 'equity' ),
			4000 => array( 'Website sales', 'income' ),
			4010 => array( 'In-shop sales (till)', 'income' ),
			4020 => array( 'WhatsApp sales', 'income' ),
			4100 => array( 'Delivery charged to customers', 'income' ),
			4110 => array( 'Card processing fees charged to customers', 'income' ),
			4200 => array( 'Other operating income', 'income' ),
			4900 => array( 'Less: refunds and returns', 'contra' ),
			5000 => array( 'Cost of goods sold (buying price of items sold)', 'cos' ),
			6900 => array( 'Rent (released from rent paid in advance)', 'opex' ),
		);
		$map = array();
		$n   = array( 'cogs' => 5100, 'opex' => 6000, 'setup' => 7000 );
		foreach ( self::categories() as $k => $c ) {
			if ( isset( $n[ $c[1] ] ) ) {
				$code = $n[ $c[1] ];
				$n[ $c[1] ] += 10;
				$a[ $code ]  = array( $c[0], 'cogs' === $c[1] ? 'cos' : $c[1] );
				$map[ $k ]   = $code;
			}
		}
		ksort( $a );
		return array( $a, $map );
	}

	/** Everything the Book of Accounts workbook needs, from the start of the books to $to. */
	public static function book_data( $from, $to, $label, $pf, $pt, $plabel ) {
		list( $acc, $catcode ) = self::book_accounts();
		$cats    = self::categories();
		$methods = self::methods();
		$journal = array();
		$sales   = array();
		$unpaid  = array();
		$missing = 0;
		$seq     = 0;
		$post    = function ( $date, $ref, $src, $desc, $lines ) use ( &$journal, &$seq ) {
			foreach ( $lines as $l ) {
				if ( round( (float) $l[1], 2 ) == 0 && round( (float) $l[2], 2 ) == 0 ) { // phpcs:ignore Universal.Operators.StrictComparisons
					continue;
				}
				$journal[] = array( 'date' => $date, 'ref' => $ref, 'src' => $src, 'desc' => $desc, 'code' => (int) $l[0], 'dr' => round( (float) $l[1], 2 ), 'cr' => round( (float) $l[2], 2 ), 'cf' => isset( $l[3] ) && (int) $l[0] >= 1010 && (int) $l[0] <= 1040 ? $l[3] : '', 'seq' => $seq++ ); // 1.145.2: only real cash lines are cash flows (owner's money, staff float spending are not).
			}
		};
		$RC = 'Receipts from customers';

		/* Website and till orders. */
		if ( function_exists( 'wc_get_orders' ) ) {
			$ids = wc_get_orders( array(
				'type'         => 'shop_order',
				'status'       => array( 'wc-processing', 'wc-completed', 'wc-pending', 'wc-on-hold' ),
				'date_created' => '<=' . strtotime( $to . ' 23:59:59' ),
				'limit'        => -1,
				'return'       => 'ids',
			) );
			foreach ( (array) $ids as $id ) {
				$o = wc_get_order( $id );
				if ( ! $o ) {
					continue;
				}
				$state = self::sale_state( $o );
				$pos   = 'nura_pos' === $o->get_created_via();
				$no    = '#' . $o->get_order_number();
				$name  = trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() );
				if ( 'test' === $state ) {
					continue;
				}
				if ( 'paid' !== $state ) {
					$unpaid[] = array( 'date' => $o->get_date_created() ? $o->get_date_created()->date( 'Y-m-d' ) : $to, 'no' => $no, 'channel' => $pos ? 'In-shop till' : 'Website', 'name' => $name, 'status' => function_exists( 'wc_get_order_status_name' ) ? wc_get_order_status_name( $o->get_status() ) : $o->get_status(), 'total' => (float) $o->get_total() );
					continue;
				}
				$date = self::paid_on( $o );
				if ( $date > $to ) {
					continue;
				}
				$m     = self::order_method( $o );
				$cash  = self::cash_code( $m );
				$ship  = (float) $o->get_shipping_total() + (float) $o->get_shipping_tax();
				$total = (float) $o->get_total();
				$cfee  = class_exists( 'NURAX_Paystack_Split' ) ? NURAX_Paystack_Split::order_fee( $o ) : 0.0;
				$goods = $total - $ship - $cfee;
				$ref   = (string) ( $o->get_meta( '_nura_paid_ref' ) ? $o->get_meta( '_nura_paid_ref' ) : ( $o->get_meta( '_nura_pay_ref' ) ? $o->get_meta( '_nura_pay_ref' ) : $o->get_transaction_id() ) );
				$post( $date, $no, $pos ? 'Till sale' : 'Website order', 'Sale to ' . ( $name ? $name : 'customer' ) . ( $ref ? ' - ' . $ref : '' ), array(
					array( $cash, $total, 0, $RC ),
					array( $pos ? 4010 : 4000, 0, $goods ),
					array( 4100, 0, $ship ),
					array( 4110, 0, $cfee ),
				) );
				$refund = (float) $o->get_total_refunded();
				if ( $refund > 0 ) {
					$post( $date, $no, 'Refund', 'Refund on order ' . $no, array( array( 4900, $refund, 0 ), array( $cash, 0, $refund, 'Refunds paid to customers' ) ) );
				}
				$cost = 0.0;
				$miss = false;
				foreach ( $o->get_items( 'line_item' ) as $iid => $it ) {
					$qty = (int) $it->get_quantity() + (int) $o->get_qty_refunded_for_item( $iid );
					if ( $qty <= 0 ) {
						continue;
					}
					$src = $it->get_meta( '_nura_sourced', true );
					if ( is_array( $src ) && ! empty( $src['cost'] ) ) {
						$unit = (float) $src['cost'];
					} elseif ( '' !== (string) $it->get_meta( '_nura_cost', true ) ) {
						$unit = (float) $it->get_meta( '_nura_cost', true );
					} else {
						$unit = self::current_cost( $it->get_product_id(), $it->get_variation_id() );
					}
					if ( null === $unit ) {
						$miss = true;
						$missing += $qty;
					} else {
						$cost += $unit * $qty;
					}
				}
				foreach ( self::extra_sourced( $o ) as $x ) { // 1.143.0: sourced custom lines / Sourcing rows.
					$cost += $x['cost'];
				}
				$post( $date, $no, 'Cost of sale', 'Buying price of items sold on ' . $no, array( array( 5000, $cost, 0 ), array( 1100, 0, $cost ) ) );
				$itxt = array(); // 1.145.0: item names for the Monthly business report.
				foreach ( $o->get_items( array( 'line_item', 'fee' ) ) as $li ) {
					if ( 'Discount' !== $li->get_name() ) {
						$itxt[] = $li->get_name() . ( $li->get_quantity() > 1 ? ' x' . $li->get_quantity() : '' );
					}
				}
				$sales[] = array( 'date' => $date, 'no' => $no, 'channel' => $pos ? 'In-shop till' : 'Website', 'name' => $name, 'method' => $methods[ $m ], 'ref' => $ref, 'goods' => $goods, 'ship' => $ship, 'refund' => $refund, 'cost' => $miss && 0.0 === $cost ? null : $cost, 'items' => implode( ', ', $itxt ) );
			}
		}

		/* WhatsApp orders. */
		foreach ( self::wa_list( $to ) as $w ) {
			if ( ! $w['paid'] ) {
				$unpaid[] = array( 'date' => $w['ordered'], 'no' => $w['no'], 'channel' => 'WhatsApp', 'name' => $w['name'], 'status' => $w['status'], 'total' => $w['total'] );
				continue;
			}
			if ( $w['paid_on'] > $to ) {
				continue;
			}
			$post( $w['paid_on'], $w['no'], 'WhatsApp order', 'Sale to ' . ( $w['name'] ? $w['name'] : 'customer' ) . ( $w['ref'] ? ' - ' . $w['ref'] : '' ), array(
				array( self::cash_code( $w['method'] ), $w['total'], 0, $RC ),
				array( 4020, 0, $w['total'] ),
			) );
			$cost = 0.0;
			$miss = false;
			foreach ( $w['items'] as $it ) {
				if ( null === $it['unit'] ) {
					$miss = true;
					$missing += $it['qty'];
				} else {
					$cost += $it['unit'] * $it['qty'];
				}
			}
			$post( $w['paid_on'], $w['no'], 'Cost of sale', 'Buying price of items sold on ' . $w['no'], array( array( 5000, $cost, 0 ), array( 1100, 0, $cost ) ) );
			$sales[] = array( 'date' => $w['paid_on'], 'no' => $w['no'], 'channel' => 'WhatsApp', 'name' => $w['name'], 'method' => $methods[ $w['method'] ], 'ref' => $w['ref'], 'goods' => $w['total'], 'ship' => 0, 'refund' => 0, 'cost' => $miss && 0.0 === $cost ? null : $cost, 'items' => implode( ', ', array_map( function ( $x ) { return $x['name']; }, (array) $w['items'] ) ) );
		}

		/* Vouchers from Expenses & income. */
		$unset = 0;
		foreach ( array_reverse( self::entries( '2000-01-01', $to ) ) as $e ) {
			$amt  = (float) $e->amount;
			$cash = self::cash_code( $e->method );
			$ref  = $e->txn ? $e->txn : ( $e->ref ? $e->ref : 'E' . $e->id );
			$desc = trim( $e->description . ( $e->payee ? ' - ' . $e->payee : '' ) . ( $e->ref && $e->txn ? ' (' . $e->ref . ')' : '' ) );
			$desc = '' !== $desc ? $desc : ( isset( $cats[ $e->category ] ) ? $cats[ $e->category ][0] : $e->category );
			$g    = self::group_of( $e->category );
			$src  = 'Voucher';
			switch ( $g ) {
				case 'stock':
					$lines = array( array( 1100, $amt, 0 ), array( $cash, 0, $amt, 'Paid to suppliers for stock and cost of sales' ) );
					break;
				case 'cogs':
					$lines = array( array( $catcode[ $e->category ], $amt, 0 ), array( $cash, 0, $amt, 'Paid to suppliers for stock and cost of sales' ) );
					break;
				case 'setup':
					$lines = array( array( $catcode[ $e->category ], $amt, 0 ), array( $cash, 0, $amt, 'Set-up costs paid' ) );
					break;
				case 'income':
					$lines = array( array( $cash, $amt, 0, 'Other income received' ), array( 4200, 0, $amt ) );
					break;
				case 'prepaid':
					$lines = array( array( 1200, $amt, 0 ), array( $cash, 0, $amt, 'Rent paid in advance' ) );
					$n     = max( 1, (int) $e->cover_months );
					if ( empty( $e->cover_from ) || '0000-00-00' === $e->cover_from ) {
						$unset++;
					} else {
						for ( $k = 0; $k < $n; $k++ ) {
							$md = gmdate( 'Y-m-01', strtotime( '+' . $k . ' months', strtotime( gmdate( 'Y-m-01', strtotime( $e->cover_from ) ) ) ) );
							if ( $md <= $to ) {
								$post( $md, $ref, 'Prepayment', 'Rent for ' . gmdate( 'M Y', strtotime( $md ) ) . ' released from rent paid in advance', array( array( 6900, $amt / $n, 0 ), array( 1200, 0, $amt / $n ) ) );
							}
						}
					}
					break;
				case 'asset':
					$isdep = 'deposit' === $e->category;
					$lines = array( array( $isdep ? 1300 : 1500, $amt, 0 ), array( $cash, 0, $amt, $isdep ? 'Refundable deposits paid' : 'Furniture and equipment bought' ) );
					break;
				case 'float':
					$lines = 'float_back' === $e->category
						? array( array( $cash, $amt, 0, 'Staff float returned' ), array( 1250, 0, $amt ) )
						: array( array( 1250, $amt, 0 ), array( $cash, 0, $amt, 'Staff float given' ) );
					break;
				case 'transfer':
					// 1.141.0: cash deposited to the till/bank: into the account it was paid into, out of cash on hand. Not a cash-flow line (both sides are cash).
					if ( 'paystack_payout' === $e->category ) { // 1.145.2
						$lines = array( array( 1020, $amt, 0 ), array( 1040, 0, $amt ) );
					} elseif ( 'till_correction' === $e->category ) { // 1.145.2: into where the money really went, out of the till.
						$where = 1020 === $cash ? 1010 : $cash;
						$lines = array( array( $where, $amt, 0 ), array( 1020, 0, $amt, 3000 === $where ? 'Owner drawings' : '' ) );
					} else {
						$lines = array( array( 1010 === $cash ? 1020 : $cash, $amt, 0 ), array( 1010, 0, $amt ) );
					}
					break;
				case 'held':
					// 1.142.0: in = Dr cash, Cr 2150 Money held for others; out = Dr 2150, Cr cash. Never income or cost.
					$lines = 'held_in' === $e->category
						? array( array( $cash, $amt, 0, 'Money received for others' ), array( 2150, 0, $amt ) )
						: array( array( 2150, $amt, 0 ), array( $cash, 0, $amt, 'Money passed on to others' ) );
					break;
				case 'owner':
					$lines = 'capital' === $e->category
						? array( array( $cash, $amt, 0, 'Owner capital introduced' ), array( 3000, 0, $amt ) )
						: array( array( 3100, $amt, 0 ), array( $cash, 0, $amt, 'Owner drawings' ) );
					break;
				default:
					$code  = isset( $catcode[ $e->category ] ) ? $catcode[ $e->category ] : ( isset( $catcode['other'] ) ? $catcode['other'] : 6000 );
					$lines = array( array( $code, $amt, 0 ), array( $cash, 0, $amt, 'Operating expenses paid' ) );
			}
			$post( $e->entry_date, $ref, $src, $desc, $lines );
		}

		usort( $journal, function ( $a, $b ) {
			return array( $a['date'], $a['seq'] ) <=> array( $b['date'], $b['seq'] );
		} );
		usort( $sales, function ( $a, $b ) {
			return strcmp( $a['date'], $b['date'] );
		} );
		usort( $unpaid, function ( $a, $b ) {
			return strcmp( $a['date'], $b['date'] );
		} );
		$notes = array();
		$chk   = array();
		if ( $missing ) {
			$chk[] = $missing . ' item(s) sold have no buying price, so their cost is missing and profit looks higher than it is. Add buying prices on the products (NURA Desk > Accounts > Profit by product).';
		}
		if ( $unset ) {
			$chk[] = $unset . ' rent-paid-in-advance voucher(s) have no months set, so none of it has become rent yet. Open the voucher and set the months it covers.';
		}
		if ( $unpaid ) {
			$chk[] = count( $unpaid ) . ' order(s) are waiting for payment (see Unpaid orders). Mark each one Sold when paid, or Test / cancelled if it was not a real sale.';
		}
		$notes[] = array( '10. Records to check', $chk ? implode( "\n", $chk ) : 'Nothing to check - every record is complete.' );
		$biz = class_exists( 'NURAX_Desk_POS' ) ? NURAX_Desk_POS::biz() : array( 'name' => 'NURA Beauty', 'web' => 'nurabeauty.co.ke', 'phone' => '+254 714 994 898', 'email' => 'care@nurabeauty.co.ke', 'pin' => '', 'addr' => '' );
		return array(
			'biz'      => $biz,
			'accounts' => $acc,
			'journal'  => $journal,
			'sales'    => $sales,
			'unpaid'   => $unpaid,
			'notes'    => $notes,
			'from'     => '2000-01-01' === $from ? ( $journal ? $journal[0]['date'] : current_time( 'Y-m-d' ) ) : $from,
			'to'       => '2099-12-31' === $to ? current_time( 'Y-m-d' ) : $to,
			'pfrom'    => $pf,
			'pto'      => $pt,
			'label'    => $label,
			'plabel'   => $plabel,
		);
	}


	/* ------------------------------------------------------------ handlers */

	private static function guard( $nonce ) {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'Only the owner can manage the accounts.', 'nura-experience' ), 403 );
		}
		check_admin_referer( $nonce );
	}

	private static function back( $args ) {
		$keep = array();
		foreach ( array( 'p', 'from', 'to', 'cat', 'tab' ) as $k ) {
			if ( isset( $_POST[ '_' . $k ] ) && '' !== $_POST[ '_' . $k ] ) { // phpcs:ignore WordPress.Security.NonceVerification
				$keep[ $k ] = sanitize_text_field( wp_unslash( $_POST[ '_' . $k ] ) ); // phpcs:ignore WordPress.Security.NonceVerification
			}
		}
		wp_safe_redirect( NURAX_Desk::url( self::PAGE, array_merge( $keep, $args ) ) );
		exit;
	}

	/**
	 * 1.105.0: save a voucher - one payment (date, method, reference, payee, receipt) with one or
	 * more item lines. Editing re-opens the whole voucher: header changes (e.g. a corrected M-Pesa
	 * code) apply to every line; lines can be added, changed or removed. Controls:
	 *  - lines must add up to the receipt total when one is entered;
	 *  - a reference already used on another voucher is stopped (double-posting guard) unless the
	 *    owner confirms it really is a different payment;
	 *  - changing an amount, category or date, or removing an item, needs a reason;
	 *  - every change is written to the change history (old -> new, who, when, reason).
	 * When a save is stopped the typed form is kept (transient) so nothing has to be retyped.
	 */
	public static function h_save() {
		self::guard( 'nurax_acc_save' );
		global $wpdb;
		$t   = self::table();
		$cats = self::categories();
		$P   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput,WordPress.Security.NonceVerification
		$txn = isset( $P['txn'] ) ? strtoupper( sanitize_text_field( $P['txn'] ) ) : '';
		$txn = preg_match( '/^(PV|RV)-\d{4,}$/', $txn ) ? $txn : '';
		$date   = NURAX_Desk::valid_date( isset( $P['entry_date'] ) ? sanitize_text_field( $P['entry_date'] ) : '' );
		$method = isset( $P['method'] ) ? sanitize_key( $P['method'] ) : 'mpesa';
		$method = isset( self::methods()[ $method ] ) ? $method : 'other';
		$ref    = mb_substr( self::norm_ref( isset( $P['ref'] ) ? sanitize_text_field( $P['ref'] ) : '' ), 0, 60 );
		$payee  = mb_substr( isset( $P['payee'] ) ? sanitize_text_field( $P['payee'] ) : '', 0, 120 );
		$note   = mb_substr( isset( $P['note'] ) ? sanitize_text_field( $P['note'] ) : '', 0, 255 );
		$note_o = isset( $P['note_orig'] ) ? sanitize_text_field( $P['note_orig'] ) : '';
		$reason = mb_substr( isset( $P['reason'] ) ? sanitize_text_field( $P['reason'] ) : '', 0, 255 );
		$dup_ok = ! empty( $P['dup_ok'] );
		$rtotal = isset( $P['receipt_total'] ) ? trim( (string) preg_replace( '/[^0-9.]/', '', (string) $P['receipt_total'] ) ) : '';
		$cover_m = isset( $P['cover_months'] ) ? max( 1, min( 60, absint( $P['cover_months'] ) ) ) : 1;
		$cover_f = isset( $P['cover_from'] ) ? sanitize_text_field( $P['cover_from'] ) : '';
		$cover_f = preg_match( '/^\d{4}-\d{2}$/', $cover_f ) ? $cover_f . '-01' : null;

		$raw = isset( $P['lines'] ) && is_array( $P['lines'] ) ? $P['lines'] : array();
		if ( ! $raw && isset( $P['category'] ) ) { // older single-entry form.
			$raw = array( array( 'id' => isset( $P['id'] ) ? $P['id'] : 0, 'category' => $P['category'], 'description' => isset( $P['description'] ) ? $P['description'] : '', 'amount' => isset( $P['amount'] ) ? $P['amount'] : '' ) );
		}
		$lines = array();
		$bad   = false;
		foreach ( $raw as $l ) {
			if ( ! is_array( $l ) ) {
				continue;
			}
			$ln = array(
				'id'          => absint( isset( $l['id'] ) ? $l['id'] : 0 ),
				'category'    => sanitize_key( isset( $l['category'] ) ? $l['category'] : '' ),
				'description' => mb_substr( sanitize_text_field( isset( $l['description'] ) ? (string) $l['description'] : '' ), 0, 190 ),
				'amount'      => round( (float) preg_replace( '/[^0-9.]/', '', isset( $l['amount'] ) ? (string) $l['amount'] : '' ), 2 ),
			);
			if ( ! $ln['id'] && '' === $ln['description'] && $ln['amount'] <= 0 ) {
				continue; // empty spare row.
			}
			if ( ! isset( $cats[ $ln['category'] ] ) || '' === $ln['description'] || $ln['amount'] <= 0 ) {
				$bad = true;
			}
			$lines[] = $ln;
		}
		$draft = array( 'txn' => $txn, 'entry_date' => $date ? $date : ( isset( $P['entry_date'] ) ? sanitize_text_field( $P['entry_date'] ) : '' ), 'method' => $method, 'ref' => $ref, 'payee' => $payee, 'note' => $note, 'note_orig' => $note_o, 'reason' => $reason, 'receipt_total' => $rtotal, 'cover_from' => $cover_f ? substr( $cover_f, 0, 7 ) : '', 'cover_months' => $cover_m, 'lines' => $lines );
		$fail  = function ( $msg, $extra = array() ) use ( $draft, $txn ) {
			set_transient( 'nurax_acc_draft_' . get_current_user_id(), $draft, HOUR_IN_SECONDS );
			self::back( array_merge( array( 'nd_msg' => $msg, 'tab' => 'entries', 'edit' => $txn ? strtolower( $txn ) : 'new', 'draft' => 1 ), $extra ) );
		};
		if ( ! $date || ! $lines || $bad ) {
			$fail( 'acc_invalid' );
		}
		$total = 0;
		foreach ( $lines as $ln ) {
			$total += $ln['amount'];
		}
		if ( '' !== $rtotal && abs( $total - (float) $rtotal ) > 0.005 ) {
			$fail( 'acc_total' );
		}
		$old = array();
		if ( $txn ) {
			foreach ( self::voucher( $txn ) as $o ) {
				$old[ (int) $o->id ] = $o;
			}
		}
		if ( '' !== $ref && ! $dup_ok ) {
			$other = $wpdb->get_var( $wpdb->prepare( "SELECT txn FROM {$t} WHERE deleted = 0 AND UPPER(REPLACE(ref, ' ', '')) = %s AND txn <> %s ORDER BY entry_date DESC, id DESC LIMIT 1", $ref, $txn ) ); // phpcs:ignore WordPress.DB
			if ( $other ) {
				$fail( 'acc_dupref', array( 'dup' => strtolower( $other ) ) );
			}
		}
		// A reason is needed when a posted figure changes or an item is removed.
		if ( $old && '' === $reason ) {
			$first    = reset( $old );
			$material = $first->entry_date !== $date;
			$kept     = array();
			foreach ( $lines as $ln ) {
				if ( isset( $old[ $ln['id'] ] ) ) {
					$kept[ $ln['id'] ] = true;
					$o = $old[ $ln['id'] ];
					if ( $o->category !== $ln['category'] || abs( (float) $o->amount - $ln['amount'] ) > 0.005 ) {
						$material = true;
					}
				}
			}
			if ( count( $kept ) < count( $old ) ) {
				$material = true;
			}
			if ( $material ) {
				$fail( 'acc_reason' );
			}
		}
		$receipt_id = 0;
		if ( ! empty( $_FILES['receipt']['name'] ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$type = wp_check_filetype( sanitize_file_name( wp_unslash( $_FILES['receipt']['name'] ) ) );
			if ( in_array( $type['ext'], array( 'jpg', 'jpeg', 'png', 'webp', 'pdf', 'heic' ), true ) ) {
				$att = media_handle_upload( 'receipt', 0, array( 'post_title' => 'Receipt - ' . ( $txn ? $txn . ' ' : '' ) . $lines[0]['description'] ) );
				if ( ! is_wp_error( $att ) ) {
					$receipt_id = (int) $att;
				}
			}
		}
		if ( ! $receipt_id && $old ) {
			foreach ( $old as $o ) {
				if ( $o->receipt_id ) {
					$receipt_id = (int) $o->receipt_id;
					break;
				}
			}
		}
		$new_txn = ! $txn;
		if ( $new_txn ) {
			$txn = self::next_txn( self::is_in( $lines[0]['category'] ) );
		}
		$uid  = get_current_user_id();
		$now  = current_time( 'mysql' );
		$keep = array();
		$fields = array( 'entry_date', 'category', 'description', 'amount', 'method', 'ref', 'payee', 'note', 'receipt_id', 'cover_from', 'cover_months' );
		foreach ( $lines as $ln ) {
			$o   = isset( $old[ $ln['id'] ] ) ? $old[ $ln['id'] ] : null;
			$pre = 'prepaid' === $ln['category'];
			$row = array(
				'txn'          => $txn,
				'entry_date'   => $date,
				'category'     => $ln['category'],
				'description'  => $ln['description'],
				'amount'       => $ln['amount'],
				'method'       => $method,
				'ref'          => $ref,
				'payee'        => $payee,
				'note'         => ( $o && $note === $note_o ) ? (string) $o->note : $note,
				'receipt_id'   => $receipt_id ? $receipt_id : ( $o ? (int) $o->receipt_id : 0 ),
				'cover_from'   => $pre ? $cover_f : null,
				'cover_months' => $pre ? $cover_m : 0,
			);
			if ( $o ) {
				$keep[ (int) $o->id ] = true;
				$chg = array();
				foreach ( $fields as $f ) {
					$a = null === $o->$f ? '' : (string) $o->$f;
					$b = null === $row[ $f ] ? '' : (string) $row[ $f ];
					if ( 'amount' === $f ? abs( (float) $a - (float) $b ) > 0.005 : ( 'cover_months' === $f || 'receipt_id' === $f ? (int) $a !== (int) $b : $a !== $b ) ) {
						$chg[ $f ] = array( $a, $b );
					}
				}
				if ( $chg ) {
					$row['updated']    = $now;
					$row['updated_by'] = $uid;
					$wpdb->update( $t, $row, array( 'id' => $o->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					self::audit( $o->id, $txn, 'edited', $chg, $reason );
				}
			} else {
				$row['created']    = $now;
				$row['created_by'] = $uid;
				$wpdb->insert( $t, $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				self::audit( $wpdb->insert_id, $txn, 'added', array( 'amount' => array( '', (string) $ln['amount'] ), 'category' => array( '', $ln['category'] ), 'description' => array( '', $ln['description'] ) ), $new_txn ? '' : $reason );
			}
		}
		foreach ( $old as $id => $o ) {
			if ( empty( $keep[ $id ] ) ) {
				$wpdb->update( $t, array( 'deleted' => 1, 'deleted_by' => $uid, 'updated' => $now ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				self::audit( $id, $txn, 'removed', array( 'amount' => array( (string) $o->amount, '' ), 'description' => array( $o->description, '' ) ), $reason );
			}
		}
		delete_transient( 'nurax_acc_draft_' . $uid );
		self::bust();
		if ( class_exists( 'NURAX_Staff' ) && method_exists( 'NURAX_Staff', 'log' ) ) {
			NURAX_Staff::log( 'accounts', ( $new_txn ? 'Added ' : 'Edited ' ) . $txn . ' (' . count( $lines ) . ' item' . ( 1 === count( $lines ) ? '' : 's' ) . ', ' . NURAX_Desk::money( $total ) . ')' . ( $reason ? ' - ' . $reason : '' ) );
		}
		self::back( array( 'nd_msg' => 'saved', 'tab' => 'entries' ) );
	}

	public static function h_delete() {
		self::guard( 'nurax_acc_delete' );
		global $wpdb;
		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$reason = isset( $_POST['reason'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['reason'] ) ), 0, 255 ) : '';
		$o      = $id ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d AND deleted = 0', $id ) ) : null; // phpcs:ignore WordPress.DB
		if ( $o ) {
			$wpdb->update( self::table(), array( 'deleted' => 1, 'deleted_by' => get_current_user_id(), 'updated' => current_time( 'mysql' ) ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::audit( $id, $o->txn, 'removed', array( 'amount' => array( (string) $o->amount, '' ), 'description' => array( $o->description, '' ) ), $reason );
			self::bust();
			if ( class_exists( 'NURAX_Staff' ) && method_exists( 'NURAX_Staff', 'log' ) ) {
				NURAX_Staff::log( 'accounts', 'Removed ' . ( $o->txn ? $o->txn . ' ' : '' ) . 'item: ' . $o->description . ' (' . NURAX_Desk::money( $o->amount ) . ')' . ( $reason ? ' - ' . $reason : '' ) );
			}
		}
		self::back( array( 'nd_msg' => 'deleted', 'tab' => 'entries' ) );
	}

	/**
	 * 1.85.0: downloads. Excel (.xlsx) is the presentation format - NURA black & gold header band
	 * with the logo, title, period, frozen headers, KSh number formats and print-ready A4 - built by
	 * NURAX_Xlsx. A CSV file is plain text by definition (it cannot hold colours, fonts or a logo),
	 * so CSV is kept only as a clean data file for accountants and other software: one header row,
	 * ISO dates (YYYY-MM-DD), plain numbers, UTF-8.
	 * ?sheet=pnl|entries|products  &fmt=xlsx|csv
	 */
	public static function export_rows( $sheet, $from, $to ) {
		$cats = self::categories();
		$grp  = self::groups();
		if ( 'entries' === $sheet ) {
			$rows = array( array( 'Voucher', 'Date', 'Type', 'Category', 'Description', 'Amount (KES)', 'Paid by', 'Reference', 'Paid to / received from', 'Note', 'Receipt link' ) );
			foreach ( array_reverse( self::entries( $from, $to ) ) as $e ) {
				$g      = self::group_of( $e->category );
				$rows[] = array( $e->txn, $e->entry_date, $grp[ $g ], isset( $cats[ $e->category ] ) ? $cats[ $e->category ][0] : $e->category, $e->description, round( (float) $e->amount, 2 ), self::methods()[ $e->method ] ?? $e->method, $e->ref, $e->payee, trim( $e->note . ( 'prepaid' === $e->category ? ' ' . self::cover_text( $e ) : '' ) ), $e->receipt_id ? (string) wp_get_attachment_url( $e->receipt_id ) : '' );
			}
			return $rows;
		}
		$r = self::pnl( $from, $to );
		if ( 'products' === $sheet ) {
			$rows = array( array( 'Product', 'Qty sold', 'Sales (KES)', 'Cost (KES)', 'Profit (KES)', 'Margin', 'Buying price set' ) );
			foreach ( $r['sales']['products'] as $p ) {
				$profit = $p['rev'] - $p['cost'];
				$rows[] = array( $p['name'], (int) $p['qty'], round( $p['rev'], 2 ), round( $p['cost'], 2 ), round( $profit, 2 ), $p['rev'] > 0 && $p['missing'] < $p['qty'] ? round( $profit / $p['rev'] * 100, 1 ) . '%' : '', $p['missing'] ? 'No' : 'Yes' );
			}
			return $rows;
		}
		$s    = $r['sales'];
		$rows = array( array( 'Section', 'Line item', 'Amount (KES)' ) );
		$add  = function ( $sec, $line, $v ) use ( &$rows ) {
			$rows[] = array( $sec, $line, round( (float) $v, 2 ) );
		};
		$add( 'Revenue', 'Website sales', $s['online'] );
		$add( 'Revenue', 'In-shop sales (Point of sale)', $s['pos'] );
		$add( 'Revenue', 'WhatsApp orders (paid)', $s['whatsapp'] );
		$add( 'Revenue', 'Delivery charged to customers', $s['shipping'] );
		$add( 'Revenue', 'Card processing fees charged to customers', isset( $s['card_fees'] ) ? $s['card_fees'] : 0 );
		$add( 'Revenue', 'Other income', $r['other_income'] );
		$add( 'Revenue', 'Less: refunds', -$s['refunds'] );
		$add( 'TOTAL REVENUE', '', $r['revenue'] );
		$add( 'Cost of sales', 'Cost of wigs & products sold (buying price)', -$r['cogs_items'] );
		foreach ( $cats as $k => $c ) {
			if ( 'cogs' === $c[1] && ! empty( $r['by'][ $k ] ) ) {
				$add( 'Cost of sales', $c[0], -$r['by'][ $k ] );
			}
		}
		$add( 'GROSS PROFIT', $r['revenue'] > 0 ? 'Gross margin ' . self::pct( $r['gross'], $r['revenue'] ) : '', $r['gross'] );
		foreach ( $cats as $k => $c ) {
			if ( 'opex' === $c[1] && ! empty( $r['by'][ $k ] ) ) {
				$add( 'Operating expenses', $c[0], -$r['by'][ $k ] );
			}
		}
		if ( ! empty( $r['by']['rent_advance'] ) ) {
			$add( 'Operating expenses', 'Rent (from rent paid in advance)', -$r['by']['rent_advance'] );
		}
		$add( 'OPERATING PROFIT', '', $r['operating'] );
		foreach ( $cats as $k => $c ) {
			if ( 'setup' === $c[1] && ! empty( $r['by'][ $k ] ) ) {
				$add( 'One-off setup costs', $c[0], -$r['by'][ $k ] );
			}
		}
		$add( $r['net'] >= 0 ? 'NET PROFIT' : 'NET LOSS', $r['revenue'] > 0 ? 'Net margin ' . self::pct( $r['net'], $r['revenue'] ) : 'No sales in this period', $r['net'] );
		$add( 'Not part of profit', 'Rent paid in advance - not yet used (balance at period end)', $r['advance']['balance'] );
		foreach ( $cats as $k => $c ) {
			if ( in_array( $c[1], array( 'prepaid', 'stock', 'asset', 'owner' ), true ) ) {
				$add( 'Not part of profit', 'prepaid' === $c[1] ? 'Rent paid in advance during the period' : $c[0], isset( $r['by'][ $k ] ) ? $r['by'][ $k ] : 0 );
			}
		}
		return $rows;
	}

	/**
	 * 1.145.0: everything the Monthly business report needs for one period, in plain terms.
	 * Sales are paid orders dated in the period; expenses are opex, setup and cost-of-sales
	 * vouchers; stock bought is the stock group; money in/out is grouped by payment method.
	 */
	/**
	 * 1.145.0: money in the M-Pesa till, cash on hand and bank (incl. Paystack) at the end of a date,
	 * from the same journal as the Book of Accounts. Cached 10 minutes.
	 */
	/**
	 * 1.145.2 one-time fix (owner, 13 Dec 2026): 21 website orders paid into the M-Pesa till were booked as
	 * Paystack or Cash. Sets the paid-by mark to M-Pesa (till) only when the order's payment code is the
	 * expected till code and it is still booked as card/cash. Paid date and code are kept. Log in the option.
	 */
	/**
	 * 1.145.3 one-time correction (owner, 13 Dec 2026: "fix these best way possible") from the till
	 * reconciliation 1 Nov - 12 Dec 2026 (Town doc "M-Pesa till reconciliation 1 Nov - 12 Dec 2026").
	 * Every change is in the change history (reason "Till reconciliation 13 Dec 2026") and the log option.
	 * Never runs twice; skips anything already present (same ref + category) or already changed.
	 */
	public static function fix_1453_books() {
		if ( get_option( 'nurax_fix_1453_books' ) || ! current_user_can( 'manage_options' ) || ! get_option( 'nurax_fix_1452_orders' ) ) {
			return;
		}
		global $wpdb;
		$t   = self::table();
		$why = 'Till reconciliation 13 Dec 2026';
		$now = current_time( 'mysql' );
		$uid = get_current_user_id();
		$log = array();
		// 1. Paid-by on the 58 payments that never left the till: 56 owner's own money, 2 shop M-Pesa number (owner, 9 Dec).
		$set = array_fill_keys( array( 'PV-0001', 'PV-0002', 'PV-0003', 'PV-0004', 'PV-0005', 'PV-0006', 'PV-0007', 'PV-0008', 'PV-0009', 'PV-0010', 'PV-0011', 'PV-0012', 'PV-0013', 'PV-0015', 'PV-0016', 'PV-0017', 'PV-0018', 'PV-0019', 'PV-0020', 'PV-0021', 'PV-0022', 'PV-0023', 'PV-0024', 'PV-0025', 'PV-0026', 'PV-0027', 'PV-0028', 'PV-0029', 'PV-0030', 'PV-0031', 'PV-0032', 'PV-0033', 'PV-0034', 'PV-0035', 'PV-0036', 'PV-0037', 'PV-0038', 'PV-0065', 'PV-0068', 'PV-0069', 'PV-0070', 'PV-0071', 'PV-0072', 'PV-0073', 'PV-0074', 'PV-0075', 'PV-0076', 'PV-0077', 'PV-0078', 'PV-0079', 'PV-0100', 'PV-0101', 'PV-0102', 'PV-0103', 'PV-0104', 'PV-0105' ), 'owner' );
		$set['PV-0081'] = 'shopnum';
		$set['PV-0082'] = 'shopnum';
		foreach ( $set as $txn => $to ) {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, method FROM {$t} WHERE deleted = 0 AND txn = %s", $txn ) ); // phpcs:ignore WordPress.DB
			$n    = 0;
			foreach ( $rows as $r ) {
				if ( 'mpesa' !== $r->method ) {
					continue;
				}
				$wpdb->update( $t, array( 'method' => $to, 'updated' => $now, 'updated_by' => $uid ), array( 'id' => (int) $r->id ) ); // phpcs:ignore WordPress.DB
				self::audit( (int) $r->id, $txn, 'edited', array( 'method' => array( 'mpesa', $to ) ), $why );
				$n++;
			}
			$log[] = $txn . ': ' . ( $n ? $n . ' line(s) M-Pesa -> ' . self::methods()[ $to ] : 'left (not M-Pesa or not found)' );
		}
		// 2. New vouchers.
		$add = array(
			array( '2026-11-03', 'capital', 'Opening balance on the M-Pesa till (first statement line, 3 Nov)', 319, 'mpesa', '', 'Moses Munyi', true ),
			array( '2026-11-13', 'paystack_payout', 'Paystack payout to the till (website order #2272)', 7551, 'mpesa', 'UKDSG9Y2CT', 'Paystack', true ),
			array( '2026-11-23', 'paystack_payout', 'Paystack payout to the till (website order #2520)', 3760, 'mpesa', 'UKNSGAGQUP', 'Paystack', true ),
			array( '2026-11-24', 'paystack_payout', 'Paystack payout to the till (website order #2555)', 3152, 'mpesa', 'UKOSGAIPN1', 'Paystack', true ),
			array( '2026-12-05', 'held_in', 'Doreen Muthoni Wandia - 1,250 of 30,850 was not for NURA (order #2654 is 29,600)', 1250, 'mpesa', 'UL5B64XRDK', 'Doreen Muthoni Wandia', true ),
			array( '2026-11-23', 'till_correction', 'Order #2576 Alice Njoki - 50 of 3,550 paid in cash, not to the till', 50, 'cash', '', 'Alice Wanjiku Njoki', false ),
			array( '2026-11-25', 'till_correction', 'Order #2573 Esther Bahati - closure 2,500 not paid to the till (booked as cash: assumed, change Paid by if it went elsewhere)', 2500, 'cash', '', 'Esther Bahati', false ),
			array( '2026-12-05', 'till_correction', 'Order #2644 - 1,000 paid to the shop M-Pesa number (UL5KN55DLB), not the till', 1000, 'shopnum', '', 'Walk-in customer', false ),
			array( '2026-12-08', 'till_correction', 'Order #2659 Charleen - 1,000 of 6,400 paid to the shop M-Pesa number, not the till', 1000, 'shopnum', '', 'Charlyne Nyakundi', false ),
			array( '2026-12-10', 'till_correction', 'Order #2665 - 500 paid to the shop M-Pesa number (ULAKN5TNUM), not the till', 500, 'shopnum', '', 'Walk-in customer', false ),
		);
		foreach ( $add as $a ) {
			$dup = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE deleted = 0 AND category = %s AND amount = %f AND entry_date = %s AND ( ref = %s OR description = %s )", $a[1], $a[3], $a[0], $a[5], $a[2] ) ); // phpcs:ignore WordPress.DB
			if ( $dup ) {
				$log[] = 'skipped (already there): ' . $a[2];
				continue;
			}
			$txn = self::next_txn( $a[7] );
			$wpdb->insert( $t, array( 'txn' => $txn, 'entry_date' => $a[0], 'category' => $a[1], 'description' => mb_substr( $a[2], 0, 190 ), 'amount' => $a[3], 'method' => $a[4], 'ref' => $a[5], 'payee' => $a[6], 'note' => $why, 'created' => $now, 'created_by' => $uid ) ); // phpcs:ignore WordPress.DB
			self::audit( (int) $wpdb->insert_id, $txn, 'added', array( 'amount' => array( '', (string) $a[3] ), 'category' => array( '', $a[1] ) ), $why );
			$log[] = $txn . ': ' . $a[2] . ' - ' . NURAX_Desk::money( $a[3] );
		}
		// 3. Payment codes typed wrongly on two orders (no money effect).
		foreach ( array( 2632 => array( 'UL30041570', 'UL3OO41570' ), 2674 => array( 'ULB8DF7LQ', 'ULB8D5F7LQ' ) ) as $no => $c ) {
			$o = function_exists( 'wc_get_order' ) ? wc_get_order( $no ) : null;
			if ( ! $o || (string) $o->get_order_number() !== (string) $no ) {
				$log[] = '#' . $no . ': not found';
				continue;
			}
			$hit = false;
			foreach ( array( '_nura_paid_ref', '_nura_pay_ref' ) as $k ) {
				if ( self::norm_ref( (string) $o->get_meta( $k ) ) === $c[0] ) {
					$o->update_meta_data( $k, $c[1] );
					$hit = true;
				}
			}
			if ( self::norm_ref( (string) $o->get_transaction_id() ) === $c[0] ) {
				$o->set_transaction_id( $c[1] );
				$hit = true;
			}
			if ( $hit ) {
				$o->add_order_note( 'Books: payment code corrected ' . $c[0] . ' -> ' . $c[1] . ' to match the till statement (till reconciliation 13 Dec 2026).' );
				$o->save();
			}
			$log[] = '#' . $no . ': ' . ( $hit ? 'code ' . $c[0] . ' -> ' . $c[1] : 'code already correct' );
		}
		self::bust();
		update_option( 'nurax_fix_1453_books', array( 'at' => $now, 'log' => $log ), false );
	}

	/** 1.145.3: show what the one-time fixes did, on the Accounts page (owner only). */
	public static function fix_logs_notice() {
		$out = '';
		foreach ( array( 'nurax_fix_1452_orders' => '21 website orders moved to the M-Pesa till (1.145.2)', 'nurax_fix_1453_books' => 'Till reconciliation entries (1.145.3)', 'nurax_fix_1454_sales' => 'Six till sales entered after the day (1.145.4)' ) as $opt => $title ) {
			$v = get_option( $opt );
			if ( is_array( $v ) && ! empty( $v['log'] ) ) {
				$out .= '<details style="margin:4px 0"><summary><strong>' . esc_html( $title ) . '</strong> - ' . esc_html( $v['at'] ) . ' (' . count( $v['log'] ) . ' line(s))</summary><ul style="margin:6px 0 6px 18px;list-style:disc">';
				foreach ( $v['log'] as $l ) {
					$out .= '<li>' . esc_html( $l ) . '</li>';
				}
				$out .= '</ul></details>';
			}
		}
		if ( $out ) {
			echo '<div class="na-alert" style="background:#FBF6EA;border-color:#e9dcc0">' . $out . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	/**
	 * 1.145.4 one-time: six till receipts on the M-Pesa statement that were sales never entered (owner, 13 Dec 2026).
	 * Created as NURA Desk till sales (walk-in, M-Pesa) with their real date/time and M-Pesa code, completed, so stock,
	 * buying price, Sales register and the till all follow the normal sale path. Runs once, only when every sale has its
	 * product(s) filled in below; a code already used on another sale is skipped. Log: option nurax_fix_1454_sales.
	 * items: array( array( product or variation ID, qty, unit price ) ) - prices must add up to the amount received.
	 */
	public static function fix_1454_sales_list() {
		return array(
			array( 'code' => 'UKKTQ8J93N', 'at' => '2026-11-20 19:48:50', 'name' => 'Joy Mutheu', 'amount' => 900, 'items' => array() ),
			array( 'code' => 'UL1D54DNHU', 'at' => '2026-12-01 15:18:48', 'name' => 'Jacinta Mwangi', 'amount' => 400, 'items' => array() ),
			array( 'code' => 'UL1JU3WRY2', 'at' => '2026-12-01 18:44:32', 'name' => 'Carizone Omondi', 'amount' => 5000, 'items' => array() ),
			array( 'code' => 'UL1J43XQDQ', 'at' => '2026-12-01 19:35:33', 'name' => 'Terry Ngugi', 'amount' => 5500, 'items' => array() ),
			array( 'code' => 'UL1R53XC1L', 'at' => '2026-12-01 19:52:14', 'name' => 'Hadassah Ngaii', 'amount' => 4500, 'items' => array() ),
			array( 'code' => 'UL5GY4MTA5', 'at' => '2026-12-05 21:28:00', 'name' => 'Nancy Kungu', 'amount' => 500, 'items' => array() ),
		);
	}

	public static function fix_1454_sales() {
		if ( get_option( 'nurax_fix_1454_sales' ) || ! current_user_can( 'manage_options' ) || ! function_exists( 'wc_create_order' ) ) {
			return;
		}
		$list = self::fix_1454_sales_list();
		foreach ( $list as $x ) {
			$sum = 0;
			foreach ( $x['items'] as $it ) {
				$sum += (float) $it[1] * (float) $it[2];
			}
			if ( empty( $x['items'] ) || abs( $sum - (float) $x['amount'] ) > 0.5 ) {
				return; // Not ready: products not filled in, or prices do not add up to the amount received.
			}
		}
		$log = array();
		$tz  = wp_timezone();
		foreach ( $list as $x ) {
			$used = class_exists( 'NURAX_Desk' ) ? NURAX_Desk::ref_used( $x['code'] ) : '';
			if ( '' !== $used ) {
				$log[] = $x['code'] . ' ' . $x['name'] . ': already on ' . $used . ' - skipped';
				continue;
			}
			try {
				$order = wc_create_order( array( 'customer_id' => 0, 'created_via' => 'nura_pos' ) );
				if ( is_wp_error( $order ) ) {
					throw new Exception( $order->get_error_message() );
				}
				$names = array();
				foreach ( $x['items'] as $it ) {
					$p = wc_get_product( (int) $it[0] );
					if ( ! $p ) {
						throw new Exception( 'product ' . (int) $it[0] . ' not found' );
					}
					$order->add_product( $p, (int) $it[1], array( 'subtotal' => (float) $it[2] * (int) $it[1], 'total' => (float) $it[2] * (int) $it[1] ) );
					$names[] = $p->get_name() . ( (int) $it[1] > 1 ? ' x ' . (int) $it[1] : '' );
				}
				$parts = explode( ' ', $x['name'], 2 );
				$order->set_billing_first_name( $parts[0] );
				$order->set_billing_last_name( isset( $parts[1] ) ? $parts[1] : '' );
				$order->set_billing_country( 'KE' );
				$order->set_payment_method( 'nura_pos_mpesa' );
				$order->set_payment_method_title( 'M-Pesa' );
				$order->update_meta_data( '_nura_channel', 'walk-in' );
				$order->update_meta_data( '_nura_cashier', get_current_user_id() );
				$order->update_meta_data( '_nura_pay_ref', $x['code'] );
				$order->set_transaction_id( $x['code'] );
				$order->update_meta_data( '_nura_paid_method', 'mpesa' );
				$order->update_meta_data( '_nura_paid_on', substr( $x['at'], 0, 10 ) );
				$order->update_meta_data( '_nura_backdated', '1.145.4' );
				$when = new DateTime( $x['at'], $tz );
				$order->set_date_created( $when->getTimestamp() );
				$order->calculate_totals( false );
				$order->set_date_paid( $when->getTimestamp() );
				$order->set_status( 'completed', 'Sale entered after the day (till reconciliation 13 Dec 2026): ' . $x['code'] . ' on the M-Pesa statement ' . $when->format( 'j M Y, H:i' ) . ', from ' . $x['name'] . '.' );
				$order->save();
				$order->set_date_paid( $when->getTimestamp() );
				$order->save();
				if ( class_exists( 'NURAX_Desk_Source' ) ) {
					NURAX_Desk_Source::record_order( $order );
				}
				$log[] = $x['code'] . ' ' . $x['name'] . ': sale #' . $order->get_order_number() . ' ' . $when->format( 'j M' ) . ' - ' . implode( ', ', $names ) . ' - ' . NURAX_Desk::money( $order->get_total() );
			} catch ( \Throwable $e ) {
				$log[] = $x['code'] . ' ' . $x['name'] . ': not added - ' . $e->getMessage();
			}
		}
		if ( class_exists( 'NURAX_Desk' ) ) {
			NURAX_Desk::bust();
		}
		self::bust();
		update_option( 'nurax_fix_1454_sales', array( 'at' => current_time( 'mysql' ), 'log' => $log ), false );
	}

	public static function fix_1452_orders() {
		if ( get_option( 'nurax_fix_1452_orders' ) || ! current_user_can( 'manage_options' ) || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$want = array( 2577 => 'UKO323CL3F', 2578 => 'UKOPM3TU0X', 2579 => 'UKOMZ3E38D', 2580 => 'UKO2C3JMNV', 2583 => 'UKPI93F16T', 2584 => 'UKP323GRFP', 2589 => 'UKG3P2XEQU', 2597 => 'UKKM42M8SP', 2598 => 'UKO2C3JB5K', 2621 => 'UKSTW7MOPX', 2609 => 'UKQE24S6LA', 2610 => 'UKQ883LWRG', 2611 => 'UKQK53M5X2', 2612 => 'UKQ033TAX2', 2613 => 'UKQMP3ZJIY', 2614 => 'UKRR83U5AM', 2615 => 'UKRJR3TZPH', 2616 => 'UKRTL4ZGL5', 2617 => 'UKR6I3WC7I', 2618 => 'UKRDY3P5KP', 2619 => 'UKR133IUKR' );
		$log  = array();
		foreach ( $want as $no => $code ) {
			$o = wc_get_order( $no );
			if ( ! $o || (string) $o->get_order_number() !== (string) $no ) {
				$log[] = '#' . $no . ': not found - skipped';
				continue;
			}
			$ref = self::norm_ref( (string) ( $o->get_meta( '_nura_paid_ref' ) ? $o->get_meta( '_nura_paid_ref' ) : ( $o->get_meta( '_nura_pay_ref' ) ? $o->get_meta( '_nura_pay_ref' ) : $o->get_transaction_id() ) ) );
			$was = self::order_method( $o );
			if ( $ref !== $code ) {
				$log[] = '#' . $no . ': code is ' . ( $ref ? $ref : 'empty' ) . ', expected ' . $code . ' - skipped';
				continue;
			}
			if ( ! in_array( $was, array( 'card', 'cash' ), true ) ) {
				$log[] = '#' . $no . ': already ' . $was . ' - left';
				continue;
			}
			$on = self::paid_on( $o );
			$o->update_meta_data( '_nura_paid_method', 'mpesa' );
			if ( ! (string) $o->get_meta( '_nura_paid_on' ) ) {
				$o->update_meta_data( '_nura_paid_on', $on );
			}
			$o->add_order_note( 'Books: paid by changed from ' . self::methods()[ $was ] . ' to M-Pesa (till) - ' . $code . ' is on the till statement (till reconciliation 13 Dec 2026).' );
			$o->save();
			$log[] = '#' . $no . ': ' . $was . ' -> mpesa (' . $code . ', paid ' . $on . ')';
		}
		update_option( 'nurax_fix_1452_orders', array( 'at' => current_time( 'mysql' ), 'log' => $log ), false );
	}

	public static function cash_balances( $to ) {
		$key = 'nurax_cashbal_' . md5( $to . '|' . get_option( 'nurax_ledger_seq_pv' ) . '|' . get_option( 'nurax_ledger_seq_rv' ) );
		$hit = get_transient( $key );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$out = array( 'till' => 0.0, 'shop' => 0.0, 'cash' => 0.0, 'bank' => 0.0, 'total' => 0.0 );
		$fr  = gmdate( 'Y-m-01', strtotime( $to ) );
		list( $pf, $pt, $pl ) = self::prior_period( $fr, $to );
		$book = self::book_data( $fr, $to, '', $pf, $pt, $pl );
		foreach ( (array) $book['journal'] as $j ) {
			if ( $j['date'] > $to ) {
				continue;
			}
			$v = (float) $j['dr'] - (float) $j['cr'];
			if ( 1020 === (int) $j['code'] ) {
				$out['till'] += $v;
			} elseif ( 1025 === (int) $j['code'] ) {
				$out['shop'] += $v;
			} elseif ( 1010 === (int) $j['code'] ) {
				$out['cash'] += $v;
			} elseif ( in_array( (int) $j['code'], array( 1030, 1040 ), true ) ) {
				$out['bank'] += $v;
			}
		}
		$out['total'] = $out['till'] + $out['shop'] + $out['cash'] + $out['bank'];
		set_transient( $key, $out, 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	public static function monthly_data( $from, $to, $label ) {
		list( $pf, $pt, $plabel ) = self::prior_period( $from, $to );
		$book  = self::book_data( $from, $to, $label, $pf, $pt, $plabel );
		$r     = self::pnl( $from, $to );
		$cats  = self::categories();
		$meth  = self::methods();
		$sales = array();
		$in    = array();
		$out   = array();
		foreach ( (array) $book['sales'] as $x ) {
			if ( $x['date'] < $from || $x['date'] > $to ) {
				continue;
			}
			$amt     = (float) $x['goods'] + (float) $x['ship'] - (float) $x['refund'];
			$sales[] = array( 'date' => $x['date'], 'no' => $x['no'], 'name' => $x['name'] ? $x['name'] : 'Walk-in', 'channel' => $x['channel'], 'items' => isset( $x['items'] ) ? $x['items'] : '', 'method' => $x['method'], 'ref' => $x['ref'], 'amount' => $amt, 'cost' => $x['cost'] );
			$in[ $x['method'] ] = ( isset( $in[ $x['method'] ] ) ? $in[ $x['method'] ] : 0 ) + $amt;
		}
		$exp   = array();
		$stock = array();
		foreach ( self::entries( $from, $to ) as $e ) {
			$g  = self::group_of( $e->category );
			$ml = isset( $meth[ $e->method ] ) ? $meth[ $e->method ] : (string) $e->method;
			$row = array( 'date' => $e->entry_date, 'txn' => (string) $e->txn, 'cat' => isset( $cats[ $e->category ] ) ? $cats[ $e->category ][0] : $e->category, 'group' => $g, 'desc' => (string) $e->description, 'payee' => (string) $e->payee, 'method' => $ml, 'ref' => (string) $e->ref, 'amount' => (float) $e->amount );
			if ( in_array( $g, array( 'opex', 'setup', 'cogs' ), true ) ) {
				$exp[] = $row;
			} elseif ( 'stock' === $g ) {
				$stock[] = $row;
			}
			if ( 'float' === $e->method ) {
				continue; // Spent from float already given - the money left when the float was sent.
			}
			if ( self::is_in( $e->category ) ) {
				$in[ $ml ] = ( isset( $in[ $ml ] ) ? $in[ $ml ] : 0 ) + (float) $e->amount;
			} else {
				$out[ $ml ] = ( isset( $out[ $ml ] ) ? $out[ $ml ] : 0 ) + (float) $e->amount;
			}
		}
		$bycat = array();
		foreach ( $cats as $k => $c ) {
			if ( in_array( $c[1], array( 'opex', 'setup' ), true ) && ! empty( $r['by'][ $k ] ) ) {
				$bycat[ $c[0] ] = (float) $r['by'][ $k ];
			}
		}
		if ( ! empty( $r['by']['rent_advance'] ) ) {
			$bycat['Rent (from rent paid in advance)'] = (float) $r['by']['rent_advance'];
		}
		arsort( $bycat );
		$sourced = array();
		$owed    = 0.0;
		if ( class_exists( 'NURAX_Desk_Source' ) && NURAX_Desk_Source::ready() ) {
			global $wpdb;
			$t = NURAX_Desk_Source::table();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE created >= %s AND created <= %s ORDER BY created ASC", $from . ' 00:00:00', $to . ' 23:59:59' ) ) as $x ) { // phpcs:ignore WordPress.DB
				$o         = wc_get_order( $x->order_id );
				$sourced[] = array( 'date' => substr( $x->created, 0, 10 ), 'no' => $o ? '#' . $o->get_order_number() : (string) $x->order_id, 'item' => $x->item, 'qty' => (int) $x->qty, 'cust' => $x->cust_name ? $x->cust_name : 'Walk-in', 'supplier' => $x->supplier, 'cost' => (float) $x->unit_cost * (int) $x->qty, 'price' => (float) $x->unit_price * (int) $x->qty, 'paid' => $x->paid ? 'Yes' : 'No' );
			}
			$owed = (float) $wpdb->get_var( "SELECT COALESCE(SUM(qty*unit_cost),0) FROM {$t} WHERE paid = 0" ); // phpcs:ignore WordPress.DB
		}
		$unpaid = 0.0;
		foreach ( (array) $book['unpaid'] as $u ) {
			$unpaid += (float) $u['total'];
		}
		return array(
			'biz'      => $book['biz'],
			'from'     => $from,
			'to'       => $to,
			'label'    => $label,
			'pnl'      => array( 'revenue' => (float) $r['revenue'], 'cogs' => (float) $r['cogs'], 'gross' => (float) $r['gross'], 'expenses' => (float) $r['opex'] + (float) $r['setup'], 'net' => (float) $r['net'], 'orders' => (int) $r['sales']['orders'], 'stock' => (float) $r['stock'] ),
			'products' => array_slice( array_values( (array) $r['sales']['products'] ), 0, 10 ),
			'bycat'    => $bycat,
			'in'       => $in,
			'out'      => $out,
			'sales'    => $sales,
			'expenses' => $exp,
			'stock'    => $stock,
			'sourced'  => $sourced,
			'owed'     => $owed,
			'unpaid'   => array( count( (array) $book['unpaid'] ), $unpaid ),
			'missing'  => array( (int) $r['sales']['missing'], (float) $r['sales']['missing_rev'] ),
		);
	}

	public static function h_csv() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( 'No permission', 403 );
		}
		check_admin_referer( 'nurax_acc_csv' );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		list( $from, $to, $label ) = self::period( isset( $_GET['p'] ) ? sanitize_key( wp_unslash( $_GET['p'] ) ) : '', isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '', isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '' );
		$sheet = isset( $_GET['sheet'] ) ? sanitize_key( wp_unslash( $_GET['sheet'] ) ) : 'pnl';
		$fmt   = isset( $_GET['fmt'] ) ? sanitize_key( wp_unslash( $_GET['fmt'] ) ) : 'xlsx';
		// phpcs:enable
		$sheet = in_array( $sheet, array( 'pnl', 'entries', 'products', 'book', 'monthly' ), true ) ? $sheet : 'pnl';
		// 1.145.0: owner-friendly Monthly business report (Summary, Sales, Expenses, Stock bought, Sourced sales, Notes).
		if ( 'monthly' === $sheet ) {
			if ( class_exists( 'NURAX_Vault' ) && method_exists( 'NURAX_Vault', 'log' ) ) {
				NURAX_Vault::log( 'Report downloaded', 'Accounts - Monthly business report (XLSX, ' . $label . ')' );
			}
			if ( class_exists( 'NURAX_Xlsx_Book' ) && NURAX_Xlsx_Book::send_monthly( self::monthly_data( $from, $to, $label ) ) ) {
				exit;
			}
			wp_die( esc_html__( 'The Excel workbook could not be built on this server (ZipArchive is missing).', 'nura-experience' ) );
		}
		// 1.112.0: complete double-entry Book of Accounts workbook.
		if ( 'book' === $sheet ) {
			if ( class_exists( 'NURAX_Vault' ) && method_exists( 'NURAX_Vault', 'log' ) ) {
				NURAX_Vault::log( 'Report downloaded', 'Accounts - Book of Accounts (XLSX, ' . $label . ')' );
			}
			list( $pf, $pt, $plabel ) = self::prior_period( $from, $to );
			if ( class_exists( 'NURAX_Xlsx_Book' ) && NURAX_Xlsx_Book::send( self::book_data( $from, $to, $label, $pf, $pt, $plabel ) ) ) {
				exit;
			}
			wp_die( esc_html__( 'The Excel workbook could not be built on this server (ZipArchive is missing).', 'nura-experience' ) );
		}
		$rows  = self::export_rows( $sheet, $from, $to );
		if ( class_exists( 'NURAX_Vault' ) && method_exists( 'NURAX_Vault', 'log' ) ) {
			NURAX_Vault::log( 'Report downloaded', 'Accounts - ' . $sheet . ' (' . strtoupper( $fmt ) . ', ' . $label . ')' );
		}
		// 1.100.0: professional Statement of Profit or Loss workbook (IAS 1 layout, comparative period, live formulas, ratios, notes, by product).
		if ( 'pnl' === $sheet && 'csv' !== $fmt && class_exists( 'NURAX_Xlsx_Statement' ) && class_exists( 'ZipArchive' ) ) {
			list( $pf, $pt, $plabel ) = self::prior_period( $from, $to );
			if ( NURAX_Xlsx_Statement::send_pnl( self::pnl( $from, $to ), self::pnl( $pf, $pt ), array(
				'from'   => $from,
				'to'     => $to,
				'label'  => $label,
				'pfrom'  => $pf,
				'pto'    => $pt,
				'plabel' => $plabel,
				'cats'   => self::categories(),
			) ) ) {
				exit;
			}
		}
		// 1.104.0: Expenses & income report at the same standard as the P&L (summary vs comparative period, register, suppliers & methods, notes and records to check).
		if ( 'entries' === $sheet && 'csv' !== $fmt && class_exists( 'NURAX_Xlsx_Statement' ) && method_exists( 'NURAX_Xlsx_Statement', 'send_entries' ) && class_exists( 'ZipArchive' ) ) {
			list( $pf, $pt, $plabel ) = self::prior_period( $from, $to );
			if ( NURAX_Xlsx_Statement::send_entries( self::entries( $from, $to ), self::entries( $pf, $pt ), array(
				'from'    => $from,
				'to'      => $to,
				'label'   => $label,
				'pfrom'   => $pf,
				'pto'     => $pt,
				'plabel'  => $plabel,
				'cats'    => self::categories(),
				'groups'  => self::groups(),
				'methods' => self::methods(),
			) ) ) {
				exit;
			}
		}
		if ( 'csv' !== $fmt && class_exists( 'NURAX_Xlsx' ) && NURAX_Xlsx::available() ) {
			$meta = array( 'period' => 'Period: ' . $label . ' (' . date_i18n( 'j M Y', strtotime( $from ) ) . ' - ' . date_i18n( 'j M Y', strtotime( $to ) ) . ')' );
			if ( 'products' !== $sheet ) {
				$meta['no_totals'] = true;
			}
			if ( NURAX_Xlsx::send( $rows, 'acc_' . $sheet, $meta ) ) {
				exit;
			}
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="nura-beauty-' . ( 'pnl' === $sheet ? 'profit-and-loss' : ( 'entries' === $sheet ? 'expenses-and-income' : 'profit-by-product' ) ) . '_' . $from . '_to_' . $to . '.csv"' );
		$f = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fwrite( $f, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		foreach ( $rows as $row ) {
			fputcsv( $f, array_map( function ( $v ) {
				$v = (string) $v;
				return preg_match( '/^[=+\-@]/', $v ) && ! is_numeric( $v ) ? "'" . $v : $v; // spreadsheet formula-injection guard
			}, $row ) );
		}
		fclose( $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/* ------------------------------------------------------------ page */

	/** Accounting format: negatives (losses) in brackets, e.g. (KSh 25,000). */
	private static function m( $n ) {
		$n = round( (float) $n );
		return $n < 0 ? '(' . NURAX_Desk::money( abs( $n ) ) . ')' : NURAX_Desk::money( $n );
	}

	private static function pct( $a, $b ) {
		return $b > 0 ? self::pctv( $a / $b * 100 ) : 'n/a';
	}

	public static function page() {
		if ( ! current_user_can( self::cap() ) ) {
			wp_die( esc_html__( 'Only the owner can open the accounts.', 'nura-experience' ) );
		}
		self::maybe_install();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$p    = isset( $_GET['p'] ) ? sanitize_key( wp_unslash( $_GET['p'] ) ) : 'month';
		$fr   = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : '';
		$tt   = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : '';
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
		$cat  = isset( $_GET['cat'] ) ? sanitize_key( wp_unslash( $_GET['cat'] ) ) : '';
		$q    = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
		$edit = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // line id, 'new' or a voucher no. like pv-0007.
		// phpcs:enable
		list( $from, $to, $label ) = self::period( $p, $fr, $tt );
		$keep = array( 'p' => $p, 'from' => $fr, 'to' => $tt );
		$r    = self::pnl( $from, $to );
		list( $pf, $pt, $plabel ) = self::prior_period( $from, $to ); // 1.101.0: comparative period on screen.
		$rp   = self::pnl( $pf, $pt );
		$dl   = function ( $sheet, $fmt ) use ( $keep ) {
			return wp_nonce_url( add_query_arg( array_merge( $keep, array( 'action' => 'nurax_acc_csv', 'sheet' => $sheet, 'fmt' => $fmt ) ), admin_url( 'admin-post.php' ) ), 'nurax_acc_csv' );
		};
		$sheet_for = 'entries' === $tab ? 'entries' : ( 'products' === $tab ? 'products' : 'pnl' );
		$act  = NURAX_Desk::btn( NURAX_Desk::url( self::PAGE, array_merge( $keep, array( 'tab' => 'entries', 'edit' => 'new' ) ) ), '+ Record payment or income', 'nd-btn--primary' );
		NURAX_Desk::header( self::PAGE, 'Accounts', $act );

		echo '<div class="na">';
		// Period bar.
		echo '<form class="na-period" method="get"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
		echo '<div class="na-seg" role="group" aria-label="Period">';
		foreach ( array( 'month' => 'This month', 'last_month' => 'Last month', 'quarter' => 'This quarter', 'year' => 'This year', 'all' => 'All time' ) as $k => $l ) {
			echo '<a class="na-seg__b' . ( $k === $p ? ' is-on' : '' ) . '" href="' . esc_url( NURAX_Desk::url( self::PAGE, array( 'p' => $k, 'tab' => $tab ) ) ) . '">' . esc_html( $l ) . '</a>';
		}
		echo '</div><div class="na-custom"><label>From <input type="date" name="from" value="' . esc_attr( 'custom' === $p ? $from : '' ) . '"></label><label>To <input type="date" name="to" value="' . esc_attr( 'custom' === $p ? $to : '' ) . '"></label><input type="hidden" name="p" value="custom"><button class="nd-btn nd-btn--ghost nd-btn--sm">Apply</button></div>';
		echo '<span class="na-period__l">' . esc_html( $label ) . '</span></form>';

		// 1.145.0: At a glance cards + money at the end of the period + one Downloads box.
		$exp_total = $r['opex'] + $r['setup'];
		$bal       = self::cash_balances( $to );
		echo '<style>.na-glance{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:14px 0}.na-gc{background:#fff;border:1px solid #eee;border-radius:12px;padding:14px 16px;border-top:3px solid #C9972C}.na-gc small{display:block;color:#6f6a62;font-size:12px;text-transform:uppercase;letter-spacing:.04em}.na-gc b{display:block;font-size:22px;margin:4px 0 2px;color:#111}.na-gc em{font-style:normal;font-size:12px;color:#6f6a62}.na-gc.is-pos b{color:#1e7a34}.na-gc.is-neg b{color:#b3261e}.na-gc--ink{background:#111;border-color:#111}.na-gc--ink small,.na-gc--ink em{color:#E4C983}.na-gc--ink b{color:#fff}.na-dl{background:#FBF6EA;border:1px solid #e9dcc0;border-radius:12px;padding:16px;margin:0 0 16px}.na-dl h3{margin:0 0 10px;font-size:15px}.na-dl__g{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px}.na-dl__c{background:#fff;border:1px solid #eee;border-radius:10px;padding:12px 14px}.na-dl__c strong{display:block;margin-bottom:4px}.na-dl__c p{margin:0 0 10px;font-size:12px;color:#555}.na-dl__c .nd-btn{margin:0 6px 6px 0}</style>';
		echo '<div class="na-glance" aria-label="At a glance">';
		foreach ( array(
			array( 'Sales', $r['revenue'], ( $r['sales']['orders'] ? $r['sales']['orders'] . ' paid sale(s)' : 'No paid sales yet' ) . ' | ' . self::delta( $r['revenue'], $rp['revenue'] ) . ' vs ' . $plabel, 'na-gc--ink' ),
			array( 'Cost of goods sold', $r['cogs'], 'Buying price of items sold', '' ),
			array( 'Gross profit', $r['gross'], $r['revenue'] > 0 ? 'Margin ' . self::pct( $r['gross'], $r['revenue'] ) : 'Starts with your first sale', $r['gross'] >= 0 ? 'is-pos' : 'is-neg' ),
			array( 'Expenses', $exp_total, 'Running ' . self::m( $r['opex'] ) . ' | Set-up ' . self::m( $r['setup'] ), '' ),
			array( $r['net'] >= 0 ? 'Profit' : 'Loss', $r['net'], ( $r['revenue'] > 0 ? 'Net margin ' . self::pct( $r['net'], $r['revenue'] ) : 'After all costs' ) . ' | ' . $plabel . ' ' . self::m( $rp['net'] ), $r['net'] >= 0 ? 'is-pos' : 'is-neg' ),
			array( 'Money at ' . date_i18n( 'j M', strtotime( $to ) ), $bal['total'], 'Till ' . self::m( $bal['till'] ) . ( abs( $bal['shop'] ) > 0.004 ? ' | Shop no. ' . self::m( $bal['shop'] ) : '' ) . ' | Cash ' . self::m( $bal['cash'] ) . ' | Bank ' . self::m( $bal['bank'] ), '' ),
		) as $g ) {
			echo '<div class="na-gc ' . esc_attr( $g[3] ) . '"><small>' . esc_html( $g[0] ) . '</small><b>' . esc_html( self::m( $g[1] ) ) . '</b><em>' . esc_html( $g[2] ) . '</em></div>';
		}
		echo '</div>';
		echo '<section class="na-dl" aria-label="Downloads"><h3>Downloads - ' . esc_html( $label ) . '</h3><div class="na-dl__g">';
		echo '<div class="na-dl__c"><strong>Monthly business report</strong><p>For you: one Summary page plus Sales, Expenses, Stock bought and Sourced sales, in plain words.</p><a class="nd-btn nd-btn--primary" href="' . esc_url( $dl( 'monthly', 'xlsx' ) ) . '">Download Excel</a></div>';
		echo '<div class="na-dl__c"><strong>Detailed lists</strong><p>Single lists to filter and check line by line.</p><a class="nd-btn nd-btn--ghost nd-btn--sm" href="' . esc_url( $dl( 'pnl', 'xlsx' ) ) . '">Profit &amp; loss</a><a class="nd-btn nd-btn--ghost nd-btn--sm" href="' . esc_url( $dl( 'entries', 'xlsx' ) ) . '">Payments &amp; receipts</a><a class="nd-btn nd-btn--ghost nd-btn--sm" href="' . esc_url( $dl( 'products', 'xlsx' ) ) . '">Profit by product</a><a class="nd-btn nd-btn--ghost nd-btn--sm" href="' . esc_url( $dl( $sheet_for, 'csv' ) ) . '" title="Plain data for other software">CSV</a></div>';
		echo '<div class="na-dl__c"><strong>Accountant\'s book</strong><p>Full double-entry accounts: profit or loss, financial position, cash flows, trial balance, journal. Starts with a "Read me first" page.</p><a class="nd-btn nd-btn--ghost" href="' . esc_url( $dl( 'book', 'xlsx' ) ) . '">Download Excel</a></div>';
		echo '</div></section>';
		self::fix_logs_notice(); // 1.145.3

		// Profit at a glance (transparent equation).
		echo '<div class="na-eq" aria-label="How net profit is calculated">';
		foreach ( array(
			array( 'Revenue', $r['revenue'], '' ),
			array( 'Cost of sales', $r['cogs'], '-' ),
			array( 'Running costs', $r['opex'], '-' ),
			array( 'Setup costs', $r['setup'], '-' ),
		) as $i => $x ) {
			echo ( $i ? '<span class="na-eq__op" aria-hidden="true">' . esc_html( $x[2] ) . '</span>' : '' ) . '<span class="na-eq__t"><small>' . esc_html( $x[0] ) . '</small><b>' . esc_html( NURAX_Desk::money( $x[1] ) ) . '</b></span>';
		}
		echo '<span class="na-eq__op" aria-hidden="true">=</span><span class="na-eq__t na-eq__t--res ' . ( $r['net'] >= 0 ? 'is-pos' : 'is-neg' ) . '"><small>' . esc_html( $r['net'] >= 0 ? 'Net profit' : 'Net loss' ) . '</small><b>' . esc_html( self::m( $r['net'] ) ) . '</b></span></div>';

		if ( $r['sales']['missing'] > 0 ) {
			echo '<div class="na-alert"><strong>' . (int) $r['sales']['missing'] . ' item(s) sold have no buying price</strong>, so their cost is missing and profit looks higher than it is (' . esc_html( NURAX_Desk::money( $r['sales']['missing_rev'] ) ) . ' of sales). Add a buying price to these products - see <a href="' . esc_url( NURAX_Desk::url( self::PAGE, array_merge( $keep, array( 'tab' => 'products' ) ) ) ) . '">Profit by product</a>.</div>';
		}

		$tabs = array( 'overview' => 'Overview', 'entries' => 'Payments & receipts', 'products' => 'Profit by product', 'breakdown' => 'Where the money goes' );
		if ( class_exists( 'NURAX_Mpesa_Recon' ) ) { // 1.129.0.
			$tabs['mpesa'] = 'M-Pesa statement';
			$tabs['float'] = 'Staff float';
		}
		echo '<nav class="nt-tabs na-tabs">';
		foreach ( $tabs as $k => $l ) {
			echo '<a class="nt-tab' . ( $k === $tab ? ' is-on' : '' ) . '" href="' . esc_url( NURAX_Desk::url( self::PAGE, array_merge( $keep, array( 'tab' => $k ) ) ) ) . '">' . esc_html( $l ) . '</a>';
		}
		echo '</nav>';

		if ( 'entries' === $tab ) {
			self::render_entries( $from, $to, $cat, $q, $edit, $keep );
		} elseif ( 'products' === $tab ) {
			self::render_products( $r );
		} elseif ( 'mpesa' === $tab && class_exists( 'NURAX_Mpesa_Recon' ) ) {
			NURAX_Mpesa_Recon::render( $keep );
		} elseif ( 'float' === $tab && class_exists( 'NURAX_Mpesa_Recon' ) ) {
			NURAX_Mpesa_Recon::render_float( $keep );
		} elseif ( 'breakdown' === $tab ) {
			self::render_breakdown( $r );
		} else {
			self::render_pnl( $r, $label, $rp, $plabel, $from, $to, $pf, $pt );
			self::render_orders( $r, $keep );
		}
		echo '</div></div>';
	}

	private static function line( $label, $v, $cls = '', $sub = '' ) {
		echo '<tr class="' . esc_attr( $cls ) . '"><th scope="row">' . esc_html( $label ) . ( $sub ? '<small>' . esc_html( $sub ) . '</small>' : '' ) . '</th><td>' . esc_html( self::m( $v ) ) . '</td></tr>';
	}

	private static function sec( $label ) {
		echo '<tr class="na-st__sec"><th colspan="2">' . esc_html( $label ) . '</th></tr>';
	}

	private static function lines_for( $r, $group ) {
		$n = 0;
		foreach ( self::categories() as $k => $c ) {
			if ( $group === $c[1] && ! empty( $r['by'][ $k ] ) ) {
				self::line( $c[0], $r['by'][ $k ] );
				$n++;
			}
		}
		return $n;
	}

	/** 1.102.0: percentage with one decimal; values that round to zero show as 0% (never -0%). */
	private static function pctv( $v ) {
		$v = round( (float) $v, 1 );
		return ( abs( $v ) < 0.05 ? '0' : rtrim( rtrim( number_format( $v, 1, '.', '' ), '0' ), '.' ) ) . '%';
	}

	/** "+12.5%" / "-3.0%" / "new" / "-" change label. */
	private static function delta( $a, $b ) {
		$a = (float) $a;
		$b = (float) $b;
		if ( 0.0 === round( $b, 2 ) ) {
			return 0.0 === round( $a, 2 ) ? '-' : 'new';
		}
		$d = round( ( $a - $b ) / abs( $b ) * 100, 1 );
		if ( abs( $d ) < 0.05 ) {
			return '0.0%'; // 1.102.0: never show '-0%'.
		}
		return ( $d > 0 ? '+' : '' ) . number_format( $d, 1 ) . '%';
	}

	/** One comparative statement row: label | note | this | prior | change KES | change % | % of revenue. */
	private static function crow( $label, $note, $c, $p, $rev, $cls = '', $sub = '' ) {
		$chg = $c - $p;
		$up  = $chg > 0.5 ? 'is-up' : ( $chg < -0.5 ? 'is-down' : '' );
		echo '<tr class="' . esc_attr( $cls ) . '"><th scope="row">' . esc_html( $label ) . ( $sub ? '<small>' . esc_html( $sub ) . '</small>' : '' ) . '</th>'
			. '<td class="na-cs__n">' . esc_html( $note ) . '</td>'
			. '<td>' . esc_html( self::m( $c ) ) . '</td>'
			. '<td class="na-cs__p">' . esc_html( self::m( $p ) ) . '</td>'
			. '<td class="na-cs__d ' . esc_attr( $up ) . '">' . esc_html( self::m( $chg ) ) . '</td>'
			. '<td class="na-cs__d ' . esc_attr( $up ) . '">' . esc_html( self::delta( $c, $p ) ) . '</td>'
			. '<td class="na-cs__r">' . esc_html( $rev > 0 ? self::pctv( $c / $rev * 100 ) : '-' ) . '</td></tr>';
	}

	private static function csec( $label ) {
		echo '<tr class="na-cs__sec"><th colspan="7">' . esc_html( $label ) . '</th></tr>';
	}

	/** Comparative lines for one category group (shown when either period has an amount). Costs are negative. */
	private static function clines( $r, $rp, $group, $note, $rev ) {
		$n = 0;
		foreach ( self::categories() as $k => $c ) {
			if ( $group !== $c[1] ) {
				continue;
			}
			$a = isset( $r['by'][ $k ] ) ? (float) $r['by'][ $k ] : 0;
			$b = isset( $rp['by'][ $k ] ) ? (float) $rp['by'][ $k ] : 0;
			if ( 0.0 === $a && 0.0 === $b ) {
				continue;
			}
			self::crow( $c[0], $note, -$a, -$b, $rev );
			$n++;
		}
		return $n;
	}

	/**
	 * 1.101.0: Statement of Profit or Loss on screen, matching the Excel workbook
	 * (IAS 1, expenses by nature): this period beside the comparative period,
	 * change in KES and %, % of revenue, key ratios, notes and a cash movements
	 * summary.
	 */
	private static function render_pnl( $r, $label, $rp = null, $plabel = '', $from = '', $to = '', $pf = '', $pt = '' ) {
		$rp  = is_array( $rp ) ? $rp : self::pnl( '1999-01-01', '1999-01-01' );
		$s   = $r['sales'];
		$sp  = $rp['sales'];
		$rev = (float) $r['revenue'];
		$d   = function ( $x ) {
			return $x ? date_i18n( 'j M Y', strtotime( $x ) ) : '';
		};
		echo '<div class="na-grid na-grid--stmt"><section class="nd-card na-pnl na-cs-wrap"><header class="na-pnl__h"><span>NURA Beauty</span><h2>Statement of Profit or Loss</h2><p>' . esc_html( $label . ( $from ? ' (' . $d( $from ) . ' - ' . $d( $to ) . ')' : '' ) . ' compared with ' . $plabel . ( $pf ? ' (' . $d( $pf ) . ' - ' . $d( $pt ) . ')' : '' ) ) . '</p><p>Kenya Shillings (KES) &middot; expenses by nature (IAS 1) &middot; costs and losses in brackets &middot; unaudited management accounts</p></header>';
		echo '<div class="na-cs-scroll"><table class="na-cs"><thead><tr><th scope="col">Line item</th><th scope="col" class="na-cs__n">Note</th><th scope="col">' . esc_html( $label ) . '</th><th scope="col" class="na-cs__p">' . esc_html( $plabel ) . '</th><th scope="col">Change KES</th><th scope="col">Change %</th><th scope="col">% of revenue</th></tr></thead><tbody>';

		self::csec( 'Revenue' );
		self::crow( 'Website sales', '2', $s['online'], $sp['online'], $rev, '', 'Paid website orders, after discounts' );
		self::crow( 'In-shop sales (point of sale)', '2', $s['pos'], $sp['pos'], $rev );
		self::crow( 'Delivery charged to customers', '2', $s['shipping'], $sp['shipping'], $rev );
		self::crow( 'Card processing fees charged to customers', '2', isset( $s['card_fees'] ) ? $s['card_fees'] : 0, isset( $sp['card_fees'] ) ? $sp['card_fees'] : 0, $rev, '', 'The 2.9% fee added when a customer pays by card' );
		self::crow( 'Other operating income', '2', $r['other_income'], $rp['other_income'], $rev );
		self::crow( 'Less: refunds and returns', '2', -$s['refunds'], -$sp['refunds'], $rev );
		self::crow( 'Total revenue', '', $r['revenue'], $rp['revenue'], $rev, 'na-cs__tot' );

		self::csec( 'Cost of sales' );
		self::crow( 'Cost of goods sold', '3', -$r['cogs_items'], -$rp['cogs_items'], $rev, '', $s['units'] ? $s['units'] . ' item(s) at their buying price' . ( $s['missing'] ? ' - ' . $s['missing'] . ' without a buying price' : '' ) : '' );
		self::clines( $r, $rp, 'cogs', '3', $rev );
		self::crow( 'Total cost of sales', '', -$r['cogs'], -$rp['cogs'], $rev, 'na-cs__sub' );
		self::crow( 'Gross profit', '', $r['gross'], $rp['gross'], $rev, 'na-cs__tot' );

		self::csec( 'Operating expenses' );
		$ra = isset( $r['by']['rent_advance'] ) ? (float) $r['by']['rent_advance'] : 0;
		$pa = isset( $rp['by']['rent_advance'] ) ? (float) $rp['by']['rent_advance'] : 0;
		if ( $ra || $pa ) {
			self::crow( 'Rent (released from rent paid in advance)', '6', -$ra, -$pa, $rev );
		}
		if ( ! self::clines( $r, $rp, 'opex', '4', $rev ) && ! $ra && ! $pa ) {
			echo '<tr class="na-st__empty"><td colspan="7">None recorded in either period.</td></tr>';
		}
		self::crow( 'Total operating expenses', '', -$r['opex'], -$rp['opex'], $rev, 'na-cs__sub' );
		self::crow( 'Operating profit / (loss)', '', $r['operating'], $rp['operating'], $rev, 'na-cs__tot' );

		if ( $r['setup'] > 0 || $rp['setup'] > 0 ) {
			self::csec( 'Non-recurring items (set-up costs)' );
			self::clines( $r, $rp, 'setup', '5', $rev );
			self::crow( 'Total non-recurring items', '', -$r['setup'], -$rp['setup'], $rev, 'na-cs__sub' );
		}
		self::crow( 'Profit / (loss) before tax', '', $r['net'], $rp['net'], $rev, 'na-cs__tot' );
		self::crow( 'Income tax expense', '7', 0, 0, $rev );
		self::crow( 'Profit / (loss) for the period', '', $r['net'], $rp['net'], $rev, 'na-cs__net ' . ( $r['net'] >= 0 ? 'is-pos' : 'is-neg' ) );
		echo '</tbody></table></div></section>';

		/* Side: ratios, cash movements, memorandum. */
		$m = function ( $a, $b ) {
			return $b > 0 ? self::pctv( $a / $b * 100 ) : '-';
		};
		echo '<aside class="na-side">';
		echo '<section class="nd-card na-ratios"><h3>Key ratios</h3><table class="na-kv"><thead><tr><th></th><th>' . esc_html( $label ) . '</th><th>' . esc_html( $plabel ) . '</th></tr></thead><tbody>';
		$rows = array(
			array( 'Gross margin', $m( $r['gross'], $r['revenue'] ), $m( $rp['gross'], $rp['revenue'] ) ),
			array( 'Operating margin', $m( $r['operating'], $r['revenue'] ), $m( $rp['operating'], $rp['revenue'] ) ),
			array( 'Net margin', $m( $r['net'], $r['revenue'] ), $m( $rp['net'], $rp['revenue'] ) ),
			array( 'Cost of sales ratio', $m( $r['cogs'], $r['revenue'] ), $m( $rp['cogs'], $rp['revenue'] ) ),
			array( 'Operating expense ratio', $m( $r['opex'], $r['revenue'] ), $m( $rp['opex'], $rp['revenue'] ) ),
			array( 'Revenue growth', self::delta( $r['revenue'], $rp['revenue'] ), '' ),
			array( 'Break-even revenue', ( $r['revenue'] > 0 && $r['gross'] > 0 ) ? self::m( $r['opex'] / ( $r['gross'] / $r['revenue'] ) ) : '-', ( $rp['revenue'] > 0 && $rp['gross'] > 0 ) ? self::m( $rp['opex'] / ( $rp['gross'] / $rp['revenue'] ) ) : '-' ),
			array( 'Items sold', (string) (int) $s['units'], (string) (int) $sp['units'] ),
		);
		foreach ( $rows as $x ) {
			echo '<tr><th scope="row">' . esc_html( $x[0] ) . '</th><td>' . esc_html( $x[1] ) . '</td><td>' . esc_html( $x[2] ) . '</td></tr>';
		}
		echo '</tbody></table></section>';

		$cash = function ( $x ) {
			$in  = (float) $x['revenue'] + (float) $x['capital'];
			$out = (float) $x['spent'] + (float) $x['drawings'];
			return array( (float) $x['revenue'], (float) $x['capital'], $in, $out, $in - $out );
		};
		$cc = $cash( $r );
		$cp = $cash( $rp );
		echo '<section class="nd-card na-cashmv"><h3>Cash movements summary</h3><table class="na-kv"><thead><tr><th></th><th>' . esc_html( $label ) . '</th><th>' . esc_html( $plabel ) . '</th></tr></thead><tbody>';
		$lines = array(
			array( 'Received from customers (revenue)', $cc[0], $cp[0], '' ),
			array( 'Owner capital introduced', $cc[1], $cp[1], '' ),
			array( 'Total cash in', $cc[2], $cp[2], 'is-sub' ),
			array( 'Paid out: stock, costs, set-up, deposits, equipment, prepaid rent, drawings', -$cc[3], -$cp[3], '' ),
			array( 'Net cash movement', $cc[4], $cp[4], 'is-tot' ),
		);
		foreach ( $lines as $x ) {
			echo '<tr class="' . esc_attr( $x[3] ) . '"><th scope="row">' . esc_html( $x[0] ) . '</th><td>' . esc_html( self::m( $x[1] ) ) . '</td><td>' . esc_html( self::m( $x[2] ) ) . '</td></tr>';
		}
		echo '</tbody></table><p class="na-muted">Cash basis estimate from NURA Desk records: paid sales count as received; every expense, stock, deposit, equipment, rent advance and drawing counts as paid when recorded.</p></section>';

		echo '<section class="nd-card na-bs"><h3>Not part of profit (memorandum)</h3><table class="na-kv"><thead><tr><th></th><th>' . esc_html( $label ) . '</th><th>' . esc_html( $plabel ) . '</th></tr></thead><tbody>';
		echo '<tr><th scope="row">Prepaid rent - unused balance at period end' . ( $r['advance']['unset'] ? '<small>months not set yet</small>' : '' ) . '</th><td>' . esc_html( self::m( $r['advance']['balance'] ) ) . '</td><td>' . esc_html( self::m( $rp['advance']['balance'] ) ) . '</td></tr>';
		foreach ( self::categories() as $k => $c ) {
			if ( in_array( $c[1], array( 'prepaid', 'stock', 'asset', 'owner' ), true ) ) {
				echo '<tr><th scope="row">' . esc_html( 'prepaid' === $c[1] ? 'Rent paid in advance this period' : $c[0] ) . '</th><td>' . esc_html( self::m( isset( $r['by'][ $k ] ) ? $r['by'][ $k ] : 0 ) ) . '</td><td>' . esc_html( self::m( isset( $rp['by'][ $k ] ) ? $rp['by'][ $k ] : 0 ) ) . '</td></tr>';
			}
		}
		echo '</tbody></table></section></aside></div>';

		echo '<section class="nd-card na-notes"><h3>Notes to the statement</h3><ol>'
			. '<li><b>Basis of preparation.</b> Unaudited management accounts from NURA Desk records. Sales are recognised when the order is paid or completed; expenses on the date entered. Presentation follows IAS 1 with expenses by nature, in Kenya Shillings.</li>'
			. '<li><b>Revenue.</b> Website and shop sales after discounts, delivery charged to customers and other operating income. Refunds and returns are deducted when made.</li>'
			. '<li><b>Cost of sales.</b> The buying price of each item sold, captured at the time of sale, plus freight, duty and packaging not already in the buying price. Stock bought is inventory and becomes a cost only when sold (IAS 2).</li>'
			. '<li><b>Operating expenses.</b> Running costs by nature: rent, staff, utilities, marketing, delivery, payment charges, software, repairs, supplies, insurance, taxes and levies.</li>'
			. '<li><b>Non-recurring items.</b> One-off set-up costs (renovation, lease and registration fees, permits) shown separately so running performance compares fairly.</li>'
			. '<li><b>Prepaid rent.</b> Rent paid in advance is an asset and is released to rent evenly over the months it covers.</li>'
			. '<li><b>Income tax.</b> Not computed here; turnover or income tax is determined in the KRA return. Levies paid are in operating expenses.</li>'
			. '</ol><p class="na-muted">Comparative period: ' . esc_html( $plabel ) . '. Download the Excel report for the same statement with live formulas, ratios, notes and profit by product.</p></section>';
	}

	private static function render_products( $r ) {
		$rows = $r['sales']['products'];
		echo '<section class="nd-card na-prod"><div class="na-prod__h"><h2>Profit by product</h2><p class="na-muted">Each wig or product sold in this period: what customers paid, what it cost you (its buying price at the time of sale) and what you made.</p></div>';
		if ( ! $rows ) {
			echo '<p class="nd-empty">No paid sales in this period yet.</p></section>';
			return;
		}
		$t = array( 'qty' => 0, 'rev' => 0, 'cost' => 0 );
		echo '<div class="nd-table-wrap"><table class="nd-table na-tbl na-ptbl"><thead><tr><th>Product</th><th class="na-r">Sold</th><th class="na-r">Sales</th><th class="na-r">Cost</th><th class="na-r">Profit</th><th class="na-r">Margin</th></tr></thead><tbody>';
		foreach ( $rows as $p ) {
			$known  = $p['qty'] - $p['missing'];
			$profit = $p['rev'] - $p['cost'];
			$t['qty'] += $p['qty'];
			$t['rev'] += $p['rev'];
			$t['cost'] += $p['cost'];
			$edit = $p['id'] ? get_edit_post_link( $p['id'] ) : '';
			echo '<tr' . ( $p['missing'] ? ' class="is-missing"' : '' ) . '><td><strong>' . ( $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html( $p['name'] ) . '</a>' : esc_html( $p['name'] ) ) . '</strong>';
			if ( $p['missing'] ) {
				echo '<small class="na-warn">No buying price on ' . (int) $p['missing'] . ' sold - <a href="' . esc_url( $edit ) . '">add it</a></small>';
			}
			if ( $p['sourced'] ) {
				echo '<small>' . (int) $p['sourced'] . ' sourced from a supplier (cost from Sourced sales)</small>';
			}
			echo '</td><td class="na-r">' . (int) $p['qty'] . '</td><td class="na-r">' . esc_html( NURAX_Desk::money( $p['rev'] ) ) . '</td>';
			echo '<td class="na-r">' . ( $known ? esc_html( NURAX_Desk::money( $p['cost'] ) ) : '<span class="na-muted">not set</span>' ) . '</td>';
			echo '<td class="na-r na-amt ' . ( $profit >= 0 ? 'na-amt--in' : 'na-amt--neg' ) . '">' . ( $p['missing'] === $p['qty'] ? '<span class="na-muted">-</span>' : esc_html( self::m( $profit ) ) ) . '</td>';
			echo '<td class="na-r">' . ( $p['missing'] === $p['qty'] ? '<span class="na-muted">-</span>' : esc_html( self::pct( $profit, $p['rev'] ) ) ) . '</td></tr>';
		}
		$tp = $t['rev'] - $t['cost'];
		echo '</tbody><tfoot><tr><th>Total</th><th class="na-r">' . (int) $t['qty'] . '</th><th class="na-r">' . esc_html( NURAX_Desk::money( $t['rev'] ) ) . '</th><th class="na-r">' . esc_html( NURAX_Desk::money( $t['cost'] ) ) . '</th><th class="na-r">' . esc_html( self::m( $tp ) ) . '</th><th class="na-r">' . esc_html( self::pct( $tp, $t['rev'] ) ) . '</th></tr></tfoot></table></div>';
		echo '<p class="na-muted na-tip">Sales here are product sales after discounts and refunds; delivery charges are not included. Set buying prices under Products &gt; Edit &gt; General (or on each colour under Variations).</p></section>';
	}

	private static function render_breakdown( $r ) {
		$cats  = self::categories();
		$items = array();
		foreach ( $r['by'] as $k => $v ) {
			if ( isset( $cats[ $k ] ) && in_array( $cats[ $k ][1], array( 'prepaid', 'stock', 'cogs', 'opex', 'setup', 'asset' ), true ) && $v > 0 ) {
				$items[ $k ] = $v;
			}
		}
		arsort( $items );
		$total = array_sum( $items );
		echo '<section class="nd-card na-bd"><h2>Where the money goes</h2>';
		if ( ! $items ) {
			echo '<p class="nd-empty">No expenses recorded in this period yet.</p></section>';
			return;
		}
		echo '<ul class="na-bars">';
		foreach ( $items as $k => $v ) {
			$w = $total > 0 ? max( 2, round( $v / $total * 100 ) ) : 0;
			echo '<li><span class="na-bars__l">' . esc_html( $cats[ $k ][0] ) . '<small>' . esc_html( self::groups()[ $cats[ $k ][1] ] ) . '</small></span><span class="na-bars__t"><i class="na-g--' . esc_attr( $cats[ $k ][1] ) . '" style="width:' . (int) $w . '%"></i></span><span class="na-bars__v">' . esc_html( NURAX_Desk::money( $v ) ) . ' <small>' . esc_html( self::pct( $v, $total ) ) . '</small></span></li>';
		}
		echo '</ul><p class="na-bd__tot">Total paid out <strong>' . esc_html( NURAX_Desk::money( $total ) ) . '</strong></p></section>';
	}

	private static function render_entries( $from, $to, $cat, $q, $edit, $keep ) {
		global $wpdb;
		$cats = self::categories();
		$grp  = self::groups();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$msg  = isset( $_GET['nd_msg'] ) ? sanitize_key( wp_unslash( $_GET['nd_msg'] ) ) : '';
		$dup  = isset( $_GET['dup'] ) ? strtoupper( sanitize_key( wp_unslash( $_GET['dup'] ) ) ) : '';
		$use_draft = ! empty( $_GET['draft'] );
		// phpcs:enable
		// Load the voucher being edited (by voucher no. or by a line id).
		$txn   = '';
		$lines = array();
		if ( $edit && 'new' !== $edit ) {
			if ( ctype_digit( (string) $edit ) ) {
				$one = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d AND deleted = 0', absint( $edit ) ) ); // phpcs:ignore WordPress.DB
				if ( $one ) {
					$txn   = (string) $one->txn;
					$lines = $txn ? self::voucher( $txn ) : array( $one );
				}
			} elseif ( preg_match( '/^(pv|rv)-\d{4,}$/', (string) $edit ) ) {
				$txn   = strtoupper( $edit );
				$lines = self::voucher( $txn );
				if ( ! $lines ) {
					$txn = '';
				}
			}
		}
		$h0 = $lines ? $lines[0] : null;
		$H  = array(
			'entry_date'    => $h0 ? $h0->entry_date : NURAX_Desk::today(),
			'method'        => $h0 ? $h0->method : 'mpesa',
			'ref'           => $h0 ? $h0->ref : '',
			'payee'         => $h0 ? $h0->payee : '',
			'note'          => $h0 ? $h0->note : '',
			'reason'        => '',
			'receipt_total' => '',
			'cover_from'    => $h0 && ! empty( $h0->cover_from ) ? substr( $h0->cover_from, 0, 7 ) : '',
			'cover_months'  => $h0 && $h0->cover_months ? (int) $h0->cover_months : 2,
		);
		$receipt_id = 0;
		$L = array();
		foreach ( $lines as $e ) {
			$L[] = array( 'id' => (int) $e->id, 'category' => $e->category, 'description' => $e->description, 'amount' => (float) $e->amount );
			if ( ! $receipt_id && $e->receipt_id ) {
				$receipt_id = (int) $e->receipt_id;
			}
			if ( 'prepaid' === $e->category ) {
				$H['cover_from']   = ! empty( $e->cover_from ) ? substr( $e->cover_from, 0, 7 ) : '';
				$H['cover_months'] = $e->cover_months ? (int) $e->cover_months : 2;
			}
		}
		$note_orig = $H['note'];
		$draft     = $use_draft ? get_transient( 'nurax_acc_draft_' . get_current_user_id() ) : false;
		if ( is_array( $draft ) ) {
			foreach ( $H as $k => $v ) {
				if ( isset( $draft[ $k ] ) ) {
					$H[ $k ] = $draft[ $k ];
				}
			}
			$note_orig = isset( $draft['note_orig'] ) ? $draft['note_orig'] : $note_orig;
			if ( ! empty( $draft['lines'] ) ) {
				$L = $draft['lines'];
			}
		}
		if ( ! $L ) {
			$L = array( array( 'id' => 0, 'category' => 'rent', 'description' => '', 'amount' => '' ) );
		}
		$hid = '';
		foreach ( array_merge( $keep, array( 'cat' => $cat, 'tab' => 'entries' ) ) as $k => $v ) {
			$hid .= '<input type="hidden" name="_' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		$catopts = function ( $sel ) use ( $cats, $grp ) {
			$o = '';
			foreach ( $grp as $g => $gl ) {
				$o .= '<optgroup label="' . esc_attr( $gl ) . '">';
				foreach ( $cats as $k => $c ) {
					if ( $c[1] === $g ) {
						$o .= '<option value="' . esc_attr( $k ) . '"' . selected( $sel, $k, false ) . ' title="' . esc_attr( $c[2] ) . '">' . esc_html( $c[0] ) . '</option>';
					}
				}
				$o .= '</optgroup>';
			}
			return $o;
		};
		$line_html = function ( $i, $ln ) use ( $catopts ) {
			return '<div class="na-ln"><input type="hidden" name="lines[' . $i . '][id]" value="' . (int) $ln['id'] . '">'
				. '<label class="na-ln__c"><span>What is it for? *</span><select name="lines[' . $i . '][category]" class="na-ln__cat">' . $catopts( $ln['category'] ) . '</select></label>'
				. '<label class="na-ln__d"><span>Item / description *</span><input type="text" name="lines[' . $i . '][description]" maxlength="190" placeholder="e.g. LED shelf lights" value="' . esc_attr( $ln['description'] ) . '"></label>'
				. '<label class="na-ln__a"><span>Amount (KSh) *</span><input type="text" inputmode="decimal" class="na-ln__amt" name="lines[' . $i . '][amount]" placeholder="0" value="' . esc_attr( '' === $ln['amount'] ? '' : (float) $ln['amount'] ) . '"></label>'
				. '<button type="button" class="na-ln__rm" title="Remove this item" aria-label="Remove this item">&times;</button></div>';
		};

		echo '<div class="na-grid na-grid--entries">';
		echo '<section class="nd-card na-form' . ( $edit ? ' is-open' : '' ) . '" id="na-form"><h2>' . ( $txn ? 'Edit ' . esc_html( $txn ) : 'Record a payment or money received' ) . '</h2>';
		// Stopped-save notices.
		if ( 'acc_total' === $msg ) {
			echo '<p class="na-alert na-alert--err">The items do not add up to the receipt total you entered. Check each amount, or clear the receipt total. Nothing was saved.</p>';
		} elseif ( 'acc_reason' === $msg ) {
			echo '<p class="na-alert na-alert--err">You changed an amount, category or date, or removed an item. Please give a short reason for the change - it is kept in the change history. Nothing was saved yet.</p>';
		} elseif ( 'acc_dupref' === $msg && $dup ) {
			$dl = self::voucher( $dup );
			$ds = 0;
			foreach ( $dl as $x ) {
				$ds += (float) $x->amount;
			}
			echo '<p class="na-alert na-alert--err">This reference is already recorded on <strong>' . esc_html( $dup ) . '</strong>' . ( $dl ? ' (' . esc_html( date_i18n( 'j M Y', strtotime( $dl[0]->entry_date ) ) ) . ', ' . count( $dl ) . ' item' . ( 1 === count( $dl ) ? '' : 's' ) . ', ' . esc_html( NURAX_Desk::money( $ds ) ) . ')' : '' ) . '. If these items were paid with that same payment, <a href="' . esc_url( NURAX_Desk::url( self::PAGE, array_merge( $keep, array( 'tab' => 'entries', 'edit' => strtolower( $dup ) ) ) ) ) . '#na-form">open ' . esc_html( $dup ) . ' and add them there</a> so the payment is recorded once. If it really is a different payment, tick the box below and save again. Nothing was saved yet.</p>';
		}
		echo '<p class="na-muted">One payment = one record. If one M-Pesa payment or receipt covered several items, add a line for each item: they share the date, reference, supplier and receipt, and the payment is counted once.</p>';
		echo '<form method="post" enctype="multipart/form-data" class="na-vform" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'nurax_acc_save' );
		echo '<input type="hidden" name="action" value="nurax_acc_save"><input type="hidden" name="txn" value="' . esc_attr( $txn ) . '"><input type="hidden" name="note_orig" value="' . esc_attr( $note_orig ) . '">' . $hid; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<div class="na-f">';
		echo '<label><span>Date *</span><input type="date" name="entry_date" required value="' . esc_attr( $H['entry_date'] ) . '"></label>';
		echo '<label><span>Paid by</span><select name="method">';
		foreach ( self::methods() as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $H['method'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></label>';
		echo '<label><span>M-Pesa code / bank reference</span><input type="text" name="ref" maxlength="60" placeholder="e.g. SKL4X7Y2ZQ" value="' . esc_attr( $H['ref'] ) . '" style="text-transform:uppercase"></label>';
		echo '<label><span>Paid to / received from</span><input type="text" name="payee" maxlength="120" placeholder="Landlord, supplier, staff name..." value="' . esc_attr( $H['payee'] ) . '"></label>';
		echo '</div>';
		// Item lines.
		echo '<div class="na-items"><p class="na-items__t">Items on this payment</p><div class="na-lines" data-na-lines>';
		$i = 0;
		foreach ( $L as $ln ) {
			echo $line_html( $i++, $ln ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</div><div class="na-items__f"><button type="button" class="nd-btn nd-btn--ghost nd-btn--sm" data-na-add>+ Add another item on this receipt</button><span class="na-items__sum">Total <strong data-na-sum>0</strong></span></div></div>';
		echo '<template id="na-ln-tpl">' . $line_html( '__I__', array( 'id' => 0, 'category' => 'supplies', 'description' => '', 'amount' => '' ) ) . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<div class="na-f">';
		echo '<label><span>Receipt / M-Pesa total (optional check)</span><input type="text" inputmode="decimal" name="receipt_total" placeholder="Total on the receipt" value="' . esc_attr( $H['receipt_total'] ) . '"><small class="na-warn" data-na-diff hidden></small></label>';
		echo '<label class="na-f__w"><span>Note</span><input type="text" name="note" maxlength="255" value="' . esc_attr( $H['note'] ) . '"></label>';
		echo '<div class="na-f__w na-adv" data-na-adv><p class="na-adv__t">Rent paid in advance</p><div class="na-adv__g">';
		echo '<label><span>First month it covers</span><input type="month" name="cover_from" value="' . esc_attr( $H['cover_from'] ) . '"></label>';
		echo '<label><span>Number of months</span><input type="number" min="1" max="60" name="cover_months" value="' . esc_attr( (int) $H['cover_months'] ) . '"></label></div>';
		echo '<p class="na-muted">It is counted as rent month by month in the months it covers. Not sure yet? Leave the month empty - it stays as "paid in advance, not yet used" and never inflates any month.</p></div>';
		echo '<label class="na-f__w"><span>Receipt (photo or PDF)' . ( $receipt_id ? ' - <a href="' . esc_url( wp_get_attachment_url( $receipt_id ) ) . '" target="_blank" rel="noopener">view current</a>' : '' ) . '</span><input type="file" name="receipt" accept="image/*,application/pdf"></label>';
		if ( $txn ) {
			echo '<label class="na-f__w"><span>Reason for change (needed if you change an amount, category or date, or remove an item)</span><input type="text" name="reason" maxlength="255" placeholder="e.g. wrong category - glue is shop fit-out, not rent" value="' . esc_attr( $H['reason'] ) . '"></label>';
		}
		if ( 'acc_dupref' === $msg ) {
			echo '<label class="na-f__w na-check"><input type="checkbox" name="dup_ok" value="1"> <span>This is a different payment that has the same reference</span></label>';
		}
		echo '</div>';
		echo '<p class="na-f__acts"><button class="nd-btn nd-btn--primary">' . ( $txn ? 'Save changes' : 'Save' ) . '</button> ';
		if ( $txn || $edit ) {
			echo '<a class="nd-btn nd-btn--ghost" href="' . esc_url( NURAX_Desk::url( self::PAGE, array_merge( $keep, array( 'tab' => 'entries' ) ) ) ) . '">Cancel</a>';
		}
		echo '</p></form>';
		echo '<script>(function(){var f=document.querySelector(".na-vform");if(!f)return;var tb=f.querySelector("[data-na-lines]"),tpl=document.getElementById("na-ln-tpl"),n=' . (int) $i . ',adv=f.querySelector("[data-na-adv]"),sum=f.querySelector("[data-na-sum]"),rt=f.querySelector("[name=receipt_total]"),diff=f.querySelector("[data-na-diff]");'
			. 'function num(v){v=parseFloat(String(v).replace(/[^0-9.]/g,""));return isNaN(v)?0:v;}function fmt(v){return "KSh "+v.toLocaleString("en-KE",{minimumFractionDigits:0,maximumFractionDigits:2});}'
			. 'function calc(){var t=0,pre=false;tb.querySelectorAll(".na-ln").forEach(function(r){t+=num(r.querySelector(".na-ln__amt").value);if(r.querySelector(".na-ln__cat").value==="prepaid")pre=true;});sum.textContent=fmt(t);if(adv)adv.hidden=!pre;var ok=true;if(rt&&rt.value.trim()!==""){var d=Math.round((num(rt.value)-t)*100)/100;ok=Math.abs(d)<0.005;diff.hidden=ok;diff.textContent=ok?"":(d>0?fmt(d)+" of the receipt is not on any item yet":"Items are "+fmt(-d)+" more than the receipt");}else{diff.hidden=true;}return ok;}'
			. 'f.querySelector("[data-na-add]").addEventListener("click",function(){var h=tpl.innerHTML.split("__I__").join(String(n++));tb.insertAdjacentHTML("beforeend",h);calc();var r=tb.lastElementChild;if(r)r.querySelector(".na-ln__d input").focus();});'
			. 'tb.addEventListener("click",function(e){var b=e.target.closest(".na-ln__rm");if(!b)return;if(tb.querySelectorAll(".na-ln").length<2){alert("A record needs at least one item.");return;}b.closest(".na-ln").remove();calc();});'
			. 'f.addEventListener("input",calc);f.addEventListener("change",calc);f.addEventListener("submit",function(e){if(!calc()){e.preventDefault();alert("The items do not add up to the receipt total.");}});calc();})();</script>';
		// Change history.
		if ( $txn ) {
			$hist = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::log_table() . ' WHERE txn = %s ORDER BY id DESC LIMIT 40', $txn ) ); // phpcs:ignore WordPress.DB
			if ( $hist ) {
				$names = array( 'entry_date' => 'date', 'category' => 'category', 'description' => 'item', 'amount' => 'amount', 'method' => 'paid by', 'ref' => 'reference', 'payee' => 'paid to', 'note' => 'note', 'receipt_id' => 'receipt', 'cover_from' => 'first month', 'cover_months' => 'months' );
				echo '<details class="na-hist"><summary>Change history (' . count( $hist ) . ')</summary><ul>';
				foreach ( $hist as $hrow ) {
					$u   = $hrow->user_id ? get_userdata( $hrow->user_id ) : null;
					$chg = $hrow->changes ? json_decode( $hrow->changes, true ) : array();
					$bits = array();
					if ( 'edited' === $hrow->action && is_array( $chg ) ) {
						foreach ( $chg as $f => $ab ) {
							$fa = $ab[0];
							$fb = $ab[1];
							if ( 'category' === $f ) {
								$fa = isset( $cats[ $fa ] ) ? $cats[ $fa ][0] : $fa;
								$fb = isset( $cats[ $fb ] ) ? $cats[ $fb ][0] : $fb;
							} elseif ( 'amount' === $f ) {
								$fa = NURAX_Desk::money( (float) $fa );
								$fb = NURAX_Desk::money( (float) $fb );
							} elseif ( 'receipt_id' === $f ) {
								$fa = $fa ? 'attached' : 'none';
								$fb = $fb ? 'new file' : 'none';
							}
							$bits[] = ( isset( $names[ $f ] ) ? $names[ $f ] : $f ) . ': ' . ( '' === (string) $fa ? '(blank)' : $fa ) . ' -> ' . ( '' === (string) $fb ? '(blank)' : $fb );
						}
					} elseif ( is_array( $chg ) ) {
						$d    = isset( $chg['description'] ) ? ( 'added' === $hrow->action ? $chg['description'][1] : $chg['description'][0] ) : '';
						$am   = isset( $chg['amount'] ) ? ( 'added' === $hrow->action ? $chg['amount'][1] : $chg['amount'][0] ) : 0;
						$bits[] = $d . ' ' . NURAX_Desk::money( (float) $am );
					}
					echo '<li><span class="na-muted">' . esc_html( date_i18n( 'j M Y H:i', strtotime( $hrow->at ) ) ) . ' - ' . esc_html( $u ? $u->display_name : 'System' ) . '</span> <strong>' . esc_html( ucfirst( $hrow->action ) ) . '</strong> ' . esc_html( implode( '; ', $bits ) ) . ( $hrow->reason ? ' <em>Reason: ' . esc_html( $hrow->reason ) . '</em>' : '' ) . '</li>';
				}
				echo '</ul></details>';
			}
		}
		echo '<p class="na-muted na-tip">Tip: stock you buy, refundable deposits and furniture/equipment are recorded but kept out of profit - you still own them. Stock becomes a cost when it sells, at its buying price.</p></section>';

		// List.
		$list = self::entries( $from, $to, $cat, $q );
		echo '<section class="nd-card na-list"><form class="na-filter" method="get"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><input type="hidden" name="tab" value="entries">';
		foreach ( $keep as $k => $v ) {
			echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		echo '<select name="cat" onchange="this.form.submit()"><option value="">All entries</option>';
		foreach ( $grp as $g => $gl ) {
			echo '<option value="' . esc_attr( $g ) . '"' . selected( $cat, $g, false ) . '>' . esc_html( $gl ) . '</option>';
		}
		foreach ( $cats as $k => $c ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( $cat, $k, false ) . '>&nbsp;&nbsp;' . esc_html( $c[0] ) . '</option>';
		}
		echo '</select><input type="search" name="q" placeholder="Search item, payee, M-Pesa code, PV number" value="' . esc_attr( $q ) . '"><button class="nd-btn nd-btn--ghost nd-btn--sm">Search</button></form>';
		if ( ! $list ) {
			echo '<p class="nd-empty">Nothing recorded for this period yet. Use the form to add your first entry.</p></section></div>';
			return;
		}
		// Voucher sizes / totals (whole voucher, not only the filtered lines).
		$vt = array();
		$ids = array_unique( array_filter( wp_list_pluck( $list, 'txn' ) ) );
		if ( $ids ) {
			$ph = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT txn, COUNT(*) n, SUM(amount) s FROM ' . self::table() . " WHERE deleted = 0 AND txn IN ({$ph}) GROUP BY txn", array_values( $ids ) ) ) as $v ) { // phpcs:ignore WordPress.DB
				$vt[ $v->txn ] = $v;
			}
		}
		$tot  = 0;
		$seen = array();
		echo '<div class="nd-table-wrap"><table class="nd-table na-tbl na-tbl--entries"><thead><tr><th>Date</th><th>Description</th><th>Category</th><th>Paid by</th><th class="na-r">Amount</th></tr></thead><tbody>';
		foreach ( $list as $e ) {
			$g    = self::group_of( $e->category );
			$tot += (float) $e->amount;
			$v    = $e->txn && isset( $vt[ $e->txn ] ) ? $vt[ $e->txn ] : null;
			$multi = $v && (int) $v->n > 1;
			$seen[ $e->txn ] = isset( $seen[ $e->txn ] ) ? $seen[ $e->txn ] + 1 : 1;
			echo '<tr' . ( $multi ? ' class="na-multi"' : '' ) . '><td class="na-nowrap">' . esc_html( date_i18n( 'j M Y', strtotime( $e->entry_date ) ) ) . ( $e->txn ? '<small class="na-vch">' . esc_html( $e->txn ) . '</small>' : '' ) . '</td>';
			echo '<td><strong>' . esc_html( $e->description ) . '</strong>' . ( $e->payee ? '<small>' . esc_html( $e->payee ) . '</small>' : '' ) . ( $multi ? '<small class="na-vch">One of ' . (int) $v->n . ' items on this payment - total ' . esc_html( NURAX_Desk::money( $v->s ) ) . '</small>' : '' ) . ( $e->note ? '<small class="na-note">' . esc_html( $e->note ) . '</small>' : '' ) . ( 'prepaid' === $e->category ? '<small class="na-cover">' . esc_html( self::cover_text( $e ) ) . '</small>' : '' ) . '</td>';
			echo '<td><span class="na-chip na-g--' . esc_attr( $g ) . '">' . esc_html( isset( $cats[ $e->category ] ) ? $cats[ $e->category ][0] : $e->category ) . '</span></td>';
			echo '<td class="na-nowrap">' . esc_html( self::methods()[ $e->method ] ?? $e->method ) . ( $e->ref ? '<small>' . esc_html( $e->ref ) . '</small>' : '' ) . '</td>';
			echo '<td class="na-r na-amt na-amt--' . esc_attr( self::is_in( $e->category ) ? 'in' : 'out' ) . '">' . esc_html( ( self::is_in( $e->category ) ? '+ ' : '' ) . NURAX_Desk::money( $e->amount ) ) . '';
			echo '<div class="na-acts na-acts--row">' . ( $e->receipt_id ? '<a class="nd-btn nd-btn--ghost nd-btn--sm" href="' . esc_url( wp_get_attachment_url( $e->receipt_id ) ) . '" target="_blank" rel="noopener">Receipt</a>' : '' );
			echo '<a class="nd-btn nd-btn--ghost nd-btn--sm" href="' . esc_url( NURAX_Desk::url( self::PAGE, array_merge( $keep, array( 'tab' => 'entries', 'edit' => $e->txn ? strtolower( $e->txn ) : $e->id, 'cat' => $cat ) ) ) ) . '#na-form">Edit</a>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="var r=prompt(\'Remove this item? It will no longer count in the accounts. Reason (kept in the change history):\');if(r===null)return false;this.reason.value=r;return true;">';
			wp_nonce_field( 'nurax_acc_delete' );
			echo '<input type="hidden" name="action" value="nurax_acc_delete"><input type="hidden" name="id" value="' . (int) $e->id . '"><input type="hidden" name="reason" value="">' . $hid . '<button class="nd-btn nd-btn--danger-ghost nd-btn--sm">Remove</button></form></div></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		$nv = count( array_unique( wp_list_pluck( $list, 'txn' ) ) );
		echo '</tbody><tfoot><tr><th colspan="4">' . count( $list ) . ' item' . ( 1 === count( $list ) ? '' : 's' ) . ' on ' . (int) $nv . ' payment' . ( 1 === $nv ? '' : 's' ) . '</th><th class="na-r">' . esc_html( NURAX_Desk::money( $tot ) ) . '</th></tr></tfoot></table></div></section></div>';
	}
}
