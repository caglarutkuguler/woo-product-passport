<?php
/**
 * Plugin Name:          MEG Product Passport for WooCommerce
 * Description:          Structured product information (materials, origin, care, recycling, documents) with a public passport page, a QR code and printable labels.
 * Version:              1.0.0
 * Requires at least:    7.1
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               MEG Venture
 * Author URI:           https://megventure.com
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          meg-product-passport
 * Domain Path:          /languages
 * WC requires at least: 10.0
 * WC tested up to:      11.4
 *
 * @package Megventure\Woo\ProductPassport
 */

namespace Megventure\Woo\ProductPassport;

defined( 'ABSPATH' ) || exit;

define( 'MEGV_DPP_VERSION', '1.0.0' );
define( 'MEGV_DPP_FILE', __FILE__ );
define( 'MEGV_DPP_PATH', plugin_dir_path( __FILE__ ) );

require_once MEGV_DPP_PATH . 'includes/class-rules.php';
require_once MEGV_DPP_PATH . 'includes/class-qr.php';
require_once MEGV_DPP_PATH . 'includes/class-data.php';
require_once MEGV_DPP_PATH . 'includes/class-view.php';
require_once MEGV_DPP_PATH . 'includes/class-page.php';
require_once MEGV_DPP_PATH . 'includes/class-storefront.php';
require_once MEGV_DPP_PATH . 'includes/class-settings.php';
require_once MEGV_DPP_PATH . 'includes/class-form.php';
require_once MEGV_DPP_PATH . 'includes/class-admin.php';
require_once MEGV_DPP_PATH . 'includes/class-labels.php';
require_once MEGV_DPP_PATH . 'includes/class-csv.php';

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MEGV_DPP_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', MEGV_DPP_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', __NAMESPACE__ . '\\missing_woocommerce_notice' );
			return;
		}

		( new Page() )->register();
		( new Storefront() )->register();
		( new Settings() )->register();
		( new Csv() )->register();
		( new Admin() )->register();
		( new Labels() )->register();
	}
);

register_activation_hook(
	__FILE__,
	static function () {
		// The passport address needs fresh rewrite rules; they are written on the next request.
		delete_option( 'megv_dpp_rewrite' );
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		delete_option( 'megv_dpp_rewrite' );
		delete_option( 'rewrite_rules' ); // Rebuilt by WordPress without the passport rule.
	}
);

/**
 * Version of a style or script: the plugin version and the time the file last changed, so that a
 * reinstalled file is not served from a browser or CDN cache.
 *
 * @param string $path File, relative to the plugin folder.
 * @return string
 */
function asset_version( $path ) {
	$file = MEGV_DPP_PATH . $path;

	return file_exists( $file ) ? MEGV_DPP_VERSION . '.' . filemtime( $file ) : MEGV_DPP_VERSION;
}

/**
 * Tell administrators that WooCommerce is needed.
 *
 * @return void
 */
function missing_woocommerce_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}

	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html__( 'MEG Product Passport for WooCommerce needs WooCommerce to be installed and active.', 'meg-product-passport' )
	);
}
