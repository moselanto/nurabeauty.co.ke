<?php
/**
 * Plugin Name:       NURA Experience
 * Plugin URI:        https://nurabeauty.co.ke
 * Description:       NURA's exclusive features: AI Wig Finder, Virtual Try-On, and The NURA Circle luxury client portal (order history, care schedule, warranty certificates, maintenance reminders, loyalty points, VIP membership), plus the NURA catalogue architecture, a catalogue-driven mega menu, mobile bottom navigation, a faceted shop experience and an upgraded product page. Requires WooCommerce.
 * Version:           1.148.1
 * Author:            NURA - The House of Radiant Confidence
 * License:           GPL-2.0-or-later
 * Text Domain:       nura-experience
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * WC requires at least: 8.0
 *
 * @package NURA_Experience
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NURAX_VERSION', '1.148.1' );

/*
 * Virtual Try-On is switched OFF for the Kenyan market (v1.42.0). The code stays in
 * the plugin so it can be restored later: change false to true below (or return true
 * from the 'nurax_enable_tryon' filter) and re-upload. While off, the Try on buttons
 * and menu link are hidden and /virtual-try-on/ redirects to the AI Wig Finder.
 */
if ( ! defined( 'NURAX_ENABLE_TRYON' ) ) {
	define( 'NURAX_ENABLE_TRYON', false );
}
function nurax_tryon_enabled() {
	return (bool) apply_filters( 'nurax_enable_tryon', NURAX_ENABLE_TRYON );
}
define( 'NURAX_DIR', plugin_dir_path( __FILE__ ) );
define( 'NURAX_URL', plugin_dir_url( __FILE__ ) );

require_once NURAX_DIR . 'includes/nura-facts.php'; // 1.80.0 business facts - single source of truth.
require_once NURAX_DIR . 'includes/class-ai-wig-finder.php';
require_once NURAX_DIR . 'includes/class-virtual-tryon.php';
require_once NURAX_DIR . 'includes/class-nura-circle.php';
require_once NURAX_DIR . 'includes/class-settings.php';
require_once NURAX_DIR . 'includes/class-nura-knowledge.php'; // 1.81.0 customer-question engine (EN/Kiswahili/Sheng).
require_once NURAX_DIR . 'includes/class-ai-stylist.php';
require_once NURAX_DIR . 'includes/class-shop-enhance.php';
require_once NURAX_DIR . 'includes/class-nura-meta-labels.php'; // 1.124.0 Meta catalogue labels: From price + wig/not-wig.
require_once NURAX_DIR . 'includes/class-shop-filters.php';
require_once NURAX_DIR . 'includes/class-product-page.php';
// WhatsApp order pop-up (product page, product cards, whole cart) + WooCommerce > WhatsApp Orders.
require_once NURAX_DIR . 'includes/class-nura-wa-order.php';
require_once NURAX_DIR . 'includes/class-nura-xlsx.php';
require_once NURAX_DIR . 'includes/class-nura-xlsx-statement.php'; // 1.100.0 IAS 1 profit or loss workbook.
require_once NURAX_DIR . 'includes/class-nura-xlsx-book.php'; // 1.112.0 double-entry Book of Accounts workbook.
require_once NURAX_DIR . 'includes/class-nura-vault.php';
require_once NURAX_DIR . 'includes/class-nura-staff.php';
require_once NURAX_DIR . 'includes/class-nura-desk.php';
require_once NURAX_DIR . 'includes/class-nura-desk-plans.php';
require_once NURAX_DIR . 'includes/class-nura-desk-appts.php';
require_once NURAX_DIR . 'includes/class-nura-desk-orders.php';
require_once NURAX_DIR . 'includes/class-nura-desk-remind.php';
require_once NURAX_DIR . 'includes/class-nura-desk-pos.php';
require_once NURAX_DIR . 'includes/class-nura-desk-source.php';
require_once NURAX_DIR . 'includes/class-nura-desk-stock.php'; // 1.110.0 NURA Stocks: Stock tab, places, history, WhatsApp holds.
require_once NURAX_DIR . 'includes/class-nura-desk-accounts.php';
require_once NURAX_DIR . 'includes/class-nura-desk-catalogue.php';
require_once NURAX_DIR . 'includes/class-nura-desk-mkt.php';
require_once NURAX_DIR . 'includes/class-nura-desk-social.php';
require_once NURAX_DIR . 'includes/class-nura-desk-subscribe.php';
require_once NURAX_DIR . 'includes/class-nura-account.php';
// Variation swatches are provided by the active theme (data-nura-swatches);
// the plugin's own swatch layer is retired to avoid a duplicate, conflicting UI
// that corrupted the variation selection and blocked AJAX add-to-cart.
// require_once NURAX_DIR . 'includes/class-variation-swatches.php';
require_once NURAX_DIR . 'includes/class-care-reminders.php';
require_once NURAX_DIR . 'includes/class-journal.php';
require_once NURAX_DIR . 'includes/class-wig-attributes.php';
require_once NURAX_DIR . 'includes/class-mega-menu.php';

