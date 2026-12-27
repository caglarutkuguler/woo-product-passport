<?php
/**
 * Labels and the readable form of a record.
 *
 * @package Megventure\Woo\ProductPassport
 */

namespace Megventure\Woo\ProductPassport;

defined( 'ABSPATH' ) || exit;

/**
 * Presentation helpers.
 */
class View {

	/**
	 * Field labels.
	 *
	 * @return array
	 */
	public static function labels() {
		return array(
			'model'                => __( 'Model or part number', 'meg-product-passport' ),
			'batch'                => __( 'Batch or lot', 'meg-product-passport' ),
			'country'              => __( 'Country of origin', 'meg-product-passport' ),
			'registry_id'          => __( 'Registry identifier', 'meg-product-passport' ),
			'manufacturer_name'    => __( 'Manufacturer', 'meg-product-passport' ),
			'manufacturer_address' => __( 'Manufacturer address', 'meg-product-passport' ),
			'manufacturer_email'   => __( 'Manufacturer e-mail', 'meg-product-passport' ),
			'manufacturer_website' => __( 'Manufacturer website', 'meg-product-passport' ),
			'importer_name'        => __( 'Importer or EU responsible person', 'meg-product-passport' ),
			'importer_address'     => __( 'Importer address', 'meg-product-passport' ),
			'importer_email'       => __( 'Importer e-mail', 'meg-product-passport' ),
			'recycled_content'     => __( 'Recycled content (%)', 'meg-product-passport' ),
			'composition_notes'    => __( 'Composition notes', 'meg-product-passport' ),
			'substances'           => __( 'Substances of concern', 'meg-product-passport' ),
			'care'                 => __( 'Care and maintenance', 'meg-product-passport' ),
			'repair'               => __( 'Repair and spare parts', 'meg-product-passport' ),
			'repairability'        => __( 'Repairability score (0-10)', 'meg-product-passport' ),
			'spare_parts_years'    => __( 'Spare parts available (years)', 'meg-product-passport' ),
			'warranty_months'      => __( 'Warranty (months)', 'meg-product-passport' ),
			'recycling'            => __( 'Disposal instructions', 'meg-product-passport' ),
			'takeback_url'         => __( 'Take-back programme', 'meg-product-passport' ),
			'carbon_footprint'     => __( 'Carbon footprint (kg CO2e)', 'meg-product-passport' ),
			'environment'          => __( 'Environmental statement and method', 'meg-product-passport' ),
			'certifications'       => __( 'Certifications', 'meg-product-passport' ),
			'safety'               => __( 'Safety information', 'meg-product-passport' ),
		);
	}

	/**
	 * Groups in display order.
	 *
	 * @return array Key => array( title, field keys ).
	 */
	public static function groups() {
		return array(
			'identity'    => array( __( 'Product identity', 'meg-product-passport' ), array( 'model', 'batch', 'country', 'registry_id' ) ),
			'operators'   => array( __( 'Manufacturer and importer', 'meg-product-passport' ), array( 'manufacturer_name', 'manufacturer_address', 'manufacturer_email', 'manufacturer_website', 'importer_name', 'importer_address', 'importer_email' ) ),
			'materials'   => array( __( 'Materials', 'meg-product-passport' ), array( 'recycled_content', 'composition_notes', 'substances' ) ),
			'care'        => array( __( 'Care and repair', 'meg-product-passport' ), array( 'care', 'repair', 'repairability', 'spare_parts_years', 'warranty_months' ) ),
			'endoflife'   => array( __( 'Recycling and disposal', 'meg-product-passport' ), array( 'recycling', 'takeback_url' ) ),
			'environment' => array( __( 'Environment', 'meg-product-passport' ), array( 'carbon_footprint', 'environment' ) ),
			'compliance'  => array( __( 'Certifications and safety', 'meg-product-passport' ), array( 'certifications', 'safety' ) ),
		);
	}

	/**
	 * Document type labels.
	 *
	 * @return array
	 */
	public static function doc_types() {
		return array(
			'conformity'  => __( 'Declaration of conformity', 'meg-product-passport' ),
			'manual'      => __( 'User manual', 'meg-product-passport' ),
			'datasheet'   => __( 'Technical data sheet', 'meg-product-passport' ),
			'certificate' => __( 'Certificate', 'meg-product-passport' ),
			'test_report' => __( 'Test report', 'meg-product-passport' ),
			'other'       => __( 'Other document', 'meg-product-passport' ),
		);
	}

	/**
	 * Country name of a code.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function country( $code ) {
		$countries = WC()->countries->get_countries();

		return isset( $countries[ $code ] ) ? html_entity_decode( $countries[ $code ], ENT_QUOTES, 'UTF-8' ) : $code;
	}

	/**
	 * A value as shown to visitors (not yet escaped).
	 *
	 * @param string $key   Field.
	 * @param string $value Stored value.
	 * @return string
	 */
	public static function text( $key, $value ) {
		if ( 'country' === $key ) {
			return self::country( $value );
		}

		$type = Rules::FIELDS[ $key ][0];

		if ( 'decimal' === $type || 'int' === $type ) {
			$dot = strpos( $value, '.' );
			return number_format_i18n( (float) $value, false === $dot ? 0 : strlen( $value ) - $dot - 1 );
		}

		return $value;
	}

