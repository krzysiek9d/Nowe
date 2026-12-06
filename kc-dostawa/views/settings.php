<?php
/**
 * Widok: zakładka Ustawienia.
 *
 * @var array $opt     Ustawienia.
 * @var array $classes Klasy wysyłki slug => nazwa.
 *
 * @package KC_Dostawa
 */

defined( 'ABSPATH' ) || exit;

$n = KCD_Settings::OPTION;
?>
<form method="post" action="options.php">
	<?php settings_fields( 'kcd_group' ); ?>

	<h2><?php esc_html_e( 'Sposób działania', 'kc-dostawa' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="kcd_mode"><?php esc_html_e( 'Tryb', 'kc-dostawa' ); ?></label></th>
			<td>
				<select id="kcd_mode" name="<?php echo esc_attr( $n ); ?>[mode]">
					<option value="exclusive" <?php selected( $opt['mode'], 'exclusive' ); ?>><?php esc_html_e( 'Wyłączny – tylko stawki KC Dostawa (zalecany)', 'kc-dostawa' ); ?></option>
					<option value="inject" <?php selected( $opt['mode'], 'inject' ); ?>><?php esc_html_e( 'Dokładaj – nasze stawki obok stawek innych metod', 'kc-dostawa' ); ?></option>
					<option value="method_only" <?php selected( $opt['mode'], 'method_only' ); ?>><?php esc_html_e( 'Tylko metoda w strefie – stawki liczy metoda „KC Dostawa" dodana do strefy', 'kc-dostawa' ); ?></option>
				</select>
				<p class="description"><?php esc_html_e( 'W trybach „Wyłączny" i „Dokładaj" stawki działają bez dodawania metody do strefy wysyłki.', 'kc-dostawa' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="kcd_priority"><?php esc_html_e( 'Priorytet filtra', 'kc-dostawa' ); ?></label></th>
			<td><input id="kcd_priority" type="number" min="1" max="99999" name="<?php echo esc_attr( $n ); ?>[priority]" value="<?php echo esc_attr( $opt['priority'] ); ?>">
				<p class="description"><?php esc_html_e( 'Filtr woocommerce_package_rates. Wyższa liczba = działa później. Zmieniaj tylko, gdy Diagnostyka pokazuje, że inna wtyczka usuwa stawki po nas.', 'kc-dostawa' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="kcd_pallet"><?php esc_html_e( 'Klasa wysyłki „paleta"', 'kc-dostawa' ); ?></label></th>
			<td>
				<select id="kcd_pallet" name="<?php echo esc_attr( $n ); ?>[pallet_class]">
					<option value=""><?php esc_html_e( '— brak —', 'kc-dostawa' ); ?></option>
					<?php foreach ( $classes as $slug => $name ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $opt['pallet_class'], $slug ); ?>><?php echo esc_html( $name . ' (' . $slug . ')' ); ?></option>
					<?php endforeach; ?>
					<?php if ( '' !== $opt['pallet_class'] && ! isset( $classes[ $opt['pallet_class'] ] ) ) : ?>
						<option value="<?php echo esc_attr( $opt['pallet_class'] ); ?>" selected><?php echo esc_html( $opt['pallet_class'] . ' ' . __( '(nie istnieje w sklepie)', 'kc-dostawa' ) ); ?></option>
					<?php endif; ?>
				</select>
				<p class="description"><?php esc_html_e( 'Produkty z tą klasą wysyłane są paletą. Metody paczkowe są wtedy ukryte.', 'kc-dostawa' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Koszyk mieszany (paleta + drobnica)', 'kc-dostawa' ); ?></th>
			<td>
				<label><input type="radio" name="<?php echo esc_attr( $n ); ?>[mixed_mode]" value="pallet_only" <?php checked( $opt['mixed_mode'], 'pallet_only' ); ?>> <?php esc_html_e( 'Całe zamówienie jedzie paletą (jedna stawka paletowa)', 'kc-dostawa' ); ?></label><br>
				<label><input type="radio" name="<?php echo esc_attr( $n ); ?>[mixed_mode]" value="sum" <?php checked( $opt['mixed_mode'], 'sum' ); ?>> <?php esc_html_e( 'Paleta + paczka dla drobnicy (koszty sumują się)', 'kc-dostawa' ); ?></label>
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Darmowa dostawa regionalna', 'kc-dostawa' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Włączona', 'kc-dostawa' ); ?></th>
			<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[free][enabled]" value="1" <?php checked( $opt['free']['enabled'], 1 ); ?>> <?php esc_html_e( 'Aktywuj regułę', 'kc-dostawa' ); ?></label></td>
		</tr>
		<tr>
			<th scope="row"><label for="kcd_threshold"><?php esc_html_e( 'Próg (brutto, zł)', 'kc-dostawa' ); ?></label></th>
			<td><input id="kcd_threshold" type="text" inputmode="decimal" name="<?php echo esc_attr( $n ); ?>[free][threshold]" value="<?php echo esc_attr( $opt['free']['threshold'] ); ?>">
				<p class="description"><?php esc_html_e( 'Gratis od tej wartości produktów (po rabatach, z VAT). Równo z progiem = gratis.', 'kc-dostawa' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="kcd_ranges"><?php esc_html_e( 'Kody pocztowe', 'kc-dostawa' ); ?></label></th>
			<td><textarea id="kcd_ranges" rows="8" cols="40" name="<?php echo esc_attr( $n ); ?>[free][ranges]"><?php echo esc_textarea( $opt['free']['ranges'] ); ?></textarea>
				<p class="description"><?php esc_html_e( 'Jeden wpis w wierszu: zakres 35001-35959 (lub 35-001 - 35-959), prefiks 35* albo pojedynczy kod. Kod z myślnikiem i bez jest traktowany tak samo.', 'kc-dostawa' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="kcd_label"><?php esc_html_e( 'Nazwa w koszyku', 'kc-dostawa' ); ?></label></th>
			<td><input id="kcd_label" type="text" class="regular-text" name="<?php echo esc_attr( $n ); ?>[free][label]" value="<?php echo esc_attr( $opt['free']['label'] ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Ukryj pozostałe metody', 'kc-dostawa' ); ?></th>
			<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[free][hide_others]" value="1" <?php checked( $opt['free']['hide_others'], 1 ); ?>> <?php esc_html_e( 'Gdy gratis przysługuje, pokaż tylko darmową dostawę', 'kc-dostawa' ); ?></label></td>
		</tr>
		<tr>
			<th scope="row"><label for="kcd_fclass"><?php esc_html_e( 'Ogranicz do klasy wysyłki', 'kc-dostawa' ); ?></label></th>
			<td>
				<select id="kcd_fclass" name="<?php echo esc_attr( $n ); ?>[free][class_slug]">
					<option value=""><?php esc_html_e( '— każdy koszyk —', 'kc-dostawa' ); ?></option>
					<?php foreach ( $classes as $slug => $name ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $opt['free']['class_slug'], $slug ); ?>><?php echo esc_html( $name . ' (' . $slug . ')' ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description"><?php esc_html_e( 'Z wybraną klasą gratis działa tylko, gdy koszyk zawiera produkt tej klasy.', 'kc-dostawa' ); ?></p>
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Przewoźnicy i stawki', 'kc-dostawa' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Rodzaj „paczka" pokazuje się w koszykach bez palet, rodzaj „paleta" w koszykach z produktem z klasą paletową. Limity: 0 = bez limitu. „Koszt wg klasy": wiersze slug=koszt; gdy koszyk zawiera taką klasę, obowiązuje najwyższy z tych kosztów zamiast bazowego.', 'kc-dostawa' ); ?></p>
	<table class="widefat striped" style="max-width:1200px">
		<thead><tr>
			<th><?php esc_html_e( 'Wł.', 'kc-dostawa' ); ?></th>
			<th><?php esc_html_e( 'Nazwa', 'kc-dostawa' ); ?></th>
			<th><?php esc_html_e( 'Rodzaj', 'kc-dostawa' ); ?></th>
			<th><?php esc_html_e( 'Koszt', 'kc-dostawa' ); ?></th>
			<th><?php esc_html_e( 'Cena', 'kc-dostawa' ); ?></th>
			<th><?php esc_html_e( 'Kolej.', 'kc-dostawa' ); ?></th>
			<th><?php esc_html_e( 'Koszt wg klasy', 'kc-dostawa' ); ?></th>
			<th><?php esc_html_e( 'Waga min/max (kg)', 'kc-dostawa' ); ?></th>
			<th><?php esc_html_e( 'Wartość min/max (zł)', 'kc-dostawa' ); ?></th>
			<th><?php esc_html_e( 'Opis w koszyku', 'kc-dostawa' ); ?></th>
			<th><?php esc_html_e( 'Usuń', 'kc-dostawa' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $opt['carriers'] as $key => $c ) : $p = $n . '[carriers][' . $key . ']'; ?>
			<tr>
				<td><input type="checkbox" name="<?php echo esc_attr( $p ); ?>[enabled]" value="1" <?php checked( $c['enabled'], 1 ); ?>></td>
				<td><input type="text" name="<?php echo esc_attr( $p ); ?>[label]" value="<?php echo esc_attr( $c['label'] ); ?>"><br><code><?php echo esc_html( $key ); ?></code></td>
				<td><select name="<?php echo esc_attr( $p ); ?>[kind]">
					<option value="parcel" <?php selected( $c['kind'], 'parcel' ); ?>><?php esc_html_e( 'paczka', 'kc-dostawa' ); ?></option>
					<option value="pallet" <?php selected( $c['kind'], 'pallet' ); ?>><?php esc_html_e( 'paleta', 'kc-dostawa' ); ?></option>
				</select></td>
				<td><input type="text" size="7" inputmode="decimal" name="<?php echo esc_attr( $p ); ?>[cost]" value="<?php echo esc_attr( $c['cost'] ); ?>"></td>
				<td><select name="<?php echo esc_attr( $p ); ?>[price_mode]">
					<option value="gross" <?php selected( $c['price_mode'], 'gross' ); ?>><?php esc_html_e( 'brutto', 'kc-dostawa' ); ?></option>
					<option value="net" <?php selected( $c['price_mode'], 'net' ); ?>><?php esc_html_e( 'netto', 'kc-dostawa' ); ?></option>
				</select></td>
				<td><input type="number" style="width:60px" name="<?php echo esc_attr( $p ); ?>[order]" value="<?php echo esc_attr( $c['order'] ); ?>"></td>
				<td><textarea rows="2" cols="14" name="<?php echo esc_attr( $p ); ?>[class_costs]"><?php echo esc_textarea( $c['class_costs'] ); ?></textarea></td>
				<td>
					<input type="text" size="4" name="<?php echo esc_attr( $p ); ?>[min_weight]" value="<?php echo esc_attr( $c['min_weight'] ); ?>"> /
					<input type="text" size="4" name="<?php echo esc_attr( $p ); ?>[max_weight]" value="<?php echo esc_attr( $c['max_weight'] ); ?>">
				</td>
				<td>
					<input type="text" size="5" name="<?php echo esc_attr( $p ); ?>[min_total]" value="<?php echo esc_attr( $c['min_total'] ); ?>"> /
					<input type="text" size="5" name="<?php echo esc_attr( $p ); ?>[max_total]" value="<?php echo esc_attr( $c['max_total'] ); ?>">
				</td>
				<td><input type="text" name="<?php echo esc_attr( $p ); ?>[description]" value="<?php echo esc_attr( $c['description'] ); ?>"></td>
				<td><input type="checkbox" name="<?php echo esc_attr( $p ); ?>[remove]" value="1"></td>
			</tr>
		<?php endforeach; ?>
			<tr>
				<td colspan="11"><strong><?php esc_html_e( 'Dodaj przewoźnika:', 'kc-dostawa' ); ?></strong>
					<input type="text" placeholder="<?php esc_attr_e( 'Nazwa', 'kc-dostawa' ); ?>" name="<?php echo esc_attr( $n ); ?>[new_carrier][label]">
					<select name="<?php echo esc_attr( $n ); ?>[new_carrier][kind]"><option value="parcel"><?php esc_html_e( 'paczka', 'kc-dostawa' ); ?></option><option value="pallet"><?php esc_html_e( 'paleta', 'kc-dostawa' ); ?></option></select>
					<input type="text" size="7" placeholder="<?php esc_attr_e( 'Koszt', 'kc-dostawa' ); ?>" name="<?php echo esc_attr( $n ); ?>[new_carrier][cost]">
					<select name="<?php echo esc_attr( $n ); ?>[new_carrier][price_mode]"><option value="gross"><?php esc_html_e( 'brutto', 'kc-dostawa' ); ?></option><option value="net"><?php esc_html_e( 'netto', 'kc-dostawa' ); ?></option></select>
				</td>
			</tr>
		</tbody>
	</table>

	<h2><?php esc_html_e( 'Wycena zapasowa', 'kc-dostawa' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Włączona', 'kc-dostawa' ); ?></th>
			<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[fallback][enabled]" value="1" <?php checked( $opt['fallback']['enabled'], 1 ); ?>> <?php esc_html_e( 'Gdy żadna metoda nie zwróci stawki, pokaż metodę zapasową (klient nie zostaje z pustą listą)', 'kc-dostawa' ); ?></label></td>
		</tr>
		<tr>
			<th scope="row"><label for="kcd_fb_label"><?php esc_html_e( 'Nazwa', 'kc-dostawa' ); ?></label></th>
			<td><input id="kcd_fb_label" type="text" class="regular-text" name="<?php echo esc_attr( $n ); ?>[fallback][label]" value="<?php echo esc_attr( $opt['fallback']['label'] ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="kcd_fb_cost"><?php esc_html_e( 'Koszt (brutto, zł)', 'kc-dostawa' ); ?></label></th>
			<td><input id="kcd_fb_cost" type="text" size="8" name="<?php echo esc_attr( $n ); ?>[fallback][cost]" value="<?php echo esc_attr( $opt['fallback']['cost'] ); ?>">
				<p class="description"><?php esc_html_e( 'Uwaga: 0 zł oznacza, że zamówienie przechodzi bez kosztu dostawy, a Ty wyceniasz je po fakcie. Wpisz kwotę, jeśli chcesz doliczać koszt automatycznie.', 'kc-dostawa' ); ?></p></td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Pozostałe', 'kc-dostawa' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Logowanie diagnostyczne', 'kc-dostawa' ); ?></th>
			<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[logging]" value="1" <?php checked( $opt['logging'], 1 ); ?>> <?php esc_html_e( 'Zapisuj stan stawek na priorytetach 1, 100 i 9999 (WooCommerce → Stan → Logi, źródło kc-dostawa). Włączaj tylko na czas diagnozy.', 'kc-dostawa' ); ?></label></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Usuń dane przy odinstalowaniu', 'kc-dostawa' ); ?></th>
			<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[delete_data]" value="1" <?php checked( $opt['delete_data'], 1 ); ?>> <?php esc_html_e( 'Usuń ustawienia wtyczki po jej skasowaniu', 'kc-dostawa' ); ?></label></td>
		</tr>
	</table>

	<?php submit_button(); ?>
</form>
