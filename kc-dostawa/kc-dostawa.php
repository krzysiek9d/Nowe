<?php
/**
 * Plugin Name:       KC Dostawa
 * Description:       Metody i koszty dostawy (paczki, palety) oraz regionalna darmowa dostawa po kodach pocztowych. Działa niezależnie od konfiguracji stref wysyłki, z wbudowaną diagnostyką.
 * Version:           1.0.2
 * Author:            KC System
 * License:           GPL-2.0-or-later
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * Text Domain:       kc-dostawa
 * Domain Path:       /languages
 *
 * @package KC_Dostawa
 */

defined( 'ABSPATH' ) || exit;

define( 'KCD_VERSION', '1.0.2' );
define( 'KCD_FILE', __FILE__ );
define( 'KCD_DIR', plugin_dir_path( __FILE__ ) );

require_once KCD_DIR . 'includes/class-kcd-engine.php';
require_once KCD_DIR . 'includes/class-kcd-settings.php';
require_once KCD_DIR . 'includes/class-kcd-rates.php';
require_once KCD_DIR . 'includes/class-kcd-admin.php';

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', KCD_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', KCD_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		load_plugin_textdomain( 'kc-dostawa', false, dirname( plugin_basename( KCD_FILE ) ) . '/languages' );

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'KC Dostawa wymaga aktywnego WooCommerce.', 'kc-dostawa' ) . '</p></div>';
				}
			);
			return;
		}

		KCD_Rates::init();
		KCD_Admin::init();
	}
);
