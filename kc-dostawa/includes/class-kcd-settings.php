<?php
/**
 * Ustawienia wtyczki: wartości domyślne, odczyt i sanityzacja.
 *
 * @package KC_Dostawa
 */

defined( 'ABSPATH' ) || exit;

/**
 * Dostęp do opcji `kcd_settings`.
 */
final class KCD_Settings {

	const OPTION = 'kcd_settings';

	/**
	 * Wartości domyślne.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'version'     => 1,
			// exclusive = nasze stawki zastępują wszystkie inne; inject = dokładamy swoje obok innych;
			// method_only = tylko metoda dodana w strefie wysyłki (bez wstrzykiwania).
			'mode'        => 'exclusive',
			'priority'    => 9000,
			'pallet_class' => 'paleta',
			// pallet_only = koszyk z paletą dostaje tylko stawkę paletową; sum = paleta + paczka dla drobnicy.
			'mixed_mode'  => 'pallet_only',
			'free'        => array(
				'enabled'     => 1,
				'threshold'   => 1000,
				'ranges'      => "35001-35959\n36001-36220\n37100-37754\n38100-38247\n38400-38714\n39100-39460",
				'label'       => 'Dostawa na adres lub budowę – Podkarpacie (gratis)',
				'hide_others' => 1,
				'class_slug'  => '',
			),
			'fallback'    => array(
				'enabled' => 1,
				'label'   => 'Wycena indywidualna – skontaktujemy się z Tobą',
				'cost'    => 0,
			),
			'carriers'    => array(
				'orlen'      => self::carrier( 'Orlen Paczka – odbiór w punkcie', 'parcel', 15, 'gross', 10 ),
				'paczkomat'  => self::carrier( 'InPost Paczkomat', 'parcel', 24, 'gross', 20 ),
				'dpd'        => self::carrier( 'Kurier DPD', 'parcel', 30, 'gross', 30 ),
				'inpost_k'   => self::carrier( 'Kurier InPost', 'parcel', 29, 'gross', 40, 'paczka-c=38' ),
				'paleta'     => self::carrier( 'Paleta DHL/DPD – dostawa na adres lub budowę', 'pallet', 250, 'net', 50 ),
			),
			'logging'     => 0,
			'delete_data' => 0,
		);
	}

	/**
	 * Definicja przewoźnika.
	 *
	 * @param string $label       Nazwa.
	 * @param string $kind        parcel|pallet.
	 * @param float  $cost        Koszt.
	 * @param string $price_mode  gross|net.
	 * @param int    $order       Kolejność.
	 * @param string $class_costs Koszty wg klasy ("slug=koszt" w wierszach).
	 * @return array
	 */
	private static function carrier( $label, $kind, $cost, $price_mode, $order, $class_costs = '' ) {
		return array(
			'enabled'     => 1,
			'label'       => $label,
			'kind'        => $kind,
			'cost'        => $cost,
			'price_mode'  => $price_mode,
			'order'       => $order,
			'class_costs' => $class_costs,
			'min_weight'  => 0,
			'max_weight'  => 0,
			'min_total'   => 0,
			'max_total'   => 0,
			'description' => '',
		);
	}

	/**
	 * Zapisane ustawienia scalone z domyślnymi.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$def   = self::defaults();

		$opt = array_merge( $def, $saved );
		foreach ( array( 'free', 'fallback' ) as $k ) {
			$opt[ $k ] = array_merge( $def[ $k ], isset( $saved[ $k ] ) && is_array( $saved[ $k ] ) ? $saved[ $k ] : array() );
		}
		// Przewoźnicy: jeśli zapisano własną listę, nie dosypujemy domyślnych (można je usuwać).
		$opt['carriers'] = ( isset( $saved['carriers'] ) && is_array( $saved['carriers'] ) ) ? $saved['carriers'] : $def['carriers'];
		$carrier_def     = self::carrier( '', 'parcel', 0, 'gross', 0 );
		foreach ( $opt['carriers'] as $key => $c ) {
			$opt['carriers'][ $key ] = array_merge( $carrier_def, (array) $c );
		}
		return $opt;
	}

	/**
	 * Bieżąca wersja ustawień (do hasha paczki).
	 *
	 * @return int
	 */
	public static function version() {
		$saved = get_option( self::OPTION, array() );
		return is_array( $saved ) && isset( $saved['version'] ) ? (int) $saved['version'] : 1;
	}

	/**
	 * Liczba z przecinkiem lub kropką.
	 *
	 * @param mixed $v Wartość.
	 * @return float
	 */
	public static function num( $v ) {
		$v = str_replace( array( ' ', ',' ), array( '', '.' ), (string) $v );
		return is_numeric( $v ) ? max( 0.0, (float) $v ) : 0.0;
	}

