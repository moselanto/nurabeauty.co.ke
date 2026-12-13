<?php
/**
 * NURA Experience 1.147.0 - GA4 measurement fixes (docs/NEXT-STEPS.md section 4.1, audit 13 Dec 2026).
 *
 * 1. view_item with item data on every product page. GA4 showed 0 "items viewed" against 95 add-to-carts:
 *    the only view_item was in the Retargeting module, which is off (or waits for ad consent). Item format
 *    matches the theme's add_to_cart (inc/nura-ga4-events.php): item_id = SKU, else product ID.
 *    Skipped when the Retargeting module already sends view_item for this visitor (no double count).
 * 2. installation_booking on the booking confirmation. Since 1.144.0 the Wig Installation is booked and paid
 *    through checkout, so the theme's fetch() listener on the old booking form never saw it (key event had
 *    no data). Now it fires once per order on the order-received page when the order has an installation
 *    line (date/time picked). Order meta _nura_ga4_install_sent stops repeats on reload.
 * 3. Broken UTM tags. GA4 sources "3Dnura_=" (quoted-printable damage to utm_source=nura_email in long-line
 *    HTML emails), "card / (not set)" and "completed_email / (not set)" (source without medium).
 *    a) A tiny script at the very top of <head> cleans utm_* values (drops a leading "3D" and trailing "="),
 *       restores nura_email, and fills a missing utm_medium for known sources, then rewrites the address bar
 *       with history.replaceState before the Google tag reads the page URL. Nothing is sent anywhere.
 *    b) HTML emails with lines over 900 characters get line breaks after block tags, so the mailer no
 *       longer switches to quoted-printable for them (the cause of the =3D damage).
 *    c) The review-request links in the completed-order email now carry utm_medium=email and
 *       utm_campaign=review_request (class-nura-growth.php).
 * No personal data (names, phones, emails) is ever sent to GA4.
 * Off switches: add_filter( 'nurax_1147_<part>', '__return_false' ), part = view_item, install_event,
 * utm_clean, mail_lines.
 *
 * @package NURA_Experience
 */

defined( 'ABSPATH' ) || exit;

class NURAX_GA4_1147 {

	private static $thankyou_order = 0;

