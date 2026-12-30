var Details = wp.media.view.Attachment.Details,
	$ = jQuery,
	TwoColumn;

/**
 * wp.media.view.Attachment.Details.TwoColumn
 *
 * A similar view to media.view.Attachment.Details
 * for use in the Edit Attachment modal.
 *
 * @memberOf wp.media.view.Attachment.Details
 *
 * @class
 * @augments wp.media.view.Attachment.Details
 * @augments wp.media.view.Attachment
 * @augments wp.media.View
 * @augments wp.Backbone.View
 * @augments Backbone.View
 */
TwoColumn = Details.extend(/** @lends wp.media.view.Attachment.Details.TwoColumn.prototype */{
	template: wp.template( 'attachment-details-two-column' ),

	events: _.extend( {}, Details.prototype.events, {
		'click button.attachment-version': 'viewVersion',
		'click .set-current-version':      'setCurrentVersion'
	} ),

	initialize: function() {
		this.controller.on( 'content:activate:edit-details', _.bind( this.editAttachment, this ) );

		Details.prototype.initialize.apply( this, arguments );
	},

	editAttachment: function( event ) {
		if ( event ) {
			event.preventDefault();
		}
		this.controller.content.mode( 'edit-image' );
	},

	/**
	 * Shows another version of the image.
	 *
	 * @since 7.3.0
	 *
	 * @param {Event} event The click event.
	 */
	viewVersion: function( event ) {
		var attachment = wp.media.attachment( $( event.currentTarget ).data( 'version-id' ) ),
			loaded = attachment.get( 'url' ) || attachment.fetch();

		$.when( loaded )
			.done( _.bind( this.showVersion, this, attachment ) )
			.fail( _.bind( this.showVersionsError, this ) );
	},

	/**
	 * Makes the version being viewed the one listed in the Media Library.
	 *
	 * @since 7.3.0
	 */
	setCurrentVersion: function() {
		var model = this.model,
			library = this.controller.library,
			button = this.$( '.set-current-version' );

		// Keeps focus on the button, unlike the disabled attribute.
		if ( 'true' === button.attr( 'aria-disabled' ) ) {
			return;
		}
		button.attr( 'aria-disabled', 'true' );

		wp.media.post( 'set-current-attachment-version', {
			id:    model.id,
			nonce: model.get( 'nonces' ).update
		} ).done( _.bind( function( versions ) {
			_.each( versions, function( version ) {
				var attachment = wp.media.model.Attachments.all.get( version.id );

				if ( attachment ) {
					attachment.set( 'versions', versions );
				}
			} );

			library.showVersion( model );
			this.showVersion( model );
		}, this ) ).fail( _.bind( function( response ) {
			button.removeAttr( 'aria-disabled' );
			this.showVersionsError( response );
		}, this ) );
	},

	/**
	 * Refreshes the frame with a version, and keeps focus on it in the list of versions.
	 *
	 * @since 7.3.0
	 *
	 * @param {wp.media.model.Attachment} attachment The version to show.
	 */
	showVersion: function( attachment ) {
		var version = _.findWhere( attachment.get( 'versions' ), { id: attachment.id } );

		// The user can close the frame or move to another image while a request runs.
		if ( ! $.contains( document.documentElement, this.el ) || ! this.$el.is( ':visible' ) ) {
			return;
		}

		this.controller.trigger( 'refresh', attachment );
		this.controller.$( '[data-version-id="' + attachment.id + '"]' ).trigger( 'focus' );

		if ( version ) {
			wp.a11y.speak( wp.i18n.sprintf(
				version.isCurrent ?
					/* translators: %s: Name of the version, for example 'Original' or 'Edit 2'. */
					wp.i18n.__( 'Showing the current version: %s' ) :
					/* translators: %s: Name of the version, for example 'Original' or 'Edit 2'. */
					wp.i18n.__( 'Showing version: %s' ),
				version.label
			) );
		}
	},

	/**
	 * Shows why a version could not be loaded or made current.
	 *
	 * @since 7.3.0
	 *
	 * @param {Object} [response] Response of the failed request.
	 */
	showVersionsError: function( response ) {
		var message = response && response.message ?
			response.message :
			wp.i18n.__( 'An error has occurred. Please reload the page and try again.' );

		this.$( '.attachment-versions-error' ).removeClass( 'hidden' ).find( 'p' ).text( message );
		wp.a11y.speak( message, 'assertive' );
	},

	/**
	 * Noop this from parent class, doesn't apply here.
	 */
	toggleSelectionHandler: function() {}

});

module.exports = TwoColumn;
