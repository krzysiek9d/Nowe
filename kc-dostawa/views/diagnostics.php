<?php
/**
 * Widok: zakładka Diagnostyka.
 *
 * @var array      $data Dane diagnostyczne.
 * @var array|null $calc Wynik kalkulatora.
 *
 * @package KC_Dostawa
 */

defined( 'ABSPATH' ) || exit;

$classes = KCD_Admin::shipping_classes();
?>
<h2><?php esc_html_e( 'Ostrzeżenia', 'kc-dostawa' ); ?></h2>
<?php if ( empty( $data['warnings'] ) ) : ?>
	<p><?php esc_html_e( 'Nie wykryto problemów w konfiguracji.', 'kc-dostawa' ); ?></p>
<?php else : ?>
	<?php foreach ( $data['warnings'] as $w ) : ?>
		<div class="notice notice-warning inline"><p><?php echo esc_html( $w ); ?></p></div>
	<?php endforeach; ?>
<?php endif; ?>

<h2><?php esc_html_e( 'Cache stawek', 'kc-dostawa' ); ?></h2>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<input type="hidden" name="action" value="kcd_clear_cache">
	<?php wp_nonce_field( 'kcd_clear_cache' ); ?>
	<?php submit_button( __( 'Wyczyść cache stawek', 'kc-dostawa' ), 'secondary', 'submit', false ); ?>
</form>

<h2><?php esc_html_e( 'Kalkulator testowy', 'kc-dostawa' ); ?></h2>
<form method="post" action="<?php echo esc_url( KCD_Admin::url( 'diagnostics' ) ); ?>">
	<?php wp_nonce_field( 'kcd_calc' ); ?>
	<input type="hidden" name="kcd_calc" value="1">
	<table class="form-table" role="presentation">
		<tr><th scope="row"><label for="kcd_c_country"><?php esc_html_e( 'Kraj', 'kc-dostawa' ); ?></label></th>
			<td><input id="kcd_c_country" type="text" size="3" name="country" value="PL"></td></tr>
		<tr><th scope="row"><label for="kcd_c_pc"><?php esc_html_e( 'Kod pocztowy', 'kc-dostawa' ); ?></label></th>
			<td><input id="kcd_c_pc" type="text" name="postcode" placeholder="35-001"></td></tr>
		<tr><th scope="row"><label for="kcd_c_total"><?php esc_html_e( 'Wartość koszyka (brutto, zł)', 'kc-dostawa' ); ?></label></th>
			<td><input id="kcd_c_total" type="text" name="total" value="1000"></td></tr>
		<tr><th scope="row"><label for="kcd_c_w"><?php esc_html_e( 'Waga (kg)', 'kc-dostawa' ); ?></label></th>
			<td><input id="kcd_c_w" type="text" name="weight" value="1"></td></tr>
		<tr><th scope="row"><?php esc_html_e( 'Klasy wysyłki w koszyku', 'kc-dostawa' ); ?></th>
			<td>
				<?php foreach ( $classes as $slug => $name ) : ?>
					<label style="display:block"><input type="checkbox" name="classes[]" value="<?php echo esc_attr( $slug ); ?>"> <?php echo esc_html( $name . ' (' . $slug . ')' ); ?></label>
				<?php endforeach; ?>
				<p class="description"><?php esc_html_e( 'Bez zaznaczenia = produkt bez klasy (drobnica).', 'kc-dostawa' ); ?></p>
			</td></tr>
	</table>
	<?php submit_button( __( 'Policz stawki', 'kc-dostawa' ), 'primary', 'submit', false ); ?>
</form>

