<?php
/**
 * Panel administracyjny: ustawienia i diagnostyka (WooCommerce → KC Dostawa).
 *
 * @package KC_Dostawa
 */

defined( 'ABSPATH' ) || exit;

/**
 * Strony w panelu, akcje admin-post, zbieranie danych diagnostycznych.
 */
final class KCD_Admin {

	const SLUG = 'kc-dostawa';

	/**
	 * Podpina hooki panelu.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_kcd_clear_cache', array( __CLASS__, 'handle_clear_cache' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'add_option_' . KCD_Settings::OPTION, array( 'KCD_Rates', 'flush_rate_cache' ) );
		add_action( 'update_option_' . KCD_Settings::OPTION, array( 'KCD_Rates', 'flush_rate_cache' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( KCD_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Link "Ustawienia" na liście wtyczek.
	 *
	 * @param array $links Linki.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Ustawienia', 'kc-dostawa' ) . '</a>' );
		return $links;
	}

	/**
	 * Adres strony ustawień.
	 *
	 * @param string $tab Zakładka.
	 * @return string
	 */
	public static function url( $tab = 'settings' ) {
		return add_query_arg(
			array(
				'page' => self::SLUG,
				'tab'  => $tab,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Pozycja menu.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'KC Dostawa', 'kc-dostawa' ),
			__( 'KC Dostawa', 'kc-dostawa' ),
			'manage_woocommerce',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Rejestruje opcję w Settings API.
	 */
	public static function register_settings() {
		register_setting(
			'kcd_group',
			KCD_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'KCD_Settings', 'sanitize' ),
				'default'           => KCD_Settings::defaults(),
			)
		);
	}

