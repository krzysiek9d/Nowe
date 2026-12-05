<?php
/**
 * Plugin Name:       KC Shipping Rules
 * Description:       Darmowa dostawa na adres lub budowę dla wybranych kodów pocztowych (np. Podkarpacie) powyżej progu wartości koszyka. Gdy gratis przysługuje, pozostałe metody dostawy są ukrywane.
 * Version:           1.0.0
 * Author:            KC System
 * License:           GPL-2.0-or-later
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Text Domain:       kc-shipping-rules
 */

defined( 'ABSPATH' ) || exit;

final class KC_Shipping_Rules {

	const OPTION  = 'kc_shipping_rules';
	const RATE_ID = 'kc_free_region';

	/** Domyślne ustawienia. */
	public static function defaults(): array {
		return array(
			'enabled'     => 1,
			'threshold'   => 1000,
			// Jeden zakres w wierszu: "35001-35959", prefiks "35*" albo pojedynczy kod "35001".
			'ranges'      => "35001-35959\n36001-36220\n37100-37754\n38100-38247\n38400-38714\n39100-39460",
			'label'       => 'Dostawa na adres lub budowę – Podkarpacie (gratis)',
			'hide_others' => 1,
			// Opcjonalnie: slug klasy wysyłki, którą musi zawierać koszyk (puste = dowolny koszyk).
			'class_slug'  => '',
		);
	}

