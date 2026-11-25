/* TLC Events: "Copy link" on Event Date pages. */
document.addEventListener( 'click', function ( event ) {
	var button = event.target.closest( '[data-tlc-copy]' );
	if ( ! button || ! navigator.clipboard ) {
		return;
	}
	var label = button.querySelector( '.tlc-share-label' );
	var original = label ? label.textContent : '';
	navigator.clipboard.writeText( button.getAttribute( 'data-tlc-copy' ) ).then( function () {
		if ( label ) {
			label.textContent = 'Copied';
			setTimeout( function () {
				label.textContent = original;
			}, 2000 );
		}
	} );
} );
