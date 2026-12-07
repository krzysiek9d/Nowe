<?php
/**
 * Plugin Name:       KC Zamówienie
 * Description:       Czytelniejszy, bardziej kontrastowy formularz koszyka i zamówienia (większa czcionka), ceny tylko brutto, przełącznik klient prywatny / firma (nazwa firmy, NIP) i rozbicie netto / VAT / brutto dla faktury.
 * Version:           1.1.0
 * Author:            KC System
 * License:           GPL-2.0-or-later
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Text Domain:       kc-zamowienie
 *
 * @package KC_Zamowienie
 */

defined( 'ABSPATH' ) || exit;

define( 'KCZ_VERSION', '1.1.0' );
define( 'KCZ_FILE', __FILE__ );
define( 'KCZ_FIELD', 'kc/nip' );
// Klucz meta, pod którym WooCommerce zapisuje dodatkowe pole z sekcji "contact" w zamówieniu.
define( 'KCZ_META', '_wc_other/kc/nip' );

/**
 * Normalizuje NIP do samych cyfr (usuwa spacje, myślniki i prefiks PL).
 *
 * @param string $nip Wpisany NIP.
 * @return string
 */
function kcz_normalize_nip( $nip ) {
	$nip = strtoupper( (string) $nip );
	$nip = preg_replace( '/^PL/', '', $nip );
	return preg_replace( '/\D/', '', $nip );
}

/**
 * Sprawdza sumę kontrolną polskiego NIP.
 *
 * @param string $nip NIP (same cyfry).
 * @return bool
 */
function kcz_nip_valid( $nip ) {
	if ( ! preg_match( '/^\d{10}$/', $nip ) ) {
		return false;
	}
	$weights = array( 6, 5, 7, 2, 3, 4, 5, 6, 7 );
	$sum     = 0;
	for ( $i = 0; $i < 9; $i++ ) {
		$sum += $weights[ $i ] * (int) $nip[ $i ];
	}
	$check = $sum % 11;
	return 10 !== $check && $check === (int) $nip[9];
}

/**
 * Reguła JSON Schema: warunek na polu "Kupuję na firmę" (pole w sekcji kontaktowej).
 *
 * @param bool $is_company Czy pole ma być spełnione, gdy zaznaczono "firma" (true) czy "prywatny" (false).
 * @return array
 */
function kcz_company_rule( $is_company ) {
	$cond = array( 'const' => true );
	return array(
		'type'       => 'object',
		'properties' => array(
			'checkout' => array(
				'properties' => array(
					'additional_fields' => array(
						'properties' => array(
							'kc/is_company' => $is_company ? $cond : array( 'not' => $cond ),
						),
					),
				),
			),
		),
	);
}

/**
 * Rejestruje pola formularza: przełącznik "Kupuję na firmę", a po jego zaznaczeniu nazwę firmy i NIP.
 * Klient prywatny nie widzi dodatkowych pól.
 */
add_action(
	'woocommerce_init',
	static function () {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}

		woocommerce_register_additional_checkout_field(
			array(
				'id'       => 'kc/is_company',
				'label'    => __( 'Kupuję na firmę (chcę fakturę VAT z NIP)', 'kc-zamowienie' ),
				'location' => 'contact',
				'type'     => 'checkbox',
			)
		);

		$fields = array(
			array(
				'id'                => 'kc/company_name',
				'label'             => __( 'Nazwa firmy', 'kc-zamowienie' ),
				'optionalLabel'     => __( 'Nazwa firmy', 'kc-zamowienie' ),
				'attributes'        => array( 'autocomplete' => 'organization' ),
				'sanitize_callback' => static function ( $value ) {
					return sanitize_text_field( (string) $value );
				},
			),
			array(
				'id'                => KCZ_FIELD,
				'label'             => __( 'NIP firmy', 'kc-zamowienie' ),
				'optionalLabel'     => __( 'NIP firmy', 'kc-zamowienie' ),
				'attributes'        => array(
					'autocomplete' => 'off',
					'inputmode'    => 'numeric',
					'maxlength'    => '17',
				),
				'sanitize_callback' => static function ( $value ) {
					return kcz_normalize_nip( $value );
				},
				'validate_callback' => static function ( $value ) {
					$value = kcz_normalize_nip( $value );
					if ( '' !== $value && ! kcz_nip_valid( $value ) ) {
						return new WP_Error( 'kcz_invalid_nip', __( 'Podany NIP jest nieprawidłowy. Sprawdź numer.', 'kc-zamowienie' ) );
					}
					return true;
				},
			),
		);

		foreach ( $fields as $field ) {
			$args = array_merge(
				array(
					'location' => 'contact',
					'type'     => 'text',
					'required' => false,
				),
				$field
			);
			// Reguły warunkowe (WooCommerce >= 9.9). Gdyby się nie powiodły, pole działa bez nich,
			// a widoczność wymusza skrypt, wymaganie sprawdza walidacja serwerowa poniżej.
			try {
				woocommerce_register_additional_checkout_field(
					array_merge(
						$args,
						array(
							'required' => kcz_company_rule( true ),
							'hidden'   => kcz_company_rule( false ),
						)
					)
				);
			} catch ( Throwable $e ) {
				woocommerce_register_additional_checkout_field( $args );
			}
		}
	}
);

