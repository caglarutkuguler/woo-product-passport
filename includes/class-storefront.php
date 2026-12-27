<?php
/**
 * The section on the product page and the structured data there.
 *
 * @package Megventure\Woo\ProductPassport
 */

namespace Megventure\Woo\ProductPassport;

defined( 'ABSPATH' ) || exit;

/**
 * Product page.
 */
class Storefront {

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'woocommerce_product_tabs', array( $this, 'tabs' ) );
		add_shortcode( 'megv_product_passport', array( $this, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'styles' ) );
		add_filter( 'woocommerce_structured_data_product', array( $this, 'structured_data' ), 20, 2 );
	}

	/**
	 * Register the style and load it on product pages.
	 *
	 * @return void
	 */
	public function styles() {
		wp_register_style( 'megv-dpp-product', plugins_url( 'assets/product.css', MEGV_DPP_FILE ), array(), asset_version( 'assets/product.css' ) );

		if ( is_product() ) {
			wp_enqueue_style( 'megv-dpp-product' );
		}
	}

	/**
	 * Add the product tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public function tabs( $tabs ) {
		global $product;

		if ( 'shortcode' !== get_option( 'megv_dpp_placement', 'tab' ) && $product instanceof \WC_Product && Data::is_public( $product ) ) {
			$tabs['megv_passport'] = array(
				'title'    => __( 'Product passport', 'meg-product-passport' ),
				'priority' => 25,
				'callback' => array( $this, 'tab' ),
			);
		}

		return $tabs;
	}

	/**
	 * Print the tab.
	 *
	 * @return void
	 */
	public function tab() {
		global $product;

		if ( $product instanceof \WC_Product ) {
			echo '<h2>' . esc_html__( 'Product passport', 'meg-product-passport' ) . '</h2>';
			echo $this->section( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		}
	}

	/**
	 * [megv_product_passport id="123"]; without an id the current product.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public function shortcode( $atts ) {
		global $product;

		$atts   = shortcode_atts( array( 'id' => 0 ), $atts, 'megv_product_passport' );
		$target = absint( $atts['id'] ) ? wc_get_product( absint( $atts['id'] ) ) : $product;

		if ( ! $target instanceof \WC_Product || ! Data::is_public( $target ) ) {
			return '';
		}

		wp_enqueue_style( 'megv-dpp-product' );

		return $this->section( $target );
	}

	/**
	 * Key facts, QR code and links.
	 *
	 * @param \WC_Product $product Public product.
	 * @return string Escaped HTML.
	 */
	private function section( $product ) {
		$record = Data::resolve( $product );
		$labels = View::labels();
		$facts  = array();

		foreach ( array( 'country', 'manufacturer_name', 'importer_name' ) as $key ) {
			if ( '' !== $record[ $key ] ) {
				$facts[ $labels[ $key ] ] = View::text( $key, $record[ $key ] );
			}
		}

		if ( $record['materials'] ) {
			$facts[ __( 'Materials', 'meg-product-passport' ) ] = implode( ', ', View::material_lines( $record['materials'] ) );
		}

		foreach ( array( 'recycled_content', 'warranty_months' ) as $key ) {
			if ( '' !== $record[ $key ] ) {
				$facts[ $labels[ $key ] ] = View::text( $key, $record[ $key ] );
			}
		}

		$url  = Data::url( $product );
		$html = '<div class="megv-dpp-section"><div class="megv-dpp-section-facts">';

		if ( $facts ) {
			$html .= '<dl>';
			foreach ( $facts as $label => $value ) {
				$html .= '<div><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
			}
			$html .= '</dl>';
		}

		$html .= '<p><a class="megv-dpp-open" href="' . esc_url( $url ) . '">' . esc_html__( 'Open the full product passport', 'meg-product-passport' ) . '</a></p>';

		$variations = Data::own_variations( $product );

		if ( $variations ) {
			$html .= '<p class="megv-dpp-section-sub">' . esc_html__( 'Passports of the variations', 'meg-product-passport' ) . '</p><ul>';
			foreach ( $variations as $variation ) {
				$html .= '<li><a href="' . esc_url( Data::url( $variation ) ) . '">' . esc_html( View::name( $variation ) ) . '</a></li>';
			}
			$html .= '</ul>';
		}

		$html .= '</div><a class="megv-dpp-section-qr" href="' . esc_url( $url ) . '" aria-label="' . esc_attr__( 'QR code of the product passport', 'meg-product-passport' ) . '">' . Qr::svg( Qr::encode( $url ), 3 ) . '</a></div>';

		return $html;
	}

	/**
	 * Add passport facts to the product's structured data.
	 *
	 * @param array       $markup  Markup.
	 * @param \WC_Product $product Product.
	 * @return array
	 */
	public function structured_data( $markup, $product ) {
		if ( ! is_array( $markup ) || ! $product instanceof \WC_Product || ! Data::is_public( $product ) ) {
			return $markup;
		}

		return View::schema( $markup, Data::resolve( $product ) );
	}
}