// AI + WhatsApp assistant (multi-provider brain shared by web + WhatsApp).
require_once NURAX_DIR . 'includes/class-nura-ai-providers.php';
require_once NURAX_DIR . 'includes/class-nura-ai.php';
require_once NURAX_DIR . 'includes/class-nura-whatsapp.php';
require_once NURAX_DIR . 'includes/class-nura-whatsapp-bot.php';
require_once NURAX_DIR . 'includes/class-nura-paystack-split.php'; // 1.115.0 Paystack M-Pesa / Card split + 2.9% card fee.
require_once NURAX_DIR . 'includes/class-nura-order-alerts.php'; // 1.114.0 every new order alerts the shop WhatsApp.
require_once NURAX_DIR . 'includes/class-nura-receipt.php'; // 1.119.0 branded PDF receipts on the order screen.
require_once NURAX_DIR . 'includes/class-nura-rider-fee.php'; // 1.121.0 rider fee from the customer's area + free-delivery rules.

// Growth: marketing consent, abandoned-cart recovery, follow-ups, retargeting.
require_once NURAX_DIR . 'includes/class-nura-consent.php';
require_once NURAX_DIR . 'includes/class-nura-abandoned-cart.php';
require_once NURAX_DIR . 'includes/class-nura-followup.php';
require_once NURAX_DIR . 'includes/class-nura-retargeting.php';

// Storefront: Find-Your-Wig quiz, trust layer (badges + reviews), policy pages.
require_once NURAX_DIR . 'includes/class-nura-wig-quiz.php';
require_once NURAX_DIR . 'includes/class-nura-trust.php';
require_once NURAX_DIR . 'includes/class-nura-pages.php';
require_once NURAX_DIR . 'includes/class-nura-copy-fix.php';

// SEO structured data, safe security hardening, and performance wins.
require_once NURAX_DIR . 'includes/class-nura-schema.php';
require_once NURAX_DIR . 'includes/class-nura-google-reviews.php';
require_once NURAX_DIR . 'includes/class-nura-community.php';
require_once NURAX_DIR . 'includes/class-nura-review-asks.php';
require_once NURAX_DIR . 'includes/class-nura-security.php';
require_once NURAX_DIR . 'includes/class-nura-login-guard.php';
require_once NURAX_DIR . 'includes/class-nura-seo-1146.php'; // 1.146.0 Phase 1 search fixes (13 Dec 2026 audit).
require_once NURAX_DIR . 'includes/class-nura-ga4-1147.php'; // 1.147.0 GA4 view_item, installation_booking, UTM clean-up.
require_once NURAX_DIR . 'includes/class-nura-schema-1148.php'; // 1.148.0 structured data: Maps sameAs, author, en-KE, Service, glossary.
require_once NURAX_DIR . 'includes/class-nura-login-1148-1.php'; // 1.148.1 readable 'Prove your humanity' answer box on the staff sign-in.
require_once NURAX_DIR . 'includes/class-nura-staff-login.php'; // 1.137.0 authenticator app for staff + private login address (restored 1.139.0).
require_once NURAX_DIR . 'includes/class-nura-account-login.php'; // 1.139.0 safer customer sign-in on My Account.
require_once NURAX_DIR . 'includes/class-nura-code-login.php'; // 1.140.0 "Email me a sign-in code" on My Account.
require_once NURAX_DIR . 'includes/class-nura-hardening.php';
require_once NURAX_DIR . 'includes/class-nura-load.php';
require_once NURAX_DIR . 'includes/class-nura-perf.php';
require_once NURAX_DIR . 'includes/class-nura-growth.php'; // 1.126.0 review stars, completed-email review link, weekly AI referral report.
require_once NURAX_DIR . 'includes/class-nura-order-source.php'; // 1.127.0 order source on every order, Orders by source report, /ig /tt /fb /wa short links.
require_once NURAX_DIR . 'includes/class-nura-mpesa-recon.php'; // 1.129.0 M-Pesa statement matching, M-Pesa code checks, staff float.
require_once NURAX_DIR . 'includes/class-nura-install-booking.php'; // 1.144.0 Wig Installation booked and paid online + service images.
require_once NURAX_DIR . 'includes/class-nura-gtag-once.php'; // 1.137.2 one Google tag loader when Site Kit already loads gtag.js (restored 1.139.0).

// Admin housekeeping: tidy third-party admin list-table columns.
require_once NURAX_DIR . 'includes/class-admin-tidy.php';

/**
 * Boot.
 */
