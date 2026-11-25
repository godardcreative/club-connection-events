/* Club Connection Events: "Copy link" on Event Date pages. */
document.addEventListener( 'click', function ( event ) {
	var button = event.target.closest( '[data-cce-copy]' );
	if ( ! button || ! navigator.clipboard ) {
		return;
	}
	var label = button.querySelector( '.cce-share-label' );
	var original = label ? label.textContent : '';
	navigator.clipboard.writeText( button.getAttribute( 'data-cce-copy' ) ).then( function () {
		if ( label ) {
			label.textContent = 'Copied';
			setTimeout( function () {
				label.textContent = original;
			}, 2000 );
		}
	} );
} );
