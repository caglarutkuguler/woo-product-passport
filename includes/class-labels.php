<?php
/**
 * A printable sheet of passport labels.
 *
 * @package Megventure\Woo\ProductPassport
 */

namespace Megventure\Woo\ProductPassport;

defined( 'ABSPATH' ) || exit;

/**
 * Label sheet.
 */
class Labels {

	const MAX = 100;

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_post_megv_pp_labels', array( $this, 'render' ) );
	}

	/**
	 * Address of the sheet, for links in a page.
	 *
	 * @param int[] $ids Products.
	 * @return string
	 */
	public static function url( array $ids ) {
		return add_query_arg( '_wpnonce', wp_create_nonce( 'megv_pp_labels' ), self::address( $ids ) );
	}

	/**
	 * Address of the sheet without the nonce.
	 *
	 * @param int[] $ids Products.
	 * @return string
	 */
	public static function address( array $ids ) {
		return add_query_arg(
			array(
				'action' => 'megv_pp_labels',
				'ids'    => implode( ',', array_map( 'absint', $ids ) ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Print the sheet.
	 *
	 * @return void
	 */
	public function render() {
		check_admin_referer( 'megv_pp_labels' );

		if ( ! current_user_can( 'edit_products' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
			wp_die( esc_html__( 'You are not allowed to print labels.', 'meg-product-passport' ), '', array( 'response' => 403 ) );
		}

		$ids    = isset( $_GET['ids'] ) ? wp_parse_id_list( sanitize_text_field( wp_unslash( $_GET['ids'] ) ) ) : array();
		$size   = isset( $_GET['size'] ) ? sanitize_key( $_GET['size'] ) : 'medium';
		$sizes  = array(
			'small'  => __( 'Small', 'meg-product-passport' ),
			'medium' => __( 'Medium', 'meg-product-passport' ),
			'large'  => __( 'Large', 'meg-product-passport' ),
		);
		$size   = isset( $sizes[ $size ] ) ? $size : 'medium';
		$labels = array();
		$skip   = 0;

		foreach ( array_slice( $ids, 0, self::MAX ) as $id ) {
			$product = wc_get_product( $id );

			if ( ! $product || ! current_user_can( 'edit_post', Data::main_product( $product )->get_id() ) ) {
				continue;
			}

			if ( ! Data::is_published( $product ) ) {
				++$skip;
				continue;
			}

			$labels[] = $product;

			foreach ( Data::own_variations( $product ) as $variation ) {
				$labels[] = $variation;
			}
		}

		wp_register_style( 'megv-pp-labels', plugins_url( 'assets/labels.css', MEGV_PP_FILE ), array(), asset_version( 'assets/labels.css' ) );
		wp_register_script( 'megv-pp-print', plugins_url( 'assets/print.js', MEGV_PP_FILE ), array(), asset_version( 'assets/print.js' ), true );

		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php esc_html_e( 'Passport labels', 'meg-product-passport' ); ?></title>
		<?php wp_print_styles( 'megv-pp-labels' ); ?>
</head>
<body>
<nav class="megv-pp-bar">
		<?php foreach ( $sizes as $key => $label ) : ?>
	<a href="<?php echo esc_url( add_query_arg( 'size', $key, self::url( $ids ) ) ); ?>"<?php echo $key === $size ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
	<button type="button" data-megv-print hidden><?php esc_html_e( 'Print', 'meg-product-passport' ); ?></button>
</nav>
		<?php if ( $skip ) : ?>
<p class="megv-pp-bar">
			<?php
			/* translators: %s: number of products. */
			echo esc_html( sprintf( _n( '%s product was left out because its passport is not published.', '%s products were left out because their passports are not published.', $skip, 'meg-product-passport' ), number_format_i18n( $skip ) ) );
			?>
</p>
		<?php endif; ?>
<div class="megv-pp-sheet megv-pp-<?php echo esc_attr( $size ); ?>">
		<?php
		foreach ( $labels as $product ) :
			$record = Data::resolve( $product );
			?>
	<div class="megv-pp-label">
		<div class="megv-pp-code"><?php echo Qr::svg( Qr::encode( Data::url( $product ) ), 3 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- numbers and fixed markup only. ?></div>
		<div class="megv-pp-text">
			<strong><?php echo esc_html( View::name( $product ) ); ?></strong>
			<?php if ( '' !== $product->get_sku() ) : ?>
			<span><?php echo esc_html( __( 'SKU', 'meg-product-passport' ) . ' ' . $product->get_sku() ); ?></span>
			<?php endif; ?>
			<?php if ( '' !== $record['batch'] ) : ?>
			<span><?php echo esc_html( __( 'Batch or lot', 'meg-product-passport' ) . ' ' . $record['batch'] ); ?></span>
			<?php endif; ?>
			<span><?php esc_html_e( 'Scan for product information', 'meg-product-passport' ); ?></span>
		</div>
	</div>
		<?php endforeach; ?>
</div>
		<?php wp_print_scripts( 'megv-pp-print' ); ?>
</body>
</html>
		<?php
		exit;
	}
}