	public static function on( $part ) {
		return (bool) apply_filters( 'nurax_1147_' . $part, true );
	}

	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'utm_clean' ), 1 );
		add_action( 'wp_footer', array( __CLASS__, 'view_item' ), 99 );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'capture_order' ), 4, 1 );
		add_action( 'wp_footer', array( __CLASS__, 'install_event' ), 99 );
		add_filter( 'wp_mail', array( __CLASS__, 'mail_lines' ), 20 );
	}

	/** Shared sender: waits for gtag (Site Kit) like the theme's GA4 events, falls back to dataLayer. */
	private static function print_events( $id, $events ) {
		if ( ! $events ) {
			return;
		}
		echo '<script id="' . esc_attr( $id ) . '">(function(ev){var n=0;function s(){if(typeof window.gtag==="function"){ev.forEach(function(e){window.gtag("event",e.name,e.params);});}else if(n++<20){setTimeout(s,250);}else{window.dataLayer=window.dataLayer||[];ev.forEach(function(e){window.dataLayer.push(["event",e.name,e.params]);});}}s();})(' . wp_json_encode( $events ) . ');</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-encoded data.
	}

	/* ---- 1. view_item ---- */
	public static function item_categories( $product_id ) {
		$cats    = array();
		$primary = (int) get_post_meta( $product_id, 'rank_math_primary_product_cat', true );
		$term    = $primary ? get_term( $primary, 'product_cat' ) : null;
		if ( ! $term || is_wp_error( $term ) ) {
			$terms = get_the_terms( $product_id, 'product_cat' );
			if ( is_array( $terms ) && $terms ) {
				usort( $terms, function ( $a, $b ) {
					return count( get_ancestors( $b->term_id, 'product_cat' ) ) - count( get_ancestors( $a->term_id, 'product_cat' ) );
				} );
				$term = $terms[0];
			}
		}
		if ( $term && ! is_wp_error( $term ) ) {
			$chain = array_reverse( get_ancestors( $term->term_id, 'product_cat' ) );
			foreach ( $chain as $tid ) {
				$t = get_term( $tid, 'product_cat' );
				if ( $t && ! is_wp_error( $t ) ) {
					$cats[] = $t->name;
				}
			}
			$cats[] = $term->name;
		}
		return array_slice( array_map( 'wp_strip_all_tags', $cats ), 0, 5 );
	}

	public static function item_for( $product ) {
		$item = array(
			'item_id'    => (string) ( $product->get_sku() ? $product->get_sku() : $product->get_id() ),
			'item_name'  => wp_strip_all_tags( $product->get_name() ),
			'item_brand' => 'NURA Beauty',
			'price'      => (float) wc_get_price_to_display( $product ),
			'quantity'   => 1,
		);
		foreach ( self::item_categories( $product->get_id() ) as $i => $c ) {
			$item[ 0 === $i ? 'item_category' : 'item_category' . ( $i + 1 ) ] = $c;
		}
		return $item;
	}

	private static function retargeting_sends_view_item() {
		if ( ! class_exists( 'NURAX_Retargeting' ) || ! method_exists( 'NURAX_Retargeting', 'instance' ) ) {
			return false;
		}
		$r = NURAX_Retargeting::instance();
		if ( ! $r->active() || ! $r->consent_ok() ) {
			return false;
		}
		$s = $r->settings();
		return '' !== (string) $s['ga4_id'];
	}

	public static function view_item() {
		if ( ! self::on( 'view_item' ) || is_admin() || ! function_exists( 'is_product' ) || ! is_product() || self::retargeting_sends_view_item() ) {
			return;
		}
		$p = wc_get_product( get_queried_object_id() );
		if ( ! $p ) {
			return;
		}
		$item = self::item_for( $p );
		self::print_events( 'nura-ga4-view-item', array(
			array(
				'name'   => 'view_item',
				'params' => array(
					'currency' => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'KES',
					'value'    => $item['price'],
					'items'    => array( $item ),
				),
			),
		) );
	}

	/* ---- 2. installation_booking ---- */
	public static function capture_order( $order_id ) {
		self::$thankyou_order = (int) $order_id;
	}

	public static function install_items( $order ) {
		$out = array();
		foreach ( $order->get_items() as $item ) {
			$date = (string) $item->get_meta( '_nura_install_date', true );
			if ( '' === $date ) {
				continue;
			}
			$out[] = array(
				'service' => wp_strip_all_tags( $item->get_name() ),
				'date'    => $date,
				'time'    => (string) $item->get_meta( '_nura_install_time', true ),
				'value'   => (float) $item->get_total() + (float) $item->get_total_tax(),
			);
		}
		return $out;
	}

	public static function install_event() {
		if ( ! self::on( 'install_event' ) || ! self::$thankyou_order || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( self::$thankyou_order );
		if ( ! $order || $order->get_meta( '_nura_ga4_install_sent' ) ) {
			return;
		}
		$rows = self::install_items( $order );
		if ( ! $rows ) {
			return;
		}
		$events = array();
		foreach ( $rows as $r ) {
			$events[] = array(
				'name'   => 'installation_booking',
				'params' => array(
					'service'        => mb_substr( $r['service'], 0, 40 ),
					'booking_date'   => $r['date'],
					'booking_time'   => $r['time'],
					'currency'       => $order->get_currency(),
					'value'          => $r['value'],
					'transaction_id' => (string) $order->get_order_number(),
					'payment_status' => $order->is_paid() ? 'paid' : 'unpaid',
					'booking_source' => 'online_checkout',
				),
			);
		}
		self::print_events( 'nura-ga4-install', $events );
		$order->update_meta_data( '_nura_ga4_install_sent', current_time( 'mysql' ) );
		$order->save();
	}

	/* ---- 3a. UTM clean-up before the Google tag reads the URL ---- */
	public static function utm_media() {
		return (array) apply_filters( 'nurax_1147_utm_media', array(
			'nura_email'      => 'email',
			'completed_email' => 'email',
			'card'            => 'print',
			'whatsapp'        => 'social',
			'instagram'       => 'social',
			'facebook'        => 'social',
			'tiktok'          => 'social',
		) );
	}

	public static function utm_clean() {
		if ( ! self::on( 'utm_clean' ) || is_admin() ) {
			return;
		}
		echo '<script id="nura-utm-clean">(function(){try{var l=window.location;if(l.search.indexOf("utm_")<0||!window.history||!history.replaceState||!window.URLSearchParams){return;}var q=new URLSearchParams(l.search),M=' . wp_json_encode( (object) self::utm_media() ) . ',ch=false;q.forEach(function(v,k){if(k.indexOf("utm_")!==0){return;}var c=String(v).replace(/^(3D)+/i,"").replace(/=+$/,"").trim();if(k==="utm_source"&&/^nura_?$/i.test(c)){c="nura_email";}if(c!==v){q.set(k,c);ch=true;}});var s=(q.get("utm_source")||"").toLowerCase();if(s&&!q.get("utm_medium")&&M[s]){q.set("utm_medium",M[s]);ch=true;}if(ch){history.replaceState(history.state,"",l.pathname+"?"+q.toString()+l.hash);}}catch(e){}})();</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static script with JSON data.
	}

	/* ---- 3b. Keep HTML email lines short (no quoted-printable link damage) ---- */
	public static function break_long_lines( $html ) {
		$html = (string) $html;
		$long = false;
		foreach ( preg_split( "/\r\n|\n|\r/", $html ) as $line ) {
			if ( strlen( $line ) > 900 ) {
				$long = true;
				break;
			}
		}
		if ( ! $long ) {
			return $html;
		}
		return preg_replace( '#(</(?:p|td|tr|table|div|h[1-6]|li|ul|ol|tbody|thead|section|center)>|<br\s*/?>)(?!\r?\n)#i', "$1\n", $html );
	}

	public static function mail_lines( $args ) {
		if ( ! self::on( 'mail_lines' ) || ! is_array( $args ) || empty( $args['message'] ) ) {
			return $args;
		}
		$h       = is_array( $args['headers'] ?? '' ) ? implode( "\n", $args['headers'] ) : (string) ( $args['headers'] ?? '' );
		$is_html = false !== stripos( $h, 'text/html' ) || 'text/html' === apply_filters( 'wp_mail_content_type', 'text/plain' ) || preg_match( '/^\s*<(?:!doctype|html|table|div|p)\b/i', (string) $args['message'] );
		if ( $is_html ) {
			$args['message'] = self::break_long_lines( $args['message'] );
		}
		return $args;
	}
}
NURAX_GA4_1147::init();
