<?php
/**
 * Stored records, inheritance, identifiers and who may see a passport.
 *
 * @package Megventure\Woo\ProductPassport
 */

namespace Megventure\Woo\ProductPassport;

defined( 'ABSPATH' ) || exit;

/**
 * Data access.
 */
class Data {

	const DATA      = '_megv_dpp_data';
	const PUBLISHED = '_megv_dpp_published';
	const UID       = '_megv_dpp_uid';
	const TERM      = '_megv_dpp_defaults';
	const OPTION    = 'megv_dpp_defaults';

	/**
	 * The product a passport hangs on: the parent of a variation.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return \WC_Product
	 */
	public static function main_product( $product ) {
		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( $parent ) {
				return $parent;
			}
		}

		return $product;
	}

	/**
	 * Own record of a product or variation, without inheritance.
	 *
	 * @param \WC_Product $product Product.
	 * @return array
	 */
	public static function own( $product ) {
		return Rules::normalize( $product->get_meta( self::DATA, true, 'edit' ) );
	}

	/**
	 * Whether the passport of the product is published.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return bool
	 */
	public static function is_published( $product ) {
		return 'yes' === self::main_product( $product )->get_meta( self::PUBLISHED, true, 'edit' );
	}

	/**
	 * Category defaults, the deepest category first, each followed by its parents.
	 *
	 * @param int $product_id Product.
	 * @return array Records.
	 */
	private static function category_layers( $product_id ) {
		$terms = get_the_terms( $product_id, 'product_cat' );

		if ( ! $terms || is_wp_error( $terms ) ) {
			return array();
		}

		$chains = array();

		foreach ( $terms as $term ) {
			$chains[ $term->term_id ] = array_merge( array( $term->term_id ), get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) );
		}

		uksort(
			$chains,
			static function ( $a, $b ) use ( $chains ) {
				$depth = count( $chains[ $b ] ) - count( $chains[ $a ] );
				return $depth ? $depth : $a - $b;
			}
		);

		$layers = array();
		$seen   = array();

		foreach ( $chains as $chain ) {
			foreach ( $chain as $term_id ) {
				if ( ! isset( $seen[ $term_id ] ) ) {
					$seen[ $term_id ] = true;
					$layers[]         = get_term_meta( $term_id, self::TERM, true );
				}
			}
		}

		return $layers;
	}

	/**
	 * What the passport shows: variation, then product, then categories, then shop defaults.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return array Record.
	 */
	public static function resolve( $product ) {
		$main   = self::main_product( $product );
		$layers = array( self::own( $product ) );

		if ( $main->get_id() !== $product->get_id() ) {
			$layers[] = self::own( $main );
		}

		$layers   = array_merge( $layers, self::category_layers( $main->get_id() ) );
		$layers[] = get_option( self::OPTION, array() );

		/**
		 * The values a passport shows.
		 *
		 * @param array       $record  Merged record.
		 * @param \WC_Product $product Product or variation.
		 */
		return Rules::normalize( apply_filters( 'megv_dpp_record', Rules::merge( $layers ), $product ) );
	}

	/**
	 * Products and variations that carry an identifier, oldest first.
	 *
	 * @param string $uid Identifier.
	 * @return int[]
	 */
	private static function ids_by_uid( $uid ) {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => array( 'product', 'product_variation' ),
					'post_status'    => 'any',
					'meta_key'       => self::UID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one indexed key.
					'meta_value'     => $uid, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- exact match.
					'fields'         => 'ids',
					'posts_per_page' => 5,
					'orderby'        => 'ID',
					'order'          => 'ASC',
				)
			)
		);
	}

	/**
	 * Find the product of an identifier.
	 *
	 * @param string $uid Identifier.
	 * @return \WC_Product|null
	 */
	public static function find( $uid ) {
		if ( ! Rules::is_uid( $uid ) ) {
			return null;
		}

		$ids     = self::ids_by_uid( $uid );
		$product = $ids ? wc_get_product( $ids[0] ) : null;

		return $product ? $product : null;
	}

	/**
	 * The permanent identifier, created on first use. A copy that brought its original's
	 * identifier along gets a new one.
	 *
	 * @param \WC_Product $product Saved product or variation.
	 * @return string
	 */
	public static function uid( $product ) {
		$uid = (string) $product->get_meta( self::UID, true, 'edit' );

		if ( ! Rules::is_uid( $uid ) ) {
			// The object may have been loaded before the identifier was written.
			$uid = (string) get_post_meta( $product->get_id(), self::UID, true );
		}

		if ( Rules::is_uid( $uid ) ) {
			$ids = self::ids_by_uid( $uid );
			if ( ! $ids || $ids[0] === $product->get_id() ) {
				return $uid;
			}
		}

		$uid = bin2hex( random_bytes( 16 ) );
		$product->update_meta_data( self::UID, $uid );
		$product->save_meta_data();

		return $uid;
	}

	/**
	 * Permanent public address.
	 *
	 * @param \WC_Product $product Saved product or variation.
	 * @param array       $args    Extra query arguments.
	 * @return string
	 */
	public static function url( $product, array $args = array() ) {
		global $wp_rewrite;

		$uid = self::uid( $product );

		if ( get_option( 'permalink_structure' ) ) {
			$url = home_url( '/' . $wp_rewrite->root . 'product-passport/' . $uid . '/' );
		} else {
			$url = add_query_arg( 'megv_passport', $uid, home_url( '/' ) );
		}

		return $args ? add_query_arg( $args, $url ) : $url;
	}

	/**
	 * Whether the store is closed to the current visitor by WooCommerce "coming soon".
	 *
	 * @return bool
	 */
	public static function store_closed() {
		$closed = 'yes' === get_option( 'woocommerce_coming_soon' ) && ! current_user_can( 'manage_woocommerce' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.

		/**
		 * Whether passports are hidden because the shop is not open yet.
		 *
		 * @param bool $closed Hidden.
		 */
		return (bool) apply_filters( 'megv_dpp_store_closed', $closed );
	}

	/**
	 * Whether anyone may read the passport of this product or variation.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return bool
	 */
	public static function is_public( $product ) {
		$main = self::main_product( $product );

		if ( ! self::is_published( $product ) || 'publish' !== $main->get_status() || '' !== (string) $main->get_post_password() ) {
			return false;
		}

		return 'publish' === $product->get_status() && ! self::store_closed();
	}

	/**
	 * Variations of a variable product that have information of their own.
	 *
	 * @param \WC_Product $product Product.
	 * @return \WC_Product[]
	 */
	public static function own_variations( $product ) {
		$out = array();

		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child && 'publish' === $child->get_status() && ( ! Rules::is_empty( self::own( $child ) ) || '' !== (string) $child->get_global_unique_id( 'edit' ) ) ) {
					$out[] = $child;
				}
			}
		}

		return $out;
	}
}
