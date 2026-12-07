<?php
/**
 * Testy akceptacyjne logiki (bez WordPressa). Uruchom: php tests/test-engine.php
 *
 * Używa prostych atrap funkcji WP/WC, żeby sprawdzić też adapter KCD_Rates::filter_rates().
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'KCD_DIR', dirname( __DIR__ ) . '/' );

// ---- Atrapy WordPress / WooCommerce ----------------------------------------
$GLOBALS['kcd_saved'] = array();
function get_option( $name, $default = false ) { return array_key_exists( $name, $GLOBALS['kcd_saved'] ) ? $GLOBALS['kcd_saved'][ $name ] : $default; }
function sanitize_text_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function sanitize_textarea_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function sanitize_title( $v ) { return trim( preg_replace( '/[^a-z0-9_-]+/', '-', strtolower( (string) $v ) ), '-' ); }
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $v ) ); }
function wc_tax_enabled() { return true; }
function wc_get_price_decimals() { return 2; }
function add_action() {}
function add_filter() {}

class WC_Tax {
	public static function get_shipping_tax_rates() { return array( 1 => array( 'rate' => 23.0 ) ); }
	public static function calc_inclusive_tax( $price, $rates ) { return array( 1 => round( $price - $price / 1.23, 6 ) ); }
	public static function calc_shipping_tax( $price, $rates ) { return array( 1 => $price * 0.23 ); }
}
class WC_Shipping_Rate {
	private $d;
	public function __construct( $id, $label, $cost, $taxes, $method_id, $instance_id ) {
		$this->d = compact( 'id', 'label', 'cost', 'taxes', 'method_id', 'instance_id' );
	}
	public function get_id() { return $this->d['id']; }
	public function get_label() { return $this->d['label']; }
	public function get_cost() { return $this->d['cost']; }
	public function get_taxes() { return $this->d['taxes']; }
	public function get_method_id() { return $this->d['method_id']; }
	public function add_meta_data() {}
}
class FakeProduct {
	private $class; private $weight;
	public function __construct( $class, $weight ) { $this->class = $class; $this->weight = $weight; }
	public function get_shipping_class() { return $this->class; }
	public function get_weight() { return $this->weight; }
}

require KCD_DIR . 'includes/class-kcd-engine.php';
require KCD_DIR . 'includes/class-kcd-settings.php';
require KCD_DIR . 'includes/class-kcd-rates.php';

// ---- Mini framework --------------------------------------------------------
$pass = 0; $fail = 0;
function check( $name, $cond, $info = '' ) {
	global $pass, $fail;
	if ( $cond ) { ++$pass; echo "  ok   $name\n"; } else { ++$fail; echo "  FAIL $name $info\n"; }
}
function gross_of( $rate ) { return round( $rate->get_cost() + array_sum( $rate->get_taxes() ), 2 ); }

/** Paczka w stylu WooCommerce: 1 pozycja, brutto = line_total + line_tax. */
function pkg( $postcode, $gross, $class = '', $country = 'PL', $extra_items = array() ) {
	$net  = round( $gross / 1.23, 4 );
	$items = array(
		'a' => array( 'data' => new FakeProduct( $class, 5 ), 'quantity' => 1, 'line_total' => $net, 'line_tax' => round( $gross - $net, 4 ) ),
	);
	foreach ( $extra_items as $i => $it ) { $items[ 'x' . $i ] = $it; }
	return array(
		'destination' => array( 'country' => $country, 'postcode' => $postcode ),
		'contents'    => $items,
	);
}
function run( $package, $foreign = array() ) {
	return KCD_Rates::filter_rates( $foreign, $package );
}
function labels( $rates ) { return array_map( static function ( $r ) { return $r->get_label(); }, $rates ); }

$GLOBALS['kcd_saved'][ KCD_Settings::OPTION ] = array( 'pallet_class' => 'paleta', 'version' => 1 );

// ---- Przypadki z tabeli akceptacyjnej -------------------------------------
echo "Akceptacja\n";

