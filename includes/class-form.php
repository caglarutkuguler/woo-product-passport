<?php
/**
 * The input form used by products, variations and categories.
 *
 * @package Megventure\Woo\ProductPassport
 */

namespace Megventure\Woo\ProductPassport;

defined( 'ABSPATH' ) || exit;

/**
 * Admin form.
 */
class Form {

	/**
	 * Print the fields.
	 *
	 * @param string $name      Name prefix of the inputs.
	 * @param array  $record    Own record.
	 * @param array  $inherited Values used where a field is empty; shown as placeholders.
	 * @param array  $only      Field keys to show; all when empty.
	 * @return void
	 */
	public static function fields( $name, array $record, array $inherited = array(), array $only = array() ) {
		$labels    = View::labels();
		$inherited = Rules::normalize( $inherited );

		echo '<div class="megv-dpp-form" data-name="' . esc_attr( $name ) . '">';

		foreach ( View::groups() as $group => $definition ) {
			list( $title, $keys ) = $definition;
			$keys                 = $only ? array_intersect( $keys, $only ) : $keys;

			if ( ! $keys && 'materials' !== $group ) {
				continue;
			}

			echo '<div class="megv-dpp-group"><h4>' . esc_html( $title ) . '</h4>';

			if ( 'materials' === $group ) {
				self::materials( $name, $record['materials'], $inherited['materials'] );
			}

			foreach ( $keys as $key ) {
				self::field( $name, $key, $labels[ $key ], $record[ $key ], $inherited[ $key ] );
			}

			echo '</div>';
		}

		if ( ! $only ) {
			echo '<div class="megv-dpp-group"><h4>' . esc_html__( 'Documents', 'meg-product-passport' ) . '</h4>';
			self::documents( $name, $record['documents'], $inherited['documents'] );
			echo '</div>';
		}

		echo '</div>';
	}

	/**
	 * One field.
	 *
	 * @param string $name      Prefix.
	 * @param string $key       Field.
	 * @param string $label     Label.
	 * @param string $value     Value.
	 * @param string $inherited Inherited value.
	 * @return void
	 */
	private static function field( $name, $key, $label, $value, $inherited ) {
		list( $type, $limit ) = Rules::FIELDS[ $key ];
		$id                   = sanitize_html_class( str_replace( array( '[', ']' ), array( '-', '' ), $name . '-' . $key ) );
		/* translators: %s: value taken from the category or shop defaults. */
		$placeholder = '' !== $inherited ? sprintf( __( 'Inherited: %s', 'meg-product-passport' ), mb_strlen( $inherited ) > 60 ? mb_substr( $inherited, 0, 60 ) . '…' : $inherited ) : '';

		echo '<p class="megv-dpp-field megv-dpp-type-' . esc_attr( $type ) . '"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';

		if ( 'textarea' === $type ) {
			echo '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name . '[' . $key . ']' ) . '" rows="3" maxlength="' . (int) $limit . '" placeholder="' . esc_attr( $placeholder ) . '">' . esc_textarea( $value ) . '</textarea>';
		} elseif ( 'country' === $type ) {
			$countries = WC()->countries->get_countries();
			/* translators: %s: country name. */
			$none = '' !== $inherited ? sprintf( __( 'Inherited: %s', 'meg-product-passport' ), View::country( $inherited ) ) : __( 'Not set', 'meg-product-passport' );
			echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name . '[' . $key . ']' ) . '"><option value="">' . esc_html( $none ) . '</option>';
			foreach ( $countries as $code => $country ) {
				echo '<option value="' . esc_attr( $code ) . '"' . selected( $value, $code, false ) . '>' . esc_html( html_entity_decode( $country, ENT_QUOTES, 'UTF-8' ) ) . '</option>';
			}
			echo '</select>';
		} else {
			$number = 'int' === $type || 'decimal' === $type;
			echo '<input type="text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name . '[' . $key . ']' ) . '" value="' . esc_attr( $value ) . '" maxlength="' . (int) ( $number ? 13 : $limit ) . '" placeholder="' . esc_attr( $placeholder ) . '"';
			if ( $number ) {
				echo ' inputmode="' . ( 'int' === $type ? 'numeric' : 'decimal' ) . '" data-megv-dpp-number="' . esc_attr( $type ) . '" data-max="' . esc_attr( $limit ) . '"';
			} elseif ( 'email' === $type ) {
				echo ' inputmode="email" data-megv-dpp-email="1"';
			} elseif ( 'url' === $type ) {
				echo ' inputmode="url" data-megv-dpp-url="1"';
			}
			echo '>';
		}

