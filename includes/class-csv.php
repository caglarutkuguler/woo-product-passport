<?php
/**
 * Passport columns in WooCommerce's own product CSV export and import. Documents are not included.
 *
 * @package Megventure\Woo\ProductPassport
 */

namespace Megventure\Woo\ProductPassport;

defined( 'ABSPATH' ) || exit;

/**
 * CSV columns.
 */
class Csv {

	const PREFIX = 'megv_dpp_';

	/**
	 * How many row numbers the import summary names.
	 */
	const LISTED = 5;

	/**
	 * Numbers (from 0) of the rows of the current batch that are not empty.
	 *
	 * @var int[]
	 */
	private $positions = array();

	/**
	 * Records in the current batch, empty ones included.
	 *
	 * @var int
	 */
	private $records = 0;

	/**
	 * Rows of the current batch handed to WooCommerce so far.
	 *
	 * @var int
	 */
	private $done = 0;

	/**
	 * Refused cells of the row being imported, null when it has no passport cell.
	 *
	 * @var int|null
	 */
	private $pending = null;

	/**
	 * Running totals of the import: records before this batch, rows, skipped values, row numbers.
	 *
	 * @var array|null
	 */
	private $report = null;

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'woocommerce_product_export_column_names', array( $this, 'export_names' ) );
		add_filter( 'woocommerce_product_export_product_default_columns', array( $this, 'export_names' ) );

		foreach ( array_keys( $this->columns() ) as $column ) {
			add_filter( 'woocommerce_product_export_product_column_' . $column, array( $this, 'export_value' ), 10, 3 );
		}

		add_filter( 'woocommerce_csv_product_import_mapping_options', array( $this, 'import_options' ) );
		add_filter( 'woocommerce_csv_product_import_mapping_default_columns', array( $this, 'import_defaults' ) );
		add_filter( 'woocommerce_product_importer_formatting_callbacks', array( $this, 'import_formatting' ), 10, 2 );
		add_filter( 'woocommerce_product_import_pre_insert_product_object', array( $this, 'import' ), 10, 2 );
		add_action( 'woocommerce_product_import_before_import', array( $this, 'next_row' ) );
		add_action( 'woocommerce_product_import_inserted_product_object', array( $this, 'count_row' ) );
		// After "admin_notices": WooCommerce hides what is printed there on the importer screen.
		add_action( 'all_admin_notices', array( $this, 'summary' ) );
	}

	/**
	 * WooCommerce cleans unknown columns in a way that joins lines and changes "<" and "%20".
	 * Passport cells are read as they are and checked by the passport rules instead.
	 *
	 * @param array                    $callbacks Callbacks by column position.
	 * @param \WC_Product_CSV_Importer $importer  Importer.
	 * @return array
	 */
	public function import_formatting( $callbacks, $importer ) {
		$this->start_batch( (array) $importer->get_raw_data() );

		foreach ( array_values( $importer->get_mapped_keys() ) as $index => $key ) {
			if ( 0 === strpos( (string) $key, self::PREFIX ) ) {
				$callbacks[ $index ] = array( $this, 'read_cell' );
			}
		}

		return $callbacks;
	}

	/**
	 * A cell without the quote WooCommerce's export puts before a leading formula character.
	 *
	 * @param string $value Cell.
	 * @return string
	 */
	public function read_cell( $value ) {
		return preg_replace( "/^'(?=[=+\\-@\t\r])/", '', (string) $value );
	}

	/**
	 * Column key => header.
	 *
	 * @return array
	 */
	private function columns() {
		$columns = array( self::PREFIX . 'published' => 'Passport: published' );

		foreach ( array_keys( Rules::FIELDS ) as $key ) {
			$columns[ self::PREFIX . $key ] = 'Passport: ' . $key;
		}

		$columns[ self::PREFIX . 'materials' ] = 'Passport: materials';

		return $columns;
	}

	/**
	 * Add export columns.
	 *
	 * @param array $names Columns.
	 * @return array
	 */
	public function export_names( $names ) {
		return array_merge( $names, $this->columns() );
	}

	/**
	 * Export the product's own values (not inherited ones).
	 *
	 * @param mixed       $value     Default.
	 * @param \WC_Product $product   Product.
	 * @param string      $column_id Column.
	 * @return mixed
	 */
	public function export_value( $value, $product, $column_id = '' ) {
		$key = substr( $column_id, strlen( self::PREFIX ) );

		if ( 'published' === $key ) {
			return $product->is_type( 'variation' ) ? '' : (int) Data::is_published( $product );
		}

		$record = Data::own( $product );

		if ( 'materials' === $key ) {
			return Rules::format_materials( $record['materials'] );
		}

		return isset( $record[ $key ] ) && is_string( $record[ $key ] ) ? $record[ $key ] : $value;
	}

	/**
	 * Offer the columns in the importer.
	 *
	 * @param array $options Options.
	 * @return array
	 */
	public function import_options( $options ) {
		return array_merge( $options, $this->columns() );
	}

	/**
	 * Map exported headers back automatically.
	 *
	 * @param array $mapping Header => key.
	 * @return array
	 */
	public function import_defaults( $mapping ) {
		return array_merge( $mapping, array_flip( $this->columns() ) );
	}

	/**
	 * Apply imported cells. An empty cell changes nothing; __CLEAR__ empties the value.
	 *
	 * @param \WC_Product $product Product about to be saved.
	 * @param array       $data    Parsed row.
	 * @return \WC_Product
	 */
	public function import( $product, $data ) {
		$cells = array();

		foreach ( array_keys( $this->columns() ) as $column ) {
			$cell = isset( $data[ $column ] ) && is_scalar( $data[ $column ] ) ? trim( (string) $data[ $column ] ) : '';

			// The published cell belongs to the product, not to its variations.
			if ( '' === $cell || ( self::PREFIX . 'published' === $column && $product->is_type( 'variation' ) ) ) {
				continue;
			}

			$cells[ substr( $column, strlen( self::PREFIX ) ) ] = $cell;
		}

		$this->pending = null;

		if ( ! $cells ) {
			return $product;
		}

		list( $input, $published, $this->pending ) = Rules::csv_row( $cells );

		if ( null !== $published ) {
			$product->update_meta_data( Data::PUBLISHED, '1' === $published ? 'yes' : 'no' );
		}

		if ( $input ) {
			$applied = Rules::apply( $input, $product->get_meta( Data::DATA, true, 'edit' ) );
			$product->update_meta_data( Data::DATA, $applied[0] );
		}

		return $product;
	}

	/**
	 * Remember where the rows of this batch are in the file.
	 *
	 * @param array $raw Records as read, without the header.
	 * @return void
	 */
	private function start_batch( array $raw ) {
		$this->records   = count( $raw );
		$this->positions = array();
		$this->done      = 0;

		foreach ( array_values( $raw ) as $index => $row ) {
			if ( count( array_filter( (array) $row ) ) ) {
				$this->positions[] = $index;
			}
		}
	}

	/**
	 * Name of the running totals of this user.
	 *
	 * @return string
	 */
	private function report_key() {
		return 'megv_dpp_csv_' . get_current_user_id();
	}

	/**
	 * Running totals, started again with the first batch of a file.
	 *
	 * @return array
	 */
	private function &report() {
		if ( null === $this->report ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce has checked its nonce; only tells the first batch apart.
			$first        = isset( $_POST['position'] ) && '0' === sanitize_key( wp_unslash( $_POST['position'] ) );
			$stored       = $first ? false : get_transient( $this->report_key() );
			$this->report = is_array( $stored ) ? $stored : array(
				'before'  => 0,
				'rows'    => 0,
				'skipped' => 0,
				'lines'   => array(),
			);
			add_action( 'shutdown', array( $this, 'store_report' ), 0 );
		}

		return $this->report;
	}

	/**
	 * WooCommerce starts the next row.
	 *
	 * @return void
	 */
	public function next_row() {
		$this->report();
		++$this->done;
		$this->pending = null;
	}

	/**
	 * The row was saved: add it to the totals.
	 *
	 * @return void
	 */
	public function count_row() {
		if ( null === $this->pending ) {
			return;
		}

		$report = &$this->report();
		++$report['rows'];

		if ( $this->pending ) {
			$report['skipped'] += $this->pending;

			if ( count( $report['lines'] ) <= self::LISTED && isset( $this->positions[ $this->done - 1 ] ) ) {
				// Numbered like a spreadsheet, where the heading line comes first.
				$report['lines'][] = $report['before'] + $this->positions[ $this->done - 1 ] + 2;
			}
		}

		$this->pending = null;
	}

	/**
	 * Keep the totals for the next batch and for the summary.
	 *
	 * @return void
	 */
	public function store_report() {
		$report = $this->report;

		// WooCommerce may stop a batch early; the next one then starts after the last handled row.
		if ( $this->done >= count( $this->positions ) ) {
			$report['before'] += $this->records;
		} elseif ( $this->done ) {
			$report['before'] += $this->positions[ $this->done - 1 ] + 1;
		}

		set_transient( $this->report_key(), $report, HOUR_IN_SECONDS );
	}

	/**
	 * What happened to the passport columns, on the importer's last screen.
	 *
	 * @return void
	 */
	public function summary() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- only chooses the screen.
		if ( ! isset( $_GET['page'], $_GET['step'] ) || 'product_importer' !== $_GET['page'] || 'done' !== $_GET['step'] ) {
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$report = get_transient( $this->report_key() );

		if ( ! is_array( $report ) || ! $report['rows'] ) {
			return;
		}

		delete_transient( $this->report_key() );

		$text = sprintf(
			/* translators: 1: rows imported, 2: values skipped; both with their numbers. */
			__( 'Product passport: %1$s, %2$s.', 'meg-product-passport' ),
			/* translators: %s: number of rows. */
			sprintf( _n( '%s row imported', '%s rows imported', $report['rows'], 'meg-product-passport' ), number_format_i18n( $report['rows'] ) ),
			/* translators: %s: number of values. */
			sprintf( _n( '%s value skipped', '%s values skipped', $report['skipped'], 'meg-product-passport' ), number_format_i18n( $report['skipped'] ) )
		);

		if ( $report['lines'] ) {
			$lines = implode( ', ', array_slice( $report['lines'], 0, self::LISTED ) ) . ( count( $report['lines'] ) > self::LISTED ? ', …' : '' );
			/* translators: %s: row numbers, separated by commas. */
			$text .= ' ' . sprintf( __( 'Rows with skipped values (the header is row 1): %s', 'meg-product-passport' ), $lines );
		}

		// Not a "notice" box, so that no script moves it into a hidden list.
		printf( '<div class="megv-dpp-import%s" role="status"><p>%s</p></div>', $report['skipped'] ? ' is-warning' : '', esc_html( $text ) );
	}
}