	/**
	 * Sanityzacja całego formularza ustawień.
	 *
	 * @param mixed $in Dane z formularza.
	 * @return array
	 */
	public static function sanitize( $in ) {
		// options.php przekazuje dane już po wp_unslash().
		$in  = is_array( $in ) ? $in : array();
		$def = self::defaults();
		$old = self::version();

		$out = array(
			'version'      => $old + 1,
			'mode'         => in_array( isset( $in['mode'] ) ? $in['mode'] : '', array( 'exclusive', 'inject', 'method_only' ), true ) ? $in['mode'] : $def['mode'],
			'priority'     => isset( $in['priority'] ) ? max( 1, min( 99999, (int) $in['priority'] ) ) : $def['priority'],
			'pallet_class' => sanitize_title( isset( $in['pallet_class'] ) ? $in['pallet_class'] : $def['pallet_class'] ),
			'mixed_mode'   => ( isset( $in['mixed_mode'] ) && 'sum' === $in['mixed_mode'] ) ? 'sum' : 'pallet_only',
			'logging'      => empty( $in['logging'] ) ? 0 : 1,
			'delete_data'  => empty( $in['delete_data'] ) ? 0 : 1,
		);

		$f             = isset( $in['free'] ) && is_array( $in['free'] ) ? $in['free'] : array();
		$out['free']   = array(
			'enabled'     => empty( $f['enabled'] ) ? 0 : 1,
			'threshold'   => self::num( isset( $f['threshold'] ) ? $f['threshold'] : $def['free']['threshold'] ),
			'ranges'      => sanitize_textarea_field( isset( $f['ranges'] ) ? $f['ranges'] : '' ),
			'label'       => sanitize_text_field( isset( $f['label'] ) ? $f['label'] : $def['free']['label'] ),
			'hide_others' => empty( $f['hide_others'] ) ? 0 : 1,
			'class_slug'  => sanitize_title( isset( $f['class_slug'] ) ? $f['class_slug'] : '' ),
		);

		$fb             = isset( $in['fallback'] ) && is_array( $in['fallback'] ) ? $in['fallback'] : array();
		$out['fallback'] = array(
			'enabled' => empty( $fb['enabled'] ) ? 0 : 1,
			'label'   => sanitize_text_field( isset( $fb['label'] ) ? $fb['label'] : $def['fallback']['label'] ),
			'cost'    => self::num( isset( $fb['cost'] ) ? $fb['cost'] : 0 ),
		);

		$out['carriers'] = array();
		$carriers        = isset( $in['carriers'] ) && is_array( $in['carriers'] ) ? $in['carriers'] : array();
		foreach ( $carriers as $key => $c ) {
			$key = sanitize_key( $key );
			if ( '' === $key || ! is_array( $c ) || ! empty( $c['remove'] ) ) {
				continue;
			}
			$out['carriers'][ $key ] = array(
				'enabled'     => empty( $c['enabled'] ) ? 0 : 1,
				'label'       => sanitize_text_field( isset( $c['label'] ) ? $c['label'] : $key ),
				'kind'        => ( isset( $c['kind'] ) && 'pallet' === $c['kind'] ) ? 'pallet' : 'parcel',
				'cost'        => self::num( isset( $c['cost'] ) ? $c['cost'] : 0 ),
				'price_mode'  => ( isset( $c['price_mode'] ) && 'net' === $c['price_mode'] ) ? 'net' : 'gross',
				'order'       => isset( $c['order'] ) ? (int) $c['order'] : 0,
				'class_costs' => sanitize_textarea_field( isset( $c['class_costs'] ) ? $c['class_costs'] : '' ),
				'min_weight'  => self::num( isset( $c['min_weight'] ) ? $c['min_weight'] : 0 ),
				'max_weight'  => self::num( isset( $c['max_weight'] ) ? $c['max_weight'] : 0 ),
				'min_total'   => self::num( isset( $c['min_total'] ) ? $c['min_total'] : 0 ),
				'max_total'   => self::num( isset( $c['max_total'] ) ? $c['max_total'] : 0 ),
				'description' => sanitize_text_field( isset( $c['description'] ) ? $c['description'] : '' ),
			);
		}

		// Nowy przewoźnik z formularza "dodaj".
		if ( ! empty( $in['new_carrier']['label'] ) ) {
			$n   = $in['new_carrier'];
			$key = sanitize_key( ! empty( $n['key'] ) ? $n['key'] : sanitize_title( $n['label'] ) );
			if ( '' !== $key && ! isset( $out['carriers'][ $key ] ) ) {
				$out['carriers'][ $key ] = array(
					'enabled'     => 1,
					'label'       => sanitize_text_field( $n['label'] ),
					'kind'        => ( isset( $n['kind'] ) && 'pallet' === $n['kind'] ) ? 'pallet' : 'parcel',
					'cost'        => self::num( isset( $n['cost'] ) ? $n['cost'] : 0 ),
					'price_mode'  => ( isset( $n['price_mode'] ) && 'net' === $n['price_mode'] ) ? 'net' : 'gross',
					'order'       => 100,
					'class_costs' => '',
					'min_weight'  => 0,
					'max_weight'  => 0,
					'min_total'   => 0,
					'max_total'   => 0,
					'description' => '',
				);
			}
		}

		return $out;
	}
}
