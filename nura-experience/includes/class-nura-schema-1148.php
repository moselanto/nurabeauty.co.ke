<?php
/**
 * NURA Experience 1.148.0 - structured-data upgrades (docs/NEXT-STEPS.md 4.3; audit docs/SEO-AUDIT-2026-12-13.md section 5).
 * All changes run on Rank Math's graph (rank_math/json_ld, priority 1001, after the theme and 1.146).
 *
 * 1. Google Business Profile in sameAs: the Google Maps place URL (place ID from llms.txt / hasMap) is added to
 *    sameAs of the business entities #organization and #studio on every page, so Google and AI systems tie the
 *    website to the Maps listing. Filter nurax_1148_maps_url.
 * 2. One business identity: Article / BlogPosting author that points to a WordPress user profile (e.g. the
 *    "moses" login) is replaced by the business (#organization), and the user Person node is dropped. WebSite
 *    name "Nura beauty" becomes "NURA Beauty".
 * 3. Language: every inLanguage "en-US" becomes "en-KE" (pages are <html lang="en-KE">).
 * 4. Wig installation as a Service on /installation/ too (it already exists on /wig-installation-nairobi/),
 *    same @id, provider #studio, KSh 1,000, booking channel = the Wig Installation booking product.
 * 5. Hair-type glossary: a DefinedTermSet (Pure Human, Semi Human, luxury fibre, lace front 13x4, closure 4x4/2x2,
 *    headband, glueless, HD lace, density, bone straight, body wave, water curl, jerry curl, bob, pixie) on the
 *    comparison guide, the wig questions page and the home page, so AI systems learn NURA's definitions.
 * 6. VideoObject: not added - there are no installation videos on the site yet (add when they exist).
 * Off switches: add_filter( 'nurax_1148_<part>', '__return_false' ), part = maps, author, lang, service, glossary.
 *
 * @package NURA_Experience
 */

defined( 'ABSPATH' ) || exit;

class NURAX_Schema_1148 {

	const PLACE_ID = 'ChIJGx-_W1sRLxgRxNUNZe1z9ug';

	public static function on( $part ) {
		return (bool) apply_filters( 'nurax_1148_' . $part, true );
	}

	public static function init() {
		add_filter( 'rank_math/json_ld', array( __CLASS__, 'graph' ), 1001, 2 );
	}

	public static function base() {
		return trailingslashit( home_url( '/' ) );
	}

	public static function maps_url() {
		return (string) apply_filters( 'nurax_1148_maps_url', 'https://www.google.com/maps/place/?q=place_id:' . self::PLACE_ID );
	}

	private static function types( $node ) {
		return isset( $node['@type'] ) ? (array) $node['@type'] : array();
	}

	/** Recursive: en-US -> en-KE. */
	public static function fix_lang( $node ) {
		if ( ! is_array( $node ) ) {
			return $node;
		}
		foreach ( $node as $k => $v ) {
			if ( 'inLanguage' === $k && is_string( $v ) && 0 === strcasecmp( $v, 'en-US' ) ) {
				$node[ $k ] = 'en-KE';
			} elseif ( is_array( $v ) ) {
				$node[ $k ] = self::fix_lang( $v );
			}
		}
		return $node;
	}

	public static function add_same_as( $node, $url ) {
		$list = isset( $node['sameAs'] ) ? (array) $node['sameAs'] : array();
		if ( ! in_array( $url, $list, true ) ) {
			$list[] = $url;
		}
		$node['sameAs'] = array_values( $list );
		return $node;
	}

	public static function glossary() {
		$b     = self::base();
		$terms = array(
			array( 'Pure Human hair wig', 'A wig made entirely from real human hair. It can be washed, heat-styled with tongs or a flat iron, and coloured, and lasts longest with good care.', 'product-category/wigs/human-hair-wigs/' ),
			array( 'Semi Human wig', 'A human-hair blend wig: human hair mixed with heat-resistant fibre. Softer and more natural than fibre, priced below Pure Human; NURA labels the blend on every unit.', 'product-category/wigs/human-hair-blend-wigs/' ),
			array( 'Luxury fibre wig', 'A wig made from high-grade synthetic fibre that holds its style after washing. The most affordable option; use only low heat if the label allows it.', 'product-category/wigs/high-fibre-wigs/' ),
			array( 'Lace front wig (13x4 frontal)', 'A wig with a sheer lace panel across the front hairline, usually 13 inches ear to ear and 4 inches deep, for a natural hairline and free parting.', 'product-category/wigs/lace-front-wigs/' ),
			array( 'Closure wig (4x4 or 2x2)', 'A wig with a smaller lace square at the top (4x4 or 2x2 inches) for a natural middle or side part; quicker and cheaper to install than a frontal.', 'product-category/wigs/closure-wigs/' ),
			array( 'Headband wig', 'A wig attached with a fabric headband instead of lace or glue; the quickest wig to put on and take off.', 'product-category/wigs/headband-wigs/' ),
			array( 'Glueless wig', 'A wig secured with combs, an elastic band or a headband instead of lace glue.', '' ),
			array( 'HD lace', 'A very thin, transparent lace that blends into most skin tones for an invisible hairline.', '' ),
			array( 'Wig density', 'How full a wig is, shown as a percentage such as 130%, 150%, 180% or 200%; higher density means more hair and more volume.', 'wig-density-130-150-180-explained/' ),
			array( 'Bone straight', 'A very sleek, completely straight texture with no wave.', 'product-category/wigs/bone-straight-wigs/' ),
			array( 'Body wave', 'A soft, loose S-shaped wave pattern with natural movement.', '' ),
			array( 'Water curl', 'A defined, wet-look curl pattern, tighter than body wave.', '' ),
			array( 'Jerry curl', 'Small, tight, bouncy spiral curls with lots of volume.', 'product-category/wigs/human-hair-wigs/jerry-curl-wigs/' ),
			array( 'Bob wig', 'A short wig cut between the jaw and the shoulders, often straight or wavy.', 'product-category/wigs/bob-wigs/' ),
			array( 'Pixie wig', 'A very short cropped wig, often curly or tapered, that is light and low-maintenance.', 'product-category/wigs/pixie-wigs/' ),
		);
		$out = array();
		foreach ( $terms as $i => $t ) {
			$d = array(
				'@type'            => 'DefinedTerm',
				'@id'              => $b . '#term-' . sanitize_title( $t[0] ),
				'name'             => $t[0],
				'description'      => $t[1],
				'inDefinedTermSet' => array( '@id' => $b . '#wig-glossary' ),
			);
			if ( '' !== $t[2] ) {
				$d['url'] = $b . $t[2];
			}
			$out[] = $d;
		}
		return array(
			'@type'       => 'DefinedTermSet',
			'@id'         => $b . '#wig-glossary',
			'name'        => 'NURA Beauty wig glossary',
			'description' => 'Plain-English definitions of wig hair types, lace types and textures used at NURA Beauty, Nairobi.',
			'inLanguage'  => 'en-KE',
			'publisher'   => array( '@id' => $b . '#organization' ),
			'hasDefinedTerm' => $out,
		);
	}

