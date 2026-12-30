var Button = wp.media.view.Button,
	l10n = wp.media.view.l10n,
	AttachSelected;

/**
 * wp.media.view.AttachSelectedButton
 *
 * A button that attaches the bulk-selected, unattached media items to a post.
 * It is only shown in bulk select mode while the "Unattached" filter is active,
 * mirroring the "Attach" bulk action of the Media Library list view.
 *
 * @since 7.3.0
 *
 * @memberOf wp.media.view
 *
 * @class
 * @augments wp.media.view.Button
 * @augments wp.media.View
 * @augments wp.Backbone.View
 * @augments Backbone.View
 */
AttachSelected = Button.extend(/** @lends wp.media.view.AttachSelectedButton.prototype */{
	initialize: function() {
		Button.prototype.initialize.apply( this, arguments );

		if ( this.options.filters ) {
			this.options.filters.model.on( 'change', this.toggleVisibility, this );
		}

		this.controller.on( 'selection:toggle select:activate', this.toggleDisabled, this );
		this.controller.on( 'select:activate select:deactivate', this.toggleVisibility, this );
	},

	/**
	 * Whether the library is currently filtered to unattached items.
	 *
	 * @return {boolean} True if the unattached filter is active.
	 */
	isUnattachedFilter: function() {
		var props = this.options.filters && this.options.filters.model;

		return !! props && 0 === props.get( 'uploadedTo' ) && 'trash' !== props.get( 'status' );
	},

	toggleVisibility: function() {
		var show = this.controller.isModeActive( 'select' ) && this.isUnattachedFilter();

		this.$el.toggleClass( 'hidden', ! show );
	},

	toggleDisabled: function() {
		this.model.set( 'disabled', ! this.controller.state().get( 'selection' ).length );
	},

	/**
	 * Opens the "Attach to existing content" dialog for the selected items.
	 */
	click: function() {
		var $form = jQuery( '#media-grid-attach-form' ),
			selection = this.controller.state().get( 'selection' );

		if ( this.model.get( 'disabled' ) || ! selection.length || ! $form.length || ! window.findPosts ) {
			return;
		}

		$form.find( 'input[name="media[]"]' ).remove();

		selection.each( function( model ) {
			jQuery( '<input type="hidden" name="media[]" />' ).val( model.get( 'id' ) ).appendTo( $form );
		} );

		window.findPosts.open();
	},

	render: function() {
		// Set size silently before calling base render to avoid nested renders.
		this.model.set( 'size', '', { silent: true } );
		Button.prototype.render.apply( this, arguments );

		this.$el.addClass( 'attach-selected-button hidden' );
		this.toggleDisabled();
		this.toggleVisibility();
		return this;
	}
});

module.exports = AttachSelected;
