/* global wp */

( function( $ ) {
	'use strict';

	QUnit.module( 'wp.codeEditor', function( hooks ) {
		let textarea, editor;

		hooks.beforeEach( function() {
			const form = $( '<form>' ).appendTo( '#qunit-fixture' );
			textarea = $( '<textarea>' ).val( 'Original' ).appendTo( form )[0];
			editor = wp.codeEditor.initialize( textarea ).codemirror;
		} );

		hooks.afterEach( function() {
			editor.toTextArea();
		} );

		QUnit.test( 'Textarea input survives a form submission', function( assert ) {
			textarea.value = 'Updated\ncontent';
			textarea.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			assert.strictEqual( editor.getValue(), 'Updated\ncontent' );

			textarea.form.addEventListener( 'submit', function( event ) {
				event.preventDefault();
			} );
			textarea.form.dispatchEvent( new Event( 'submit', { cancelable: true } ) );
			assert.strictEqual( textarea.value, 'Updated\ncontent' );
		} );

		QUnit.test( 'Identical input preserves the selection', function( assert ) {
			editor.setSelection( { line: 0, ch: 1 }, { line: 0, ch: 4 } );
			$( textarea ).trigger( 'input' );
			assert.strictEqual( editor.getSelection(), 'rig' );
		} );

		QUnit.test( 'Reinitializing the textarea only updates the current editor', function( assert ) {
			const previousEditor = editor;
			editor.toTextArea();
			editor = wp.codeEditor.initialize( textarea ).codemirror;

			$( textarea ).val( 'New text' ).trigger( 'input' );
			assert.strictEqual( previousEditor.getValue(), 'Original' );
			assert.strictEqual( editor.getValue(), 'New text' );
		} );
	} );
})( jQuery );
