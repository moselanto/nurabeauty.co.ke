<?php
/**
 * NURA Experience 1.146.0 - Phase 1 search fixes from the 13 Dec 2026 audit (docs/SEO-AUDIT-2026-12-13.md).
 *
 * 1. Curly wigs category: it was noindex only because it had 0 products (Rank Math "Noindex Empty Category
 *    and Tag Archives" + theme nura-crawl.php part 4). One-time, the curly Pure Human wigs from its parent
 *    category are added to it, so it becomes indexable and Rank Math lists it in the sitemap. Log: option
 *    nurax_fix_1146_curly (shown on NURA Desk > Accounts with the other one-time logs is not needed; see wp-admin notice).
 * 2. Redirects: the three retired Jerry curl products still 404 (Search Console) now 301 to the Jerry curl
 *    category; every product trashed or deleted from now on is remembered and 301s to its category
 *    (feeds the theme filter nura_removed_product_redirects, which only fires on real 404s).
 * 3. Archive pages: WooCommerce's own loop markup put bare Product items (name/url only, no offers) on
 *    /brand/nura-beauty/ = the 12 invalid Product snippets. Product structured data from WooCommerce is now
 *    kept only for the product being viewed; archives keep Rank Math's CollectionPage/ItemList.
 * 4. priceValidUntil on every product Offer that lacks one (sale end date when set by the theme, otherwise
 *    31 Dec of next year) - clears the 62 Merchant listing warnings.
 * 5. robots.txt: ?nura_bundle= and ?tryon= kept out of crawlers' paths (also for the AI search bots that
 *    have their own groups).
 * 6. A crawlable "Popular wig styles and guides" link band above the footer scripts, so Google reaches the
 *    money pages it had never crawled (Jerry curl, Human blend, closures, Bob wavy, buying guides).
 * Off switch for any part: add_filter( 'nurax_1146_<part>', '__return_false' ), part = curly, redirects,
 * archive_schema, price_valid, robots, links.
 *
 * @package NURA_Experience
 */

defined( 'ABSPATH' ) || exit;

class NURAX_SEO_1146 {

	const REMOVED_OPT = 'nurax_removed_product_map';

