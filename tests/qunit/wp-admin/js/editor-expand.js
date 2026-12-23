/* global QUnit */
( function( QUnit, $ ) {
	var wasReady = $.isReady,
		addedButtons = [],
		addedCommands = [],
		editor = {
			id: 'content',
			addButton: function( name ) {
				addedButtons.push( name );
			},
			addCommand: function( name ) {
				addedCommands.push( name );
			},
			addShortcut: function() {}
		};

	/*
	 * TinyMCE can set up the editor before the DOM ready callbacks run, so the
	 * setup event is triggered as soon as this file loads, before DOM ready.
	 */
	$( document ).triggerHandler( 'tinymce-editor-setup', [ editor ] );

	QUnit.module( 'editor-expand' );

	QUnit.test( 'Adds the distraction-free writing button when the editor is set up before DOM ready.', function( assert ) {
		assert.notOk( wasReady, 'The setup event was triggered before DOM ready.' );
		assert.ok( addedButtons.indexOf( 'dfw' ) > -1, 'The dfw button was added.' );
		assert.ok( addedCommands.indexOf( 'wpToggleDFW' ) > -1, 'The wpToggleDFW command was added.' );
	} );
} )( QUnit, jQuery );