<?php if ( is_array( $calc ) ) : ?>
	<h3><?php esc_html_e( 'Wynik', 'kc-dostawa' ); ?></h3>
	<?php if ( isset( $calc['error'] ) ) : ?>
		<div class="notice notice-error inline"><p><?php echo esc_html( $calc['error'] ); ?></p></div>
	<?php else : ?>
		<p><strong><?php esc_html_e( 'Dopasowana strefa:', 'kc-dostawa' ); ?></strong> <?php echo esc_html( $calc['zone'] ); ?></p>
		<p><strong><?php esc_html_e( 'Metody w strefie:', 'kc-dostawa' ); ?></strong>
			<?php echo $calc['methods'] ? esc_html( implode( '; ', $calc['methods'] ) ) : esc_html__( '(brak)', 'kc-dostawa' ); ?></p>
		<?php foreach ( $calc['stages'] as $label => $rates ) : ?>
			<h4><?php echo esc_html( $label ); ?> — <?php echo esc_html( count( $rates ) ); ?></h4>
			<?php if ( empty( $rates ) ) : ?>
				<p><em><?php esc_html_e( 'brak stawek', 'kc-dostawa' ); ?></em></p>
			<?php else : ?>
				<table class="widefat striped" style="max-width:800px"><tbody>
				<?php foreach ( $rates as $id => $desc ) : ?>
					<tr><td><code><?php echo esc_html( $id ); ?></code></td><td><?php echo wp_kses_post( $desc ); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table>
			<?php endif; ?>
		<?php endforeach; ?>
		<p class="description"><?php esc_html_e( 'Jeśli „zaraz po metodach stref" ma stawki, a „wynik końcowy" nie, stawki usuwa jakiś filtr. Sprawdź listę callbacków poniżej.', 'kc-dostawa' ); ?></p>
	<?php endif; ?>
<?php endif; ?>

<h2><?php esc_html_e( 'Strefy wysyłki', 'kc-dostawa' ); ?></h2>
<table class="widefat striped" style="max-width:700px">
	<thead><tr><th>ID</th><th><?php esc_html_e( 'Nazwa', 'kc-dostawa' ); ?></th><th><?php esc_html_e( 'Kolejność', 'kc-dostawa' ); ?></th><th><?php esc_html_e( 'Włączone metody', 'kc-dostawa' ); ?></th></tr></thead>
	<tbody>
	<?php foreach ( $data['zones'] as $z ) : ?>
		<tr><td><?php echo esc_html( $z['id'] ); ?></td><td><?php echo esc_html( $z['name'] ); ?></td><td><?php echo esc_html( $z['order'] ); ?></td><td><?php echo esc_html( $z['enabled'] ); ?></td></tr>
	<?php endforeach; ?>
	</tbody>
</table>

<h2><?php esc_html_e( 'Callbacki na hookach dostawy', 'kc-dostawa' ); ?></h2>
<p class="description"><?php esc_html_e( 'Wiersze wyróżnione na żółto pochodzą spoza WooCommerce i KC Dostawa.', 'kc-dostawa' ); ?></p>
<?php foreach ( $data['callbacks'] as $hook => $items ) : ?>
	<h3><code><?php echo esc_html( $hook ); ?></code></h3>
	<table class="widefat" style="max-width:1100px">
		<thead><tr><th><?php esc_html_e( 'Priorytet', 'kc-dostawa' ); ?></th><th><?php esc_html_e( 'Callback', 'kc-dostawa' ); ?></th><th><?php esc_html_e( 'Źródło', 'kc-dostawa' ); ?></th><th><?php esc_html_e( 'Plik', 'kc-dostawa' ); ?></th></tr></thead>
		<tbody>
		<?php if ( empty( $items ) ) : ?>
			<tr><td colspan="4"><em><?php esc_html_e( 'brak', 'kc-dostawa' ); ?></em></td></tr>
		<?php endif; ?>
		<?php foreach ( $items as $it ) : ?>
			<tr <?php echo $it['foreign'] ? 'style="background:#fff8c5"' : ''; ?>>
				<td><?php echo esc_html( $it['priority'] ); ?></td>
				<td><code><?php echo esc_html( $it['name'] ); ?></code></td>
				<td><?php echo esc_html( $it['source'] ); ?></td>
				<td><code><?php echo esc_html( $it['file'] ); ?></code></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
<?php endforeach; ?>
