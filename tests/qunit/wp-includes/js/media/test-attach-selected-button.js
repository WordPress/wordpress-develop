/* globals wp, jQuery */
/* jshint qunit: true */
/* eslint-env qunit */

( function() {
	'use strict';

	var selectMode, selection, controller, filterProps, button, openedWith, originalFindPosts;

	QUnit.module( 'wp.media.view.AttachSelectedButton', {
		beforeEach: function() {
			selectMode  = true;
			selection   = new wp.media.model.Selection();
			filterProps = new Backbone.Model( { uploadedTo: 0, status: null } );
			controller  = _.extend( {
				state: function() {
					return { get: function() { return selection; } };
				},
				isModeActive: function( mode ) {
					return 'select' === mode && selectMode;
				}
			}, Backbone.Events );

			jQuery( '<form id="media-grid-attach-form"></form>' ).appendTo( '#qunit-fixture' );

			openedWith = 0;
			originalFindPosts = window.findPosts;
			window.findPosts = {
				open: function() {
					openedWith++;
				}
			};

			button = new wp.media.view.AttachSelectedButton( {
				filters: { model: filterProps },
				controller: controller,
				disabled: true,
				text: 'Attach to a post'
			} ).render();
		},
		afterEach: function() {
			window.findPosts = originalFindPosts;
			jQuery( '#media-grid-attach-form' ).remove();
		}
	} );

	QUnit.test( 'is visible in select mode with the Unattached filter', function( assert ) {
		assert.false( button.$el.hasClass( 'hidden' ) );
	} );

	QUnit.test( 'is hidden when another filter is active', function( assert ) {
		filterProps.set( 'uploadedTo', null );
		assert.true( button.$el.hasClass( 'hidden' ), 'All media items' );

		filterProps.set( { uploadedTo: 0, status: 'trash' } );
		assert.true( button.$el.hasClass( 'hidden' ), 'Trash' );
	} );

	QUnit.test( 'is hidden outside of select mode', function( assert ) {
		selectMode = false;
		controller.trigger( 'select:deactivate' );
		assert.true( button.$el.hasClass( 'hidden' ) );
	} );

	QUnit.test( 'is disabled until items are selected', function( assert ) {
		assert.true( button.model.get( 'disabled' ) );

		selection.add( new wp.media.model.Attachment( { id: 11 } ) );
		controller.trigger( 'selection:toggle' );
		assert.false( button.model.get( 'disabled' ) );
	} );

	QUnit.test( 'click does nothing while disabled', function( assert ) {
		button.click( jQuery.Event( 'click' ) );
		assert.strictEqual( openedWith, 0 );
		assert.strictEqual( jQuery( '#media-grid-attach-form input' ).length, 0 );
	} );

	QUnit.test( 'click adds selected IDs to the form and opens the dialog', function( assert ) {
		var ids;

		selection.add( [ new wp.media.model.Attachment( { id: 11 } ), new wp.media.model.Attachment( { id: 12 } ) ] );
		controller.trigger( 'selection:toggle' );

		button.click( jQuery.Event( 'click' ) );
		button.click( jQuery.Event( 'click' ) );

		ids = jQuery( '#media-grid-attach-form input[name="media[]"]' ).map( function() {
			return jQuery( this ).val();
		} ).get();

		assert.deepEqual( ids, [ '11', '12' ], 'IDs are not duplicated on repeated clicks' );
		assert.strictEqual( openedWith, 2 );
	} );
} )();