$r = run( pkg( '35-001', 1200, 'paleta' ) );
check( '35-001 / 1200 zł / paleta → gratis, inne ukryte', 1 === count( $r ) && isset( $r['kcd_auto:free'] ) && 0.0 === (float) gross_of( $r['kcd_auto:free'] ) );

$r = run( pkg( '35-001', 999.99, 'paleta' ) );
check( '35-001 / 999,99 zł / paleta → paleta 307,50', 1 === count( $r ) && isset( $r['kcd_auto:paleta'] ) && 307.5 === gross_of( $r['kcd_auto:paleta'] ), json_encode( array_keys( $r ) ) );

$r = run( pkg( '35-001', 1000.00 ) );
check( '35-001 / 1000,00 zł / drobnica → gratis', 1 === count( $r ) && isset( $r['kcd_auto:free'] ) );

$r = run( pkg( '35-001', 400 ) );
check( '35-001 / 400 zł / drobnica → Orlen 15, Paczkomat 24, DPD 30, kurier 29', 15.0 === gross_of( $r['kcd_auto:orlen'] ) && 24.0 === gross_of( $r['kcd_auto:paczkomat'] ) && 30.0 === gross_of( $r['kcd_auto:dpd'] ) && 29.0 === gross_of( $r['kcd_auto:inpost_k'] ) && ! isset( $r['kcd_auto:paleta'] ) && ! isset( $r['kcd_auto:free'] ), json_encode( labels( $r ) ) );

$r = run( pkg( '35-001', 400, 'paczka-c' ) );
check( '35-001 / 400 zł / klasa C → kurier 38', 38.0 === gross_of( $r['kcd_auto:inpost_k'] ) );

$r = run( pkg( '40-001', 3000, 'paleta' ) );
check( '40-001 / 3000 zł / paleta → paleta 307,50, brak gratisu', 1 === count( $r ) && 307.5 === gross_of( $r['kcd_auto:paleta'] ) );

$r = run( pkg( '00-001', 100 ) );
check( '00-001 / 100 zł / drobnica → stawki paczkowe', 4 === count( $r ) && isset( $r['kcd_auto:orlen'] ) );

$r1 = run( pkg( '39-460', 1500 ) );
$r2 = run( pkg( '39-461', 1500 ) );
check( '39-460 → gratis (granica zakresu)', isset( $r1['kcd_auto:free'] ) );
check( '39-461 → brak gratisu', ! isset( $r2['kcd_auto:free'] ) && isset( $r2['kcd_auto:orlen'] ) );

$r = run( pkg( '35-001', 5000, '', 'DE' ) );
check( 'kraj ≠ PL → brak reguły regionalnej', ! isset( $r['kcd_auto:free'] ) );

$r = run( pkg( '', 5000 ) );
check( 'pusty kod → brak gratisu i brak błędu', ! isset( $r['kcd_auto:free'] ) && isset( $r['kcd_auto:orlen'] ) );

// ---- Granice zakresów -------------------------------------------------------
echo "Zakresy\n";
$ranges = KCD_Engine::parse_ranges( KCD_Settings::defaults()['free']['ranges'] );
foreach ( array( '35-001' => true, '35-959' => true, '35-960' => false, '35-000' => false, '36-220' => true, '36-221' => false, '37-100' => true, '37-754' => true, '37-755' => false, '38-247' => true, '38-248' => false, '38-400' => true, '38-714' => true, '38-715' => false, '39-100' => true, '39-460' => true, '37-099' => false, '35001' => true, ' 35-001 ' => true ) as $pc => $exp ) {
	check( "kod $pc => " . ( $exp ? 'tak' : 'nie' ), KCD_Engine::postcode_in_ranges( $pc, $ranges ) === $exp );
}
check( 'zapis „35-001 - 35-959"', KCD_Engine::parse_ranges( '35-001 - 35-959' ) === array( array( 35001, 35959 ) ) );
check( 'zapis „35001...35959"', KCD_Engine::parse_ranges( '35001...35959' ) === array( array( 35001, 35959 ) ) );
check( 'prefiks „35*"', KCD_Engine::parse_ranges( '35*' ) === array( array( 35000, 35999 ) ) );
check( 'prefiks „3*"', KCD_Engine::parse_ranges( '3*' ) === array( array( 30000, 39999 ) ) );
check( 'pojedynczy kod z myślnikiem', KCD_Engine::parse_ranges( '35-001' ) === array( array( 35001, 35001 ) ) );
check( 'zakres odwrócony', KCD_Engine::parse_ranges( '35959-35001' ) === array( array( 35001, 35959 ) ) );
check( 'śmieci ignorowane', array() === KCD_Engine::parse_ranges( "abc\n\n12" ) );

