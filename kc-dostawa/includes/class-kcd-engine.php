<?php
/**
 * Czysta logika wyliczania stawek (bez zależności od WordPressa i WooCommerce).
 *
 * @package KC_Dostawa
 */

defined( 'ABSPATH' ) || exit;

/**
 * Silnik reguł dostawy. Wszystkie metody są statyczne i nie mają efektów ubocznych,
 * dzięki czemu można je testować samodzielnie (tests/test-engine.php).
 */
final class KCD_Engine {

	const KIND_PARCEL = 'parcel';
	const KIND_PALLET = 'pallet';

	/**
	 * Zamienia tekst zakresów na tablicę [min, max] (liczby 5-cyfrowe).
	 *
	 * Obsługiwane zapisy (jeden w wierszu, albo oddzielone przecinkiem/średnikiem):
	 * 35001-35959, 35-001 - 35-959, 35001...35959, 35*, 35001, 35-001.
	 *
	 * @param string $text Tekst z ustawień.
	 * @return array<int, array{0:int,1:int}>
	 */
	public static function parse_ranges( $text ) {
		$ranges = array();
		$lines  = preg_split( '/[\r\n,;]+/', (string) $text );
		foreach ( (array) $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/^(\d{1,4})\*$/', $line, $m ) ) {
				$pad      = 5 - strlen( $m[1] );
				$ranges[] = array(
					(int) str_pad( $m[1], 5, '0' ),
					(int) ( $m[1] . str_repeat( '9', $pad ) ),
				);
				continue;
			}
			if ( preg_match( '/^(\d{2}-?\d{3})\s*(?:\.\.\.|-|–|—)\s*(\d{2}-?\d{3})$/u', $line, $m ) ) {
				$a        = (int) preg_replace( '/\D/', '', $m[1] );
				$b        = (int) preg_replace( '/\D/', '', $m[2] );
				$ranges[] = array( min( $a, $b ), max( $a, $b ) );
				continue;
			}
			if ( preg_match( '/^\d{2}-?\d{3}$/', $line ) ) {
				$n        = (int) preg_replace( '/\D/', '', $line );
				$ranges[] = array( $n, $n );
			}
		}
		return $ranges;
	}

	/**
	 * Czy kod pocztowy mieści się w którymś zakresie.
	 *
	 * @param string $postcode Kod (z myślnikiem lub bez).
	 * @param array  $ranges   Wynik parse_ranges().
	 * @return bool
	 */
	public static function postcode_in_ranges( $postcode, array $ranges ) {
		$digits = preg_replace( '/\D/', '', (string) $postcode );
		if ( 5 !== strlen( $digits ) ) {
			return false;
		}
		$n = (int) $digits;
		foreach ( $ranges as $r ) {
			if ( $n >= $r[0] && $n <= $r[1] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Zamienia kwotę na brutto.
	 *
	 * @param float  $amount Kwota.
	 * @param string $mode   'gross' albo 'net'.
	 * @param float  $vat    Stawka VAT w procentach.
	 * @return float
	 */
	public static function to_gross( $amount, $mode, $vat ) {
		$amount = (float) $amount;
		if ( 'net' === $mode ) {
			$amount *= 1 + ( (float) $vat / 100 );
		}
		return round( $amount, 2 );
	}

	/**
	 * Parsuje linie "slug=koszt" do tablicy.
	 *
	 * @param string $text Tekst.
	 * @return array<string, float>
	 */
	public static function parse_class_costs( $text ) {
		$out = array();
		foreach ( (array) preg_split( '/[\r\n;]+/', (string) $text ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || false === strpos( $line, '=' ) ) {
				continue;
			}
			list( $slug, $cost ) = array_map( 'trim', explode( '=', $line, 2 ) );
			$cost                = str_replace( ',', '.', $cost );
			if ( '' !== $slug && is_numeric( $cost ) ) {
				$out[ $slug ] = (float) $cost;
			}
		}
		return $out;
	}

	/**
	 * Czy paczka kwalifikuje się do gratisu regionalnego.
	 *
	 * @param array $s   Podsumowanie koszyka (patrz offers()).
	 * @param array $opt Ustawienia.
	 * @return bool
	 */
	public static function free_eligible( array $s, array $opt ) {
		$free = isset( $opt['free'] ) ? $opt['free'] : array();
		if ( empty( $free['enabled'] ) ) {
			return false;
		}
		if ( 'PL' !== ( isset( $s['country'] ) ? $s['country'] : '' ) ) {
			return false;
		}
		if ( ! self::postcode_in_ranges( isset( $s['postcode'] ) ? $s['postcode'] : '', self::parse_ranges( isset( $free['ranges'] ) ? $free['ranges'] : '' ) ) ) {
			return false;
		}
		// Porównanie w groszach, żeby uniknąć błędów zmiennoprzecinkowych.
		$total     = (int) round( (float) ( isset( $s['total'] ) ? $s['total'] : 0 ) * 100 );
		$threshold = (int) round( (float) ( isset( $free['threshold'] ) ? $free['threshold'] : 0 ) * 100 );
		if ( $total < $threshold ) {
			return false;
		}
		if ( ! empty( $free['class_slug'] ) && ! in_array( $free['class_slug'], (array) ( isset( $s['classes'] ) ? $s['classes'] : array() ), true ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Koszt przewoźnika dla koszyka (kwota w trybie przewoźnika: gross/net).
	 * Gdy koszyk zawiera klasy z "koszt wg klasy", obowiązuje najwyższy z nich zamiast bazowego.
	 *
	 * @param array $carrier Przewoźnik.
	 * @param array $classes Slugi klas w koszyku.
	 * @return float
	 */
	public static function carrier_cost( array $carrier, array $classes ) {
		$cost = (float) ( isset( $carrier['cost'] ) ? $carrier['cost'] : 0 );
		$map  = self::parse_class_costs( isset( $carrier['class_costs'] ) ? $carrier['class_costs'] : '' );
		$best = null;
		foreach ( $classes as $slug ) {
			if ( isset( $map[ $slug ] ) && ( null === $best || $map[ $slug ] > $best ) ) {
				$best = $map[ $slug ];
			}
		}
		return null === $best ? $cost : $best;
	}

	/**
	 * Czy przewoźnik mieści się w limitach wagi i wartości.
	 *
	 * @param array $carrier Przewoźnik.
	 * @param float $weight  Waga.
	 * @param float $total   Wartość koszyka brutto.
	 * @return bool
	 */
	public static function carrier_fits( array $carrier, $weight, $total ) {
		$min_w = (float) ( isset( $carrier['min_weight'] ) ? $carrier['min_weight'] : 0 );
		$max_w = (float) ( isset( $carrier['max_weight'] ) ? $carrier['max_weight'] : 0 );
		$min_t = (float) ( isset( $carrier['min_total'] ) ? $carrier['min_total'] : 0 );
		$max_t = (float) ( isset( $carrier['max_total'] ) ? $carrier['max_total'] : 0 );
		if ( $min_w > 0 && $weight < $min_w ) {
			return false;
		}
		if ( $max_w > 0 && $weight > $max_w ) {
			return false;
		}
		if ( $min_t > 0 && $total < $min_t ) {
			return false;
		}
		if ( $max_t > 0 && $total > $max_t ) {
			return false;
		}
		return true;
	}

	/**
	 * Główna funkcja: lista ofert dostawy dla koszyka.
	 *
	 * $s: country, postcode, total (brutto po rabatach), weight (całość),
	 *     weight_parcel (waga produktów spoza palet), has_pallet, has_parcel, classes (slugi).
	 *
	 * @param array $s   Podsumowanie koszyka.
	 * @param array $opt Ustawienia wtyczki.
	 * @param float $vat Stawka VAT (%), do przeliczeń netto→brutto.
	 * @return array<int, array> Oferty: id, label, kind, gross, mode, amount, description, free.
	 */
	public static function offers( array $s, array $opt, $vat = 23.0 ) {
		$s = array_merge(
			array(
				'country'       => '',
				'postcode'      => '',
				'total'         => 0,
				'weight'        => 0,
				'weight_parcel' => 0,
				'has_pallet'    => false,
				'has_parcel'    => false,
				'classes'       => array(),
			),
			$s
		);

		$out = array();

		$free_offer = null;
		if ( self::free_eligible( $s, $opt ) ) {
			$free_offer = array(
				'id'          => 'free',
				'label'       => (string) $opt['free']['label'],
				'kind'        => 'free',
				'gross'       => 0.0,
				'mode'        => 'gross',
				'amount'      => 0.0,
				'description' => '',
				'free'        => true,
			);
			if ( ! empty( $opt['free']['hide_others'] ) ) {
				return array( $free_offer );
			}
		}

		$carriers = isset( $opt['carriers'] ) ? (array) $opt['carriers'] : array();
		uasort(
			$carriers,
			static function ( $a, $b ) {
				return (int) ( isset( $a['order'] ) ? $a['order'] : 0 ) - (int) ( isset( $b['order'] ) ? $b['order'] : 0 );
			}
		);

		$mixed     = ( $s['has_pallet'] && $s['has_parcel'] );
		$sum_mode  = $mixed && 'sum' === ( isset( $opt['mixed_mode'] ) ? $opt['mixed_mode'] : 'pallet_only' );
		$pallets   = array();
		$parcels   = array();

		foreach ( $carriers as $key => $c ) {
			if ( empty( $c['enabled'] ) ) {
				continue;
			}
			$kind = isset( $c['kind'] ) ? $c['kind'] : self::KIND_PARCEL;
			if ( self::KIND_PALLET === $kind ) {
				if ( $s['has_pallet'] && self::carrier_fits( $c, (float) $s['weight'], (float) $s['total'] ) ) {
					$pallets[ $key ] = $c;
				}
			} elseif ( ! $s['has_pallet'] ) {
				if ( self::carrier_fits( $c, (float) $s['weight'], (float) $s['total'] ) ) {
					$parcels[ $key ] = $c;
				}
			} elseif ( $sum_mode && self::carrier_fits( $c, (float) $s['weight_parcel'], (float) $s['total'] ) ) {
				$parcels[ $key ] = $c;
			}
		}

		if ( $free_offer ) {
			$out[] = $free_offer;
		}

		foreach ( $pallets as $key => $c ) {
			$mode   = isset( $c['price_mode'] ) ? $c['price_mode'] : 'gross';
			$amount = self::carrier_cost( $c, $s['classes'] );
			if ( $sum_mode ) {
				// W trybie "sum" paleta jest doliczana do każdej metody paczkowej, osobno nie występuje.
				continue;
			}
			$out[] = self::make_offer( $key, $c, $amount, $mode, $vat, $c['label'] );
		}

		if ( $sum_mode ) {
			// Paleta (najtańsza włączona) + paczka dla drobnicy.
			$pallet_gross = null;
			$pallet_label = '';
			foreach ( $carriers as $key => $c ) {
				if ( empty( $c['enabled'] ) || self::KIND_PALLET !== ( isset( $c['kind'] ) ? $c['kind'] : '' ) ) {
					continue;
				}
				if ( ! self::carrier_fits( $c, (float) $s['weight'], (float) $s['total'] ) ) {
					continue;
				}
				$g = self::to_gross( self::carrier_cost( $c, $s['classes'] ), isset( $c['price_mode'] ) ? $c['price_mode'] : 'gross', $vat );
				if ( null === $pallet_gross || $g < $pallet_gross ) {
					$pallet_gross = $g;
					$pallet_label = $c['label'];
				}
			}
			if ( null !== $pallet_gross ) {
				foreach ( $parcels as $key => $c ) {
					$mode  = isset( $c['price_mode'] ) ? $c['price_mode'] : 'gross';
					$gross = self::to_gross( self::carrier_cost( $c, $s['classes'] ), $mode, $vat ) + $pallet_gross;
					$out[] = array(
						'id'          => $key . '_pallet',
						'label'       => $c['label'] . ' + ' . $pallet_label,
						'kind'        => 'combo',
						'gross'       => round( $gross, 2 ),
						'mode'        => 'gross',
						'amount'      => round( $gross, 2 ),
						'description' => isset( $c['description'] ) ? (string) $c['description'] : '',
						'free'        => false,
					);
				}
			}
		} else {
			foreach ( $parcels as $key => $c ) {
				$mode   = isset( $c['price_mode'] ) ? $c['price_mode'] : 'gross';
				$amount = self::carrier_cost( $c, $s['classes'] );
				$out[]  = self::make_offer( $key, $c, $amount, $mode, $vat, $c['label'] );
			}
		}

		if ( empty( $out ) && ! empty( $opt['fallback']['enabled'] ) ) {
			$cost  = (float) $opt['fallback']['cost'];
			$out[] = array(
				'id'          => 'fallback',
				'label'       => (string) $opt['fallback']['label'],
				'kind'        => 'fallback',
				'gross'       => round( $cost, 2 ),
				'mode'        => 'gross',
				'amount'      => round( $cost, 2 ),
				'description' => '',
				'free'        => false,
			);
		}

		return $out;
	}

	/**
	 * Buduje ofertę przewoźnika.
	 *
	 * @param string $key    Klucz przewoźnika.
	 * @param array  $c      Przewoźnik.
	 * @param float  $amount Kwota w trybie $mode.
	 * @param string $mode   gross|net.
	 * @param float  $vat    VAT %.
	 * @param string $label  Etykieta.
	 * @return array
	 */
	private static function make_offer( $key, array $c, $amount, $mode, $vat, $label ) {
		return array(
			'id'          => (string) $key,
			'label'       => (string) $label,
			'kind'        => isset( $c['kind'] ) ? $c['kind'] : self::KIND_PARCEL,
			'gross'       => self::to_gross( $amount, $mode, $vat ),
			'mode'        => $mode,
			'amount'      => (float) $amount,
			'description' => isset( $c['description'] ) ? (string) $c['description'] : '',
			'free'        => false,
		);
	}
}
