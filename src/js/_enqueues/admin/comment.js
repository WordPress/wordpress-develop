/**
 * @output wp-admin/js/comment.js
 */

/* global postboxes */

/**
 * Binds to the document ready event.
 *
 * @since 2.5.0
 *
 * @param {JQueryStatic} $ The jQuery object.
 */
jQuery( function($) {

	postboxes.add_postbox_toggles('comment');

	var $timestampdiv = $('#timestampdiv'),
		$timestamp = $( '#timestamp' ),
		stamp = $timestamp.html(),
		$timestampwrap = $timestampdiv.find( '.timestamp-wrap' ),
		$edittimestamp = $timestampdiv.siblings( 'a.edit-timestamp' );

	/**
	 * Adds event that opens the time stamp form if the form is hidden.
	 *
	 * @param {Event} event The event object.
	 * @return {void}
	 */
	$edittimestamp.on( 'click', function( event ) {
		if ( $timestampdiv.is( ':hidden' ) ) {
			// Slide down the form and set focus on the first field.
			$timestampdiv.slideDown( 'fast', function() {
				$( 'input, select', $timestampwrap ).first().trigger( 'focus' );
			} );
			$(this).hide();
		}
		event.preventDefault();
	});

	/**
	 * Resets the time stamp values when the cancel button is clicked.
	 *
	 * @param {Event} event The event object.
	 * @return {void}
	 */

	$timestampdiv.find('.cancel-timestamp').on( 'click', function( event ) {
		// Move focus back to the Edit link.
		$edittimestamp.show().trigger( 'focus' );
		$timestampdiv.slideUp( 'fast' );
		$('#mm').val($('#hidden_mm').val());
		$('#jj').val($('#hidden_jj').val());
		$('#aa').val($('#hidden_aa').val());
		$('#hh').val($('#hidden_hh').val());
		$('#mn').val($('#hidden_mn').val());
		$timestamp.html( stamp );
		event.preventDefault();
	});

	/**
	 * Sets the time stamp values when the ok button is clicked.
	 *
	 * @param {Event} event The event object.
	 * @return {void}
	 */
	$timestampdiv.find('.save-timestamp').on( 'click', function( event ) { // Crazyhorse branch - multiple OK cancels.
		var aa = $('#aa').val(), mm = $('#mm').val(), jj = $('#jj').val(), hh = $('#hh').val(), mn = $('#mn').val(),
			newD = new Date( aa, mm - 1, jj, hh, mn );

		event.preventDefault();

		if ( newD.getFullYear() != aa || (1 + newD.getMonth()) != mm || newD.getDate() != jj || newD.getMinutes() != mn ) {
			$timestampwrap.addClass( 'form-invalid' );
			return;
		} else {
			$timestampwrap.removeClass( 'form-invalid' );
		}

		$timestamp.html(
			wp.i18n.__( 'Submitted on:' ) + ' <b>' +
			/* translators: 1: Month, 2: Day, 3: Year, 4: Hour, 5: Minute. */
			wp.i18n.__( '%1$s %2$s, %3$s at %4$s:%5$s' )
				.replace( '%1$s', $( 'option[value="' + mm + '"]', '#mm' ).attr( 'data-text' ) )
				.replace( '%2$s', parseInt( jj, 10 ) )
				.replace( '%3$s', aa )
				.replace( '%4$s', ( '00' + hh ).slice( -2 ) )
				.replace( '%5$s', ( '00' + mn ).slice( -2 ) ) +
				'</b> '
		);

		// Move focus back to the Edit link.
		$edittimestamp.show().trigger( 'focus' );
		$timestampdiv.slideUp( 'fast' );
	});

	var $commentparentdiv = $( '#comment-parent-div' ),
		$commentparentdisplay = $( '#comment-parent-display' ),
		originalcommentparentdisplay = $commentparentdisplay.html(),
		$editcommentparent = $commentparentdiv.siblings( 'a.edit-comment-parent' ),
		$commentparent = $( '#comment_parent' ),
		$commentstatus = $( '#comment-status-radio input[name="comment_status"]' ),
		$commentparentnotice = $( '<p class="description comment-parent-notice" />' ).hide(),
		clearedpendingparent = null;

	/**
	 * Shows the selected parent comment in the "In reply to" line.
	 *
	 * @since 7.3.0
	 *
	 * @return {void}
	 */
	function updateCommentParentDisplay() {
		var $selected = $commentparent.find( 'option:selected' ),
			parentLabel = '0' === $selected.val() ?
				/* translators: Displayed when a comment has no parent. */
				wp.i18n.__( 'None' ) :
				$selected.data( 'author' ) || $selected.text();

		$commentparentdisplay.html(
			wp.i18n.sprintf(
				/* translators: %s: Parent comment link, or 'None'. */
				wp.i18n.__( 'In reply to: %s' ),
				$( '<b />' ).text( parentLabel ).prop( 'outerHTML' )
			)
		);
	}

	/**
	 * Disables pending parent comments while the comment is set to be approved.
	 *
	 * An approved comment needs a publicly visible parent. If a pending parent is
	 * selected when the status changes to Approved, the comment is made top-level,
	 * and the pending parent is selected again if the status changes back.
	 *
	 * @since 7.3.0
	 *
	 * @return {void}
	 */
	function updatePendingParentOptions() {
		var isApproved = '1' === $commentstatus.filter( ':checked' ).val(),
			$selected = $commentparent.find( 'option:selected' ),
			message;

		if ( isApproved && $selected.is( '[data-pending]' ) ) {
			clearedpendingparent = $selected.val();
			$commentparent.val( '0' );
			updateCommentParentDisplay();

			message = wp.i18n.__( 'An approved comment cannot be a reply to a pending comment, so the parent comment was changed to None.' );
			$commentparentnotice.text( message ).show();
			wp.a11y.speak( message );
		} else if ( ! isApproved && null !== clearedpendingparent ) {
			// Restore the pending parent, unless another parent was chosen in the meantime.
			if ( '0' === $commentparent.val() ) {
				$commentparent.val( clearedpendingparent );
				updateCommentParentDisplay();
			}

			clearedpendingparent = null;
			$commentparentnotice.hide().text( '' );
		}

		$commentparent.find( 'option[data-pending]' ).prop( 'disabled', isApproved );
	}

	if ( $commentparent.length ) {
		$commentparentnotice.appendTo( $commentparentdisplay.parent() );
		$commentstatus.on( 'change', updatePendingParentOptions );
		updatePendingParentOptions();
	}

	/**
	 * Adds event that opens the parent comment form if the form is hidden.
	 *
	 * @since 7.1.0
	 *
	 * @param {Event} event The event object.
	 * @return {void}
	 */
	$editcommentparent.on( 'click', function( event ) {
		if ( $commentparentdiv.is( ':hidden' ) ) {
			// Slide down the form and set focus on the parent field.
			$commentparentdiv.slideDown( 'fast', function() {
				$( '#comment_parent' ).trigger( 'focus' );
			} );
			$(this).hide();
		}
		event.preventDefault();
	});

	/**
	 * Resets the parent comment value when the cancel button is clicked.
	 *
	 * @since 7.1.0
	 *
	 * @param {Event} event The event object.
	 * @return {void}
	 */
	$commentparentdiv.find( '.cancel-comment-parent' ).on( 'click', function( event ) {
		// Move focus back to the Edit link.
		$editcommentparent.show().trigger( 'focus' );
		$commentparentdiv.slideUp( 'fast' );
		$( '#comment_parent' ).val( $( '#hidden_comment_parent' ).val() );
		$commentparentdisplay.html( originalcommentparentdisplay );
		// The original parent may be pending while the comment is set to be approved.
		updatePendingParentOptions();
		event.preventDefault();
	});

	/**
	 * Updates the parent comment display when the ok button is clicked.
	 *
	 * @since 7.1.0
	 *
	 * @param {Event} event The event object.
	 * @return {void}
	 */
	$commentparentdiv.find( '.save-comment-parent' ).on( 'click', function( event ) {
		event.preventDefault();

		updateCommentParentDisplay();

		// Move focus back to the Edit link.
		$editcommentparent.show().trigger( 'focus' );
		$commentparentdiv.slideUp( 'fast' );
	});
});