	public static function on( $part ) {
		return (bool) apply_filters( 'nurax_1146_' . $part, true );
	}

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'fill_curly' ), 40 );
		add_action( 'admin_notices', array( __CLASS__, 'curly_notice' ) );
		add_filter( 'nura_removed_product_redirects', array( __CLASS__, 'redirects' ), 20 );
		add_action( 'wp_trash_post', array( __CLASS__, 'remember_removed' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'remember_removed' ) );
		add_filter( 'woocommerce_structured_data_product', array( __CLASS__, 'archive_product_markup' ), 99, 2 );
		// 1.146.1: on shop/taxonomy pages WooCommerce uses the 'limited' markup filter instead (live check 13 Dec: the 12 items were still on /brand/nura-beauty/).
		add_filter( 'woocommerce_structured_data_product_limited', array( __CLASS__, 'archive_product_markup' ), 99, 2 );
		add_filter( 'rank_math/json_ld', array( __CLASS__, 'price_valid_until' ), 999, 2 );
		// 1.146.2: the 12 bare Product items on /brand/nura-beauty/ come from Rank Math's own "ProductsPage" graph (live check 13 Dec), not WooCommerce.
		add_filter( 'rank_math/json_ld', array( __CLASS__, 'drop_archive_products' ), 1000, 2 );
		add_filter( 'robots_txt', array( __CLASS__, 'robots' ), 99, 2 );
		add_action( 'wp_footer', array( __CLASS__, 'popular_links' ), 1 );
	}

	/* ---- 1. Curly wigs ---- */
	public static function curly_match( $name, $textures ) {
		$hay = strtolower( $name . ' ' . implode( ' ', (array) $textures ) );
		return (bool) preg_match( '/jerry|water[\s-]?curl|deep[\s-]?curl|kinky[\s-]?curl|bubble|curly|afro/', $hay );
	}

	public static function fill_curly() {
		if ( ! self::on( 'curly' ) || get_option( 'nurax_fix_1146_curly' ) || ! current_user_can( 'manage_options' ) || ! function_exists( 'wc_get_products' ) ) {
			return;
		}
		$term = get_term_by( 'slug', 'curly-wigs', 'product_cat' );
		$log  = array();
		if ( ! $term || is_wp_error( $term ) ) {
			update_option( 'nurax_fix_1146_curly', array( 'at' => current_time( 'mysql' ), 'log' => array( 'Curly wigs category not found - nothing done' ) ), false );
			return;
		}
		$parent = $term->parent ? get_term( (int) $term->parent, 'product_cat' ) : null;
		$from   = ( $parent && ! is_wp_error( $parent ) ) ? $parent->slug : 'human-hair-wigs';
		$ids    = wc_get_products( array( 'status' => 'publish', 'limit' => -1, 'category' => array( $from ), 'return' => 'ids' ) );
		$added  = 0;
		foreach ( (array) $ids as $id ) {
			$p = wc_get_product( $id );
			if ( ! $p ) {
				continue;
			}
			$tex = wc_get_product_terms( $id, 'pa_texture', array( 'fields' => 'names' ) );
			if ( ! self::curly_match( $p->get_name(), $tex ) || has_term( (int) $term->term_id, 'product_cat', $id ) ) {
				continue;
			}
			wp_set_object_terms( $id, array( (int) $term->term_id ), 'product_cat', true );
			$log[] = 'Added to Curly wigs: ' . $p->get_name() . ' (#' . $id . ')';
			$added++;
		}
		if ( $added ) {
			if ( function_exists( '_wc_term_recount' ) ) {
				_wc_term_recount( array( get_term( (int) $term->term_id, 'product_cat' ) ), get_taxonomy( 'product_cat' ), true, false );
			}
			if ( class_exists( '\RankMath\Sitemap\Cache' ) ) {
				\RankMath\Sitemap\Cache::invalidate_storage();
			}
			do_action( 'litespeed_purge_all' );
		} else {
			$log[] = 'No curly products found in ' . $from . ' - category left as it was (still empty, still noindex). Add curly wigs to it by hand.';
		}
		update_option( 'nurax_fix_1146_curly', array( 'at' => current_time( 'mysql' ), 'from' => $from, 'added' => $added, 'log' => $log ), false );
	}

	public static function curly_notice() {
		$v = get_option( 'nurax_fix_1146_curly' );
		if ( ! is_array( $v ) || ! current_user_can( 'manage_options' ) || get_option( 'nurax_fix_1146_curly_seen' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'dashboard' !== $screen->id ) {
			return;
		}
		echo '<div class="notice notice-info"><p><strong>NURA 1.146.0 - Curly wigs category:</strong></p><ul style="list-style:disc;margin-left:18px">';
		foreach ( (array) $v['log'] as $l ) {
			echo '<li>' . esc_html( $l ) . '</li>';
		}
		echo '</ul></div>';
		update_option( 'nurax_fix_1146_curly_seen', 1, false );
	}

	/* ---- 2. Redirects ---- */
	public static function redirects( $map ) {
		if ( ! self::on( 'redirects' ) ) {
			return $map;
		}
		$jerry = '/product-category/wigs/human-hair-wigs/jerry-curl-wigs/';
		$add   = array(
			'jerry-curl-18-inches-wig' => $jerry, // Search Console 404, 13 Dec 2026.
			'jerry-curls-22-wig'       => $jerry,
			'jerry-curl-16-inches-wig' => $jerry,
		);
		$saved = get_option( self::REMOVED_OPT, array() );
		// Hand-written map (theme + this list) wins over the automatic one.
		return array_merge( is_array( $saved ) ? $saved : array(), (array) $map, $add );
	}

	public static function remember_removed( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || 'product' !== $post->post_type || 'publish' !== $post->post_status ) {
			return;
		}
		$slug = preg_replace( '/__trashed(-\d+)?$/', '', (string) $post->post_name );
		if ( '' === $slug ) {
			return;
		}
		$target = '/shop/';
		$terms  = get_the_terms( $post_id, 'product_cat' );
		if ( is_array( $terms ) && $terms ) {
			usort( $terms, function ( $a, $b ) {
				return count( get_ancestors( $b->term_id, 'product_cat' ) ) - count( get_ancestors( $a->term_id, 'product_cat' ) );
			} );
			foreach ( $terms as $t ) {
				if ( 'uncategorized' !== $t->slug && (int) $t->count > 1 ) {
					$link = get_term_link( $t );
					if ( ! is_wp_error( $link ) ) {
						$target = wp_make_link_relative( $link );
						break;
					}
				}
			}
		}
		$map          = get_option( self::REMOVED_OPT, array() );
		$map          = is_array( $map ) ? $map : array();
		$map[ $slug ] = $target;
		update_option( self::REMOVED_OPT, $map, false );
	}

	/* ---- 3. Archive Product markup ---- */
	public static function archive_product_markup( $markup, $product = null ) {
		if ( ! self::on( 'archive_schema' ) ) {
			return $markup;
		}
		$viewing = function_exists( 'is_product' ) && is_product() && $product && (int) $product->get_id() === (int) get_queried_object_id();
		return $viewing ? $markup : array();
	}

	/* ---- 3b. Rank Math ProductsPage graph on archives (1.146.2) ---- */
	public static function is_bare_product( $node ) {
		if ( ! is_array( $node ) || ! isset( $node['@type'] ) ) {
			return false;
		}
		$t = (array) $node['@type'];
		return in_array( 'Product', $t, true ) && empty( $node['offers'] ) && empty( $node['aggregateRating'] ) && empty( $node['review'] );
	}

	public static function strip_archive_products( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}
		unset( $data['ProductsPage'] );
		foreach ( $data as $k => $v ) {
			if ( self::is_bare_product( $v ) ) {
				unset( $data[ $k ] );
				continue;
			}
			if ( is_array( $v ) && isset( $v['@graph'] ) && is_array( $v['@graph'] ) ) {
				$g = array_values( array_filter( $v['@graph'], function ( $n ) {
					return ! NURAX_SEO_1146::is_bare_product( $n );
				} ) );
				if ( ! $g ) {
					unset( $data[ $k ] );
				} else {
					$data[ $k ]['@graph'] = $g;
				}
			}
		}
		return $data;
	}

	public static function drop_archive_products( $data, $jsonld = null ) {
		if ( ! self::on( 'archive_schema' ) || ( function_exists( 'is_product' ) && is_product() ) ) {
			return $data;
		}
		return self::strip_archive_products( $data );
	}

	/* ---- 4. priceValidUntil ---- */
	public static function valid_until_default() {
		return ( (int) current_time( 'Y' ) + 1 ) . '-12-31';
	}

	public static function add_valid_until( $node, $date ) {
		if ( ! is_array( $node ) ) {
			return $node;
		}
		$type = isset( $node['@type'] ) ? (array) $node['@type'] : array();
		if ( in_array( 'Offer', $type, true ) && empty( $node['priceValidUntil'] ) && isset( $node['price'] ) ) {
			$node['priceValidUntil'] = $date;
		}
		foreach ( $node as $k => $v ) {
			if ( is_array( $v ) ) {
				$node[ $k ] = self::add_valid_until( $v, $date );
			}
		}
		return $node;
	}

	public static function price_valid_until( $data, $jsonld = null ) {
		if ( ! self::on( 'price_valid' ) || ! function_exists( 'is_product' ) || ! is_product() || ! is_array( $data ) ) {
			return $data;
		}
		return self::add_valid_until( $data, self::valid_until_default() );
	}

	/* ---- 5. robots.txt ---- */
	public static function robots_block() {
		$agents = array( '*', 'GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot' );
		$out    = "\n# NURA 1.146.0: one-click bundle and try-on links (cart actions / duplicates, not pages)\n";
		foreach ( $agents as $a ) {
			$out .= 'User-agent: ' . $a . "\n";
		}
		return $out . "Disallow: /*?*nura_bundle=\nDisallow: /*?*tryon=\n";
	}

	public static function robots( $out, $public ) {
		if ( ! self::on( 'robots' ) || ! $public || false !== strpos( (string) $out, 'NURA 1.146.0' ) ) {
			return $out;
		}
		return rtrim( (string) $out ) . "\n" . self::robots_block();
	}

	/* ---- 6. Popular styles and guides ---- */
	public static function link_groups() {
		$curly = get_term_by( 'slug', 'curly-wigs', 'product_cat' );
		$wigs  = array(
			array( 'Jerry curl wigs', '/product-category/wigs/human-hair-wigs/jerry-curl-wigs/' ),
			array( 'Human blend wigs', '/product-category/wigs/human-blend-wigs/' ),
			array( 'Semi human wigs', '/product-category/wigs/human-hair-blend-wigs/' ),
			array( 'Bone straight wigs', '/product-category/wigs/bone-straight-wigs/' ),
			array( 'Bob wigs', '/product-category/wigs/bob-wigs/' ),
			array( 'Pixie wigs', '/product-category/wigs/pixie-wigs/' ),
			array( 'Headband wigs', '/product-category/wigs/headband-wigs/' ),
			array( 'Closure wigs', '/product-category/wigs/closure-wigs/' ),
			array( 'Lace front wigs', '/product-category/wigs/lace-front-wigs/' ),
		);
		if ( $curly && ! is_wp_error( $curly ) && (int) $curly->count > 0 ) {
			array_unshift( $wigs, array( 'Curly wigs', '/product-category/wigs/human-hair-wigs/curly-wigs/' ) );
		}
		return (array) apply_filters( 'nurax_1146_link_groups', array(
			'Shop wig styles'   => $wigs,
			'Popular right now' => array(
				array( 'Luxury body wave wig', '/product/luxury-bodywave-wig/' ),
				array( 'Bob wavy wig', '/product/bob-wavy-wig/' ),
				array( '4x4 bone straight closure wig', '/product/4by4-straight-closure-wig/' ),
				array( '2x2 Minky hair closure', '/product/2x2-minky-hair-closure/' ),
				array( '2x2 straight hair closure', '/product/2x2-straight-hair-closure/' ),
				array( 'Wig care products', '/product-category/wig-care/' ),
			),
			'Guides and services' => array(
				array( 'Best wigs in Kenya: buying guide', '/best-wigs-in-kenya-buying-guide/' ),
				array( 'Buying wigs in Nairobi', '/buying-wigs-in-nairobi-guide/' ),
				array( 'Wig prices in Kenya', '/wig-prices-kenya/' ),
				array( 'Human hair vs semi human vs fibre', '/human-hair-vs-semi-human-vs-fibre-wigs-kenya/' ),
				array( 'Wig installation in Nairobi', '/wig-installation-nairobi/' ),
				array( 'Human hair wig care guide', '/human-hair-wig-care-guide/' ),
			),
		) );
	}

	public static function popular_links() {
		if ( ! self::on( 'links' ) || is_admin() || ( function_exists( 'is_checkout' ) && ( is_checkout() || is_cart() || is_account_page() ) ) ) {
			return;
		}
		echo '<nav class="nura-popular" aria-label="' . esc_attr__( 'Popular wig styles and guides', 'nura-experience' ) . '"><div class="nura-popular__in">';
		foreach ( self::link_groups() as $title => $links ) {
			echo '<div class="nura-popular__col"><p class="nura-popular__h">' . esc_html( $title ) . '</p><ul>';
			foreach ( $links as $l ) {
				echo '<li><a href="' . esc_url( home_url( $l[1] ) ) . '">' . esc_html( $l[0] ) . '</a></li>';
			}
			echo '</ul></div>';
		}
		echo '</div></nav>';
		echo '<style>.nura-popular{background:#14110f;color:#e9dcc0;padding:28px 20px;font-size:14px}.nura-popular__in{max-width:1200px;margin:0 auto;display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:20px}.nura-popular__h{color:#c9a96a;font-weight:600;letter-spacing:.06em;text-transform:uppercase;font-size:12px;margin:0 0 10px}.nura-popular ul{list-style:none;margin:0;padding:0}.nura-popular li{margin:0 0 6px}.nura-popular a{color:#f3ece0;text-decoration:none}.nura-popular a:hover{color:#c9a96a;text-decoration:underline}</style>';
	}
}
NURAX_SEO_1146::init();
