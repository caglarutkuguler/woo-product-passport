/* global megvPpAdmin, wp, jQuery */
( function ( $ ) {
	var counter = Date.now();

	function changed( element ) {
		// Lets WooCommerce know that a variation has unsaved changes.
		$( element ).find( 'input[type="hidden"]' ).first().trigger( 'change' );
	}

	$( document ).on( 'click', '.megv-pp-add', function () {
		var rows = $( this ).closest( '.megv-pp-rows' );
		var html = rows.children( 'template' ).html().replace( /__i__/g, String( ++counter ) );
		$( html ).insertBefore( rows.children( 'template' ) ).find( 'input[type="text"], select' ).first().trigger( 'focus' );
		changed( rows );
	} );

	$( document ).on( 'click', '.megv-pp-remove', function () {
		var rows = $( this ).closest( '.megv-pp-rows' );
		$( this ).closest( '.megv-pp-row' ).remove();
		rows.children( '.megv-pp-add' ).trigger( 'focus' );
		changed( rows );
	} );

	$( document ).on( 'click', '.megv-pp-choose', function () {
		var row = $( this ).closest( '.megv-pp-row' );
		var frame = wp.media( { title: megvPpAdmin.chooseTitle, button: { text: megvPpAdmin.chooseButton }, multiple: false } );
		frame.on( 'select', function () {
			var file = frame.state().get( 'selection' ).first().toJSON();
			var listed = row.siblings( '.megv-pp-row' ).find( '.megv-pp-file-id' ).filter( function () {
				return this.value === String( file.id );
			} ).length;
			row.children( '.megv-pp-error' ).remove();
			if ( listed ) {
				$( '<span class="megv-pp-error" role="alert"></span>' ).text( megvPpAdmin.duplicate ).appendTo( row );
				return;
			}
			row.find( '.megv-pp-file-id' ).val( file.id ).trigger( 'change' );
			row.find( '.megv-pp-file-name' ).text( file.filename );
		} );
		frame.open();
	} );

	// Inline messages only: the server checks again and keeps the old value, so saving is never blocked.
	function problem( input ) {
		var value = input.value.trim();
		if ( ! value ) {
			return '';
		}
		if ( input.dataset.megvNumber ) {
			var pattern = 'int' === input.dataset.megvNumber ? /^\d{1,9}$/ : /^\d{1,9}([.,]\d{1,3})?$/;
			if ( ! pattern.test( value ) || parseFloat( value.replace( ',', '.' ) ) > parseFloat( input.dataset.max ) ) {
				return ( 'int' === input.dataset.megvNumber ? megvPpAdmin.badInt : megvPpAdmin.badNumber ).replace( '%s', input.dataset.max );
			}
		}
		if ( input.dataset.megvEmail && ! /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( value ) ) {
			return megvPpAdmin.badEmail;
		}
		if ( input.dataset.megvUrl && ! /^https?:\/\/[^\s<>"']+$/i.test( value ) ) {
			return megvPpAdmin.badUrl;
		}
		return '';
	}

	$( document ).on( 'input change', '[data-megv-number], [data-megv-email], [data-megv-url]', function () {
		var message = problem( this );
		var holder = $( this ).closest( '.megv-pp-row, .megv-pp-field' );
		$( this ).attr( 'aria-invalid', message ? 'true' : null ).toggleClass( 'megv-pp-invalid', !! message );
		holder.children( '.megv-pp-error' ).remove();
		var bad = holder.find( '.megv-pp-invalid' ).first();
		if ( bad.length ) {
			$( '<span class="megv-pp-error" role="alert"></span>' ).text( problem( bad[ 0 ] ) ).appendTo( holder );
		}
	} );
}( jQuery ) );
