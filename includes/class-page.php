<?php
/**
 * The public passport page and the QR code files.
 *
 * @package Megventure\Woo\ProductPassport
 */

namespace Megventure\Woo\ProductPassport;

defined( 'ABSPATH' ) || exit;

/**
 * Front controller of the passport address.
 */
class Page {

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( $this, 'rewrite' ) );
		add_filter( 'query_vars', array( $this, 'query_vars' ) );
		add_action( 'template_redirect', array( $this, 'render' ), 1 );
	}

	/**
	 * Register the address.
	 *
	 * @return void
	 */
	public function rewrite() {
		global $wp_rewrite;

		add_rewrite_rule( '^product-passport/([a-f0-9]{32})/?$', 'index.php?megv_passport=$matches[1]', 'top' );
		// "index.php/..." permalinks on servers that pass no PATH_INFO; WordPress does the same for its REST API.
		add_rewrite_rule( '^' . $wp_rewrite->index . '/product-passport/([a-f0-9]{32})/?$', 'index.php?megv_passport=$matches[1]', 'top' );

		if ( MEGV_DPP_VERSION !== get_option( 'megv_dpp_rewrite' ) ) {
			flush_rewrite_rules( false );
			update_option( 'megv_dpp_rewrite', MEGV_DPP_VERSION );
		}
	}

	/**
	 * Allow the query variable.
	 *
	 * @param array $vars Variables.
	 * @return array
	 */
	public function query_vars( $vars ) {
		$vars[] = 'megv_passport';

		return $vars;
	}

	/**
	 * Send the passport, its QR code or "not found".
	 *
	 * @return void
	 */
	public function render() {
		$uid = get_query_var( 'megv_passport' );

		if ( '' === $uid ) {
			return;
		}

		$product = Data::find( is_string( $uid ) ? $uid : '' );
		$public  = $product && Data::is_public( $product );
		$preview = $product && ! $public && current_user_can( 'edit_post', Data::main_product( $product )->get_id() );

		if ( ! $public && ! $preview ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return;
		}

		if ( $preview ) {
			nocache_headers();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only download.
		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : '';

		if ( 'svg' === $format || 'png' === $format ) {
			$this->send_qr( $product, $format );
		}

		status_header( 200 );
		$this->send_page( $product, $preview );
		exit;
	}

	/**
	 * Download the QR code.
	 *
	 * @param \WC_Product $product Product.
	 * @param string      $format  svg or png.
	 * @return void
	 */
	private function send_qr( $product, $format ) {
		$matrix = Qr::encode( Data::url( $product ) );
		$name   = 'passport-qr-' . $product->get_id();

		if ( ! $matrix ) {
			wp_die( esc_html__( 'The passport address is too long for a QR code.', 'meg-product-passport' ), '', array( 'response' => 500 ) );
		}

		if ( 'png' === $format && function_exists( 'imagepng' ) ) {
			$scale = 12;
			$total = ( count( $matrix ) + 8 ) * $scale;
			$image = imagecreate( $total, $total );
			imagecolorallocate( $image, 255, 255, 255 ); // The first colour is the background.
			$black = imagecolorallocate( $image, 0, 0, 0 );

			foreach ( $matrix as $y => $row ) {
				foreach ( $row as $x => $dark ) {
					if ( $dark ) {
						imagefilledrectangle( $image, ( $x + 4 ) * $scale, ( $y + 4 ) * $scale, ( $x + 5 ) * $scale - 1, ( $y + 5 ) * $scale - 1, $black );
					}
				}
			}

			header( 'Content-Type: image/png' );
			header( 'Content-Disposition: attachment; filename="' . $name . '.png"' );
			imagepng( $image );
			exit;
		}

		header( 'Content-Type: image/svg+xml; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '.svg"' );
		echo Qr::svg( $matrix, 12 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- numbers and fixed markup only.
		exit;
	}

	/**
	 * The page itself: a plain document that looks the same with every theme and prints well.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @param bool        $preview Not public; shown to an editor.
	 * @return void
	 */
	private function send_page( $product, $preview ) {
		$record = Data::resolve( $product );
		$main   = Data::main_product( $product );
		$name   = View::name( $product );
		$url    = Data::url( $product );
		$labels = View::labels();
		$brands = taxonomy_exists( 'product_brand' ) ? wp_get_post_terms( $main->get_id(), 'product_brand', array( 'fields' => 'names' ) ) : array();
		$brands = is_wp_error( $brands ) ? array() : $brands;
		$image  = $product->get_image_id() ? $product->get_image_id() : $main->get_image_id();

		$core = array_filter(
			array(
				__( 'SKU', 'meg-product-passport' )        => $product->get_sku(),
				__( 'GTIN', 'meg-product-passport' )       => View::gtin( $product ),
				__( 'Brand', 'meg-product-passport' )      => implode( ', ', $brands ),
				__( 'Weight', 'meg-product-passport' )     => $product->has_weight() ? wc_format_weight( $product->get_weight() ) : '',
				__( 'Dimensions', 'meg-product-passport' ) => $product->has_dimensions() ? wp_specialchars_decode( wc_format_dimensions( $product->get_dimensions( false ) ) ) : '',
			),
			'strlen'
		);

		$markup = array(
			'@context' => 'https://schema.org',
			'@type'    => 'Product',
			'@id'      => $url . '#product',
			'name'     => $name,
			'url'      => $url,
		);
		if ( $image ) {
			$markup['image'] = wp_get_attachment_image_url( $image, 'large' );
		}
		if ( '' !== $product->get_sku() ) {
			$markup['sku'] = $product->get_sku();
		}
		if ( preg_match( '/^(\d{8}|\d{12,14})$/', str_replace( '-', '', View::gtin( $product ) ) ) ) {
			$markup['gtin'] = str_replace( '-', '', View::gtin( $product ) );
		}
		if ( $brands ) {
			$markup['brand'] = array(
				'@type' => 'Brand',
				'name'  => $brands[0],
			);
		}
		$markup = View::schema( $markup, $record );

		wp_register_style( 'megv-dpp-passport', plugins_url( 'assets/passport.css', MEGV_DPP_FILE ), array(), asset_version( 'assets/passport.css' ) );
		wp_register_script( 'megv-dpp-print', plugins_url( 'assets/print.js', MEGV_DPP_FILE ), array(), asset_version( 'assets/print.js' ), true );

		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
		<?php if ( $preview ) : ?>
<meta name="robots" content="noindex, nofollow">
		<?php endif; ?>
<title><?php echo esc_html( $name . ' – ' . __( 'Product passport', 'meg-product-passport' ) . ' – ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?></title>
<link rel="canonical" href="<?php echo esc_url( $url ); ?>">
		<?php wp_print_styles( 'megv-dpp-passport' ); ?>
<script type="application/ld+json"><?php echo wp_json_encode( $markup, JSON_HEX_TAG | JSON_HEX_AMP ); ?></script>
</head>
<body class="megv-dpp-doc">
<main class="megv-dpp">
		<?php if ( $preview ) : ?>
	<p class="megv-dpp-preview"><?php esc_html_e( 'Preview. Visitors cannot see this passport yet: publish the product and its passport, and open the shop.', 'meg-product-passport' ); ?></p>
		<?php endif; ?>
	<header class="megv-dpp-head">
		<div>
			<p class="megv-dpp-kicker"><?php echo esc_html( __( 'Product passport', 'meg-product-passport' ) . ' · ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ); ?></p>
			<h1><?php echo esc_html( $name ); ?></h1>
			<p class="megv-dpp-actions">
				<?php if ( $main->is_visible() ) : ?>
				<a class="megv-dpp-button" href="<?php echo esc_url( $product->get_permalink() ); ?>"><?php esc_html_e( 'View product', 'meg-product-passport' ); ?></a>
				<?php endif; ?>
				<button type="button" class="megv-dpp-button" data-megv-dpp-print hidden><?php esc_html_e( 'Print', 'meg-product-passport' ); ?></button>
			</p>
		</div>
		<?php
		if ( $image ) {
			echo wp_get_attachment_image( $image, 'medium', false, array( 'class' => 'megv-dpp-image' ) );
		}
		?>
	</header>

		<?php if ( $core ) : ?>
	<dl class="megv-dpp-list megv-dpp-core">
			<?php foreach ( $core as $label => $value ) : ?>
		<div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $value ); ?></dd></div>
			<?php endforeach; ?>
	</dl>
		<?php endif; ?>

		<?php
		foreach ( View::groups() as $group => $definition ) :
			list( $title, $keys ) = $definition;
			$filled               = array_filter(
				$keys,
				static function ( $key ) use ( $record ) {
					return '' !== $record[ $key ];
				}
			);
			$has_materials        = 'materials' === $group && $record['materials'];
			if ( ! $filled && ! $has_materials ) {
				continue;
			}
			?>
	<section>
		<h2><?php echo esc_html( $title ); ?></h2>
			<?php if ( $has_materials ) : ?>
		<ul class="megv-dpp-materials">
				<?php foreach ( View::material_lines( $record['materials'] ) as $line ) : ?>
			<li><?php echo esc_html( $line ); ?></li>
				<?php endforeach; ?>
		</ul>
			<?php endif; ?>
			<?php if ( $filled ) : ?>
		<dl class="megv-dpp-list">
				<?php foreach ( $filled as $key ) : ?>
			<div class="<?php echo esc_attr( 'textarea' === Rules::FIELDS[ $key ][0] ? 'megv-dpp-wide' : '' ); ?>"><dt><?php echo esc_html( $labels[ $key ] ); ?></dt><dd><?php echo View::html( $key, $record[ $key ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in View::html(). ?></dd></div>
				<?php endforeach; ?>
		</dl>
			<?php endif; ?>
	</section>
		<?php endforeach; ?>

		<?php
		$documents = View::documents( $record['documents'] );
		if ( $documents ) :
			?>
	<section>
		<h2><?php esc_html_e( 'Documents', 'meg-product-passport' ); ?></h2>
		<ul class="megv-dpp-documents">
			<?php foreach ( $documents as $document ) : ?>
			<li><a href="<?php echo esc_url( $document['url'] ); ?>"><?php echo esc_html( $document['title'] ); ?></a>
				<?php if ( $document['title'] !== $document['type'] ) : ?>
				<span><?php echo esc_html( $document['type'] ); ?></span>
				<?php endif; ?>
			</li>
			<?php endforeach; ?>
		</ul>
	</section>
		<?php endif; ?>

		<?php
		$variations = $product->is_type( 'variable' ) ? Data::own_variations( $product ) : array();
		if ( $variations ) :
			?>
	<section class="megv-dpp-noprint">
		<h2><?php esc_html_e( 'Passports of the variations', 'meg-product-passport' ); ?></h2>
		<ul class="megv-dpp-documents">
			<?php foreach ( $variations as $variation ) : ?>
			<li><a href="<?php echo esc_url( Data::url( $variation ) ); ?>"><?php echo esc_html( View::name( $variation ) ); ?></a></li>
			<?php endforeach; ?>
		</ul>
	</section>
		<?php endif; ?>

	<footer class="megv-dpp-foot">
		<div class="megv-dpp-qr"><?php echo Qr::svg( Qr::encode( $url ), 3 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- numbers and fixed markup only. ?></div>
		<div>
			<p class="megv-dpp-url"><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $url ); ?></a></p>
			<p class="megv-dpp-noprint">
				<a class="megv-dpp-button" href="<?php echo esc_url( add_query_arg( 'format', 'svg', $url ) ); ?>"><?php esc_html_e( 'Download QR code (SVG)', 'meg-product-passport' ); ?></a>
				<?php if ( function_exists( 'imagepng' ) ) : ?>
				<a class="megv-dpp-button" href="<?php echo esc_url( add_query_arg( 'format', 'png', $url ) ); ?>"><?php esc_html_e( 'Download QR code (PNG)', 'meg-product-passport' ); ?></a>
				<?php endif; ?>
			</p>
			<p class="megv-dpp-note"><?php esc_html_e( 'The information on this page is provided by the shop.', 'meg-product-passport' ); ?></p>
		</div>
	</footer>
</main>
		<?php wp_print_scripts( 'megv-dpp-print' ); ?>
</body>
</html>
		<?php
	}
}
