<?php
/**
 * The pure rules: how values are checked and which value a passport shows. No WordPress calls.
 *
 * @package Megventure\Woo\ProductPassport
 */

namespace Megventure\Woo\ProductPassport;

defined( 'ABSPATH' ) || exit;

/**
 * Field rules.
 */
class Rules {

	const MAX_MATERIALS = 30;
	const MAX_DOCUMENTS = 20;
	const MAX_TEXT      = 4000;
	const CLEAR         = '__CLEAR__';

	const DOC_TYPES = array( 'conformity', 'manual', 'datasheet', 'certificate', 'test_report', 'other' );

	/**
	 * Single value fields: key => array( type, limit ). Limit is a length or the highest number.
	 */
	const FIELDS = array(
		'model'                => array( 'text', 64 ),
		'batch'                => array( 'text', 64 ),
		'country'              => array( 'country', 2 ),
		'registry_id'          => array( 'text', 128 ),
		'manufacturer_name'    => array( 'text', 128 ),
		'manufacturer_address' => array( 'text', 255 ),
		'manufacturer_email'   => array( 'email', 128 ),
		'manufacturer_website' => array( 'url', 255 ),
		'importer_name'        => array( 'text', 128 ),
		'importer_address'     => array( 'text', 255 ),
		'importer_email'       => array( 'email', 128 ),
		'recycled_content'     => array( 'decimal', 100 ),
		'composition_notes'    => array( 'textarea', self::MAX_TEXT ),
		'substances'           => array( 'textarea', self::MAX_TEXT ),
		'care'                 => array( 'textarea', self::MAX_TEXT ),
		'repair'               => array( 'textarea', self::MAX_TEXT ),
		'repairability'        => array( 'decimal', 10 ),
		'spare_parts_years'    => array( 'int', 200 ),
		'warranty_months'      => array( 'int', 1200 ),
		'recycling'            => array( 'textarea', self::MAX_TEXT ),
		'takeback_url'         => array( 'url', 255 ),
		'carbon_footprint'     => array( 'decimal', 100000000 ),
		'environment'          => array( 'textarea', self::MAX_TEXT ),
		'certifications'       => array( 'textarea', self::MAX_TEXT ),
		'safety'               => array( 'textarea', self::MAX_TEXT ),
	);

	/**
	 * Read a plain, non-negative number. A comma or a dot is the decimal mark; signs, exponents,
	 * thousands separators and words are refused.
	 *
	 * @param mixed $raw     Input.
	 * @param float $max     Highest value.
	 * @param bool  $integer Whole numbers only.
	 * @return string|null The number with a dot, '' for empty input, null when refused.
	 */
	public static function number( $raw, $max, $integer = false ) {
		if ( ! is_scalar( $raw ) ) {
			return null;
		}

		$value = trim( (string) $raw );

		if ( '' === $value ) {
			return '';
		}

		$pattern = $integer ? '/^\d{1,9}$/D' : '/^\d{1,9}([.,]\d{1,3})?$/D';

		if ( ! preg_match( $pattern, $value ) ) {
			return null;
		}

		$number = (float) str_replace( ',', '.', $value );

		if ( $number > $max ) {
			return null;
		}

		$out = str_replace( ',', '.', $value );
		if ( false !== strpos( $out, '.' ) ) {
			$out = rtrim( rtrim( $out, '0' ), '.' );
		}
		$out = ltrim( $out, '0' );

		if ( '' === $out ) {
			return '0';
		}

		return '.' === $out[0] ? '0' . $out : $out;
	}

	/**
	 * Check one value.
	 *
	 * @param string $key Field key.
	 * @param mixed  $raw Input.
	 * @return string|null Clean value, '' for empty, null when refused.
	 */
	public static function clean( $key, $raw ) {
		if ( ! isset( self::FIELDS[ $key ] ) || ! is_scalar( $raw ) ) {
			return null;
		}

		list( $type, $limit ) = self::FIELDS[ $key ];

		if ( 'int' === $type || 'decimal' === $type ) {
			return self::number( $raw, $limit, 'int' === $type );
		}

		$value = (string) $raw;
		if ( ! self::is_utf8( $value ) ) {
			return null;
		}
		if ( '' === trim( $value ) ) {
			return '';
		}

		if ( 'textarea' === $type ) {
			$value = str_replace( "\r", '', $value );
			$value = preg_replace( '/[^\P{C}\n\t]+/u', '', self::plain( $value ) );
			return self::cut( trim( (string) $value ), $limit );
		}

		$value = trim( (string) preg_replace( '/[\p{C}\s]+/u', ' ', self::plain( $value ) ) );

		if ( 'country' === $type ) {
			$value = strtoupper( $value );
			return preg_match( '/^[A-Z]{2}$/D', $value ) ? $value : null;
		}

		if ( 'email' === $type ) {
			return strlen( $value ) <= $limit && false !== filter_var( $value, FILTER_VALIDATE_EMAIL ) ? $value : null;
		}

		if ( 'url' === $type ) {
			return strlen( $value ) <= $limit && preg_match( '#^https?://[^\s<>"\'\\\\]+$#iD', $value ) ? $value : null;
		}

		return self::cut( $value, $limit );
	}

