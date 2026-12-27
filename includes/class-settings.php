<?php
/**
 * Settings under WooCommerce > Settings > Products > Product passport.
 *
 * @package Megventure\Woo\ProductPassport
 */

namespace Megventure\Woo\ProductPassport;

defined( 'ABSPATH' ) || exit;

/**
 * Settings section.
 */
class Settings {

	/**
	 * Shop-wide default fields offered in the settings.
	 */
	const DEFAULTS = array( 'manufacturer_name', 'manufacturer_address', 'manufacturer_email', 'manufacturer_website', 'importer_name', 'importer_address', 'importer_email', 'country' );

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'woocommerce_get_sections_products', array( $this, 'sections' ) );
		add_filter( 'woocommerce_get_settings_products', array( $this, 'settings' ), 10, 2 );
		add_filter( 'woocommerce_admin_settings_sanitize_option', array( $this, 'sanitize' ), 10, 3 );
		add_filter( 'plugin_action_links_' . plugin_basename( MEGV_DPP_FILE ), array( $this, 'action_link' ) );
	}

	/**
	 * Add the section.
	 *
	 * @param array $sections Sections.
	 * @return array
	 */
	public function sections( $sections ) {
		$sections['megv_dpp'] = __( 'Product passport', 'meg-product-passport' );

		return $sections;
	}

	/**
	 * The settings of the section.
	 *
	 * @param array  $settings Settings.
	 * @param string $section  Current section.
	 * @return array
	 */
	public function settings( $settings, $section ) {
		if ( 'megv_dpp' !== $section ) {
			return $settings;
		}

		$labels = View::labels();
		$fields = array(
			array(
				'title' => __( 'Product passport', 'meg-product-passport' ),
				'type'  => 'title',
				'id'    => 'megv_dpp_general',
			),
			array(
				'title'   => __( 'Product page', 'meg-product-passport' ),
				'id'      => 'megv_dpp_placement',
				'type'    => 'select',
				'default' => 'tab',
				'options' => array(
					'tab'       => __( 'Show a "Product passport" tab', 'meg-product-passport' ),
					'shortcode' => __( 'Only where I put the [megv_product_passport] shortcode', 'meg-product-passport' ),
				),
			),
			array(
				'title'   => __( 'Uninstall', 'meg-product-passport' ),
				'id'      => 'megv_dpp_delete_data',
				'type'    => 'checkbox',
				'default' => 'no',
				'desc'    => __( 'Delete all passport data when the plugin is deleted. Printed QR codes stop working.', 'meg-product-passport' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'megv_dpp_general',
			),
			array(
				'title' => __( 'Shop defaults', 'meg-product-passport' ),
				'type'  => 'title',
				'desc'  => __( 'Used where neither the product nor its categories have a value.', 'meg-product-passport' ),
				'id'    => 'megv_dpp_shop',
			),
		);

		foreach ( self::DEFAULTS as $key ) {
			$field = array(
				'title'             => $labels[ $key ],
				'id'                => Data::OPTION . '[' . $key . ']',
				'type'              => 'email' === Rules::FIELDS[ $key ][0] ? 'email' : 'text',
				'default'           => '',
				'custom_attributes' => array( 'maxlength' => Rules::FIELDS[ $key ][1] ),
			);
			if ( 'country' === $key ) {
				$field['type']    = 'select';
				$field['class']   = 'wc-enhanced-select';
				$field['options'] = array( '' => __( 'Not set', 'meg-product-passport' ) ) + WC()->countries->get_countries();
				unset( $field['custom_attributes'] );
			}
			$fields[] = $field;
		}

		$fields[] = array(
			'type' => 'sectionend',
			'id'   => 'megv_dpp_shop',
		);

		return $fields;
	}

	/**
	 * Check the shop defaults with the same rules as product fields; a refused value keeps the old one.
	 *
	 * @param mixed $value  Value WooCommerce prepared.
	 * @param array $option Field definition.
	 * @param mixed $raw    Raw input.
	 * @return mixed
	 */
	public function sanitize( $value, $option, $raw ) {
		if ( ! isset( $option['id'] ) || ! preg_match( '/^megv_dpp_defaults\[(\w+)\]$/', $option['id'], $match ) ) {
			return $value;
		}

		$clean = Rules::clean( $match[1], null === $raw ? '' : $raw );

		if ( null !== $clean ) {
			return $clean;
		}

		/* translators: %s: field name. */
		\WC_Admin_Settings::add_error( sprintf( __( '%s was not saved: the value is not valid.', 'meg-product-passport' ), $option['title'] ) );
		$old = (array) get_option( Data::OPTION, array() );

		return isset( $old[ $match[1] ] ) ? $old[ $match[1] ] : '';
	}

	/**
	 * Settings link in the plugin list.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_link( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=products&section=megv_dpp' ) ) . '">' . esc_html__( 'Settings', 'meg-product-passport' ) . '</a>' );

		return $links;
	}
}
