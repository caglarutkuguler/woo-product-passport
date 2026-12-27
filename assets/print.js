( function () {
	document.querySelectorAll( '[data-megv-print]' ).forEach( function ( button ) {
		button.hidden = false;
		button.addEventListener( 'click', function () {
			window.print();
		} );
	} );
}() );
