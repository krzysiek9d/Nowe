<?php
/**
 * Integracja z WooCommerce: podsumowanie koszyka, stawki, hash paczki, logowanie.
 *
 * @package KC_Dostawa
 */

defined( 'ABSPATH' ) || exit;

/**
 * Łączy czysty silnik (KCD_Engine) z API WooCommerce.
 */
final class KCD_Rates {

	const METHOD_ID = 'kcd';
	const AUTO_ID   = 'kcd_auto';

	/**
	 * Podpina filtry.
	 */
	public static function init() {
		$opt = KCD_Settings::get();

		add_action( 'woocommerce_shipping_init', array( __CLASS__, 'load_method' ) );
		add_filter( 'woocommerce_shipping_methods', array( __CLASS__, 'register_method' ) );
		add_filter( 'woocommerce_cart_shipping_packages', array( __CLASS__, 'add_hash_salt' ), 100 );
		add_filter( 'woocommerce_package_rates', array( __CLASS__, 'filter_rates' ), (int) $opt['priority'], 2 );

		if ( ! empty( $opt['logging'] ) ) {
			foreach ( array( 1, 100, 9999 ) as $prio ) {
				add_filter(
					'woocommerce_package_rates',
					static function ( $rates, $package = array() ) use ( $prio ) {
						KCD_Rates::log_stage( $prio, $rates, $package );
						return $rates;
					},
					$prio,
					2
				);
			}
		}
	}

	/**
	 * Ładuje klasę metody dopiero, gdy WooCommerce udostępni WC_Shipping_Method.
	 */
	public static function load_method() {
		require_once KCD_DIR . 'includes/class-kcd-shipping-method.php';
	}

	/**
	 * Rejestruje metodę dostawy "KC Dostawa" (do użycia w strefach).
	 *
	 * @param array $methods Metody.
	 * @return array
	 */
	public static function register_method( $methods ) {
		$methods[ self::METHOD_ID ] = 'KCD_Shipping_Method';
		return $methods;
	}

	/**
	 * Dodaje wersję ustawień do paczki. WooCommerce liczy hash paczki z jej zawartości,
	 * więc zmiana ustawień unieważnia stawki zapamiętane w sesji.
	 *
	 * @param array $packages Paczki.
	 * @return array
	 */
	public static function add_hash_salt( $packages ) {
		$ver = KCD_Settings::version();
		foreach ( (array) $packages as $i => $package ) {
			if ( is_array( $package ) ) {
				$packages[ $i ]['kcd_ver'] = $ver;
			}
		}
		return $packages;
	}

	/**
	 * Unieważnia cache stawek WooCommerce (transient version + dane sesji).
	 */
	public static function flush_rate_cache() {
		if ( class_exists( 'WC_Cache_Helper' ) ) {
			WC_Cache_Helper::get_transient_version( 'shipping', true );
		}
		if ( function_exists( 'WC' ) && WC()->session ) {
			$session = WC()->session;
			if ( method_exists( $session, 'get_session_data' ) ) {
				foreach ( array_keys( (array) $session->get_session_data() ) as $key ) {
					if ( 0 === strpos( (string) $key, 'shipping_for_package_' ) ) {
						$session->__unset( $key );
					}
				}
			}
		}
	}

	/**
	 * Stawka VAT dostawy w procentach (suma stawek). 0, gdy podatki są wyłączone.
	 *
	 * @return float
	 */
	public static function shipping_vat_percent() {
		if ( ! function_exists( 'wc_tax_enabled' ) || ! wc_tax_enabled() ) {
			return 0.0;
		}
		$rates = WC_Tax::get_shipping_tax_rates();
		$sum   = 0.0;
		foreach ( (array) $rates as $r ) {
			$sum += isset( $r['rate'] ) ? (float) $r['rate'] : 0.0;
		}
		return $sum > 0 ? $sum : 23.0;
	}

