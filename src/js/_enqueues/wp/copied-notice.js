/**
 * @output wp-includes/js/wp-copied-notice.js
 */

( function( $, wp ) {
	var $visibleNotice = $(),
		currentTrigger = null;

	/**
	 * Hides the visible "Copied!" confirmation, if any.
	 *
	 * @since 7.3.0
	 *
	 * @return {void}
	 */
	function hideCopiedNotice() {
		$visibleNotice.addClass( 'hidden' );
		$visibleNotice = $();
		currentTrigger = null;
	}

	// Hide the visible confirmation once the user clicks or moves focus outside its copy button.
	$( document ).on( 'click.wpCopiedNotice focusin.wpCopiedNotice', function( event ) {
		if ( currentTrigger && ! currentTrigger.contains( event.target ) ) {
			hideCopiedNotice();
		}
	} );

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
		currentTrigger = trigger;
	};
}( jQuery, window.wp = window.wp || {} ) );