		echo '</p>';
	}

	/**
	 * Material rows.
	 *
	 * @param string $name      Prefix.
	 * @param array  $rows      Rows.
	 * @param array  $inherited Inherited rows.
	 * @return void
	 */
	private static function materials( $name, array $rows, array $inherited ) {
		echo '<div class="megv-dpp-rows" data-kind="materials">';
		// The empty value makes "all rows removed" reach the server.
		echo '<input type="hidden" name="' . esc_attr( $name . '[materials]' ) . '" value="">';

		if ( $inherited && ! $rows ) {
			/* translators: %s: list of materials. */
			echo '<p class="megv-dpp-hint">' . esc_html( sprintf( __( 'Inherited: %s', 'meg-product-passport' ), implode( ', ', View::material_lines( $inherited ) ) ) ) . '</p>';
		}

		foreach ( $rows as $i => $row ) {
			self::material_row( $name . '[materials][' . $i . ']', $row );
		}

		echo '<template>';
		self::material_row(
			$name . '[materials][__i__]',
			array(
				'name'     => '',
				'share'    => '',
				'recycled' => '',
			)
		);
		echo '</template><button type="button" class="button megv-dpp-add">' . esc_html__( 'Add material', 'meg-product-passport' ) . '</button></div>';
	}

	/**
	 * One material row.
	 *
	 * @param string $name Prefix.
	 * @param array  $row  Row.
	 * @return void
	 */
	private static function material_row( $name, array $row ) {
		echo '<div class="megv-dpp-row">';
		echo '<input type="text" name="' . esc_attr( $name . '[name]' ) . '" value="' . esc_attr( $row['name'] ) . '" maxlength="100" placeholder="' . esc_attr__( 'Material', 'meg-product-passport' ) . '" aria-label="' . esc_attr__( 'Material', 'meg-product-passport' ) . '">';
		echo '<input type="text" name="' . esc_attr( $name . '[share]' ) . '" value="' . esc_attr( $row['share'] ) . '" maxlength="7" inputmode="decimal" data-megv-dpp-number="decimal" data-max="100" placeholder="' . esc_attr__( 'Share %', 'meg-product-passport' ) . '" aria-label="' . esc_attr__( 'Share %', 'meg-product-passport' ) . '">';
		echo '<input type="text" name="' . esc_attr( $name . '[recycled]' ) . '" value="' . esc_attr( $row['recycled'] ) . '" maxlength="7" inputmode="decimal" data-megv-dpp-number="decimal" data-max="100" placeholder="' . esc_attr__( 'Recycled %', 'meg-product-passport' ) . '" aria-label="' . esc_attr__( 'Recycled %', 'meg-product-passport' ) . '">';
		echo '<button type="button" class="button megv-dpp-remove">' . esc_html__( 'Remove', 'meg-product-passport' ) . '</button></div>';
	}

	/**
	 * Document rows.
	 *
	 * @param string $name      Prefix.
	 * @param array  $rows      Rows.
	 * @param array  $inherited Inherited rows.
	 * @return void
	 */
	private static function documents( $name, array $rows, array $inherited ) {
		echo '<div class="megv-dpp-rows" data-kind="documents">';
		echo '<input type="hidden" name="' . esc_attr( $name . '[documents]' ) . '" value="">';
		echo '<p class="megv-dpp-hint">' . esc_html__( 'Files come from the media library. Anyone who knows the address of a media file can open it, so add only documents that may be public.', 'meg-product-passport' ) . '</p>';

		if ( $inherited && ! $rows ) {
			/* translators: %s: list of document titles. */
			echo '<p class="megv-dpp-hint">' . esc_html( sprintf( __( 'Inherited: %s', 'meg-product-passport' ), implode( ', ', array_column( View::documents( $inherited ), 'title' ) ) ) ) . '</p>';
		}

		foreach ( $rows as $i => $row ) {
			self::document_row( $name . '[documents][' . $i . ']', $row );
		}

		echo '<template>';
		self::document_row(
			$name . '[documents][__i__]',
			array(
				'id'    => 0,
				'type'  => 'other',
				'title' => '',
			)
		);
		echo '</template><button type="button" class="button megv-dpp-add">' . esc_html__( 'Add document', 'meg-product-passport' ) . '</button></div>';
	}

	/**
	 * One document row.
	 *
	 * @param string $name Prefix.
	 * @param array  $row  Row.
	 * @return void
	 */
	private static function document_row( $name, array $row ) {
		$file = $row['id'] ? (string) get_attached_file( $row['id'] ) : '';

		echo '<div class="megv-dpp-row"><select name="' . esc_attr( $name . '[type]' ) . '" aria-label="' . esc_attr__( 'Document type', 'meg-product-passport' ) . '">';
		foreach ( View::doc_types() as $type => $label ) {
			echo '<option value="' . esc_attr( $type ) . '"' . selected( $row['type'], $type, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '<input type="text" name="' . esc_attr( $name . '[title]' ) . '" value="' . esc_attr( $row['title'] ) . '" maxlength="150" placeholder="' . esc_attr__( 'Title (optional)', 'meg-product-passport' ) . '" aria-label="' . esc_attr__( 'Title (optional)', 'meg-product-passport' ) . '">';
		echo '<input type="hidden" class="megv-dpp-file-id" name="' . esc_attr( $name . '[id]' ) . '" value="' . (int) $row['id'] . '">';
		echo '<span class="megv-dpp-file-name">' . esc_html( $file ? wp_basename( $file ) : __( 'No file chosen', 'meg-product-passport' ) ) . '</span>';
		echo '<button type="button" class="button megv-dpp-choose">' . esc_html__( 'Choose file', 'meg-product-passport' ) . '</button>';
		echo '<button type="button" class="button megv-dpp-remove">' . esc_html__( 'Remove', 'meg-product-passport' ) . '</button></div>';
	}
}