	/**
	 * Remove complete HTML tags only. "lead <0.1%" is text and stays; output is escaped anyway.
	 *
	 * @param string $value Text.
	 * @return string
	 */
	private static function plain( $value ) {
		return (string) preg_replace( '#</?[a-z!?][^<>]*>#i', '', $value );
	}

	/**
	 * Whether the text can be read as UTF-8.
	 *
	 * @param string $value Text.
	 * @return bool
	 */
	private static function is_utf8( $value ) {
		return 1 === preg_match( '//u', $value );
	}

	/**
	 * Whether every material name can be read.
	 *
	 * @param mixed $rows Rows.
	 * @return bool
	 */
	private static function readable_names( $rows ) {
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( isset( $row['name'] ) && is_scalar( $row['name'] ) && ! self::is_utf8( (string) $row['name'] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Shorten to a number of characters.
	 *
	 * @param string $value  Text.
	 * @param int    $length Characters.
	 * @return string
	 */
	private static function cut( $value, $length ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $length, 'UTF-8' ) : substr( $value, 0, $length );
	}

	/**
	 * Check material rows. Rows without a name are dropped.
	 *
	 * @param mixed $rows Rows of name, share and recycled.
	 * @return array array( rows, names of the materials with a refused number ).
	 */
	public static function materials( $rows ) {
		$out    = array();
		$errors = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$name = isset( $row['name'] ) && is_scalar( $row['name'] ) ? trim( (string) preg_replace( '/[\p{C}\s|;]+/u', ' ', self::plain( (string) $row['name'] ) ) ) : '';

			if ( '' === $name || count( $out ) >= self::MAX_MATERIALS ) {
				continue;
			}

			$clean = array( 'name' => self::cut( $name, 100 ) );

			foreach ( array( 'share', 'recycled' ) as $key ) {
				$number = self::number( isset( $row[ $key ] ) ? $row[ $key ] : '', 100 );
				if ( null === $number ) {
					$errors[] = $clean['name'];
					$number   = '';
				}
				$clean[ $key ] = $number;
			}

			$out[] = $clean;
		}

		return array( $out, array_values( array_unique( $errors ) ) );
	}

	/**
	 * Sum of the material shares.
	 *
	 * @param array $materials Clean rows.
	 * @return float
	 */
	public static function share_total( array $materials ) {
		$total = 0.0;

		foreach ( $materials as $row ) {
			$total += (float) $row['share'];
		}

		return round( $total, 3 );
	}

	/**
	 * Materials from a CSV cell: "Cotton|80|0;Polyester|20|100".
	 *
	 * @param string $cell Cell.
	 * @return array Same as materials().
	 */
	public static function parse_materials( $cell ) {
		$rows = array();

		foreach ( explode( ';', (string) $cell ) as $part ) {
			$bits   = explode( '|', $part );
			$rows[] = array(
				'name'     => $bits[0],
				'share'    => isset( $bits[1] ) ? $bits[1] : '',
				'recycled' => isset( $bits[2] ) ? $bits[2] : '',
			);
		}

		return self::materials( $rows );
	}

	/**
	 * Materials as a CSV cell.
	 *
	 * @param array $materials Clean rows.
	 * @return string
	 */
	public static function format_materials( array $materials ) {
		$parts = array();

		foreach ( $materials as $row ) {
			$parts[] = $row['name'] . '|' . $row['share'] . '|' . $row['recycled'];
		}

		return implode( ';', $parts );
	}

	/**
	 * The passport cells of one CSV row. A cell that is not valid is left out and counted.
	 *
	 * @param array $cells Field key (or "published", "materials") => cell text.
	 * @return array array( input for apply(), '1' or '0' or null, number of refused cells ).
	 */
	public static function csv_row( array $cells ) {
		$input     = array();
		$published = null;
		$skipped   = 0;

		foreach ( $cells as $key => $cell ) {
			$cell = is_scalar( $cell ) ? trim( (string) $cell ) : '';

			if ( '' === $cell ) {
				continue;
			}

			if ( 'published' === $key ) {
				if ( '0' === $cell || '1' === $cell ) {
					$published = $cell;
				} else {
					++$skipped;
				}
			} elseif ( self::CLEAR === $cell ) {
				$input[ $key ] = '';
			} elseif ( 'materials' === $key ) {
				$parsed = self::parse_materials( $cell );
				// A cell that cannot be read completely changes nothing.
				if ( $parsed[0] && ! $parsed[1] && self::is_utf8( $cell ) ) {
					$input[ $key ] = $parsed[0];
				} else {
					++$skipped;
				}
			} elseif ( null === self::clean( $key, $cell ) ) {
				++$skipped;
			} else {
				$input[ $key ] = $cell;
			}
		}

		return array( $input, $published, $skipped );
	}

	/**
	 * Check document rows. A row needs a file.
	 *
	 * @param mixed $rows Rows of id, type and title.
	 * @return array
	 */
	public static function documents( $rows ) {
		$out  = array();
		$seen = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$id = isset( $row['id'] ) && is_scalar( $row['id'] ) && preg_match( '/^\d{1,18}$/D', (string) $row['id'] ) ? (int) $row['id'] : 0;

			if ( $id < 1 || isset( $seen[ $id ] ) || count( $out ) >= self::MAX_DOCUMENTS ) {
				continue;
			}

			$type        = isset( $row['type'] ) && in_array( $row['type'], self::DOC_TYPES, true ) ? $row['type'] : 'other';
			$title       = isset( $row['title'] ) && is_scalar( $row['title'] ) ? trim( (string) preg_replace( '/[\p{C}\s]+/u', ' ', self::plain( (string) $row['title'] ) ) ) : '';
			$out[]       = array(
				'id'    => $id,
				'type'  => $type,
				'title' => self::cut( $title, 150 ),
			);
			$seen[ $id ] = true;
		}

		return $out;
	}