function nurax_init() {
	new NURAX_AI_Wig_Finder();
	if ( nurax_tryon_enabled() ) {
		new NURAX_Virtual_TryOn();
	} else {
		// Send anyone landing on the old Try-On page (bookmarks, menus, Google) to the Wig Finder.
		add_action( 'template_redirect', function () {
			if ( is_page( 'virtual-try-on' ) ) {
				$finder = get_page_by_path( 'ai-wig-finder' );
				wp_safe_redirect( $finder ? get_permalink( $finder->ID ) : home_url( '/' ), 302 );
				exit;
			}
		} );
	}
	new NURAX_Circle();
	new NURAX_Settings();
	new NURAX_AI_Stylist();
	new NURAX_Shop_Enhance();
	new NURAX_Shop_Filters();
	new NURAX_Product_Page();
	new NURAX_Meta_Labels();
	new NURAX_WA_Order();
	new NURAX_Desk(); // v1.57.0 NURA Desk: payment plans + appointments.
	new NURAX_Desk_Stock(); // v1.110.0 NURA Stocks.
	if ( class_exists( 'WooCommerce' ) ) {
		new NURAX_Account(); // v1.63.0 premium, secure My Account.
		new NURAX_Account_Login(); // v1.139.0 no account fishing, password change signs out other devices.
		new NURAX_Code_Login(); // v1.140.0 sign in with an e-mailed 6-digit code (customers only).
	}
	// new NURAX_Variation_Swatches(); // Retired: the theme now renders + drives variation swatches.
	new NURAX_Care_Reminders();
	new NURAX_Journal();
	new NURAX_Wig_Attributes();
	new NURAX_Mega_Menu();

	// AI brain + inbound WhatsApp assistant. Dormant until an AI key and the
	// WhatsApp Cloud API webhook are configured; safe to load unconditionally.
	NURAX_AI::instance();
	new NURAX_WhatsApp_Bot();

	// Growth modules. Each installs its own storage and stays dormant until
	// enabled in its own settings screen (all OFF by default).
	NURAX_Consent::instance()->boot();
	NURAX_Abandoned_Cart::instance()->boot();
	NURAX_Followup::instance()->boot();
	NURAX_Retargeting::instance()->boot();

	// Storefront conversion helpers. The two shortcodes render only where they
	// are placed; the trust settings and page importer live in the admin. All
	// dormant by default - zero effect on the live site until used.
	new NURAX_Wig_Quiz();
	NURAX_Trust::instance()->boot();
	new NURAX_Pages();
	new NURAX_Copy_Fix();

	// SEO structured data, safe security hardening, and performance wins.
	new NURAX_Schema();
	new NURAX_Google_Reviews();
	new NURAX_Community();
	new NURAX_Review_Asks();
	new NURAX_Security();
	new NURAX_Hardening();
	new NURAX_Load(); // v1.74.0 fewer simultaneous MySQL connections (cron, Action Scheduler, Heartbeat). // v1.73.0 extra headers, upload safety, no-store Desk, ajax limits.
	new NURAX_Perf();
	new NURAX_Growth(); // 1.126.0
	new NURAX_Order_Source(); // 1.127.0
	if ( class_exists( 'WooCommerce' ) ) {
		new NURAX_Receipt(); // v1.119.0 PDF receipts: open/print, download, save to order, email.
		new NURAX_Rider_Fee(); // v1.121.0 rider fee by area/distance; free over 10k only within 5 km and shuttle.
	}

	// Admin housekeeping (admin-only): keep third-party SEO columns from
	// breaking the WooCommerce product list layout.
	if ( is_admin() ) {
		new NURAX_Admin_Tidy();
	}
}
add_action( 'plugins_loaded', 'nurax_init' );

/**
 * Shared front-end assets.
 */
function nurax_assets() {
	wp_enqueue_style( 'nurax', NURAX_URL . 'assets/css/nurax.css', array(), NURAX_VERSION );
	wp_enqueue_style( 'nurax-ux', NURAX_URL . 'assets/css/nura-ux.css', array( 'nurax' ), NURAX_VERSION );
	wp_enqueue_script( 'nurax', NURAX_URL . 'assets/js/nurax.js', array(), NURAX_VERSION, true );
	wp_localize_script( 'nurax', 'NURAX', array(
		'ajaxUrl' => admin_url( 'admin-ajax.php' ),
		'nonce'   => wp_create_nonce( 'nurax' ),
		'rest'    => esc_url_raw( rest_url( 'nurax/v1/' ) ),
		'shopUrl' => ( function_exists( 'wc_get_page_id' ) ? get_permalink( wc_get_page_id( 'shop' ) ) : home_url( '/shop/' ) ),
	) );
}
add_action( 'wp_enqueue_scripts', 'nurax_assets' );

/**
 * Admin notice if WooCommerce is missing.
 */
function nurax_wc_notice() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		echo '<div class="notice notice-warning"><p><strong>NURA Experience</strong> needs WooCommerce active for the client portal, try-on cart actions and product recommendations.</p></div>';
	}
}
add_action( 'admin_notices', 'nurax_wc_notice' );
