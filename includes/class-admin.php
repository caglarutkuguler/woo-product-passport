<?php
/**
 * Product panel, variation fields, category defaults, product list.
 *
 * @package Megventure\Woo\ProductPassport
 */

namespace Megventure\Woo\ProductPassport;

defined( 'ABSPATH' ) || exit;

/**
 * Admin screens.
 */
class Admin {

	const VARIATION_FIELDS = array( 'model', 'batch', 'country', 'recycled_content', 'composition_notes', 'carbon_footprint' );

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product' ) );
		add_action( 'woocommerce_after_product_object_save', array( $this, 'give_identifiers' ) );
		add_action( 'woocommerce_product_after_variable_attributes', array( $this, 'variation_fields' ), 10, 3 );
		add_action( 'woocommerce_admin_process_variation_object', array( $this, 'save_variation' ), 10, 2 );
		add_action( 'product_cat_edit_form_fields', array( $this, 'category_fields' ) );
		add_action( 'edited_product_cat', array( $this, 'save_category' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );

		add_filter( 'manage_edit-product_columns', array( $this, 'columns' ), 20 );
		add_action( 'manage_product_posts_custom_column', array( $this, 'column' ), 10, 2 );
		add_filter( 'bulk_actions-edit-product', array( $this, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-product', array( $this, 'bulk' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'bulk_notice' ) );

		add_filter( 'woocommerce_duplicate_product_exclude_meta', array( $this, 'exclude_from_copy' ) );
		add_action( 'woocommerce_product_duplicate_before_save', array( $this, 'clean_copy' ) );
	}

	/**
	 * Styles and scripts for the product and category screens.
	 *
	 * @return void
	 */
	public function assets() {
		$screen = get_current_screen();

		if ( ! $screen || ! in_array( $screen->id, array( 'product', 'edit-product', 'edit-product_cat', 'product_page_product_importer' ), true ) ) {
			return;
		}

		wp_enqueue_style( 'megv-dpp-admin', plugins_url( 'assets/admin.css', MEGV_DPP_FILE ), array(), asset_version( 'assets/admin.css' ) );

		if ( 'edit-product' === $screen->id || 'product_page_product_importer' === $screen->id ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_script( 'megv-dpp-admin', plugins_url( 'assets/admin.js', MEGV_DPP_FILE ), array( 'jquery' ), asset_version( 'assets/admin.js' ), true );
		wp_localize_script(
			'megv-dpp-admin',
			'megvDppAdmin',
			array(
				'chooseTitle'  => __( 'Choose a document', 'meg-product-passport' ),
				'chooseButton' => __( 'Use this file', 'meg-product-passport' ),
				'duplicate'    => __( 'This file is already in the list.', 'meg-product-passport' ),
				/* translators: %s: highest allowed number. */
				'badNumber'    => __( 'Enter a number from 0 to %s.', 'meg-product-passport' ),
				/* translators: %s: highest allowed number. */
				'badInt'       => __( 'Enter a whole number from 0 to %s.', 'meg-product-passport' ),
				'badEmail'     => __( 'Enter a valid e-mail address.', 'meg-product-passport' ),
				'badUrl'       => __( 'Enter an address that starts with http:// or https://.', 'meg-product-passport' ),
			)
		);
	}

	/**
	 * Product data tab.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public function tab( $tabs ) {
		$tabs['megv_dpp'] = array(
			'label'    => __( 'Product passport', 'meg-product-passport' ),
			'target'   => 'megv_dpp_panel',
			'class'    => array(),
			'priority' => 75,
		);

		return $tabs;
	}

	/**
	 * Product data panel.
	 *
	 * @return void
	 */
	public function panel() {
		global $post, $product_object;

		$product = $product_object instanceof \WC_Product ? $product_object : wc_get_product( $post->ID );

		if ( ! $product ) {
			return;
		}

		echo '<div id="megv_dpp_panel" class="panel woocommerce_options_panel hidden">';
		wp_nonce_field( 'megv_dpp_save', 'megv_dpp_nonce', false );

		woocommerce_wp_checkbox(
			array(
				'id'          => Data::PUBLISHED,
				'label'       => __( 'Publish passport', 'meg-product-passport' ),
				'value'       => $product->get_meta( Data::PUBLISHED, true, 'edit' ),
				'description' => __( 'Shows the passport page to visitors while the product is published.', 'meg-product-passport' ),
			)
		);

		$uid = (string) $product->get_meta( Data::UID, true, 'edit' );

		if ( $uid && Data::is_published( $product ) ) {
			$url = Data::url( $product );
			echo '<p class="form-field"><label>' . esc_html__( 'Passport address', 'meg-product-passport' ) . '</label><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener" style="overflow-wrap:anywhere">' . esc_html( $url ) . '</a></p>';
			echo '<p class="form-field"><label>' . esc_html__( 'QR code and labels', 'meg-product-passport' ) . '</label><a class="button" href="' . esc_url( add_query_arg( 'format', 'svg', $url ) ) . '">' . esc_html__( 'Download SVG', 'meg-product-passport' ) . '</a> ';
			echo '<a class="button" href="' . esc_url( add_query_arg( 'format', 'png', $url ) ) . '">' . esc_html__( 'Download PNG', 'meg-product-passport' ) . '</a> ';
			echo '<a class="button" target="_blank" href="' . esc_url( Labels::url( array( $product->get_id() ) ) ) . '">' . esc_html__( 'Print labels', 'meg-product-passport' ) . '</a></p>';
		}

		echo '<p class="form-field">' . esc_html__( 'Empty fields are filled from the defaults of the product category and then of the shop. SKU, GTIN, brand, weight and dimensions come from the usual product fields.', 'meg-product-passport' ) . '</p>';

		// What the product would show without values of its own.
		$probe = clone $product;
		$probe->update_meta_data( Data::DATA, array() );
		Form::fields( 'megv_dpp', Data::own( $product ), $product->get_id() ? Data::resolve( $probe ) : array() );

		echo '</div>';
	}

	/**
	 * Tell the user which values were refused.
	 *
	 * @param array  $errors    Field keys.
	 * @param array  $materials Material names.
	 * @param string $context   Product or category name.
	 * @return string Empty when nothing was refused.
	 */
	private function error_text( array $errors, array $materials, $context ) {
		$labels = View::labels() + array( 'materials' => __( 'Materials', 'meg-product-passport' ) );
		$names  = array();

		foreach ( $errors as $key ) {
			$names[] = $labels[ $key ];
		}
		foreach ( $materials as $material ) {
			/* translators: %s: material name. */
			$names[] = sprintf( __( 'share of %s', 'meg-product-passport' ), $material );
		}

		if ( ! $names ) {
			return '';
		}

		/* translators: 1: product or category name, 2: list of fields. */
		return sprintf( __( 'Product passport of "%1$s": these values were not valid and were not saved: %2$s.', 'meg-product-passport' ), $context, implode( ', ', $names ) );
	}

	/**
	 * Apply a submitted form to a product or variation.
	 *
	 * @param \WC_Product $product Product.
	 * @param array       $input   Unslashed input.
	 * @return void
	 */
	private function store( $product, array $input ) {
		list( $record, $errors, $materials ) = Rules::apply( $input, $product->get_meta( Data::DATA, true, 'edit' ) );

		if ( Rules::is_empty( $record ) ) {
			$product->delete_meta_data( Data::DATA );
		} else {
			$product->update_meta_data( Data::DATA, $record );
		}

		$error = $this->error_text( $errors, $materials, $product->get_name() );

		if ( $error ) {
			\WC_Admin_Meta_Boxes::add_error( $error );
		}

		if ( Rules::share_total( $record['materials'] ) > 100 ) {
			/* translators: %s: product name. */
			\WC_Admin_Meta_Boxes::add_error( sprintf( __( 'Product passport of "%s": the material shares add up to more than 100%%. They were saved as entered.', 'meg-product-passport' ), $product->get_name() ) );
		}
	}

	/**
	 * Save the product panel.
	 *
	 * @param \WC_Product $product Product being saved.
	 * @return void
	 */
	public function save_product( $product ) {
		if ( ! isset( $_POST['megv_dpp_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['megv_dpp_nonce'] ), 'megv_dpp_save' ) || ! current_user_can( 'edit_post', $product->get_id() ) ) {
			return;
		}

		$product->update_meta_data( Data::PUBLISHED, isset( $_POST[ Data::PUBLISHED ] ) ? 'yes' : 'no' );

		if ( isset( $_POST['megv_dpp'] ) && is_array( $_POST['megv_dpp'] ) ) {
			$this->store( $product, wp_unslash( $_POST['megv_dpp'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is checked in Rules::apply().
		}
	}

	/**
	 * Give published products and their variations their permanent identifiers when they are saved
	 * (form, bulk action, import), so that a page view does not have to write them.
	 *
	 * @param \WC_Product $product Saved product or variation.
	 * @return void
	 */
	public function give_identifiers( $product ) {
		if ( ! $product instanceof \WC_Product || ! Data::is_published( $product ) ) {
			return;
		}

		$ids = array( $product->get_id() );

		if ( $product->is_type( 'variable' ) ) {
			$ids = array_merge( $ids, $product->get_children() );
		}

		foreach ( $ids as $id ) {
			$target = get_post_meta( $id, Data::UID, true ) ? null : wc_get_product( $id );

			if ( $target ) {
				Data::uid( $target );
			}
		}
	}

	/**
	 * Fields inside a variation.
	 *
	 * @param int      $loop      Index.
	 * @param array    $data      Variation data.
	 * @param \WP_Post $variation Variation.
	 * @return void
	 */
	public function variation_fields( $loop, $data, $variation ) {
		$product = wc_get_product( $variation->ID );

		if ( ! $product ) {
			return;
		}

		echo '<details class="form-row form-row-full megv-dpp-variation"><summary>' . esc_html__( 'Product passport: values of this variation', 'meg-product-passport' ) . '</summary>';
		echo '<p class="megv-dpp-hint">' . esc_html__( 'Fill in only what differs from the product.', 'meg-product-passport' ) . '</p>';

		$uid = (string) $product->get_meta( Data::UID, true, 'edit' );
		if ( $uid && Data::is_published( $product ) ) {
			echo '<p><a href="' . esc_url( Data::url( $product ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the passport of this variation', 'meg-product-passport' ) . '</a></p>';
		}

		Form::fields( 'megv_dpp_v[' . (int) $loop . ']', Data::own( $product ), array(), self::VARIATION_FIELDS );
		echo '</details>';
	}

	/**
	 * Save a variation. WooCommerce has checked the nonce and the right to edit products.
	 *
	 * @param \WC_Product_Variation $variation Variation.
	 * @param int                   $loop      Index.
	 * @return void
	 */
	public function save_variation( $variation, $loop ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by WooCommerce before this hook.
		if ( ! isset( $_POST['megv_dpp_v'][ $loop ] ) || ! is_array( $_POST['megv_dpp_v'][ $loop ] ) || ! current_user_can( 'edit_post', $variation->get_parent_id() ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- as above; every value is checked in Rules::apply().
		$this->store( $variation, wp_unslash( $_POST['megv_dpp_v'][ $loop ] ) );
	}

	/**
	 * Default values on the category edit screen.
	 *
	 * @param \WP_Term $term Category.
	 * @return void
	 */
	public function category_fields( $term ) {
		echo '<tr class="form-field"><th scope="row">' . esc_html__( 'Product passport defaults', 'meg-product-passport' ) . '</th><td>';
		echo '<p class="description">' . esc_html__( 'Used by the products of this category and its subcategories where they have no value of their own.', 'meg-product-passport' ) . '</p>';
		wp_nonce_field( 'megv_dpp_term', 'megv_dpp_term_nonce', false );
		Form::fields( 'megv_dpp', Rules::normalize( get_term_meta( $term->term_id, Data::TERM, true ) ) );
		echo '</td></tr>';
	}

	/**
	 * Save the category defaults.
	 *
	 * @param int $term_id Category.
	 * @return void
	 */
	public function save_category( $term_id ) {
		if ( ! isset( $_POST['megv_dpp_term_nonce'], $_POST['megv_dpp'] ) || ! wp_verify_nonce( sanitize_key( $_POST['megv_dpp_term_nonce'] ), 'megv_dpp_term' ) || ! current_user_can( 'edit_term', $term_id ) || ! is_array( $_POST['megv_dpp'] ) ) {
			return;
		}

		list( $record, $errors, $materials ) = Rules::apply( wp_unslash( $_POST['megv_dpp'] ), get_term_meta( $term_id, Data::TERM, true ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked in Rules::apply().

		if ( Rules::is_empty( $record ) ) {
			delete_term_meta( $term_id, Data::TERM );
		} else {
			update_term_meta( $term_id, Data::TERM, wp_slash( $record ) );
		}

		$term  = get_term( $term_id );
		$error = $this->error_text( $errors, $materials, $term && ! is_wp_error( $term ) ? $term->name : '' );

		if ( $error ) {
			set_transient( 'megv_dpp_notice_' . get_current_user_id(), $error, MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Product list column.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public function columns( $columns ) {
		$columns['megv_dpp'] = __( 'Passport', 'meg-product-passport' );

		return $columns;
	}

	/**
	 * Column content.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Product.
	 * @return void
	 */
	public function column( $column, $post_id ) {
		if ( 'megv_dpp' !== $column ) {
			return;
		}

		if ( 'yes' !== get_post_meta( $post_id, Data::PUBLISHED, true ) ) {
			echo '—';
			return;
		}

		$product = wc_get_product( $post_id );

		if ( $product && current_user_can( 'edit_post', $post_id ) ) {
			echo '<a href="' . esc_url( Data::url( $product ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Published', 'meg-product-passport' ) . '</a>';
		} else {
			esc_html_e( 'Published', 'meg-product-passport' );
		}
	}

	/**
	 * Bulk actions.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public function bulk_actions( $actions ) {
		$actions['megv_dpp_publish']   = __( 'Publish product passport', 'meg-product-passport' );
		$actions['megv_dpp_unpublish'] = __( 'Unpublish product passport', 'meg-product-passport' );
		$actions['megv_dpp_labels']    = __( 'Print passport labels', 'meg-product-passport' );

		return $actions;
	}

	/**
	 * Run a bulk action. WordPress has checked the nonce.
	 *
	 * @param string $redirect Return address.
	 * @param string $action   Action.
	 * @param array  $ids      Selected posts.
	 * @return string
	 */
	public function bulk( $redirect, $action, $ids ) {
		if ( ! in_array( $action, array( 'megv_dpp_publish', 'megv_dpp_unpublish', 'megv_dpp_labels' ), true ) ) {
			return $redirect;
		}

		$allowed = array();

		foreach ( $ids as $id ) {
			if ( current_user_can( 'edit_post', (int) $id ) ) {
				$allowed[] = (int) $id;
			}
		}

		if ( 'megv_dpp_labels' === $action ) {
			if ( ! $allowed ) {
				return $redirect;
			}
			// Sent from here: WordPress removes "action" from the address this filter returns.
			wp_safe_redirect( add_query_arg( '_wpnonce', wp_create_nonce( 'megv_dpp_labels' ), Labels::address( array_slice( $allowed, 0, Labels::MAX ) ) ) );
			exit;
		}

		$done = 0;

		foreach ( $allowed as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}
			$product->update_meta_data( Data::PUBLISHED, 'megv_dpp_publish' === $action ? 'yes' : 'no' );
			$product->save();
			++$done;
		}

		return add_query_arg( 'megv_dpp_done', $done, remove_query_arg( 'megv_dpp_done', $redirect ) );
	}

	/**
	 * Result of a bulk action, and refused category values.
	 *
	 * @return void
	 */
	public function bulk_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- shows a number only.
		if ( isset( $_GET['megv_dpp_done'] ) ) {
			$done = absint( $_GET['megv_dpp_done'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			/* translators: %s: number of products. */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( 'Product passport updated for %s product.', 'Product passport updated for %s products.', $done, 'meg-product-passport' ), number_format_i18n( $done ) ) ) . '</p></div>';
		}

		$message = get_transient( 'megv_dpp_notice_' . get_current_user_id() );

		if ( $message ) {
			delete_transient( 'megv_dpp_notice_' . get_current_user_id() );
			echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
		}
	}

	/**
	 * A duplicate is a new product: no identifier, not published.
	 *
	 * @param array $keys Excluded meta keys.
	 * @return array
	 */
	public function exclude_from_copy( $keys ) {
		$keys[] = Data::UID;
		$keys[] = Data::PUBLISHED;

		return $keys;
	}

	/**
	 * The same for the duplicated variations.
	 *
	 * @param \WC_Product $duplicate Copy about to be saved.
	 * @return void
	 */
	public function clean_copy( $duplicate ) {
		$duplicate->delete_meta_data( Data::UID );
		$duplicate->delete_meta_data( Data::PUBLISHED );
	}
}