	/**
	 * One record with every key, whatever was stored.
	 *
	 * @param mixed $data Stored value.
	 * @return array
	 */
	public static function normalize( $data ) {
		$data = is_array( $data ) ? $data : array();
		$out  = array();

		foreach ( self::FIELDS as $key => $definition ) {
			// Checked again: a value written past the form (import tool, custom code) is not shown.
			$out[ $key ] = isset( $data[ $key ] ) ? (string) self::clean( $key, $data[ $key ] ) : '';
		}

		$materials        = self::materials( isset( $data['materials'] ) ? $data['materials'] : array() );
		$out['materials'] = $materials[0];
		$out['documents'] = self::documents( isset( $data['documents'] ) ? $data['documents'] : array() );

		return $out;
	}

	/**
	 * Apply a form to a stored record. A refused value keeps what was stored.
	 *
	 * @param array $input Raw form values; keys that are absent stay as they are.
	 * @param mixed $old   Stored record.
	 * @return array array( record, keys of refused fields, materials with a refused number ).
	 */
	public static function apply( array $input, $old ) {
		$record = self::normalize( $old );
		$errors = array();
		$bad    = array();

		foreach ( self::FIELDS as $key => $definition ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$value = self::clean( $key, $input[ $key ] );
			if ( null === $value ) {
				$errors[] = $key;
			} else {
				$record[ $key ] = $value;
			}
		}

		if ( array_key_exists( 'materials', $input ) ) {
			if ( self::readable_names( $input['materials'] ) ) {
				$before                            = array_column( $record['materials'], null, 'name' );
				list( $record['materials'], $bad ) = self::materials( $input['materials'] );

				// A refused share keeps what was stored for the same material.
				foreach ( $record['materials'] as $i => $row ) {
					if ( ! in_array( $row['name'], $bad, true ) || ! isset( $before[ $row['name'] ] ) ) {
						continue;
					}
					foreach ( array( 'share', 'recycled' ) as $key ) {
						if ( '' === $row[ $key ] ) {
							$record['materials'][ $i ][ $key ] = $before[ $row['name'] ][ $key ];
						}
					}
				}
			} else {
				$errors[] = 'materials';
			}
		}

		if ( array_key_exists( 'documents', $input ) ) {
			$record['documents'] = self::documents( $input['documents'] );
		}

		return array( $record, $errors, $bad );
	}

	/**
	 * Whether a record holds nothing.
	 *
	 * @param array $record Normalized record.
	 * @return bool
	 */
	public static function is_empty( array $record ) {
		foreach ( $record as $value ) {
			if ( array() !== $value && '' !== $value ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Field by field, the first layer that has a value wins. "0" is a value.
	 *
	 * @param array $layers Records, the most specific first.
	 * @return array
	 */
	public static function merge( array $layers ) {
		$out = self::normalize( array() );

		foreach ( $layers as $layer ) {
			foreach ( self::normalize( $layer ) as $key => $value ) {
				if ( ( '' === $out[ $key ] || array() === $out[ $key ] ) && '' !== $value && array() !== $value ) {
					$out[ $key ] = $value;
				}
			}
		}

		return $out;
	}

	/**
	 * A public identifier: 32 hexadecimal characters.
	 *
	 * @param mixed $uid Value.
	 * @return bool
	 */
	public static function is_uid( $uid ) {
		return is_string( $uid ) && 1 === preg_match( '/^[a-f0-9]{32}$/D', $uid );
	}
}