// ---- Koszyk mieszany ------------------------------------------------------
echo "Koszyk mieszany\n";
$mixed_items = array( array( 'data' => new FakeProduct( '', 1 ), 'quantity' => 1, 'line_total' => 40.65, 'line_tax' => 9.35 ) );
$r = run( pkg( '40-001', 500, 'paleta', 'PL', $mixed_items ) );
check( 'pallet_only: tylko paleta', 1 === count( $r ) && isset( $r['kcd_auto:paleta'] ), json_encode( array_keys( $r ) ) );
$GLOBALS['kcd_saved'][ KCD_Settings::OPTION ]['mixed_mode'] = 'sum';
$r = run( pkg( '40-001', 500, 'paleta', 'PL', $mixed_items ) );
check( 'sum: paleta + paczka = 307,50 + 15', isset( $r['kcd_auto:orlen_pallet'] ) && 322.5 === gross_of( $r['kcd_auto:orlen_pallet'] ), json_encode( array_map( 'gross_of', $r ) ) );
$GLOBALS['kcd_saved'][ KCD_Settings::OPTION ]['mixed_mode'] = 'pallet_only';

// ---- Tryby i inne stawki --------------------------------------------------
echo "Tryby\n";
$legacy = array( 'flat_rate:20' => new WC_Shipping_Rate( 'flat_rate:20', 'Stara', 10, array(), 'flat_rate', 20 ) );

$r = run( pkg( '00-001', 100 ), $legacy );
check( 'exclusive: stare stawki zastąpione', ! isset( $r['flat_rate:20'] ) && isset( $r['kcd_auto:orlen'] ) );

$GLOBALS['kcd_saved'][ KCD_Settings::OPTION ]['mode'] = 'inject';
$r = run( pkg( '00-001', 100 ), $legacy );
check( 'inject: stare + nasze', isset( $r['flat_rate:20'] ) && isset( $r['kcd_auto:orlen'] ) );
$r = run( pkg( '35-001', 1200 ), $legacy );
check( 'inject + gratis: obce ukryte', ! isset( $r['flat_rate:20'] ) && isset( $r['kcd_auto:free'] ) );

$GLOBALS['kcd_saved'][ KCD_Settings::OPTION ]['mode'] = 'method_only';
$r = run( pkg( '00-001', 100 ), $legacy );
check( 'method_only: nic nie dodajemy, stare zostają', array_keys( $r ) === array( 'flat_rate:20' ) );
$own = array( 'kcd:5:free' => new WC_Shipping_Rate( 'kcd:5:free', 'Gratis', 0, array(), 'kcd', 5 ) ) + $legacy;
$r   = run( pkg( '35-001', 1200 ), $own );
check( 'method_only + gratis: zostaje tylko metoda KC', array_keys( $r ) === array( 'kcd:5:free' ) );
$GLOBALS['kcd_saved'][ KCD_Settings::OPTION ]['mode'] = 'exclusive';

// ---- Wycena zapasowa i puste dane ----------------------------------------
echo "Zapasowa i puste dane\n";
$GLOBALS['kcd_saved'][ KCD_Settings::OPTION ]['carriers'] = array();
$r = run( pkg( '00-001', 100 ) );
check( 'brak metod → wycena zapasowa', array_keys( $r ) === array( 'kcd_auto:fallback' ), json_encode( array_keys( $r ) ) );
unset( $GLOBALS['kcd_saved'][ KCD_Settings::OPTION ]['carriers'] );

