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
		'upload.php?item=:slug&mode=edit': 'editItem',
		'upload.php?item=:slug':           'showItem',
		'upload.php?search=:query':        'search',
		'upload.php':                      'filtered'
	},

	// Map routes against the page URL.
	baseUrl: function( url ) {
		var props = wp.media.frames.browse.state().get( 'library' ).props,
			keys = [ 'type', 'year', 'monthnum', 'uploadedTo', 'author', 'status', 'orderby', 'order' ],
			query = new URLSearchParams(),
			params = new URLSearchParams( url.replace( /^\?/, '' ) ),
			queryString;

		_.each( keys, function( key ) {
			var value = props.get( key );

			if ( null == value || false === value || '' === value ||
				( 'orderby' === key && 'date' === value ) ||
				( 'order' === key && 'DESC' === value ) ) {
				return;
			}
			query.set( key, value );
		} );

		params.forEach( function( value, key ) {
			if ( -1 === keys.indexOf( key ) ) {
				query.append( key, value );
			}
		} );

		queryString = query.toString().replace( /\+/g, '%20' );
		return 'upload.php' + ( queryString ? '?' + queryString : '' );
	},

	/**
	 * Handles routes containing library filters alongside an attachment or search.
	 *
	 * @param {string} query The URL query string.
	 */
	filtered: function( query ) {
		var params = new URLSearchParams( query || '' ),
			route = params.get( 'item' ) ? ( 'edit' === params.get( 'mode' ) ? 'editItem' : 'showItem' ) :
				( params.has( 'search' ) ? 'search' : 'reset' ),
			value = params.get( 'item' ) || params.get( 'search' );

		this[ route ]( value );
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