	/**
	 * A value as escaped HTML.
	 *
	 * @param string $key   Field.
	 * @param string $value Stored value.
	 * @return string
	 */
	public static function html( $key, $value ) {
		$type = Rules::FIELDS[ $key ][0];

		if ( 'url' === $type ) {
			return '<a href="' . esc_url( $value ) . '" rel="nofollow noopener">' . esc_html( $value ) . '</a>';
		}

		if ( 'email' === $type ) {
			return '<a href="' . esc_url( 'mailto:' . $value ) . '">' . esc_html( $value ) . '</a>';
		}

		return 'textarea' === $type ? nl2br( esc_html( $value ) ) : esc_html( self::text( $key, $value ) );
	}

	/**
	 * Material rows as one readable line each (not yet escaped).
	 *
	 * @param array $materials Rows.
	 * @return array
	 */
	public static function material_lines( array $materials ) {
		$lines = array();

		foreach ( $materials as $row ) {
			$line = $row['name'];
			if ( '' !== $row['share'] ) {
				/* translators: 1: material, 2: share of the product in percent. */
				$line = sprintf( __( '%1$s %2$s%%', 'meg-product-passport' ), $line, self::text( 'recycled_content', $row['share'] ) );
			}
			if ( '' !== $row['recycled'] ) {
				/* translators: 1: material and share, 2: recycled part of this material in percent. */
				$line = sprintf( __( '%1$s (%2$s%% of it recycled)', 'meg-product-passport' ), $line, self::text( 'recycled_content', $row['recycled'] ) );
			}
			$lines[] = $line;
		}

		return $lines;
	}

	/**
	 * Documents whose file still exists.
	 *
	 * @param array $documents Rows.
	 * @return array Rows of title, type and url.
	 */
	public static function documents( array $documents ) {
		$types = self::doc_types();
		$out   = array();

		foreach ( $documents as $row ) {
			$url = 'attachment' === get_post_type( $row['id'] ) && 'trash' !== get_post_status( $row['id'] ) ? wp_get_attachment_url( $row['id'] ) : false;

			if ( $url ) {
				$out[] = array(
					'title' => '' !== $row['title'] ? $row['title'] : $types[ $row['type'] ],
					'type'  => $types[ $row['type'] ],
					'url'   => $url,
				);
			}
		}

		return $out;
	}

	/**
	 * Product name; a variation includes its attributes.
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	public static function name( $product ) {
		if ( $product->is_type( 'variation' ) ) {
			$attributes = wc_get_formatted_variation( $product, true, false );
			$main       = Data::main_product( $product );
			return $attributes ? $main->get_name() . ' (' . wp_strip_all_tags( $attributes ) . ')' : $product->get_name();
		}

		return $product->get_name();
	}

	/**
	 * GTIN of the variation, else of the product (WooCommerce's own field).
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	public static function gtin( $product ) {
		$gtin = (string) $product->get_global_unique_id();

		return '' !== $gtin ? $gtin : (string) Data::main_product( $product )->get_global_unique_id();
	}

	/**
	 * Add to schema.org Product markup what has a property there. Existing values are kept.
	 *
	 * @param array $markup Markup.
	 * @param array $record Resolved record.
	 * @return array
	 */
	public static function schema( array $markup, array $record ) {
		$add = array();

		if ( '' !== $record['model'] ) {
			$add['mpn'] = $record['model'];
		}

		if ( '' !== $record['country'] ) {
			$add['countryOfOrigin'] = array(
				'@type' => 'Country',
				'name'  => $record['country'],
			);
		}

		if ( '' !== $record['manufacturer_name'] ) {
			$add['manufacturer'] = array_filter(
				array(
					'@type'   => 'Organization',
					'name'    => $record['manufacturer_name'],
					'address' => $record['manufacturer_address'],
					'email'   => $record['manufacturer_email'],
					'url'     => $record['manufacturer_website'],
				)
			);
		}

		if ( $record['materials'] ) {
			$add['material'] = array_column( $record['materials'], 'name' );
		}

		$properties = array();

		foreach ( array( 'batch', 'recycled_content', 'carbon_footprint', 'repairability' ) as $key ) {
			if ( '' !== $record[ $key ] ) {
				$labels       = self::labels();
				$properties[] = array(
					'@type' => 'PropertyValue',
					'name'  => $labels[ $key ],
					'value' => 'batch' === $key ? $record[ $key ] : (float) $record[ $key ],
				);
			}
		}

		if ( $properties ) {
			$add['additionalProperty'] = $properties;
		}

		foreach ( self::documents( $record['documents'] ) as $document ) {
			$add['subjectOf'][] = array(
				'@type' => 'DigitalDocument',
				'name'  => $document['title'],
				'url'   => $document['url'],
			);
		}

		return $markup + $add;
	}
}
