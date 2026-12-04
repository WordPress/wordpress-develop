/* global commentReply */
var wpAjax;

jQuery( document ).ready( function () {
	var $ = jQuery,
		serverRow = function( id ) {
			// Mirrors the markup `WP_Comments_List_Table::single_row()` sends back after a Quick Edit save.
			return '<tr id="comment-' + id + '" class="comment">' +
				'<th scope="row" class="check-column">' +
					'<input id="cb-select-' + id + '" type="checkbox" name="delete_comments[]" value="' + id + '" />' +
				'</th>' +
				'<td class="comment column-comment"><p>Saved ' + id + '</p></td>' +
			'</tr>';
		},
		isChecked = function( id ) {
			return $( '#comment-' + id + ' .check-column input[type="checkbox"]' ).prop( 'checked' );
		};

	QUnit.module( 'edit-comments', function( hooks ) {
		hooks.beforeEach( function() {
			this.oldWpAjax = wpAjax;
			this.oldFxOff = $.fx.off;
			this.oldAct = commentReply.act;

			$.fx.off = true;
			commentReply.act = 'edit-comment';

			// The Quick Edit form lives outside the list in this fixture, so `revert()` has nothing to close.
			wpAjax = {
				broken: 'broken',
				parseAjaxResponse: function() {
					return {
						responses: [ { id: 2, data: serverRow( 2 ), supplemental: {} } ]
					};
				}
			};

			$( '#qunit-fixture' ).append(
				'<table class="widefat">' +
					'<thead><tr><td class="check-column"><input id="cb-select-all-1" type="checkbox" /></td></tr></thead>' +
					'<tbody id="the-comment-list">' +
						'<tr id="comment-1" class="comment"><th class="check-column"><input type="checkbox" name="delete_comments[]" value="1" /></th></tr>' +
						'<tr id="comment-2" class="comment"><th class="check-column"><input type="checkbox" name="delete_comments[]" value="2" /></th></tr>' +
						'<tr id="comment-3" class="comment"><th class="check-column"><input type="checkbox" name="delete_comments[]" value="3" /></th></tr>' +
					'</tbody>' +
					'<tbody id="com-reply"><tr id="replyrow" style="display:none"><td></td></tr></tbody>' +
					'<tfoot><tr><td class="check-column"><input id="cb-select-all-2" type="checkbox" /></td></tr></tfoot>' +
				'</table>'
			);
		} );

		hooks.afterEach( function() {
			wpAjax = this.oldWpAjax;
			$.fx.off = this.oldFxOff;
			commentReply.act = this.oldAct;
		} );

		QUnit.module( 'commentReply.show', function() {
			QUnit.test( 'a selected comment stays selected after Quick Edit', function( assert ) {
				$( 'input[name="delete_comments[]"]' ).prop( 'checked', true );
				$( '#cb-select-all-1, #cb-select-all-2' ).prop( 'checked', true );

				commentReply.show( {} );

				assert.strictEqual( isChecked( 2 ), true, 'The edited comment remains checked.' );
				assert.strictEqual( $( '#cb-select-all-1' ).prop( 'checked' ), true, 'The header "Select all" remains checked.' );
				assert.strictEqual( $( '#cb-select-all-2' ).prop( 'checked' ), true, 'The footer "Select all" remains checked.' );
				assert.strictEqual( $( 'input[name="delete_comments[]"]:checked' ).length, 3, 'Every comment is still selected.' );
			} );

			QUnit.test( 'an unselected comment stays unselected after Quick Edit', function( assert ) {
				$( '#comment-1, #comment-3' ).find( 'input[name="delete_comments[]"]' ).prop( 'checked', true );

				commentReply.show( {} );

				assert.strictEqual( isChecked( 2 ), false, 'The edited comment remains unchecked.' );
				assert.strictEqual( isChecked( 1 ), true, 'Other selected comments are untouched.' );
				assert.strictEqual( isChecked( 3 ), true, 'Other selected comments are untouched.' );
			} );

			QUnit.test( 'the comment is replaced with the server response', function( assert ) {
				$( '#comment-2 input[name="delete_comments[]"]' ).prop( 'checked', true );

				commentReply.show( {} );

				assert.strictEqual( $( '#comment-2 .column-comment' ).text(), 'Saved 2', 'The updated markup is rendered.' );
				assert.strictEqual( $( '#comment-2' ).length, 1, 'There is exactly one row for the comment.' );
			} );

			QUnit.test( 'a new reply is not selected', function( assert ) {
				commentReply.act = 'replyto-comment';
				wpAjax.parseAjaxResponse = function() {
					return {
						responses: [ { id: 4, data: serverRow( 4 ), supplemental: {} } ]
					};
				};

				commentReply.show( {} );

				assert.strictEqual( isChecked( 4 ), false, 'The new reply is unchecked.' );
			} );

			QUnit.test( 'only the edited comment is affected when the selection is partial', function( assert ) {
				$( '#comment-1, #comment-2' ).find( 'input[name="delete_comments[]"]' ).prop( 'checked', true );

				commentReply.show( {} );

				assert.strictEqual( isChecked( 1 ), true, 'A selected comment is untouched.' );
				assert.strictEqual( isChecked( 2 ), true, 'The edited comment keeps its selection.' );
				assert.strictEqual( isChecked( 3 ), false, 'An unselected comment is untouched.' );
				assert.strictEqual( $( '#cb-select-all-1' ).prop( 'checked' ), false, 'The header "Select all" is not changed.' );
			} );

			QUnit.test( 'a pending comment stays selected after Quick Edit', function( assert ) {
				$( '#comment-2' ).addClass( 'unapproved' ).find( 'input[name="delete_comments[]"]' ).prop( 'checked', true );

				wpAjax.parseAjaxResponse = function() {
					return {
						responses: [ { id: 2, data: serverRow( 2 ).replace( 'class="comment"', 'class="comment unapproved"' ), supplemental: {} } ]
					};
				};

				commentReply.show( {} );

				assert.strictEqual( $( '#comment-2' ).hasClass( 'unapproved' ), true, 'The returned row is still pending.' );
				assert.strictEqual( isChecked( 2 ), true, 'The pending comment remains checked.' );
			} );

			QUnit.test( 'replying to a comment does not change the selection of existing comments', function( assert ) {
				commentReply.act = 'replyto-comment';
				$( 'input[name="delete_comments[]"]' ).prop( 'checked', true );

				wpAjax.parseAjaxResponse = function() {
					return {
						responses: [ { id: 4, data: serverRow( 4 ), supplemental: {} } ]
					};
				};

				commentReply.show( {} );

				assert.strictEqual( $( '#the-comment-list input[name="delete_comments[]"]:checked' ).length, 3, 'The existing comments remain selected.' );
				assert.strictEqual( isChecked( 4 ), false, 'The new reply is not selected.' );
			} );

			QUnit.test( 'the save succeeds when the returned comment has no checkbox', function( assert ) {
				$( '#comment-2 input[name="delete_comments[]"]' ).prop( 'checked', true );

				wpAjax.parseAjaxResponse = function() {
					return {
						responses: [ { id: 2, data: '<tr id="comment-2" class="comment"><td class="comment column-comment"><p>No checkbox</p></td></tr>', supplemental: {} } ]
					};
				};

				commentReply.show( {} );

				assert.strictEqual( $( '#comment-2 .column-comment' ).text(), 'No checkbox', 'The row is still replaced.' );
				assert.strictEqual( $( '#comment-2 input[type="checkbox"]' ).length, 0, 'No checkbox is added to the row.' );
			} );
		} );
	} );
} );