	/**
	 * Podsumowanie paczki dla silnika.
	 *
	 * @param array $package Paczka WooCommerce.
	 * @return array
	 */
	public static function summarize( array $package ) {
		// Dane testowe z kalkulatora diagnostycznego (budowane po stronie serwera).
		if ( isset( $package['kcd_test_summary'] ) && is_array( $package['kcd_test_summary'] ) ) {
			return $package['kcd_test_summary'];
		}

		$opt    = KCD_Settings::get();
		$pallet = (string) $opt['pallet_class'];
		$dest   = isset( $package['destination'] ) && is_array( $package['destination'] ) ? $package['destination'] : array();

		$s = array(
			'country'       => isset( $dest['country'] ) ? (string) $dest['country'] : '',
			'postcode'      => isset( $dest['postcode'] ) ? (string) $dest['postcode'] : '',
			'total'         => 0.0,
			'weight'        => 0.0,
			'weight_parcel' => 0.0,
			'has_pallet'    => false,
			'has_parcel'    => false,
			'classes'       => array(),
		);

		$contents = isset( $package['contents'] ) && is_array( $package['contents'] ) ? $package['contents'] : array();
		foreach ( $contents as $item ) {
			$s['total'] += (float) ( isset( $item['line_total'] ) ? $item['line_total'] : 0 ) + (float) ( isset( $item['line_tax'] ) ? $item['line_tax'] : 0 );

			$product = isset( $item['data'] ) && is_object( $item['data'] ) ? $item['data'] : null;
			if ( ! $product ) {
				$s['has_parcel'] = true;
				continue;
			}
			$qty    = isset( $item['quantity'] ) ? (float) $item['quantity'] : 1.0;
			$slug   = (string) $product->get_shipping_class();
			$weight = (float) $product->get_weight() * $qty;

			if ( '' !== $slug && ! in_array( $slug, $s['classes'], true ) ) {
				$s['classes'][] = $slug;
			}
			$s['weight'] += $weight;
			if ( '' !== $pallet && $slug === $pallet ) {
				$s['has_pallet'] = true;
			} else {
				$s['has_parcel']      = true;
				$s['weight_parcel']  += $weight;
			}
		}
		return $s;
	}

	/**
	 * Oferty silnika dla paczki (bez zapasowej metody, ją dokładamy na końcu).
	 *
	 * @param array $package Paczka.
	 * @return array
	 */
	public static function offers_for_package( array $package ) {
		$opt                         = KCD_Settings::get();
		$opt['fallback']['enabled']  = 0;
		return KCD_Engine::offers( self::summarize( $package ), $opt, self::shipping_vat_percent() );
	}

	/**
	 * Tworzy obiekt stawki WooCommerce z oferty (z podatkiem).
	 *
	 * @param array  $offer       Oferta silnika.
	 * @param string $method_id   ID metody.
	 * @param int    $instance_id ID instancji (0 dla wstrzykniętych).
	 * @param string $rate_id     Pełne ID stawki.
	 * @return WC_Shipping_Rate
	 */
	public static function make_rate( array $offer, $method_id, $instance_id, $rate_id ) {
		$cost  = (float) $offer['amount'];
		$taxes = array();

		if ( ! empty( $offer['free'] ) || $cost <= 0 ) {
			$cost = 0.0;
		} elseif ( function_exists( 'wc_tax_enabled' ) && wc_tax_enabled() ) {
			$tax_rates = WC_Tax::get_shipping_tax_rates();
			if ( 'gross' === $offer['mode'] ) {
				$taxes = WC_Tax::calc_inclusive_tax( $cost, $tax_rates );
				$cost  = $cost - array_sum( $taxes );
			} else {
				$taxes = WC_Tax::calc_shipping_tax( $cost, $tax_rates );
			}
		}

		$rate = new WC_Shipping_Rate( $rate_id, $offer['label'], round( $cost, wc_get_price_decimals() + 2 ), $taxes, $method_id, $instance_id );
		if ( ! empty( $offer['description'] ) ) {
			$rate->add_meta_data( 'description', $offer['description'] );
		}
		return $rate;
	}

