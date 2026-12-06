<?php
/**
 * Metoda dostawy "KC Dostawa" do użycia w strefach wysyłki.
 *
 * Plik jest ładowany na akcji woocommerce_shipping_init, gdy istnieje WC_Shipping_Method.
 *
 * @package KC_Dostawa
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'KCD_Shipping_Method' ) && class_exists( 'WC_Shipping_Method' ) ) {

	/**
	 * Wylicza stawki tym samym silnikiem co tryb wstrzykiwania.
	 */
	class KCD_Shipping_Method extends WC_Shipping_Method {

		/**
		 * Konstruktor.
		 *
		 * @param int $instance_id ID instancji w strefie.
		 */
		public function __construct( $instance_id = 0 ) {
			$this->id                 = KCD_Rates::METHOD_ID;
			$this->instance_id        = absint( $instance_id );
			$this->method_title       = __( 'KC Dostawa', 'kc-dostawa' );
			$this->method_description = __( 'Stawki z ustawień WooCommerce → KC Dostawa (paczki, palety, gratis regionalny).', 'kc-dostawa' );
			$this->supports           = array( 'shipping-zones', 'instance-settings' );

			$this->instance_form_fields = array(
				'title' => array(
					'title'   => __( 'Nazwa metody', 'kc-dostawa' ),
					'type'    => 'text',
					'default' => __( 'Dostawa', 'kc-dostawa' ),
				),
			);
			$this->title = $this->get_option( 'title', __( 'Dostawa', 'kc-dostawa' ) );
		}

		/**
		 * Dodaje stawki dla paczki.
		 *
		 * @param array $package Paczka.
		 */
		public function calculate_shipping( $package = array() ) {
			$package = is_array( $package ) ? $package : array();
			foreach ( KCD_Rates::offers_for_package( $package ) as $offer ) {
				$id                 = $this->get_rate_id( $offer['id'] );
				$this->rates[ $id ] = KCD_Rates::make_rate( $offer, $this->id, $this->get_instance_id(), $id );
			}
		}
	}
}
