<?php
/**
 * Plugin Name: KC SEO i AI
 * Description: SEO, GEO i AIEO dla sklepu KC System: dane strukturalne (Schema.org), Open Graph, opisy meta, canonical, robots, mapa witryny, llms.txt.
 * Version: 1.0.3
 * Author: KC System
 * Requires PHP: 7.4
 * Text Domain: kc-seo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KCSEO_VERSION', '1.0.3' );

final class KC_SEO {

	/** Dane firmy używane w schema.org, llms.txt i opisach. Można nadpisać filtrem `kcseo_company`. */
	public static function company() {
		return apply_filters( 'kcseo_company', array(
			'name'       => 'KC System',
			'legal_name' => 'KC System Krzysztof Chudzicki',
			'street'     => 'pl. Kilińskiego 2',
			'postcode'   => '35-005',
			'city'       => 'Rzeszów',
			'region'     => 'podkarpackie',
			'country'    => 'PL',
			'phone'      => '+48605950731',
			'phone_view' => '605 950 731',
			'email'      => 'biuro@kc-system.pl',
			'nip'        => '7151705883',
			'regon'      => '061712730',
			'same_as'    => array( 'https://www.kc-system.pl/' ),
			'og_image'   => 'https://kc-system.rzeszow.pl/wp-content/uploads/2026/12/kc-system-og-default.jpg',
			'brands'     => array( 'Galmet', 'Termica' ),
			'free_ship'  => 1000,
		) );
	}

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'start_buffer' ), 0 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ), 20 );
		add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), 20, 2 );
		add_filter( 'woocommerce_structured_data_product', array( __CLASS__, 'product_schema' ), 20, 2 );
		add_filter( 'wp_sitemaps_add_provider', array( __CLASS__, 'sitemap_provider' ), 10, 2 );
		add_filter( 'wp_sitemaps_taxonomies', array( __CLASS__, 'sitemap_taxonomies' ) );
		add_filter( 'wp_sitemaps_posts_query_args', array( __CLASS__, 'sitemap_posts_args' ), 10, 2 );
		add_action( 'parse_request', array( __CLASS__, 'serve_llms' ), 0 );
		foreach ( array( 'save_post', 'woocommerce_update_product', 'woocommerce_update_product_variation', 'edited_product_cat', 'created_product_cat', 'delete_product_cat', 'edited_product_brand', 'created_product_brand', 'delete_product_brand', 'trashed_post' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'flush_cache' ) );
		}
		// Rozgrzewanie cache stron (Cache Enabler): po wyczyszczeniu cache i raz dziennie.
		foreach ( array( 'cache_enabler_complete_cache_cleared', 'cache_enabler_site_cache_cleared', 'cache_enabler_page_cache_cleared' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'schedule_warm' ) );
		}
		add_action( 'kcseo_warm', array( __CLASS__, 'warm_cache' ) );
		add_action( 'kcseo_warm_once', array( __CLASS__, 'warm_cache' ) );
		add_action( 'init', array( __CLASS__, 'ensure_daily_warm' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Rozgrzewanie cache                                                 */
	/* ------------------------------------------------------------------ */

	public static function ensure_daily_warm() {
		if ( ! wp_next_scheduled( 'kcseo_warm' ) ) {
			wp_schedule_event( time() + 300, 'twicedaily', 'kcseo_warm' );
		}
	}

	public static function schedule_warm() {
		// Jedno zdarzenie na kilka wyczyszczeń w krótkim czasie.
		if ( ! wp_next_scheduled( 'kcseo_warm_once' ) ) {
			wp_schedule_single_event( time() + 60, 'kcseo_warm_once' );
		}
	}

	public static function warm_urls() {
		$urls = array( self::home() );
		if ( self::wc() ) {
			$urls[] = get_permalink( self::shop_id() );
			foreach ( array( 'product_cat', 'product_brand' ) as $tax ) {
				if ( ! taxonomy_exists( $tax ) ) {
					continue;
				}
				$terms = get_terms( array( 'taxonomy' => $tax, 'hide_empty' => true ) );
				if ( $terms && ! is_wp_error( $terms ) ) {
					foreach ( $terms as $t ) {
						$urls[] = get_term_link( $t );
					}
				}
			}
			foreach ( (array) wc_get_products( array( 'status' => 'publish', 'limit' => 60, 'return' => 'ids' ) ) as $id ) {
				$urls[] = get_permalink( $id );
			}
		}
		foreach ( get_posts( array( 'post_type' => array( 'post', 'page' ), 'post_status' => 'publish', 'numberposts' => 60, 'fields' => 'ids' ) ) as $id ) {
			if ( ! in_array( (int) $id, self::thin_ids(), true ) ) {
				$urls[] = get_permalink( $id );
			}
		}
		$urls = array_values( array_unique( array_filter( array_map( 'strval', $urls ), function ( $u ) {
			return '' !== $u && 0 === strpos( $u, 'http' );
		} ) ) );
		return array_slice( $urls, 0, 80 );
	}

	public static function warm_cache() {
		$start = time();
		foreach ( self::warm_urls() as $u ) {
			if ( time() - $start > 120 ) {
				break;
			}
			wp_remote_get( $u, array(
				'timeout'     => 20,
				'redirection' => 2,
				'user-agent'  => 'Mozilla/5.0 (compatible; KC-SEO cache warmer)',
				'headers'     => array( 'Accept' => 'text/html,application/xhtml+xml' ),
				'cookies'     => array(),
			) );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Narzędzia                                                          */
	/* ------------------------------------------------------------------ */

	public static function flush_cache() {
		delete_transient( 'kcseo_thin_ids' );
		delete_transient( 'kcseo_llms' );
		delete_transient( 'kcseo_llms_full' );
	}

	public static function clean_text( $html ) {
		$html = preg_replace( '#<(style|script)\b[^>]*>.*?</\1>#si', ' ', (string) $html );
		$html = strip_shortcodes( $html );
		$html = preg_replace( '#<(?:/?(?:p|div|br|li|ul|ol|h[1-6]|tr|td|th|section|article|table)\b)[^>]*>#i', ' ', $html );
		$html = wp_strip_all_tags( $html );
		$html = html_entity_decode( $html, ENT_QUOTES, 'UTF-8' );
		$html = preg_replace( '/\s+/u', ' ', $html );
		return trim( $html );
	}

	public static function trim_text( $text, $max = 158 ) {
		$text = trim( $text );
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut = mb_substr( $text, 0, $max );
		$sp  = mb_strrpos( $cut, ' ' );
		if ( false !== $sp && $sp > $max * 0.6 ) {
			$cut = mb_substr( $cut, 0, $sp );
		}
		return rtrim( $cut, " ,.;:-–" ) . '…';
	}

	private static function home() {
		return trailingslashit( home_url() );
	}

	private static function wc() {
		return function_exists( 'WC' ) && function_exists( 'wc_get_product' );
	}

	private static function shop_id() {
		return self::wc() ? (int) wc_get_page_id( 'shop' ) : 0;
	}

	/** Strony o małej ilości treści (puste, techniczne), które nie powinny być indeksowane. */
	public static function thin_ids() {
		$ids = get_transient( 'kcseo_thin_ids' );
		if ( false !== $ids ) {
			return $ids;
		}
		global $wpdb;
		$ids  = array();
		$rows = $wpdb->get_results( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish'" );
		$keep = array( (int) get_option( 'page_on_front' ), self::shop_id() );
		foreach ( (array) $rows as $row ) {
			if ( in_array( (int) $row->ID, $keep, true ) ) {
				continue;
			}
			if ( mb_strlen( self::clean_text( $row->post_content ) ) < 150 ) {
				$ids[] = (int) $row->ID;
			}
		}
		if ( self::wc() ) {
			foreach ( array( 'cart', 'checkout', 'myaccount' ) as $p ) {
				$id = (int) wc_get_page_id( $p );
				if ( $id > 0 ) {
					$ids[] = $id;
				}
			}
		}
		$ids = array_values( array_unique( $ids ) );
		set_transient( 'kcseo_thin_ids', $ids, 12 * HOUR_IN_SECONDS );
		return $ids;
	}

	/* ------------------------------------------------------------------ */
	/* Robots, mapa witryny, robots.txt                                   */
	/* ------------------------------------------------------------------ */

	public static function robots( $robots ) {
		try {
			$noindex = false;
			if ( is_singular( 'page' ) && in_array( (int) get_queried_object_id(), self::thin_ids(), true ) ) {
				$noindex = true;
			}
			if ( self::wc() ) {
				if ( is_tax( array( 'product_cat', 'product_brand' ) ) && ! is_paged() ) {
					global $wp_query;
					if ( 0 === (int) $wp_query->found_posts ) {
						$noindex = true;
					}
				}
				if ( is_tax( 'product_tag' ) ) {
					$noindex = true;
				}
				if ( is_shop() || is_product_taxonomy() ) {
					foreach ( array( 'orderby', 'min_price', 'max_price', 'products-per-page', 'rating_filter' ) as $q ) {
						if ( isset( $_GET[ $q ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
							$noindex = true;
						}
					}
					foreach ( array_keys( $_GET ) as $k ) { // phpcs:ignore WordPress.Security.NonceVerification
						if ( 0 === strpos( (string) $k, 'filter_' ) ) {
							$noindex = true;
						}
					}
				}
			}
			if ( $noindex ) {
				$robots['noindex'] = true;
				$robots['follow']  = true;
				unset( $robots['max-image-preview'] );
			} else {
				$robots['max-snippet']       = '-1';
				$robots['max-video-preview'] = '-1';
			}
		} catch ( \Throwable $e ) {
			// bez zmian
		}
		return $robots;
	}

	public static function robots_txt( $output, $public ) {
		if ( ! $public ) {
			return $output;
		}
		$add  = "\n# KC SEO: parametry sortowania, filtrowania i wyszukiwarka nie sa indeksowane\n";
		$add .= "User-agent: *\n";
		foreach ( array( '/*?orderby=', '/*&orderby=', '/*?products-per-page=', '/*?min_price=', '/*?max_price=', '/*?filter_', '/*?s=', '/?s=' ) as $rule ) {
			$add .= 'Disallow: ' . $rule . "\n";
		}
		$add .= "\n# Informacje dla asystentow AI i agentow: " . self::home() . "llms.txt\n";
		return rtrim( $output ) . "\n" . $add;
	}

	public static function sitemap_provider( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	}

	public static function sitemap_taxonomies( $taxonomies ) {
		unset( $taxonomies['category'], $taxonomies['post_tag'], $taxonomies['product_tag'] );
		return $taxonomies;
	}

	public static function sitemap_posts_args( $args, $post_type ) {
		if ( 'page' === $post_type ) {
			$ex = self::thin_ids();
			if ( $ex ) {
				$args['post__not_in'] = array_merge( isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array(), $ex );
			}
		}
		return $args;
	}

	/* ------------------------------------------------------------------ */
	/* Bufor HTML: wstrzykiwanie meta i danych strukturalnych             */
	/* ------------------------------------------------------------------ */

	public static function start_buffer() {
		if ( is_admin() || is_feed() || is_robots() || is_trackback() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}
		ob_start( array( __CLASS__, 'filter_html' ) );
	}

	public static function filter_html( $html ) {
		if ( ! is_string( $html ) || false === stripos( $html, '</head>' ) || false === stripos( $html, '<html' ) ) {
			return $html;
		}
		try {
			$orig = $html;
			// Mniej ujawniania wersji.
			$html = preg_replace( '#<meta name=["\']generator["\'][^>]*>\s*#i', '', $html );
			// Stary, uproszczony blok OnlineStore zastępujemy pełnym grafem.
			$html = preg_replace_callback(
				'#<script type=["\']application/ld\+json["\'][^>]*>(.*?)</script>\s*#si',
				function ( $m ) {
					return ( false !== strpos( $m[1], '"OnlineStore"' ) && false !== strpos( $m[1], '#online-store' ) ) ? '' : $m[0];
				},
				$html
			);
			// Strona główna: starszy opis meta (z motywu/ustawień) zastępujemy opisem KC SEO.
			if ( is_front_page() && self::description() ) {
				$hp = stripos( $html, '</head>' );
				if ( false !== $hp ) {
					$h    = substr( $html, 0, $hp );
					$h    = preg_replace( '#<meta\s+name=["\']description["\'][^>]*>\s*#i', '', $h );
					$h    = preg_replace( '#<meta\s+(property|name)=["\'](og:description|twitter:description)["\'][^>]*>\s*#i', '', $h );
					$html = $h . substr( $html, $hp );
				}
			}
			$pos = stripos( $html, '</head>' );
			if ( false === $pos ) {
				return $orig;
			}
			$head = substr( $html, 0, $pos );
			$add  = self::build_head( $head, $html );
			if ( '' === $add ) {
				return $html;
			}
			return $head . "\n<!-- KC SEO " . KCSEO_VERSION . " -->\n" . $add . "<!-- /KC SEO -->\n" . substr( $html, $pos );
		} catch ( \Throwable $e ) {
			return $html;
		}
	}

	private static function build_head( $head, $html ) {
		$out  = '';
		$has  = function ( $re ) use ( $head ) {
			return (bool) preg_match( $re, $head );
		};
		$desc = self::description();
		if ( $desc && ! $has( '#<meta[^>]+name=["\']description["\']#i' ) ) {
			$out .= '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
		}
		$canon = self::canonical();
		if ( $canon && ! $has( '#<link[^>]+rel=["\']canonical["\']#i' ) ) {
			$out .= '<link rel="canonical" href="' . esc_url( $canon ) . '">' . "\n";
		}
		if ( ! $has( '#property=["\']og:title["\']#i' ) ) {
			$out .= self::social( $desc, $canon );
		}
		$out .= self::jsonld( $html );
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Opis, canonical                                                    */
	/* ------------------------------------------------------------------ */

	public static function description() {
		$d = '';
		if ( is_singular() ) {
			$p = get_queried_object();
			if ( $p ) {
				$d = self::clean_text( $p->post_excerpt );
				if ( mb_strlen( $d ) < 60 ) {
					$d = self::clean_text( $p->post_content );
				}
			}
			if ( is_front_page() ) {
				$d = 'Zbiorniki buforowe i zasobniki c.w.u. Galmet i Termica do pomp ciepła. Sklep KC System z Rzeszowa: ceny brutto, dostawa gratis na Podkarpaciu od 1000 zł, doradztwo techniczne.';
			}
		} elseif ( self::wc() && is_shop() ) {
			$d = 'Zbiorniki buforowe CO i zasobniki c.w.u. Galmet i Termica, emaliowane i ze stali nierdzewnej. Ceny brutto, dostawa paletowa, gratis na Podkarpaciu od 1000 zł.';
		} elseif ( is_tax() || is_category() || is_tag() ) {
			$t = get_queried_object();
			if ( $t && ! is_wp_error( $t ) ) {
				$d = self::clean_text( term_description( $t->term_id, $t->taxonomy ) );
				if ( mb_strlen( $d ) < 60 ) {
					$d = $t->name . ' w sklepie KC System. Sprawdź pojemności, wymiary i ceny brutto. Dostawa paletowa, doradztwo techniczne, obsługa firm z fakturą VAT.';
				}
			}
		}
		return self::trim_text( $d );
	}

	public static function canonical() {
		$url = '';
		if ( is_404() || is_search() ) {
			return '';
		}
		if ( is_front_page() ) {
			return self::home();
		}
		if ( is_singular() ) {
			return (string) get_permalink();
		}
		if ( self::wc() && is_shop() ) {
			$url = get_permalink( self::shop_id() );
		} elseif ( is_tax() || is_category() || is_tag() ) {
			$url = get_term_link( get_queried_object() );
		} elseif ( is_post_type_archive() ) {
			$url = get_post_type_archive_link( get_post_type() );
		} elseif ( is_home() ) {
			$url = get_permalink( (int) get_option( 'page_for_posts' ) );
		}
		if ( ! $url || is_wp_error( $url ) ) {
			return '';
		}
		$paged = (int) get_query_var( 'paged' );
		if ( $paged > 1 ) {
			$url = trailingslashit( $url ) . user_trailingslashit( 'page/' . $paged, 'paged' );
		}
		return $url;
	}

	/* ------------------------------------------------------------------ */
	/* Open Graph / Twitter                                               */
	/* ------------------------------------------------------------------ */

	private static function image() {
		$c   = self::company();
		$img = array( 'url' => $c['og_image'], 'w' => 1200, 'h' => 630 );
		$id  = 0;
		if ( is_singular() ) {
			$id = (int) get_post_thumbnail_id( get_queried_object_id() );
		} elseif ( is_tax( array( 'product_cat', 'product_brand' ) ) ) {
			$id = (int) get_term_meta( get_queried_object_id(), 'thumbnail_id', true );
		}
		if ( $id ) {
			$src = wp_get_attachment_image_src( $id, 'full' );
			if ( $src ) {
				$img = array( 'url' => $src[0], 'w' => (int) $src[1], 'h' => (int) $src[2] );
			}
		}
		return $img;
	}

	private static function social( $desc, $canon ) {
		$c     = self::company();
		$title = is_singular() ? get_the_title( get_queried_object_id() ) : wp_get_document_title();
		$title = wp_strip_all_tags( html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) );
		$type  = 'website';
		if ( is_singular( 'product' ) ) {
			$type = 'product';
		} elseif ( is_singular( 'post' ) ) {
			$type = 'article';
		}
		$url = $canon ? $canon : self::home();
		$img = self::image();
		$m   = array(
			array( 'property', 'og:locale', 'pl_PL' ),
			array( 'property', 'og:type', $type ),
			array( 'property', 'og:site_name', $c['name'] . ' – sklep instalacyjny' ),
			array( 'property', 'og:title', $title ),
			array( 'property', 'og:url', $url ),
			array( 'property', 'og:image', $img['url'] ),
			array( 'property', 'og:image:width', (string) $img['w'] ),
			array( 'property', 'og:image:height', (string) $img['h'] ),
			array( 'name', 'twitter:card', 'summary_large_image' ),
			array( 'name', 'twitter:title', $title ),
			array( 'name', 'twitter:image', $img['url'] ),
		);
		if ( $desc ) {
			$m[] = array( 'property', 'og:description', $desc );
			$m[] = array( 'name', 'twitter:description', $desc );
		}
		if ( 'product' === $type && self::wc() ) {
			$p = wc_get_product( get_queried_object_id() );
			if ( $p ) {
				$m[] = array( 'property', 'product:price:amount', wc_format_decimal( wc_get_price_to_display( $p ), 2 ) );
				$m[] = array( 'property', 'product:price:currency', get_woocommerce_currency() );
				$m[] = array( 'property', 'product:availability', $p->is_in_stock() ? 'in stock' : 'out of stock' );
			}
		}
		$out = '';
		foreach ( $m as $row ) {
			$out .= '<meta ' . $row[0] . '="' . esc_attr( $row[1] ) . '" content="' . esc_attr( $row[2] ) . '">' . "\n";
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* JSON-LD                                                            */
	/* ------------------------------------------------------------------ */

	private static function org_node() {
		$c    = self::company();
		$home = self::home();
		$node = array(
			'@type'        => 'OnlineStore',
			'@id'          => $home . '#online-store',
			'name'         => $c['name'],
			'legalName'    => $c['legal_name'],
			'url'          => $home,
			'logo'         => array(
				'@type'  => 'ImageObject',
				'@id'    => $home . '#logo',
				'url'    => $home . 'wp-content/uploads/2021/09/cropped-business_logo.png',
				'width'  => 542,
				'height' => 259,
			),
			'image'        => $c['og_image'],
			'description'  => 'Sklep instalacyjny z Rzeszowa: bufory CO, zasobniki i wymienniki c.w.u. oraz akcesoria do pomp ciepła. Sprzedaż wysyłkowa, główny obszar dostaw: Podkarpacie.',
			'telephone'    => $c['phone'],
			'email'        => $c['email'],
			'taxID'        => $c['nip'],
			'address'      => array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => $c['street'],
				'postalCode'      => $c['postcode'],
				'addressLocality' => $c['city'],
				'addressRegion'   => $c['region'],
				'addressCountry'  => $c['country'],
			),
			'areaServed'   => array(
				array( '@type' => 'AdministrativeArea', 'name' => 'województwo podkarpackie' ),
				array( '@type' => 'Country', 'name' => 'Polska' ),
			),
			'contactPoint' => array(
				array(
					'@type'             => 'ContactPoint',
					'contactType'       => 'customer service',
					'telephone'         => $c['phone'],
					'email'             => $c['email'],
					'areaServed'        => 'PL',
					'availableLanguage' => 'pl',
				),
			),
			'knowsAbout'   => array( 'zbiorniki buforowe CO', 'zasobniki c.w.u.', 'wymienniki ciepła do pomp ciepła', 'instalacje grzewcze', 'pompy ciepła', 'rekuperacja' ),
			'sameAs'       => $c['same_as'],
		);
		if ( self::wc() ) {
			$ret = get_page_by_path( 'zwroty-i-reklamacje' );
			$node['hasMerchantReturnPolicy'] = array(
				'@type'                => 'MerchantReturnPolicy',
				'applicableCountry'    => 'PL',
				'returnPolicyCountry'  => 'PL',
				'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
				'merchantReturnDays'   => 14,
				'returnMethod'         => 'https://schema.org/ReturnByMail',
			);
			if ( $ret ) {
				$node['hasMerchantReturnPolicy']['merchantReturnLink'] = get_permalink( $ret );
			}
		}
		return $node;
	}

	private static function crumbs() {
		$home  = self::home();
		$items = array( array( 'Strona główna', $home ) );
		if ( is_front_page() || is_404() || is_search() ) {
			return array();
		}
		if ( is_singular( 'product' ) ) {
			$items[] = array( 'Sklep', get_permalink( self::shop_id() ) );
			$terms   = get_the_terms( get_queried_object_id(), 'product_cat' );
			if ( $terms && ! is_wp_error( $terms ) ) {
				$best = null;
				$max  = -1;
				foreach ( $terms as $t ) {
					$depth = count( get_ancestors( $t->term_id, 'product_cat' ) );
					if ( $depth > $max ) {
						$max  = $depth;
						$best = $t;
					}
				}
				$chain = array_reverse( get_ancestors( $best->term_id, 'product_cat' ) );
				foreach ( $chain as $aid ) {
					$a       = get_term( $aid, 'product_cat' );
					$items[] = array( $a->name, get_term_link( $a ) );
				}
				$items[] = array( $best->name, get_term_link( $best ) );
			}
			$items[] = array( get_the_title( get_queried_object_id() ), get_permalink( get_queried_object_id() ) );
		} elseif ( self::wc() && is_shop() ) {
			$items[] = array( 'Sklep', get_permalink( self::shop_id() ) );
		} elseif ( is_tax( 'product_cat' ) ) {
			$items[] = array( 'Sklep', get_permalink( self::shop_id() ) );
			$t       = get_queried_object();
			foreach ( array_reverse( get_ancestors( $t->term_id, 'product_cat' ) ) as $aid ) {
				$a       = get_term( $aid, 'product_cat' );
				$items[] = array( $a->name, get_term_link( $a ) );
			}
			$items[] = array( $t->name, get_term_link( $t ) );
		} elseif ( is_tax( 'product_brand' ) ) {
			$t       = get_queried_object();
			$items[] = array( 'Sklep', get_permalink( self::shop_id() ) );
			$items[] = array( 'Marka ' . $t->name, get_term_link( $t ) );
		} elseif ( is_singular() ) {
			foreach ( array_reverse( get_post_ancestors( get_queried_object_id() ) ) as $pid ) {
				$items[] = array( get_the_title( $pid ), get_permalink( $pid ) );
			}
			$items[] = array( get_the_title( get_queried_object_id() ), get_permalink( get_queried_object_id() ) );
		} else {
			return array();
		}
		return $items;
	}

	private static function page_type() {
		if ( is_singular( 'product' ) ) {
			return 'ItemPage';
		}
		if ( ( self::wc() && is_shop() ) || is_tax( array( 'product_cat', 'product_brand' ) ) ) {
			return 'CollectionPage';
		}
		if ( is_page() ) {
			$slug = get_post_field( 'post_name', get_queried_object_id() );
			if ( 'kontakt' === $slug ) {
				return 'ContactPage';
			}
			if ( 'about-us' === $slug ) {
				return 'AboutPage';
			}
			if ( 'faq' === $slug ) {
				return 'FAQPage';
			}
		}
		return 'WebPage';
	}

	private static function jsonld( $html ) {
		if ( is_404() || is_search() ) {
			return '';
		}
		$home  = self::home();
		$url   = self::canonical();
		$url   = $url ? $url : $home;
		$nodes = array();
		$nodes[] = self::org_node();
		$nodes[] = array(
			'@type'           => 'WebSite',
			'@id'             => $home . '#website',
			'url'             => $home,
			'name'            => 'KC System – sklep instalacyjny',
			'inLanguage'      => 'pl-PL',
			'publisher'       => array( '@id' => $home . '#online-store' ),
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => array( '@type' => 'EntryPoint', 'urlTemplate' => $home . '?s={search_term_string}&post_type=product' ),
				'query-input' => 'required name=search_term_string',
			),
		);
		$page = array(
			'@type'      => self::page_type(),
			'@id'        => $url . '#webpage',
			'url'        => $url,
			'name'       => wp_strip_all_tags( html_entity_decode( is_singular() ? get_the_title( get_queried_object_id() ) : wp_get_document_title(), ENT_QUOTES, 'UTF-8' ) ),
			'isPartOf'   => array( '@id' => $home . '#website' ),
			'inLanguage' => 'pl-PL',
			'about'      => array( '@id' => $home . '#online-store' ),
		);
		$desc = self::description();
		if ( $desc ) {
			$page['description'] = $desc;
		}
		if ( is_singular() ) {
			$page['datePublished'] = get_the_date( 'c', get_queried_object_id() );
			$page['dateModified']  = get_the_modified_date( 'c', get_queried_object_id() );
		}
		$img = self::image();
		$page['primaryImageOfPage'] = array( '@type' => 'ImageObject', 'url' => $img['url'] );
		if ( is_singular( 'product' ) ) {
			$page['mainEntity'] = array( '@id' => $url . '#product' );
		}
		$crumbs = ( false === strpos( $html, '"BreadcrumbList"' ) ) ? self::crumbs() : array();
		if ( $crumbs ) {
			$list = array();
			foreach ( $crumbs as $i => $c ) {
				$list[] = array(
					'@type'    => 'ListItem',
					'position' => $i + 1,
					'name'     => wp_strip_all_tags( html_entity_decode( $c[0], ENT_QUOTES, 'UTF-8' ) ),
					'item'     => $c[1],
				);
			}
			$nodes_bc = array(
				'@type'           => 'BreadcrumbList',
				'@id'             => $url . '#breadcrumb',
				'itemListElement' => $list,
			);
			$page['breadcrumb'] = array( '@id' => $url . '#breadcrumb' );
		}
		// Lista produktów na stronach kolekcji.
		$nodes_list = null;
		if ( self::wc() && ( is_shop() || is_tax( array( 'product_cat', 'product_brand' ) ) ) ) {
			global $wp_query;
			$els = array();
			$pos = 0;
			foreach ( (array) $wp_query->posts as $p ) {
				if ( 'product' !== $p->post_type || $pos >= 24 ) {
					continue;
				}
				$pos++;
				$els[] = array(
					'@type'    => 'ListItem',
					'position' => $pos,
					'url'      => get_permalink( $p ),
					'name'     => wp_strip_all_tags( get_the_title( $p ) ),
				);
			}
			if ( $els ) {
				$nodes_list = array(
					'@type'           => 'ItemList',
					'@id'             => $url . '#itemlist',
					'itemListElement' => $els,
				);
				$page['mainEntity'] = array( '@id' => $url . '#itemlist' );
			}
		}
		if ( is_tax( 'product_brand' ) ) {
			$bt            = get_queried_object();
			$page['about'] = array( '@type' => 'Brand', 'name' => $bt->name );
		}
		$nodes[] = $page;
		if ( isset( $nodes_bc ) ) {
			$nodes[] = $nodes_bc;
		}
		if ( $nodes_list ) {
			$nodes[] = $nodes_list;
		}
		$graph = array( '@context' => 'https://schema.org', '@graph' => $nodes );
		$json  = wp_json_encode( $graph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! $json ) {
			return '';
		}
		$json = str_replace( '</', '<\/', $json );
		return '<script type="application/ld+json" class="kcseo-schema">' . $json . '</script>' . "\n";
	}

	/* ------------------------------------------------------------------ */
	/* Product schema (rozszerzenie danych WooCommerce)                   */
	/* ------------------------------------------------------------------ */

	private static function brand_of( $product ) {
		$id = $product->get_id();
		$t  = get_the_terms( $id, 'product_brand' );
		if ( $t && ! is_wp_error( $t ) ) {
			return $t[0]->name;
		}
		$known = array_map( 'mb_strtolower', self::company()['brands'] );
		$tags  = get_the_terms( $id, 'product_tag' );
		if ( $tags && ! is_wp_error( $tags ) ) {
			foreach ( $tags as $tag ) {
				if ( in_array( mb_strtolower( $tag->name ), $known, true ) ) {
					return $tag->name;
				}
			}
		}
		foreach ( self::company()['brands'] as $b ) {
			if ( false !== mb_stripos( $product->get_name(), $b ) ) {
				return $b;
			}
		}
		return '';
	}

	private static function avail( $p ) {
		if ( ! $p->is_in_stock() ) {
			return 'https://schema.org/OutOfStock';
		}
		return $p->is_on_backorder() ? 'https://schema.org/BackOrder' : 'https://schema.org/InStock';
	}

	private static function gtin_of( $p ) {
		if ( method_exists( $p, 'get_global_unique_id' ) ) {
			$g = preg_replace( '/\D/', '', (string) $p->get_global_unique_id() );
			if ( in_array( strlen( $g ), array( 8, 12, 13, 14 ), true ) ) {
				return $g;
			}
		}
		return '';
	}

	public static function product_schema( $markup, $product ) {
		try {
			if ( ! is_array( $markup ) || ! $product ) {
				return $markup;
			}
			$home     = self::home();
			$cur      = get_woocommerce_currency();
			$valid    = ( (int) gmdate( 'Y' ) + 1 ) . '-12-31';
			$seller   = array( '@id' => $home . '#online-store' );
			$permalink = $product->get_permalink();
			$brand    = self::brand_of( $product );
			if ( $brand ) {
				$markup['brand'] = array( '@type' => 'Brand', 'name' => $brand );
			}
			$props = array();
			foreach ( $product->get_attributes() as $attr ) {
				if ( ! is_object( $attr ) || ! $attr->get_visible() ) {
					continue;
				}
				$vals = $attr->is_taxonomy() ? wc_get_product_terms( $product->get_id(), $attr->get_name(), array( 'fields' => 'names' ) ) : $attr->get_options();
				$vals = array_filter( array_map( 'strval', (array) $vals ) );
				if ( $vals ) {
					$props[] = array( '@type' => 'PropertyValue', 'name' => wc_attribute_label( $attr->get_name() ), 'value' => implode( ', ', $vals ) );
				}
			}
			if ( $props ) {
				$markup['additionalProperty'] = $props;
			}
			if ( $product->is_type( 'variable' ) ) {
				$offers = array();
				$prices = array();
				$any    = false;
				foreach ( array_slice( $product->get_children(), 0, 60 ) as $vid ) {
					$v = wc_get_product( $vid );
					if ( ! $v || 'publish' !== $v->get_status() || '' === $v->get_price() ) {
						continue;
					}
					$price    = (float) wc_get_price_to_display( $v );
					$prices[] = $price;
					$in       = $v->is_in_stock();
					$any      = $any || $in;
					$o        = array(
						'@type'           => 'Offer',
						'name'            => trim( $product->get_name() . ' – ' . wc_get_formatted_variation( $v, true ) ),
						'sku'             => $v->get_sku(),
						'url'             => $permalink,
						'price'           => wc_format_decimal( $price, 2 ),
						'priceCurrency'   => $cur,
						'availability'    => self::avail( $v ),
						'itemCondition'   => 'https://schema.org/NewCondition',
						'priceValidUntil' => $valid,
						'seller'          => $seller,
					);
					if ( $v->get_sku() ) {
						$o['mpn'] = $v->get_sku();
					}
					$g = self::gtin_of( $v );
					if ( $g ) {
						$o['gtin'] = $g;
					}
					$offers[] = $o;
				}
				if ( $prices ) {
					$markup['offers'] = array( array(
						'@type'           => 'AggregateOffer',
						'priceCurrency'   => $cur,
						'lowPrice'        => wc_format_decimal( min( $prices ), 2 ),
						'highPrice'       => wc_format_decimal( max( $prices ), 2 ),
						'offerCount'      => count( $offers ),
						'availability'    => $any ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
						'itemCondition'   => 'https://schema.org/NewCondition',
						'priceValidUntil' => $valid,
						'url'             => $permalink,
						'seller'          => $seller,
						'offers'          => $offers,
					) );
				}
			} else {
				$g = self::gtin_of( $product );
				if ( $g ) {
					$markup['gtin'] = $g;
				}
				if ( $product->get_sku() ) {
					$markup['mpn'] = $product->get_sku();
				}
				if ( ! empty( $markup['offers'] ) && is_array( $markup['offers'] ) ) {
					foreach ( $markup['offers'] as $i => $o ) {
						if ( is_array( $o ) ) {
							$markup['offers'][ $i ]['itemCondition'] = 'https://schema.org/NewCondition';
							$markup['offers'][ $i ]['seller']        = $seller;
						}
					}
				}
			}
		} catch ( \Throwable $e ) {
			// zwracamy to, co przygotował WooCommerce
		}
		return $markup;
	}

	/* ------------------------------------------------------------------ */
	/* llms.txt                                                           */
	/* ------------------------------------------------------------------ */

	public static function serve_llms() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$base = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$rel  = ltrim( substr( $path, strlen( rtrim( $base, '/' ) ) ), '/' );
		if ( 'llms.txt' !== $rel && 'llms-full.txt' !== $rel ) {
			return;
		}
		$full = 'llms-full.txt' === $rel;
		$key  = $full ? 'kcseo_llms_full' : 'kcseo_llms';
		$body = get_transient( $key );
		if ( false === $body ) {
			try {
				$body = self::build_llms( $full );
			} catch ( \Throwable $e ) {
				return;
			}
			set_transient( $key, $body, 6 * HOUR_IN_SECONDS );
		}
		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Cache-Control: public, max-age=3600' );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	private static function page_link( $slug ) {
		$p = get_page_by_path( $slug );
		return ( $p && 'publish' === $p->post_status ) ? array( get_the_title( $p ), get_permalink( $p ) ) : null;
	}

	private static function pln( $v ) {
		return number_format( (float) $v, 2, ',', ' ' ) . ' zł';
	}

	private static function build_llms( $full ) {
		$c    = self::company();
		$home = self::home();
		$L    = array();
		$L[]  = '# KC System – sklep instalacyjny';
		$L[]  = '';
		$L[]  = '> Sklep internetowy z Rzeszowa (' . $c['legal_name'] . '). Bufory CO, zasobniki i wymienniki c.w.u. (emaliowane i ze stali nierdzewnej) oraz akcesoria do pomp ciepła. Ceny w sklepie są podawane w złotych brutto (z VAT 23%). Sprzedaż wysyłkowa, główny obszar dostaw: Podkarpacie. Obsługujemy klientów indywidualnych i firmy (faktura VAT z NIP).';
		$L[]  = '';
		$L[]  = '## Firma i kontakt';
		$L[]  = '- Nazwa: ' . $c['legal_name'];
		$L[]  = '- Adres do korespondencji: ' . $c['street'] . ', ' . $c['postcode'] . ' ' . $c['city'] . ', Polska (sklep nie prowadzi odbioru osobistego)';
		$L[]  = '- Telefon: ' . $c['phone_view'] . ' (' . $c['phone'] . ')';
		$L[]  = '- E-mail: ' . $c['email'];
		$L[]  = '- NIP: ' . $c['nip'] . ', REGON: ' . $c['regon'];
		$L[]  = '- Strona firmowa: ' . $c['same_as'][0];
		$L[]  = '';
		$L[]  = '## Dostawa i zakupy';
		$L[]  = '- Dostawa na terenie województwa podkarpackiego jest bezpłatna od ' . number_format( $c['free_ship'], 0, ',', ' ' ) . ' zł brutto wartości zamówienia, także w przypadku dostaw paletowych.';
		$L[]  = '- Poniżej tego progu oraz poza Podkarpaciem koszt zależy od adresu dostawy, gabarytu i wagi. Koszt jest liczony według adresu dostawy i widoczny w koszyku przed zapłatą.';
		$L[]  = '- Duże zbiorniki są wysyłane na paletach. Dostawa na budowę wymaga potwierdzenia warunków rozładunku.';
		$L[]  = '- Firmy: w zamówieniu należy zaznaczyć zakup jako firma i podać nazwę oraz NIP. Po podsumowaniu widoczne jest rozbicie na netto, VAT i brutto.';
		$L[]  = '- Konsumentom przysługuje ustawowe prawo odstąpienia od umowy zawartej na odległość w ciągu 14 dni (szczegóły w regulaminie).';
		$L[]  = '';
		if ( self::wc() ) {
			$cats = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true, 'parent' => 0 ) );
			if ( $cats && ! is_wp_error( $cats ) ) {
				$L[] = '## Kategorie';
				foreach ( $cats as $t ) {
					$line = '- [' . $t->name . '](' . get_term_link( $t ) . ')';
					$d    = self::trim_text( self::clean_text( term_description( $t->term_id, 'product_cat' ) ), 160 );
					$L[]  = $d ? $line . ': ' . $d : $line;
				}
				$L[] = '';
			}
			if ( taxonomy_exists( 'product_brand' ) ) {
				$brands = get_terms( array( 'taxonomy' => 'product_brand', 'hide_empty' => true ) );
				if ( $brands && ! is_wp_error( $brands ) ) {
					$L[] = '## Marki';
					foreach ( $brands as $t ) {
						$line = '- [' . $t->name . '](' . get_term_link( $t ) . ')';
						$d    = self::trim_text( self::clean_text( term_description( $t->term_id, 'product_brand' ) ), 200 );
						$L[]  = $d ? $line . ': ' . $d : $line;
					}
					$L[] = '';
				}
			}
			$ids = wc_get_products( array( 'status' => 'publish', 'limit' => 100, 'return' => 'ids', 'orderby' => 'title', 'order' => 'ASC' ) );
			if ( $ids ) {
				$L[] = '## Produkty';
				foreach ( $ids as $id ) {
					$p = wc_get_product( $id );
					if ( ! $p ) {
						continue;
					}
					$price = $p->is_type( 'variable' ) ? $p->get_variation_price( 'min', true ) : wc_get_price_to_display( $p );
					$max   = $p->is_type( 'variable' ) ? $p->get_variation_price( 'max', true ) : $price;
					$short = self::trim_text( self::clean_text( $p->get_short_description() ), 220 );
					$line  = '- [' . $p->get_name() . '](' . get_permalink( $id ) . '): ' . ( $short ? $short . ' ' : '' );
					if ( '' !== (string) $price ) {
						$line .= ( $max > $price ? 'Cena brutto od ' . self::pln( $price ) . ' do ' . self::pln( $max ) . '.' : 'Cena brutto ' . self::pln( $price ) . '.' );
					}
					$L[] = trim( $line );
					if ( $full && $p->is_type( 'variable' ) ) {
						foreach ( $p->get_children() as $vid ) {
							$v = wc_get_product( $vid );
							if ( ! $v || 'publish' !== $v->get_status() ) {
								continue;
							}
							$L[] = '  - ' . wc_get_formatted_variation( $v, true ) . ' | kod ' . $v->get_sku() . ' | ' . self::pln( wc_get_price_to_display( $v ) ) . ' brutto' . ( $v->is_in_stock() ? '' : ' | niedostępny' );
						}
					}
				}
				$L[] = '';
			}
		}
		$posts = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => 20 ) );
		if ( $posts ) {
			$L[] = '## Poradniki';
			foreach ( $posts as $po ) {
				$ex  = self::trim_text( self::clean_text( $po->post_excerpt ? $po->post_excerpt : $po->post_content ), 180 );
				$L[] = '- [' . get_the_title( $po ) . '](' . get_permalink( $po ) . ')' . ( $ex ? ': ' . $ex : '' );
			}
			$L[] = '';
		}
		$L[]   = '## Informacje i zasady';
		$pages = array( 'czas-dostawy', 'formy-platnosci', 'zwroty-i-reklamacje', 'regulamin-sklepu', 'faq', 'doradztwo-techniczne', 'jak-kupowac', 'gwarancja-i-serwis', 'kontakt', 'about-us', 'polityka-prywatnosci-2' );
		foreach ( $pages as $slug ) {
			$pl = self::page_link( $slug );
			if ( $pl ) {
				$L[] = '- [' . $pl[0] . '](' . $pl[1] . ')';
			}
		}
		$L[] = '';
		$L[] = '## Dane maszynowe';
		$L[] = '- [Mapa witryny](' . $home . 'wp-sitemap.xml)';
		$L[] = '- [Publiczne API produktów WooCommerce Store API](' . $home . 'wp-json/wc/store/v1/products)';
		if ( ! $full ) {
			$L[] = '- [Wersja rozszerzona z wariantami i kodami](' . $home . 'llms-full.txt)';
		}
		return implode( "\n", $L ) . "\n";
	}
}

KC_SEO::init();

register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'kcseo_warm' );
	wp_clear_scheduled_hook( 'kcseo_warm_once' );
} );
