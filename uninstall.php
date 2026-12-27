<?php
/**
 * Removes stored data, only when the shop asked for it.
 *
 * @package Megventure\Woo\ProductPassport
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( 'yes' !== get_option( 'megv_pp_delete_data' ) ) {
	return;
}

foreach ( array( '_megv_pp_data', '_megv_pp_published', '_megv_pp_uid' ) as $megv_pp_key ) {
	delete_metadata( 'post', 0, $megv_pp_key, '', true );
}

delete_metadata( 'term', 0, '_megv_pp_defaults', '', true );

foreach ( array( 'megv_pp_defaults', 'megv_pp_placement', 'megv_pp_delete_data', 'megv_pp_rewrite' ) as $megv_pp_option ) {
	delete_option( $megv_pp_option );
}
