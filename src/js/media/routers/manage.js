/**
 * wp.media.view.MediaFrame.Manage.Router
 *
 * A router for handling the browser history and application state.
 *
 * @memberOf wp.media.view.MediaFrame.Manage
 *
 * @class
 * @augments Backbone.Router
 */
var Router = Backbone.Router.extend(/** @lends wp.media.view.MediaFrame.Manage.Router.prototype */{
	routes: {
		'upload.php': 'openQuery'
	},

	// Map routes against the page URL, including the active library filters.
	baseUrl: function( url ) {
		var props = wp.media.frames.browse.state().get( 'library' ).props,
			defaults = { orderby: 'date', order: 'DESC' },
			params = new URLSearchParams( url );

		_.each( [ 'type', 'year', 'monthnum', 'uploadedTo', 'author', 'status', 'orderby', 'order' ], function( key ) {
			var value = props.get( key );

			// `uploadedTo` is 0 for unattached files.
			if ( ( value || 0 === value ) && value !== defaults[ key ] ) {
				params.set( key, value );
			} else {
				params.delete( key );
			}
		} );

		url = params.toString();
		return 'upload.php' + ( url ? '?' + url : '' );
	},

	/**
	 * Opens an attachment, searches, or resets the grid, depending on the URL query string.
	 *
	 * @param {string} query The URL query string.
	 */
	openQuery: function( query ) {
		var params = new URLSearchParams( query || '' ),
			item = params.get( 'item' ),
			value = item || params.get( 'search' ),
			route = value ? 'search' : 'reset';

		if ( item ) {
			route = 'edit' === params.get( 'mode' ) ? 'editItem' : 'showItem';
		}

		this[ route ]( value );

		// Keep firing the event for each action, as separate routes would.
		this.trigger( 'route:' + route, value );
	},

	reset: function() {
		var frame = wp.media.frames.edit;

		if ( frame ) {
			frame.close();
		}
	},

	// Respond to the search route by filling the search field and triggering the input event.
	search: function( query ) {
		jQuery( '#media-search-input' ).val( query ).trigger( 'input' );
	},

	// Show the modal with a specific item.
	showItem: function( query ) {
		var media = wp.media,
			frame = media.frames.browse,
			library = frame.state().get('library'),
			item;

		// Trigger the media frame to open the correct item.
		item = library.findWhere( { id: parseInt( query, 10 ) } );

		if ( item ) {
			item.set( 'skipHistory', true );
			frame.trigger( 'edit:attachment', item );
		} else {
			item = media.attachment( query );
			frame.listenTo( item, 'change', function( model ) {
				frame.stopListening( item );
				frame.trigger( 'edit:attachment', model );
			} );
			item.fetch();
		}
	},

	// Show the modal in edit mode with a specific item.
	editItem: function( query ) {
		this.showItem( query );
		wp.media.frames.edit.content.mode( 'edit-details' );
	}
});

module.exports = Router;
