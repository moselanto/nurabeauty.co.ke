<?php
/**
 * NURA Experience 1.144.0 - Wig Installation booked and paid online.
 *
 * The Wig Installation product page asks for a date and time (same slots, open days and capacity as
 * NURA Desk > Bookings). The slot is checked when added to the bag and again at checkout. When the
 * order is placed a studio booking is created in NURA Desk (status "To confirm"); when the order is
 * paid it becomes Confirmed with the payment shown as received. A cancelled or failed order cancels it.
 *
 * Also a one-time setup: NURA-branded images for Wig Installation and Wig Cap, Wig Cap into Wig Care,
 * Wig Installation into a new "Studio Services" category.
 *
 * Off: add_filter( 'nurax_install_booking', '__return_false' );
 *
 * @package NURA_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NURAX_Install_Booking {

	const SLUG     = 'wig-installation';
	const MEDIA_OK = 'nurax_svc_media_1144';
	const LEAD_MIN = 60; // A same-day slot must be at least this many minutes away.
	const MAX_DAYS = 60;

	public static function hooks() {
		add_action( 'admin_init', array( __CLASS__, 'setup_media' ) );
		if ( ! apply_filters( 'nurax_install_booking', true ) ) {
			return;
		}
		add_filter( 'woocommerce_is_sold_individually', array( __CLASS__, 'one_per_line' ), 20, 2 );
		add_action( 'woocommerce_before_add_to_cart_button', array( __CLASS__, 'fields' ), 5 );
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate_add' ), 20, 3 );
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'cart_data' ), 20, 2 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'show_in_cart' ), 20, 2 );
		add_action( 'woocommerce_check_cart_items', array( __CLASS__, 'check_cart' ) );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'line_meta' ), 20, 3 );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'on_placed' ), 20, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'on_placed' ), 20, 1 );
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'on_paid' ), 20, 1 );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'on_paid' ), 20, 1 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'on_paid' ), 20, 1 );
		foreach ( array( 'cancelled', 'failed', 'refunded' ) as $st ) {
			add_action( 'woocommerce_order_status_' . $st, array( __CLASS__, 'on_cancel' ), 20, 1 );
		}
		add_filter( 'woocommerce_product_single_add_to_cart_text', array( __CLASS__, 'button_text' ), 20, 2 );
	}

	/* ------------------------------------------------------------ helpers */

	public static function is_install( $product ) {
		if ( is_numeric( $product ) ) {
			$product = wc_get_product( $product );
		}
		if ( ! $product instanceof WC_Product ) {
			return false;
		}
		$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		$p  = $product->get_parent_id() ? wc_get_product( $id ) : $product;
		return $p && ( self::SLUG === $p->get_slug() || in_array( (int) $id, array_map( 'intval', (array) apply_filters( 'nurax_install_product_ids', array() ) ), true ) );
	}

	private static function now() {
		return (int) current_time( 'timestamp' );
	}

	/** Bookable times on a date for online installation: open slots, not full, after early hours, lead time today. */
	public static function free_times( $date ) {
		if ( ! class_exists( 'NURAX_Desk_Appts' ) || '' === NURAX_Desk::valid_date( $date ) ) {
			return array();
		}
		$today = gmdate( 'Y-m-d', self::now() );
		if ( $date < $today || $date > gmdate( 'Y-m-d', self::now() + self::MAX_DAYS * DAY_IN_SECONDS ) ) {
			return array();
		}
		$early = NURAX_Desk_Appts::early_before();
		$min   = $date === $today ? gmdate( 'H:i', self::now() + self::LEAD_MIN * MINUTE_IN_SECONDS ) : '00:00';
		$out   = array();
		foreach ( NURAX_Desk_Appts::slots( $date ) as $t ) {
			if ( $t < $early || $t < $min || NURAX_Desk_Appts::is_full( $date, $t ) ) {
				continue;
			}
			$out[] = $t;
		}
		return $out;
	}

	private static function label( $date, $time ) {
		return NURAX_Desk::date_label( $date, 'D j M Y' ) . ', ' . NURAX_Desk::time_label( $time );
	}

	/* ------------------------------------------------------------ product page */

	public static function one_per_line( $yes, $product ) {
		return self::is_install( $product ) ? true : $yes;
	}

	public static function button_text( $text, $product ) {
		return self::is_install( $product ) ? __( 'Book and pay', 'nura-experience' ) : $text;
	}

	public static function fields() {
		global $product;
		if ( ! self::is_install( $product ) ) {
			return;
		}
		$today = gmdate( 'Y-m-d', self::now() );
		$max   = gmdate( 'Y-m-d', self::now() + self::MAX_DAYS * DAY_IN_SECONDS );
		$open  = array_map( 'absint', explode( ',', (string) NURAX_Desk::settings()['appt_days'] ) );
		echo '<div class="nib" data-nib data-open="' . esc_attr( implode( ',', $open ) ) . '" data-rest="' . esc_url( rest_url( 'nurax/v1/install-times' ) ) . '">';
		echo '<p class="nib__h">Choose your installation date and time</p>';
		echo '<div class="nib__row"><label class="nib__f"><span>Date</span><input type="date" name="nura_install_date" min="' . esc_attr( $today ) . '" max="' . esc_attr( $max ) . '" required data-nib-date></label>';
		echo '<label class="nib__f"><span>Time</span><select name="nura_install_time" required disabled data-nib-time><option value="">Pick a date first</option></select></label></div>';
		echo '<p class="nib__msg" data-nib-msg aria-live="polite"></p>';
		echo '<label class="nib__terms"><input type="checkbox" name="nura_install_terms" value="1" required> I agree to the booking terms: please arrive on time; if you are late and another client is being served you will wait; late arrival or no-show is non-refundable.</label>';
		echo '<p class="nib__note">You pay the full KSh ' . esc_html( number_format( (float) $product->get_price() ) ) . ' now to secure the slot. We confirm on WhatsApp. Installation is at the NURA Beauty studio.</p>';
		echo '</div>';
		echo '<style>.nib{border:1px solid #e9dcc0;background:#FBF6EA;border-radius:12px;padding:14px 16px;margin:0 0 16px}.nib__h{font-weight:600;margin:0 0 10px}.nib__row{display:grid;grid-template-columns:1fr 1fr;gap:10px}.nib__f{display:flex;flex-direction:column;gap:4px;font-size:13px}.nib__f input,.nib__f select{min-height:44px;padding:8px 10px;border:1px solid #d8c9a6;border-radius:8px;background:#fff;font-size:15px}.nib__msg{min-height:1.2em;margin:8px 0 0;font-size:13px;color:#9C4A00}.nib__terms{display:flex;gap:8px;align-items:flex-start;font-size:13px;margin:10px 0 6px}.nib__terms input{margin-top:3px}.nib__note{font-size:12px;color:#555;margin:0}@media(max-width:480px){.nib__row{grid-template-columns:1fr}}</style>';
		echo '<script>(function(){var w=document.querySelector("[data-nib]");if(!w)return;var d=w.querySelector("[data-nib-date]"),t=w.querySelector("[data-nib-time]"),m=w.querySelector("[data-nib-msg]"),open=(w.dataset.open||"").split(",").map(Number);function fmt(x){var h=+x.slice(0,2),mi=x.slice(3),ap=h<12?"am":"pm";h=h%12||12;return h+":"+mi+" "+ap;}function reset(txt){t.innerHTML="<option value=\"\">"+txt+"</option>";t.disabled=true;}d.addEventListener("change",function(){m.textContent="";if(!d.value){reset("Pick a date first");return;}var dow=new Date(d.value+"T12:00:00").getDay()||7;if(open.indexOf(dow)<0){d.value="";reset("Pick a date first");m.textContent="We are closed on that day. Please pick another date.";return;}reset("Loading times...");fetch(w.dataset.rest+"?date="+encodeURIComponent(d.value),{credentials:"same-origin",cache:"no-store"}).then(function(r){return r.json();}).then(function(j){var ts=(j&&j.times)||[];if(!ts.length){reset("No free times");m.textContent="That day is fully booked. Please pick another date.";return;}t.innerHTML="<option value=\"\">Choose a time</option>"+ts.map(function(x){return "<option value=\""+x+"\">"+fmt(x)+"</option>";}).join("");t.disabled=false;}).catch(function(){reset("Could not load times");m.textContent="Could not load times. Please try again.";});});})();</script>';
	}

	public static function routes() {
		register_rest_route( 'nurax/v1', '/install-times', array(
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'callback'            => function ( WP_REST_Request $req ) {
				$date = NURAX_Desk::valid_date( (string) $req->get_param( 'date' ) );
				$res  = rest_ensure_response( array( 'date' => $date, 'times' => '' === $date ? array() : self::free_times( $date ) ) );
				$res->header( 'Cache-Control', 'no-store' );
				return $res;
			},
		) );
	}

	/* ------------------------------------------------------------ bag + checkout */

	private static function posted() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce add-to-cart form.
		$d = isset( $_POST['nura_install_date'] ) ? NURAX_Desk::valid_date( sanitize_text_field( wp_unslash( $_POST['nura_install_date'] ) ) ) : '';
		$t = isset( $_POST['nura_install_time'] ) ? sanitize_text_field( wp_unslash( $_POST['nura_install_time'] ) ) : '';
		$k = ! empty( $_POST['nura_install_terms'] );
		// phpcs:enable
		return array( $d, preg_match( '/^\d{2}:\d{2}$/', $t ) ? $t : '', $k );
	}

	public static function validate_add( $ok, $product_id, $qty ) {
		if ( ! self::is_install( $product_id ) ) {
			return $ok;
		}
		list( $d, $t, $terms ) = self::posted();
		if ( '' === $d || '' === $t ) {
			wc_add_notice( __( 'Please choose the date and time for your installation.', 'nura-experience' ), 'error' );
			return false;
		}
		if ( ! in_array( $t, self::free_times( $d ), true ) ) {
			wc_add_notice( __( 'Sorry, that time is no longer free. Please choose another time.', 'nura-experience' ), 'error' );
			return false;
		}
		if ( ! $terms ) {
			wc_add_notice( __( 'Please accept the booking terms.', 'nura-experience' ), 'error' );
			return false;
		}
		return $ok;
	}

	public static function cart_data( $data, $product_id ) {
		if ( self::is_install( $product_id ) ) {
			list( $d, $t ) = self::posted();
			if ( $d && $t ) {
				$data['nura_install'] = array( 'date' => $d, 'time' => $t, 'terms' => current_time( 'mysql' ) );
				$data['unique_key']   = md5( $d . $t . microtime() );
			}
		}
		return $data;
	}

	public static function show_in_cart( $rows, $item ) {
		if ( ! empty( $item['nura_install']['date'] ) ) {
			$rows[] = array( 'key' => __( 'Installation', 'nura-experience' ), 'value' => self::label( $item['nura_install']['date'], $item['nura_install']['time'] ) );
		}
		return $rows;
	}

	public static function check_cart() {
		if ( ! WC()->cart ) {
			return;
		}
		$seen = array();
		foreach ( WC()->cart->get_cart() as $key => $item ) {
			if ( empty( $item['data'] ) || ! self::is_install( $item['data'] ) ) {
				continue;
			}
			$b = isset( $item['nura_install'] ) ? $item['nura_install'] : array();
			if ( empty( $b['date'] ) || empty( $b['time'] ) ) {
				wc_add_notice( __( 'Your Wig Installation has no date and time. Remove it and add it again from the product page with a date and time.', 'nura-experience' ), 'error' );
				continue;
			}
			$slot = $b['date'] . ' ' . $b['time'];
			if ( isset( $seen[ $slot ] ) || ! in_array( $b['time'], self::free_times( $b['date'] ), true ) ) {
				wc_add_notice( sprintf( __( 'The installation time %s is no longer free. Remove it from your bag and choose another time.', 'nura-experience' ), self::label( $b['date'], $b['time'] ) ), 'error' );
			}
			$seen[ $slot ] = true;
		}
	}

	public static function line_meta( $item, $cart_key, $values ) {
		if ( empty( $values['nura_install']['date'] ) ) {
			return;
		}
		$b = $values['nura_install'];
		$item->add_meta_data( '_nura_install_date', $b['date'], true );
		$item->add_meta_data( '_nura_install_time', $b['time'], true );
		$item->add_meta_data( '_nura_install_terms', isset( $b['terms'] ) ? $b['terms'] : '', true );
		$item->add_meta_data( __( 'Installation', 'nura-experience' ), self::label( $b['date'], $b['time'] ), true );
	}

	/* ------------------------------------------------------------ bookings */

	private static function log_add( $json, $msg ) {
		$l   = json_decode( (string) $json, true );
		$l   = is_array( $l ) ? $l : array();
		$l[] = array( 't' => current_time( 'mysql' ), 'u' => 'Website', 'm' => $msg );
		return wp_json_encode( $l );
	}

	public static function on_placed( $order ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
		if ( ! $order || ! class_exists( 'NURAX_Desk_Appts' ) ) {
			return;
		}
		global $wpdb;
		$t   = NURAX_Desk::t_appts();
		$now = current_time( 'mysql' );
		$hit = false;
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$d = (string) $item->get_meta( '_nura_install_date', true );
			$h = (string) $item->get_meta( '_nura_install_time', true );
			if ( '' === $d || '' === $h || (int) $item->get_meta( '_nura_appt_id', true ) ) {
				continue;
			}
			$full = NURAX_Desk_Appts::is_full( $d, $h );
			$ref  = NURAX_Desk::new_ref( 'APT', $t );
			$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
			$wpdb->insert( $t, array( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				'ref'            => $ref,
				'status'         => 'request',
				'service'        => 'installation',
				'type'           => 'studio',
				'appt_date'      => $d,
				'appt_time'      => $h,
				'duration'       => NURAX_Desk_Appts::duration_for( 'installation' ),
				'customer_name'  => mb_substr( $name ? $name : 'Website customer', 0, 120 ),
				'phone'          => NURAX_Desk::phone( $order->get_billing_phone() ),
				'email'          => (string) $order->get_billing_email(),
				'user_id'        => (int) $order->get_customer_id(),
				'price'          => (float) $item->get_total(),
				'notes'          => 'Booked and ordered online - order #' . $order->get_order_number() . '.' . ( $full ? ' WARNING: this time was already full when the order was placed - call the client to agree a time.' : '' ),
				'source'         => 'website',
				'deposit'        => 0,
				'deposit_ref'    => '',
				'deposit_status' => 'none',
				'terms_at'       => (string) $item->get_meta( '_nura_install_terms', true ) ? (string) $item->get_meta( '_nura_install_terms', true ) : $now,
				'log'            => self::log_add( '', 'Booked on the Wig Installation page with order #' . $order->get_order_number() . ' (' . NURAX_Desk::money( $item->get_total() ) . ', ' . $order->get_payment_method_title() . '). Booking terms accepted.' ),
				'created_at'     => $now,
				'updated_at'     => $now,
			) );
			$id = (int) $wpdb->insert_id;
			if ( $id ) {
				$item->update_meta_data( '_nura_appt_id', $id );
				$item->save();
				$order->update_meta_data( '_nura_appt', $id );
				$order->add_order_note( 'Installation booking ' . $ref . ' created for ' . self::label( $d, $h ) . ' (NURA Desk > Bookings).' );
				$hit = true;
			}
		}
		if ( $hit ) {
			$order->save();
			NURAX_Desk::bust();
			if ( $order->is_paid() ) {
				self::on_paid( $order->get_id() );
			}
		}
	}

	public static function on_paid( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->is_paid() ) {
			return;
		}
		// Pay on delivery is only paid once staff mark the order Completed.
		if ( 'cod' === $order->get_payment_method() && ! $order->has_status( 'completed' ) ) {
			return;
		}
		global $wpdb;
		$t = NURAX_Desk::t_appts();
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$id = (int) $item->get_meta( '_nura_appt_id', true );
			if ( ! $id ) {
				continue;
			}
			$a = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB
			if ( ! $a || 'verified' === $a->deposit_status || 'cancelled' === $a->status ) {
				continue;
			}
			$ref = $order->get_transaction_id() ? $order->get_transaction_id() : 'Order #' . $order->get_order_number();
			$wpdb->update( $t, array( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				'status'         => 'confirmed',
				'deposit'        => (float) $item->get_total(),
				'deposit_ref'    => mb_substr( (string) $ref, 0, 40 ),
				'deposit_status' => 'verified',
				'log'            => self::log_add( $a->log, 'Paid in full online (' . NURAX_Desk::money( $item->get_total() ) . ', ' . $ref . '). Confirmed automatically.' ),
				'updated_at'     => current_time( 'mysql' ),
			), array( 'id' => $id ) );
			$order->add_order_note( 'Installation booking ' . $a->ref . ' confirmed - paid online.' );
		}
		NURAX_Desk::bust();
	}

	public static function on_cancel( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		global $wpdb;
		$t = NURAX_Desk::t_appts();
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			$id = (int) $item->get_meta( '_nura_appt_id', true );
			if ( ! $id ) {
				continue;
			}
			$a = $wpdb->get_row( $wpdb->prepare( "SELECT id, ref, log, status FROM $t WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB
			if ( ! $a || 'cancelled' === $a->status ) {
				continue;
			}
			$wpdb->update( $t, array( 'status' => 'cancelled', 'log' => self::log_add( $a->log, 'Order #' . $order->get_order_number() . ' is ' . $order->get_status() . ' - booking cancelled automatically.' ), 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB
			$order->add_order_note( 'Installation booking ' . $a->ref . ' cancelled because the order is ' . $order->get_status() . '.' );
		}
		NURAX_Desk::bust();
	}

	/* ------------------------------------------------------------ one-time images + categories */

	public static function setup_media() {
		if ( get_option( self::MEDIA_OK ) || ! current_user_can( 'manage_options' ) || ! function_exists( 'wc_get_product_id_by_sku' ) ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$log  = array();
		$jobs = array(
			'wig-installation' => array( 'wig-installation-nura.jpg', 'Wig Installation at NURA Beauty Studio - book your date, KSh 1,000', array( 'studio-services', 'Studio Services' ) ),
			'wig-cap'          => array( 'wig-cap-nura.jpg', 'Wig Cap - stretch mesh, KSh 50 - NURA Beauty', array( 'wig-care', 'Wig Care' ) ),
		);
		foreach ( $jobs as $slug => $j ) {
			$post = get_page_by_path( $slug, OBJECT, 'product' );
			if ( ! $post ) {
				$log[] = $slug . ': product not found';
				continue;
			}
			$pid = (int) $post->ID;
			if ( ! has_post_thumbnail( $pid ) ) {
				$src = NURAX_DIR . 'assets/img/' . $j[0];
				$tmp = wp_tempnam( $j[0] );
				if ( $tmp && @copy( $src, $tmp ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
					$att = media_handle_sideload( array( 'name' => $j[0], 'tmp_name' => $tmp ), $pid, $j[1] );
					if ( is_wp_error( $att ) ) {
						@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
						$log[] = $slug . ': image upload failed - ' . $att->get_error_message();
					} else {
						update_post_meta( $att, '_wp_attachment_image_alt', $j[1] );
						set_post_thumbnail( $pid, $att );
						$log[] = $slug . ': image set (attachment ' . $att . ')';
					}
				}
			} else {
				$log[] = $slug . ': already had an image - left unchanged';
			}
			$term = get_term_by( 'slug', $j[2][0], 'product_cat' );
			if ( ! $term ) {
				$new  = wp_insert_term( $j[2][1], 'product_cat', array( 'slug' => $j[2][0] ) );
				$term = is_wp_error( $new ) ? null : get_term( $new['term_id'], 'product_cat' );
			}
			if ( $term ) {
				wp_set_object_terms( $pid, array( (int) $term->term_id ), 'product_cat', false ); // Replaces Uncategorized.
				$log[] = $slug . ': category ' . $term->name;
			}
			if ( function_exists( 'wc_delete_product_transients' ) ) {
				wc_delete_product_transients( $pid );
			}
		}
		update_option( self::MEDIA_OK, array( 'at' => current_time( 'mysql' ), 'log' => $log ), false );
	}
}

NURAX_Install_Booking::hooks();
add_action( 'rest_api_init', array( 'NURAX_Install_Booking', 'routes' ) );
