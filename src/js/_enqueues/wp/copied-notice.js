/**
 * @output wp-includes/js/wp-copied-notice.js
 */

( function( $, wp ) {
	var namespace = '.wpCopiedNotice',
		$visibleNotice = $();

	function hideCopiedNotice() {
		$visibleNotice.addClass( 'hidden' );
		$visibleNotice = $();
		$( document ).off( namespace );
	}

	/**
	 * Shows a visual "Copied!" confirmation until the user moves on.
	 *
	 * The confirmation stays visible until the user clicks or moves focus
	 * outside the copy button, or copies something else. Audible feedback
	 * remains the caller's job, via wp.a11y.speak().
	 *
	 * @since 7.3.0
	 *
	 * @param {jQuery}  $notice The confirmation element.
	 * @param {Element} trigger The button that performed the copy.
	 * @return {void}
	 */
	wp.showCopiedNotice = function( $notice, trigger ) {
		hideCopiedNotice();
		$visibleNotice = $notice.removeClass( 'hidden' );

		$( document ).on( 'click' + namespace + ' focusin' + namespace, function( event ) {
			/*
			 * jQuery still runs a handler unbound mid-dispatch, so skip it once
			 * a newer notice has replaced this one, as on the privacy policy guide.
			 */
			if ( $visibleNotice === $notice && ! trigger.contains( event.target ) ) {
				hideCopiedNotice();
			}
		} );
	};
}( jQuery, window.wp = window.wp || {} ) );
