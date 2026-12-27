/* global megvDppAdmin, wp, jQuery */
( function ( $ ) {
	var counter = Date.now();

	function changed( element ) {
		// Lets WooCommerce know that a variation has unsaved changes.
		$( element ).find( 'input[type="hidden"]' ).first().trigger( 'change' );
	}

	$( document ).on( 'click', '.megv-dpp-add', function () {
		var rows = $( this ).closest( '.megv-dpp-rows' );
		var html = rows.children( 'template' ).html().replace( /__i__/g, String( ++counter ) );
		$( html ).insertBefore( rows.children( 'template' ) ).find( 'input[type="text"], select' ).first().trigger( 'focus' );
		changed( rows );
	} );

	$( document ).on( 'click', '.megv-dpp-remove', function () {
		var rows = $( this ).closest( '.megv-dpp-rows' );
		$( this ).closest( '.megv-dpp-row' ).remove();
		rows.children( '.megv-dpp-add' ).trigger( 'focus' );
		changed( rows );
	} );

	$( document ).on( 'click', '.megv-dpp-choose', function () {
		var row = $( this ).closest( '.megv-dpp-row' );
		var frame = wp.media( { title: megvDppAdmin.chooseTitle, button: { text: megvDppAdmin.chooseButton }, multiple: false } );
		frame.on( 'select', function () {
			var file = frame.state().get( 'selection' ).first().toJSON();
			var listed = row.siblings( '.megv-dpp-row' ).find( '.megv-dpp-file-id' ).filter( function () {
				return this.value === String( file.id );
			} ).length;
			row.children( '.megv-dpp-error' ).remove();
			if ( listed ) {
				$( '<span class="megv-dpp-error" role="alert"></span>' ).text( megvDppAdmin.duplicate ).appendTo( row );
				return;
			}
			row.find( '.megv-dpp-file-id' ).val( file.id ).trigger( 'change' );
			row.find( '.megv-dpp-file-name' ).text( file.filename );
		} );
		frame.open();
	} );

	// Inline messages only: the server checks again and keeps the old value, so saving is never blocked.
	function problem( input ) {
		var value = input.value.trim();
		if ( ! value ) {
			return '';
		}
		if ( input.dataset.megvDppNumber ) {
			var pattern = 'int' === input.dataset.megvDppNumber ? /^\d{1,9}$/ : /^\d{1,9}([.,]\d{1,3})?$/;
			if ( ! pattern.test( value ) || parseFloat( value.replace( ',', '.' ) ) > parseFloat( input.dataset.max ) ) {
				return ( 'int' === input.dataset.megvDppNumber ? megvDppAdmin.badInt : megvDppAdmin.badNumber ).replace( '%s', input.dataset.max );
			}
		}
		if ( input.dataset.megvDppEmail && ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( value ) ) {
			return megvDppAdmin.badEmail;
		}
		if ( input.dataset.megvDppUrl && ! /^https?:\/\/[^\s<>"']+$/i.test( value ) ) {
			return megvDppAdmin.badUrl;
		}
		return '';
	}

	$( document ).on( 'input change', '[data-megv-dpp-number], [data-megv-dpp-email], [data-megv-dpp-url]', function () {
		var message = problem( this );
		var holder = $( this ).closest( '.megv-dpp-row, .megv-dpp-field' );
		$( this ).attr( 'aria-invalid', message ? 'true' : null ).toggleClass( 'megv-dpp-invalid', !! message );
		holder.children( '.megv-dpp-error' ).remove();
		var bad = holder.find( '.megv-dpp-invalid' ).first();
		if ( bad.length ) {
			$( '<span class="megv-dpp-error" role="alert"></span>' ).text( problem( bad[ 0 ] ) ).appendTo( holder );
		}
	} );
}( jQuery ) );
