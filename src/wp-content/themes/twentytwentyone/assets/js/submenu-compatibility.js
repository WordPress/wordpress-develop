/**
 * Keeps primary submenu buttons working with older navigation scripts.
 */
( function() {
	document.addEventListener( 'click', function( event ) {
		var button = event.target instanceof Element && event.target.closest( '#site-navigation button.sub-menu-toggle' ),
			expanded,
			cleanup;

		if ( ! button ) {
			return;
		}

		expanded = button.getAttribute( 'aria-expanded' );

		function finishClick( bubblingEvent ) {
			if ( bubblingEvent !== event ) {
				return;
			}

			window.removeEventListener( 'click', finishClick );
			clearTimeout( cleanup );

			if (
				document.documentElement.contains( button ) &&
				! event.defaultPrevented &&
				button.getAttribute( 'aria-expanded' ) === expanded &&
				typeof window.twentytwentyoneExpandSubMenu === 'function'
			) {
				window.twentytwentyoneExpandSubMenu( button );
			}
		}

		// Run after the click listeners already registered on the window.
		window.addEventListener( 'click', finishClick );
		// Remove the listener when the click never bubbles to the window.
		cleanup = setTimeout( function() {
			window.removeEventListener( 'click', finishClick );
		}, 0 );
	}, true );
}() );