	/**
	 * Filtr woocommerce_package_rates.
	 *
	 * @param array $rates   Stawki.
	 * @param array $package Paczka.
	 * @return array
	 */
	public static function filter_rates( $rates, $package = array() ) {
		$rates   = is_array( $rates ) ? $rates : array();
		$package = is_array( $package ) ? $package : array();
		$opt     = KCD_Settings::get();
		$mode    = $opt['mode'];

		// Nigdy nie ingerujemy w pakiety bez adresu docelowego kraju (np. puste koszyki).
		$summary = self::summarize( $package );
		if ( '' === $summary['country'] && ! isset( $package['kcd_test_summary'] ) ) {
			return $rates;
		}

		$offers = self::offers_for_package( $package );
		$free   = ( 1 === count( $offers ) && ! empty( $offers[0]['free'] ) );

		// Usuwamy własne stawki z poprzednich przeliczeń/instancji, żeby nie dublować.
		$foreign = array();
		$own     = array();
		foreach ( $rates as $id => $rate ) {
			$method = is_object( $rate ) && method_exists( $rate, 'get_method_id' ) ? $rate->get_method_id() : '';
			if ( self::METHOD_ID === $method || self::AUTO_ID === $method ) {
				$own[ $id ] = $rate;
			} else {
				$foreign[ $id ] = $rate;
			}
		}

		if ( 'method_only' === $mode ) {
			// Stawki liczy metoda w strefie. Tu tylko ukrywamy inne przy gratisie.
			$result = ( $free && ! empty( $opt['free']['hide_others'] ) ) ? $own : $rates;
		} else {
			$injected = array();
			foreach ( $offers as $offer ) {
				$id              = self::AUTO_ID . ':' . $offer['id'];
				$injected[ $id ] = self::make_rate( $offer, self::AUTO_ID, 0, $id );
			}
			if ( 'exclusive' === $mode || $free ) {
				$result = $injected;
			} else {
				// inject: własne stawki dokładamy obok obcych (własne stawki strefowe są zastępowane).
				$result = $foreign + $injected;
			}
		}

		if ( empty( $result ) && ! empty( $opt['fallback']['enabled'] ) ) {
			$fb     = array(
				'id'          => 'fallback',
				'label'       => (string) $opt['fallback']['label'],
				'amount'      => (float) $opt['fallback']['cost'],
				'mode'        => 'gross',
				'free'        => false,
				'description' => '',
			);
			$fb_id  = self::AUTO_ID . ':fallback';
			$result = array( $fb_id => self::make_rate( $fb, self::AUTO_ID, 0, $fb_id ) );
		}

		return $result;
	}

	/**
	 * Zapisuje do logów WooCommerce stan stawek na danym priorytecie filtra.
	 *
	 * @param int   $prio    Priorytet.
	 * @param array $rates   Stawki.
	 * @param array $package Paczka.
	 */
	public static function log_stage( $prio, $rates, $package ) {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}
		$list = array();
		foreach ( (array) $rates as $id => $rate ) {
			$list[] = $id . '=' . ( is_object( $rate ) && method_exists( $rate, 'get_cost' ) ? $rate->get_cost() : '?' );
		}
		$dest = isset( $package['destination'] ) && is_array( $package['destination'] ) ? $package['destination'] : array();
		wc_get_logger()->info(
			sprintf(
				'package_rates@%d | kraj=%s kod=%s | stawek=%d | %s',
				(int) $prio,
				isset( $dest['country'] ) ? $dest['country'] : '-',
				isset( $dest['postcode'] ) ? $dest['postcode'] : '-',
				count( (array) $rates ),
				implode( ', ', $list )
			),
			array( 'source' => 'kc-dostawa' )
		);
	}
}