	public static function options(): array {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function init(): void {
		add_filter( 'woocommerce_package_rates', array( __CLASS__, 'filter_rates' ), 100, 2 );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
	}

	/* ------------------------------------------------------------------ *
	 * Logika
	 * ------------------------------------------------------------------ */

	/** Zamienia tekst z ustawień na tablicę zakresów [min, max] (5-cyfrowe kody). */
	public static function parse_ranges( string $text ): array {
		$ranges = array();
		foreach ( preg_split( '/[\r\n,;]+/', $text ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			// Prefiks, np. 35* => 35000-35999.
			if ( preg_match( '/^(\d{1,4})\*$/', $line, $m ) ) {
				$prefix = $m[1];
				$pad    = 5 - strlen( $prefix );
				$ranges[] = array(
					(int) str_pad( $prefix, 5, '0' ),
					(int) ( $prefix . str_repeat( '9', $pad ) ),
				);
				continue;
			}
			// Zakres, np. 35-001 - 35-959 albo 35001...35959.
			if ( preg_match( '/^(\d{2}-?\d{3})\s*(?:-|\.\.\.|–)\s*(\d{2}-?\d{3})$/u', $line, $m ) ) {
				$a = (int) preg_replace( '/\D/', '', $m[1] );
				$b = (int) preg_replace( '/\D/', '', $m[2] );
				$ranges[] = array( min( $a, $b ), max( $a, $b ) );
				continue;
			}
			// Pojedynczy kod.
			if ( preg_match( '/^\d{2}-?\d{3}$/', $line ) ) {
				$n = (int) preg_replace( '/\D/', '', $line );
				$ranges[] = array( $n, $n );
			}
		}
		return $ranges;
	}

	public static function postcode_in_ranges( string $postcode, array $ranges ): bool {
		$digits = preg_replace( '/\D/', '', $postcode );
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

	/** Wartość brutto produktów w paczce (po rabatach). */
	public static function package_total( array $package ): float {
		$total = 0.0;
		foreach ( (array) ( $package['contents'] ?? array() ) as $item ) {
			$total += (float) ( $item['line_total'] ?? 0 ) + (float) ( $item['line_tax'] ?? 0 );
		}
		return $total;
	}

	public static function package_has_class( array $package, string $slug ): bool {
		foreach ( (array) ( $package['contents'] ?? array() ) as $item ) {
			if ( isset( $item['data'] ) && is_object( $item['data'] ) && $slug === $item['data']->get_shipping_class() ) {
				return true;
			}
		}
		return false;
	}

	/** Czy ta paczka kwalifikuje się do darmowej dostawy. */
	public static function is_eligible( array $package, array $o ): bool {
		$dest = (array) ( $package['destination'] ?? array() );

		$eligible = 'PL' === ( $dest['country'] ?? '' )
			&& self::postcode_in_ranges( (string) ( $dest['postcode'] ?? '' ), self::parse_ranges( (string) $o['ranges'] ) )
			&& self::package_total( $package ) >= (float) $o['threshold']
			&& ( '' === $o['class_slug'] || self::package_has_class( $package, (string) $o['class_slug'] ) );

		return (bool) apply_filters( 'kc_shipping_rules_eligible', $eligible, $package, $o );
	}

	public static function filter_rates( $rates, $package ) {
		$o = self::options();
		if ( empty( $o['enabled'] ) || ! is_array( $package ) || ! self::is_eligible( $package, $o ) ) {
			return $rates;
		}

		$free = new WC_Shipping_Rate( self::RATE_ID, (string) $o['label'], 0, array(), 'kc_free_region', 0 );

		if ( ! empty( $o['hide_others'] ) ) {
			return array( self::RATE_ID => $free );
		}

		$rates[ self::RATE_ID ] = $free;
		return $rates;
	}

	/* ------------------------------------------------------------------ *
	 * Ustawienia (WooCommerce → KC Wysyłka)
	 * ------------------------------------------------------------------ */

	public static function admin_menu(): void {
		add_submenu_page(
			'woocommerce',
			'KC Wysyłka',
			'KC Wysyłka',
			'manage_woocommerce',
			'kc-shipping-rules',
			array( __CLASS__, 'render_page' )
		);
	}

	public static function register_settings(): void {
		register_setting(
			'kc_shipping_rules_group',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$def   = self::defaults();
		return array(
			'enabled'     => empty( $input['enabled'] ) ? 0 : 1,
			'threshold'   => max( 0.0, (float) ( $input['threshold'] ?? $def['threshold'] ) ),
			'ranges'      => sanitize_textarea_field( (string) ( $input['ranges'] ?? $def['ranges'] ) ),
			'label'       => sanitize_text_field( (string) ( $input['label'] ?? $def['label'] ) ),
			'hide_others' => empty( $input['hide_others'] ) ? 0 : 1,
			'class_slug'  => sanitize_title( (string) ( $input['class_slug'] ?? '' ) ),
		);
	}

	public static function render_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$o = self::options();
		$n = self::OPTION;
		?>
		<div class="wrap">
			<h1>KC Wysyłka – darmowa dostawa regionalna</h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'kc_shipping_rules_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">Włączone</th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[enabled]" value="1" <?php checked( $o['enabled'], 1 ); ?>> Aktywuj regułę</label></td>
					</tr>
					<tr>
						<th scope="row"><label for="kc_threshold">Próg wartości koszyka (brutto, zł)</label></th>
						<td><input id="kc_threshold" type="number" min="0" step="0.01" name="<?php echo esc_attr( $n ); ?>[threshold]" value="<?php echo esc_attr( $o['threshold'] ); ?>">
							<p class="description">Gratis przysługuje, gdy wartość produktów (po rabatach, z VAT) wynosi co najmniej tyle.</p></td>
					</tr>
					<tr>
						<th scope="row"><label for="kc_ranges">Kody pocztowe</label></th>
						<td><textarea id="kc_ranges" rows="8" cols="40" name="<?php echo esc_attr( $n ); ?>[ranges]"><?php echo esc_textarea( $o['ranges'] ); ?></textarea>
							<p class="description">Jeden wpis w wierszu: zakres <code>35001-35959</code> (lub <code>35-001 - 35-959</code>), prefiks <code>35*</code> albo pojedynczy kod.</p></td>
					</tr>
					<tr>
						<th scope="row"><label for="kc_label">Nazwa metody w koszyku</label></th>
						<td><input id="kc_label" type="text" class="regular-text" name="<?php echo esc_attr( $n ); ?>[label]" value="<?php echo esc_attr( $o['label'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row">Ukryj pozostałe metody</th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[hide_others]" value="1" <?php checked( $o['hide_others'], 1 ); ?>> Gdy gratis przysługuje, pokaż tylko darmową dostawę</label></td>
					</tr>
					<tr>
						<th scope="row"><label for="kc_class">Wymagana klasa wysyłki (opcjonalnie)</label></th>
						<td><input id="kc_class" type="text" name="<?php echo esc_attr( $n ); ?>[class_slug]" value="<?php echo esc_attr( $o['class_slug'] ); ?>" placeholder="np. paleta">
							<p class="description">Slug klasy. Puste = reguła działa dla każdego koszyka. Z wpisanym slugiem koszyk musi zawierać produkt tej klasy.</p></td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( class_exists( 'WooCommerce' ) ) {
			KC_Shipping_Rules::init();
		}
	}
);