	/**
	 * Ostrzeżenie o starej wtyczce, która też modyfikuje stawki.
	 */
	public static function notices() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( class_exists( 'KC_Shipping_Rules' ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'KC Dostawa: aktywna jest też wtyczka „KC Shipping Rules". Obie modyfikują stawki dostawy. Wyłącz starą, gdy KC Dostawa działa poprawnie.', 'kc-dostawa' ) . '</p></div>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['kcd_cleared'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Cache stawek dostawy został wyczyszczony.', 'kc-dostawa' ) . '</p></div>';
		}
	}

	/**
	 * Czyści cache stawek (admin-post).
	 */
	public static function handle_clear_cache() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Brak uprawnień.', 'kc-dostawa' ), 403 );
		}
		check_admin_referer( 'kcd_clear_cache' );
		KCD_Rates::flush_rate_cache();
		global $wpdb;
		// Transienty stawek WooCommerce (wc_ship_*), także po stronie bazy danych.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_wc_ship_' ) . '%', $wpdb->esc_like( '_transient_timeout_wc_ship_' ) . '%' ) );
		wp_safe_redirect( add_query_arg( 'kcd_cleared', '1', self::url( 'diagnostics' ) ) );
		exit;
	}

	/**
	 * Renderuje stronę z zakładkami.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Brak uprawnień.', 'kc-dostawa' ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) && 'diagnostics' === $_GET['tab'] ? 'diagnostics' : 'settings';
		echo '<div class="wrap"><h1>' . esc_html__( 'KC Dostawa', 'kc-dostawa' ) . '</h1>';
		echo '<h2 class="nav-tab-wrapper">';
		printf( '<a href="%s" class="nav-tab %s">%s</a>', esc_url( self::url( 'settings' ) ), 'settings' === $tab ? 'nav-tab-active' : '', esc_html__( 'Ustawienia', 'kc-dostawa' ) );
		printf( '<a href="%s" class="nav-tab %s">%s</a>', esc_url( self::url( 'diagnostics' ) ), 'diagnostics' === $tab ? 'nav-tab-active' : '', esc_html__( 'Diagnostyka', 'kc-dostawa' ) );
		echo '</h2>';

		if ( 'diagnostics' === $tab ) {
			$data = self::diagnostics_data();
			$calc = self::run_calculator();
			include KCD_DIR . 'views/diagnostics.php';
		} else {
			$opt     = KCD_Settings::get();
			$classes = self::shipping_classes();
			include KCD_DIR . 'views/settings.php';
		}
		echo '</div>';
	}

	/**
	 * Klasy wysyłki: slug => nazwa.
	 *
	 * @return array<string,string>
	 */
	public static function shipping_classes() {
		$out = array();
		if ( function_exists( 'WC' ) && WC()->shipping() ) {
			foreach ( (array) WC()->shipping()->get_shipping_classes() as $term ) {
				$out[ $term->slug ] = $term->name;
			}
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Diagnostyka
	 * ------------------------------------------------------------------ */

	/**
	 * Opis źródła callbacku na podstawie ścieżki pliku.
	 *
	 * @param string $file Ścieżka pliku.
	 * @return array{0:string,1:bool} Etykieta i flaga "spoza WooCommerce/KC".
	 */
	public static function classify_file( $file ) {
		$file = wp_normalize_path( (string) $file );
		if ( '' === $file ) {
			return array( __( 'nieznane', 'kc-dostawa' ), true );
		}
		$wc = defined( 'WC_ABSPATH' ) ? wp_normalize_path( WC_ABSPATH ) : '';
		if ( '' !== $wc && 0 === strpos( $file, $wc ) ) {
			return array( 'WooCommerce', false );
		}
		if ( 0 === strpos( $file, wp_normalize_path( KCD_DIR ) ) ) {
			return array( 'KC Dostawa', false );
		}
		if ( defined( 'WPMU_PLUGIN_DIR' ) && 0 === strpos( $file, wp_normalize_path( WPMU_PLUGIN_DIR ) ) ) {
			return array( 'mu-plugin', true );
		}
		$plugins = wp_normalize_path( WP_PLUGIN_DIR ) . '/';
		if ( 0 === strpos( $file, $plugins ) ) {
			$rest = substr( $file, strlen( $plugins ) );
			$slug = strstr( $rest, '/', true );
			return array( 'wtyczka: ' . ( false === $slug ? $rest : $slug ), true );
		}
		if ( 0 === strpos( $file, wp_normalize_path( get_theme_root() ) ) ) {
			return array( __( 'motyw', 'kc-dostawa' ), true );
		}
		return array( __( 'inne', 'kc-dostawa' ), true );
	}

	/**
	 * Lista callbacków podpiętych pod hook (przez Reflection).
	 *
	 * @param string $hook Nazwa hooka.
	 * @return array
	 */
	public static function list_callbacks( $hook ) {
		global $wp_filter;
		$out = array();
		if ( empty( $wp_filter[ $hook ] ) || empty( $wp_filter[ $hook ]->callbacks ) ) {
			return $out;
		}
		foreach ( $wp_filter[ $hook ]->callbacks as $priority => $items ) {
			foreach ( $items as $item ) {
				$cb   = $item['function'];
				$name = '?';
				$file = '';
				$line = 0;
				try {
					if ( $cb instanceof Closure ) {
						$ref  = new ReflectionFunction( $cb );
						$name = 'Closure';
					} elseif ( is_string( $cb ) && false !== strpos( $cb, '::' ) ) {
						$ref  = new ReflectionMethod( $cb );
						$name = $cb;
					} elseif ( is_string( $cb ) ) {
						$ref  = new ReflectionFunction( $cb );
						$name = $cb . '()';
					} elseif ( is_array( $cb ) && isset( $cb[0], $cb[1] ) ) {
						$ref  = new ReflectionMethod( $cb[0], $cb[1] );
						$name = ( is_object( $cb[0] ) ? get_class( $cb[0] ) : (string) $cb[0] ) . '::' . $cb[1];
					} elseif ( is_object( $cb ) && method_exists( $cb, '__invoke' ) ) {
						$ref  = new ReflectionMethod( $cb, '__invoke' );
						$name = get_class( $cb ) . '::__invoke';
					} else {
						$ref = null;
					}
					if ( ! empty( $ref ) ) {
						$file = (string) $ref->getFileName();
						$line = (int) $ref->getStartLine();
					}
				} catch ( Throwable $e ) {
					$name .= ' (' . $e->getMessage() . ')';
				}
				list( $source, $foreign ) = self::classify_file( $file );
				$out[]                    = array(
					'priority' => (int) $priority,
					'name'     => $name,
					'file'     => '' === $file ? '' : str_replace( wp_normalize_path( ABSPATH ), '', wp_normalize_path( $file ) ) . ':' . $line,
					'source'   => $source,
					'foreign'  => $foreign,
				);
			}
		}
		return $out;
	}

	/**
	 * Zbiera dane diagnostyczne i ostrzeżenia.
	 *
	 * @return array
	 */
	public static function diagnostics_data() {
		$opt      = KCD_Settings::get();
		$warnings = array();

		if ( function_exists( 'wc_shipping_enabled' ) && ! wc_shipping_enabled() ) {
			$warnings[] = __( 'Obliczanie kosztów dostawy jest wyłączone w ustawieniach WooCommerce (WooCommerce → Ustawienia → Wysyłka).', 'kc-dostawa' );
		}
		if ( ! array_key_exists( 'PL', (array) WC()->countries->get_shipping_countries() ) ) {
			$warnings[] = __( 'Polska nie jest na liście krajów, do których wysyłasz (WooCommerce → Ustawienia → Ogólne).', 'kc-dostawa' );
		}

		// Strefy.
		$zones_info = array();
		foreach ( (array) WC_Shipping_Zones::get_zones() as $zone ) {
			$enabled  = 0;
			$disabled = array();
			foreach ( (array) $zone['shipping_methods'] as $m ) {
				if ( 'yes' === $m->enabled ) {
					++$enabled;
				} else {
					$disabled[] = $m->get_title();
				}
			}
			$has_pl_country = false;
			$has_postcode   = false;
			foreach ( (array) $zone['zone_locations'] as $loc ) {
				if ( 'country' === $loc->type && 'PL' === $loc->code ) {
					$has_pl_country = true;
				}
				if ( 'postcode' === $loc->type ) {
					$has_postcode = true;
				}
			}
			$zones_info[] = array(
				'id'      => $zone['zone_id'],
				'name'    => $zone['zone_name'],
				'order'   => $zone['zone_order'],
				'enabled' => $enabled,
			);
			if ( 0 === $enabled && $has_pl_country && ! $has_postcode ) {
				/* translators: %s: nazwa strefy */
				$warnings[] = sprintf( __( 'Strefa „%s" obejmuje całą Polskę i nie ma żadnej włączonej metody. Jeśli stoi przed innymi strefami, może przechwytywać wszystkie adresy w PL. Usuń ją albo przesuń na koniec.', 'kc-dostawa' ), $zone['zone_name'] );
			} elseif ( 0 === $enabled ) {
				/* translators: %s: nazwa strefy */
				$warnings[] = sprintf( __( 'Strefa „%s" nie ma włączonych metod dostawy.', 'kc-dostawa' ), $zone['zone_name'] );
			}
			if ( $disabled ) {
				/* translators: 1: strefa, 2: lista metod */
				$warnings[] = sprintf( __( 'Strefa „%1$s": wyłączone metody: %2$s.', 'kc-dostawa' ), $zone['zone_name'], implode( ', ', $disabled ) );
			}
		}

		// Callbacki.
		$hooks     = array( 'woocommerce_package_rates', 'woocommerce_shipping_methods', 'woocommerce_cart_shipping_packages', 'woocommerce_shipping_zone_shipping_methods' );
		$callbacks = array();
		foreach ( $hooks as $hook ) {
			$callbacks[ $hook ] = self::list_callbacks( $hook );
		}
		foreach ( $callbacks['woocommerce_package_rates'] as $cb ) {
			if ( $cb['foreign'] && $cb['priority'] > (int) $opt['priority'] ) {
				/* translators: 1: nazwa, 2: źródło, 3: priorytet */
				$warnings[] = sprintf( __( 'Callback %1$s (%2$s) działa na woocommerce_package_rates z priorytetem %3$d, czyli PO filtrze KC Dostawa. Może usuwać stawki.', 'kc-dostawa' ), $cb['name'], $cb['source'], $cb['priority'] );
			}
		}

		// mu-plugins.
		$mu = array();
		if ( defined( 'WPMU_PLUGIN_DIR' ) && is_dir( WPMU_PLUGIN_DIR ) ) {
			foreach ( (array) glob( trailingslashit( WPMU_PLUGIN_DIR ) . '*.php' ) as $file ) {
				if ( ! is_readable( $file ) || filesize( $file ) > 512000 ) {
					continue;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				$code = (string) file_get_contents( $file );
				if ( false !== strpos( $code, 'woocommerce_package_rates' ) || false !== strpos( $code, 'woocommerce_shipping' ) ) {
					$mu[] = basename( $file );
				}
			}
		}
		if ( $mu ) {
			/* translators: %s: lista plików */
			$warnings[] = sprintf( __( 'mu-plugins modyfikujące dostawę: %s', 'kc-dostawa' ), implode( ', ', $mu ) );
		}

		if ( wp_using_ext_object_cache() ) {
			$warnings[] = __( 'Używany jest zewnętrzny cache obiektowy (Redis/Memcached/LiteSpeed). Po zmianach ustawień użyj przycisku „Wyczyść cache stawek" i wyczyść cache obiektowy w panelu hostingu.', 'kc-dostawa' );
		}

		return array(
			'warnings'  => $warnings,
			'zones'     => $zones_info,
			'callbacks' => $callbacks,
			'mu'        => $mu,
		);
	}

	/**
	 * Kalkulator testowy (POST z nonce). Zwraca null, gdy nie wysłano formularza.
	 *
	 * @return array|null
	 */
	public static function run_calculator() {
		if ( empty( $_POST['kcd_calc'] ) ) {
			return null;
		}
		check_admin_referer( 'kcd_calc' );

		$country  = isset( $_POST['country'] ) ? strtoupper( substr( sanitize_text_field( wp_unslash( $_POST['country'] ) ), 0, 2 ) ) : 'PL';
		$postcode = isset( $_POST['postcode'] ) ? sanitize_text_field( wp_unslash( $_POST['postcode'] ) ) : '';
		$total    = isset( $_POST['total'] ) ? KCD_Settings::num( sanitize_text_field( wp_unslash( $_POST['total'] ) ) ) : 0.0;
		$weight   = isset( $_POST['weight'] ) ? KCD_Settings::num( sanitize_text_field( wp_unslash( $_POST['weight'] ) ) ) : 0.0;
		$classes  = isset( $_POST['classes'] ) ? array_map( 'sanitize_title', (array) wp_unslash( $_POST['classes'] ) ) : array();

		try {
			if ( ! WC()->session && method_exists( WC(), 'initialize_session' ) ) {
				WC()->initialize_session();
			}
			$contents = array();
			$slugs    = $classes ? $classes : array( '' );
			foreach ( $slugs as $i => $slug ) {
				$product = new WC_Product_Simple();
				$product->set_name( 'KCD test' );
				$product->set_regular_price( '1' );
				$product->set_weight( 0 === $i ? (string) $weight : '0' );
				if ( '' !== $slug ) {
					$term = get_term_by( 'slug', $slug, 'product_shipping_class' );
					if ( $term ) {
						$product->set_shipping_class_id( (int) $term->term_id );
					}
				}
				$line               = 0 === $i ? $total : 0.0;
				$contents[ 'kcd' . $i ] = array(
					'key'               => 'kcd' . $i,
					'product_id'        => 0,
					'variation_id'      => 0,
					'variation'         => array(),
					'quantity'          => 1,
					'data'              => $product,
					'data_hash'         => '',
					'line_tax_data'     => array(
						'subtotal' => array(),
						'total'    => array(),
					),
					'line_subtotal'     => $line,
					'line_subtotal_tax' => 0,
					'line_total'        => $line,
					'line_tax'          => 0,
				);
			}
			$package = array(
				'contents'        => $contents,
				'contents_cost'   => $total,
				'applied_coupons' => array(),
				'user'            => array( 'ID' => 0 ),
				'destination'     => array(
					'country'   => $country,
					'state'     => '',
					'postcode'  => $postcode,
					'city'      => '',
					'address'   => '',
					'address_1' => '',
					'address_2' => '',
				),
				'cart_subtotal'   => $total,
				'kcd_ver'         => KCD_Settings::version(),
				'kcd_nonce'       => uniqid( '', true ),
			);

			$stages  = array();
			$capture = static function ( $label ) use ( &$stages ) {
				return static function ( $rates ) use ( $label, &$stages ) {
					$list = array();
					foreach ( (array) $rates as $id => $rate ) {
						$list[ $id ] = is_object( $rate ) ? wc_price( (float) $rate->get_cost() + array_sum( (array) $rate->get_taxes() ) ) . ' | ' . $rate->get_label() : '?';
					}
					$stages[ $label ] = $list;
					return $rates;
				};
			};
			$first = $capture( __( 'Zaraz po metodach stref (priorytet 0)', 'kc-dostawa' ) );
			$last  = $capture( __( 'Wynik końcowy (po wszystkich filtrach)', 'kc-dostawa' ) );
			add_filter( 'woocommerce_package_rates', $first, 0 );
			add_filter( 'woocommerce_package_rates', $last, PHP_INT_MAX );

			$zone = WC_Shipping_Zones::get_zone_matching_package( $package );
			WC()->shipping()->calculate_shipping_for_package( $package );

			remove_filter( 'woocommerce_package_rates', $first, 0 );
			remove_filter( 'woocommerce_package_rates', $last, PHP_INT_MAX );

			$methods = array();
			foreach ( $zone->get_shipping_methods( false ) as $m ) {
				$methods[] = $m->get_title() . ' (' . $m->id . ', ' . ( 'yes' === $m->enabled ? __( 'włączona', 'kc-dostawa' ) : __( 'wyłączona', 'kc-dostawa' ) ) . ')';
			}

			return array(
				'zone'    => $zone->get_zone_name() . ' (ID ' . $zone->get_id() . ')',
				'methods' => $methods,
				'stages'  => $stages,
				'input'   => compact( 'country', 'postcode', 'total', 'weight', 'classes' ),
			);
		} catch ( Throwable $e ) {
			return array( 'error' => $e->getMessage() );
		}
	}
}