	public static function glossary_here() {
		if ( is_front_page() ) {
			return true;
		}
		$slugs = (array) apply_filters( 'nurax_1148_glossary_pages', array( 'human-hair-vs-semi-human-vs-fibre-wigs-kenya', 'wig-questions', 'semi-human-wigs-kenya-guide' ) );
		$obj   = get_queried_object();
		return $obj && isset( $obj->post_name ) && in_array( $obj->post_name, $slugs, true );
	}

	public static function service_node() {
		$b = self::base();
		return array(
			'@type'           => 'Service',
			'@id'             => $b . 'wig-installation-nairobi/#service-installation',
			'name'            => 'Wig installation in Nairobi',
			'serviceType'     => 'Wig installation',
			'description'     => 'Mid-part or side-part wig installation for a NURA wig or your own, at the NURA Beauty studio, Stanbank House, Nairobi CBD. Book and pay online.',
			'url'             => $b . 'wig-installation-nairobi/',
			'provider'        => array( '@id' => $b . '#studio' ),
			'brand'           => array( '@id' => $b . '#organization' ),
			'areaServed'      => array( array( '@type' => 'City', 'name' => 'Nairobi' ), array( '@type' => 'Country', 'name' => 'Kenya' ) ),
			'availableChannel' => array(
				'@type'           => 'ServiceChannel',
				'serviceUrl'      => $b . 'product/wig-installation/',
				'servicePhone'    => '+254714994898',
				'serviceLocation' => array( '@id' => $b . '#studio' ),
			),
			'offers'          => array(
				'@type'         => 'Offer',
				'price'         => '1000',
				'priceCurrency' => 'KES',
				'url'           => $b . 'product/wig-installation/',
				'availability'  => 'https://schema.org/InStock',
			),
		);
	}

	public static function process( $data, $ctx ) {
		$b    = self::base();
		$maps = self::maps_url();
		$drop = array();
		foreach ( $data as $k => $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$t  = self::types( $node );
			$id = isset( $node['@id'] ) ? (string) $node['@id'] : '';
			if ( $ctx['maps'] && ( $id === $b . '#organization' || $id === $b . '#studio' ) ) {
				$node = self::add_same_as( $node, $maps );
			}
			if ( $ctx['author'] && in_array( 'WebSite', $t, true ) && isset( $node['name'] ) && 0 === strcasecmp( $node['name'], 'nura beauty' ) ) {
				$node['name'] = 'NURA Beauty';
			}
			if ( $ctx['author'] && array_intersect( $t, array( 'Article', 'BlogPosting', 'NewsArticle' ) ) && isset( $node['author'] ) ) {
				$aid = is_array( $node['author'] ) && isset( $node['author']['@id'] ) ? (string) $node['author']['@id'] : '';
				if ( '' === $aid || false !== strpos( $aid, '/author/' ) ) {
					$node['author'] = array( '@type' => 'Organization', '@id' => $b . '#organization', 'name' => 'NURA Beauty', 'url' => $b );
				}
			}
			if ( $ctx['author'] && in_array( 'Person', $t, true ) && false !== strpos( $id, '/author/' ) ) {
				$drop[] = $k;
				continue;
			}
			$data[ $k ] = $node;
		}
		foreach ( $drop as $k ) {
			unset( $data[ $k ] );
		}
		if ( $ctx['service'] ) {
			$data['NuraInstallService'] = self::service_node();
		}
		if ( $ctx['glossary'] ) {
			$data['NuraWigGlossary'] = self::glossary();
		}
		if ( $ctx['lang'] ) {
			$data = self::fix_lang( $data );
		}
		return $data;
	}

	public static function graph( $data, $jsonld = null ) {
		if ( ! is_array( $data ) || is_admin() ) {
			return $data;
		}
		$obj = get_queried_object();
		$ctx = array(
			'maps'     => self::on( 'maps' ),
			'author'   => self::on( 'author' ),
			'lang'     => self::on( 'lang' ),
			'service'  => self::on( 'service' ) && $obj && isset( $obj->post_name ) && 'installation' === $obj->post_name && is_page(),
			'glossary' => self::on( 'glossary' ) && self::glossary_here(),
		);
		return self::process( $data, $ctx );
	}
}
NURAX_Schema_1148::init();