/**
 * Pole "Nazwa firmy" z formularza adresu zastępuje nasze (po wyborze "firma"), więc ukrywamy je w adresie.
 */
add_filter(
	'option_woocommerce_checkout_company_field',
	static function () {
		return 'hidden';
	}
);

/**
 * Walidacja serwerowa: dla firmy wymagamy nazwy i poprawnego NIP-u.
 * Hook jest wywoływany przez WooCommerce dla pól sekcji kontaktowej.
 */
add_action(
	'woocommerce_blocks_validate_location_contact_fields',
	static function ( $errors, $fields ) {
		if ( ! $errors instanceof WP_Error || ! is_array( $fields ) || empty( $fields['kc/is_company'] ) ) {
			return;
		}
		$name = isset( $fields['kc/company_name'] ) ? trim( (string) $fields['kc/company_name'] ) : '';
		$nip  = isset( $fields[ KCZ_FIELD ] ) ? kcz_normalize_nip( $fields[ KCZ_FIELD ] ) : '';
		if ( '' === $name ) {
			$errors->add( 'kcz_company_name_required', __( 'Podaj nazwę firmy albo odznacz „Kupuję na firmę".', 'kc-zamowienie' ) );
		}
		if ( ! kcz_nip_valid( $nip ) ) {
			$errors->add( 'kcz_nip_required', __( 'Podaj prawidłowy NIP firmy albo odznacz „Kupuję na firmę".', 'kc-zamowienie' ) );
		}
	},
	10,
	2
);

/**
 * Po utworzeniu zamówienia: klient prywatny nie zostawia danych firmowych,
 * a nazwa firmy trafia do pól "firma" adresu rozliczeniowego i dostawy (faktury, etykiety).
 */
add_action(
	'woocommerce_store_api_checkout_order_processed',
	static function ( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$is_company = (bool) $order->get_meta( '_wc_other/kc/is_company' );
		if ( ! $is_company ) {
			$order->delete_meta_data( KCZ_META );
			$order->delete_meta_data( '_wc_other/kc/company_name' );
		} else {
			$name = (string) $order->get_meta( '_wc_other/kc/company_name' );
			if ( '' !== $name ) {
				$order->set_billing_company( $name );
				$order->set_shipping_company( $name );
			}
		}
		$order->save();
	}
);

/**
 * Style i skrypt na stronie koszyka i zamówienia.
 */
add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( ! function_exists( 'is_checkout' ) || ! ( is_checkout() || is_cart() ) ) {
			return;
		}
		$url = plugin_dir_url( KCZ_FILE );
		wp_enqueue_style( 'kc-zamowienie', $url . 'assets/checkout.css', array(), KCZ_VERSION );

		if ( is_checkout() ) {
			wp_enqueue_script(
				'kc-zamowienie',
				$url . 'assets/checkout.js',
				array( 'wp-plugins', 'wp-element', 'wp-data', 'wc-blocks-checkout' ),
				KCZ_VERSION,
				true
			);
		}
	},
	20
);

/**
 * Podsumowanie zamówienia (strona "Dziękujemy", e-maile, konto klienta):
 * 1. Kwota łącznie tylko brutto (bez dopisku "zawiera X VAT").
 * 2. Dla zamówień z NIP-em dodatkowo wiersze: netto, VAT, brutto.
 */
add_filter(
	'woocommerce_get_order_item_totals',
	static function ( $totals, $order ) {
		if ( ! $order instanceof WC_Order ) {
			return $totals;
		}

		$args = array( 'currency' => $order->get_currency() );

		if ( isset( $totals['order_total'] ) ) {
			$totals['order_total']['value'] = wc_price( $order->get_total(), $args );
		}

		$nip = kcz_normalize_nip( (string) $order->get_meta( KCZ_META ) );
		if ( '' === $nip || ! kcz_nip_valid( $nip ) || ! isset( $totals['order_total'] ) ) {
			return $totals;
		}

		$gross = (float) $order->get_total();
		$vat   = (float) $order->get_total_tax();
		$net   = $gross - $vat;

		$out = array();
		foreach ( $totals as $key => $row ) {
			if ( 'order_total' === $key ) {
				$out['kcz_net'] = array(
					'label' => __( 'Razem netto:', 'kc-zamowienie' ),
					'value' => wc_price( $net, $args ),
				);
				$out['kcz_vat'] = array(
					'label' => __( 'VAT:', 'kc-zamowienie' ),
					'value' => wc_price( $vat, $args ),
				);
				$row['label']   = __( 'Razem brutto:', 'kc-zamowienie' );
			}
			$out[ $key ] = $row;
		}
		$out['kcz_nip'] = array(
			'label' => __( 'NIP nabywcy:', 'kc-zamowienie' ),
			'value' => esc_html( $nip ),
		);
		return $out;
	},
	20,
	2
);