$r = KCD_Rates::filter_rates( array(), array() );
check( 'pusta paczka bez adresu → bez zmian i bez błędów', array() === $r );
$r = KCD_Rates::filter_rates( null, null );
check( 'null/null → pusta tablica', array() === $r );
$r = run( array( 'destination' => array( 'country' => 'PL' ), 'contents' => array() ) );
check( 'pusty koszyk bez kodu → brak błędów', is_array( $r ) );

// ---- Limity ----------------------------------------------------------------
echo "Limity\n";
check( 'max_weight blokuje', ! KCD_Engine::carrier_fits( array( 'max_weight' => 25 ), 26, 100 ) );
check( 'max_weight 0 = bez limitu', KCD_Engine::carrier_fits( array( 'max_weight' => 0 ), 9999, 100 ) );
check( 'min_total blokuje', ! KCD_Engine::carrier_fits( array( 'min_total' => 100 ), 1, 99.99 ) );

// ---- Netto → brutto ---------------------------------------------------------
echo "VAT\n";
check( '250 netto = 307,50 brutto', 307.5 === KCD_Engine::to_gross( 250, 'net', 23 ) );
check( '15 brutto = 15', 15.0 === KCD_Engine::to_gross( 15, 'gross', 23 ) );

// ---- Zmiana ustawień a hash paczki ---------------------------------------
echo "Cache / hash paczki\n";
$packages = array( pkg( '35-001', 1200 ) );
$h1 = md5( json_encode( KCD_Rates::add_hash_salt( $packages ) ) );
$new = KCD_Settings::sanitize( array( 'free' => array( 'enabled' => 1, 'hide_others' => 1, 'threshold' => '1500', 'ranges' => KCD_Settings::defaults()['free']['ranges'] ), 'fallback' => array( 'enabled' => 1 ) ) );
check( 'sanitize zwiększa wersję', 2 === $new['version'] );
check( 'sanitize: próg 1500', 1500.0 === $new['free']['threshold'] );
$GLOBALS['kcd_saved'][ KCD_Settings::OPTION ] = $new;
$h2 = md5( json_encode( KCD_Rates::add_hash_salt( $packages ) ) );
check( 'po zapisie ustawień hash paczki się zmienia', $h1 !== $h2 );

// Zmiana progu przelicza stawki: 1200 zł było gratis, teraz (próg 1500) nie.
$GLOBALS['kcd_saved'][ KCD_Settings::OPTION ]['pallet_class'] = 'paleta';
$r = run( pkg( '35-001', 1200 ) );
check( 'próg 1500: koszyk 1200 zł nie ma już gratisu', ! isset( $r['kcd_auto:free'] ) );
$r = run( pkg( '35-001', 1500 ) );
check( 'próg 1500: koszyk 1500 zł ma gratis', isset( $r['kcd_auto:free'] ) );

// ---- Sanityzacja ------------------------------------------------------------
echo "Sanityzacja\n";
$s = KCD_Settings::sanitize( array( 'mode' => 'hack', 'priority' => '-5', 'free' => array( 'threshold' => '-10', 'label' => '<b>x</b>' ), 'carriers' => array( 'A B' => array( 'label' => 'Test', 'cost' => '12,50', 'kind' => 'evil' ) ) ) );
check( 'zły tryb → domyślny', 'exclusive' === $s['mode'] );
check( 'priorytet min 1', 1 === $s['priority'] );
check( 'ujemny próg → 0', 0.0 === $s['free']['threshold'] );
check( 'HTML w etykiecie usunięty', 'x' === $s['free']['label'] );
check( 'koszt z przecinkiem', isset( $s['carriers']['ab'] ) && 12.5 === $s['carriers']['ab']['cost'] );
check( 'zły rodzaj → parcel', 'parcel' === $s['carriers']['ab']['kind'] );

echo "\n$pass ok, $fail błędów\n";
exit( $fail ? 1 : 0 );
