/* Club Connection Events hub: series filters and "Show more dates". Without this file every date shows. */
( function () {
	document.querySelectorAll( '[data-cce-hub]' ).forEach( function ( hub ) {
		var limit = parseInt( hub.getAttribute( 'data-months' ), 10 ) || 0;
		var months = Array.prototype.slice.call( hub.querySelectorAll( '[data-month]' ) );
		var moreWrap = hub.querySelector( '.cce-hub-more-wrap' );
		var none = hub.querySelector( '.cce-hub-none' );
		var filter = '';
		var expanded = false;

		function render() {
			var shown = 0;
			months.forEach( function ( month ) {
				var visibleRows = 0;
				month.querySelectorAll( 'li[data-group]' ).forEach( function ( li ) {
					var match = ! filter || li.getAttribute( 'data-group' ) === filter;
					li.hidden = ! match;
					if ( match ) {
						visibleRows++;
					}
				} );
				var show = visibleRows > 0 && ( expanded || ! limit || shown < limit );
				month.hidden = ! show;
				if ( visibleRows > 0 ) {
					shown++;
				}
			} );
			if ( moreWrap ) {
				moreWrap.hidden = expanded || ! limit || shown <= limit;
			}
			if ( none ) {
				none.hidden = shown > 0;
			}
		}

		hub.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '.cce-hub-filter' );
			if ( button ) {
				filter = button.getAttribute( 'data-filter' );
				hub.querySelectorAll( '.cce-hub-filter' ).forEach( function ( b ) {
					b.setAttribute( 'aria-pressed', b === button ? 'true' : 'false' );
				} );
				render();
				return;
			}
			if ( event.target.closest( '.cce-hub-more' ) ) {
				expanded = true;
				render();
			}
		} );

		render();
	} );
}() );
