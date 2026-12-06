<?php
/**
 * Usuwanie danych wtyczki. Dane są kasowane tylko po zaznaczeniu opcji "usuń dane przy odinstalowaniu".
 *
 * @package KC_Dostawa
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$kcd_settings = get_option( 'kcd_settings', array() );
if ( is_array( $kcd_settings ) && ! empty( $kcd_settings['delete_data'] ) ) {
	delete_option( 'kcd_settings' );
}
