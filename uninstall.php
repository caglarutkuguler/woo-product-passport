<?php
/**
 * Removes stored data, only when the shop asked for it.
 *
 * @package Megventure\Woo\ProductPassport
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( 'yes' !== get_option( 'megv_dpp_delete_data' ) ) {
	return;
}

foreach ( array( '_megv_dpp_data', '_megv_dpp_published', '_megv_dpp_uid' ) as $megv_dpp_key ) {
	delete_metadata( 'post', 0, $megv_dpp_key, '', true );
}

delete_metadata( 'term', 0, '_megv_dpp_defaults', '', true );

foreach ( array( 'megv_dpp_defaults', 'megv_dpp_placement', 'megv_dpp_delete_data', 'megv_dpp_rewrite' ) as $megv_dpp_option ) {
	delete_option( $megv_dpp_option );
}
