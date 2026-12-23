/* globals wp */
/* jshint qunit: true */
/* eslint-env qunit */

( function() {
	'use strict';

	QUnit.module( 'Media Controllers - Gallery Edit' );

	// A gallery edit state on its library, activated in a frame that only
	// needs to take event listeners.
	function activate( library ) {
		var state = new wp.media.controller.GalleryEdit( { library: library } );

		state.frame = { on: function() {}, off: function() {} };
		state.activate();

		return state;
	}

	QUnit.test( 'A library without media types is limited to images', function( assert ) {
		var library = new wp.media.model.Selection( [], { multiple: true } );

		activate( library );

		assert.strictEqual( library.props.get( 'type' ), 'image' );
	} );

	QUnit.test( 'A library keeps the media types it has', function( assert ) {
		var library = new wp.media.model.Selection( [], {
			multiple: true,
			props: { type: [ 'image', 'video' ] }
		} );

		activate( library );

		assert.deepEqual( library.props.get( 'type' ), [ 'image', 'video' ] );
	} );
}() );
