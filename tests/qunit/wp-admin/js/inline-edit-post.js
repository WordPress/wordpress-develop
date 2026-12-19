/* global sinon, typenow, ajaxurl, inlineEditPost */
var typenow, ajaxurl;

jQuery( document ).ready( function () {
	var $ = jQuery,
		serverRow = function( id, checked ) {
			// Mirrors the markup `WP_Posts_List_Table::single_row()` sends back after a Quick Edit save.
			return '<tr id="post-' + id + '">' +
				'<th scope="row" class="check-column">' +
					'<input id="cb-select-' + id + '" type="checkbox" name="post[]" value="' + id + '"' + ( checked ? ' checked' : '' ) + ' />' +
				'</th>' +
				'<td class="title column-title"><strong><a class="row-title" href="#">Saved ' + id + '</a></strong></td>' +
			'</tr>';
		},
		isChecked = function( id ) {
			return $( '#post-' + id + ' .check-column input[type="checkbox"]' ).prop( 'checked' );
		};

	QUnit.module( 'inline-edit-post', function( hooks ) {
		hooks.beforeEach( function() {
			var rows = '';

			this.oldTypenow = typenow;
			this.oldAjaxurl = ajaxurl;
			this.oldFxOff = $.fx.off;
			this.oldWhat = inlineEditPost.what;

			typenow = 'post';
			ajaxurl = '/wp-admin/admin-ajax.php';
			$.fx.off = true;
			inlineEditPost.what = '#post-';

			// A list table with the header and footer "Select all" checkboxes and three rows, plus an open Quick Edit row for post 2.
			$.each( [ 1, 2, 3 ], function( i, id ) {
				if ( 2 === id ) {
					rows += '<tr id="edit-2" class="inline-editor"><td><input type="text" name="post_title" value="Edited" /></td></tr>';
					rows += '<tr class="hidden"></tr>';
					return;
				}
				rows += '<tr id="post-' + id + '"><th class="check-column"><input type="checkbox" name="post[]" value="' + id + '" /></th></tr>';
			} );

			$( '#qunit-fixture' ).append(
				'<table class="widefat">' +
					'<thead><tr><td class="check-column"><input id="cb-select-all-1" type="checkbox" /></td></tr></thead>' +
					'<tbody id="the-list">' + rows + '</tbody>' +
					'<tfoot><tr><td class="check-column"><input id="cb-select-all-2" type="checkbox" /></td></tr></tfoot>' +
				'</table>'
			);

			// The original, selectable row for post 2 sits where the Quick Edit row was opened.
			$( '#edit-2' ).before( '<tr id="post-2" style="display:none"><th class="check-column"><input type="checkbox" name="post[]" value="2" /></th></tr>' );
		} );

		hooks.afterEach( function() {
			typenow = this.oldTypenow;
			ajaxurl = this.oldAjaxurl;
			$.fx.off = this.oldFxOff;
			inlineEditPost.what = this.oldWhat;

			if ( $.post.restore ) {
				$.post.restore();
			}
		} );

		QUnit.module( 'inlineEditPost.save', function() {
			QUnit.test( 'a selected row stays selected after Quick Edit', function( assert ) {
				$( 'input[name="post[]"]' ).prop( 'checked', true );
				$( '#cb-select-all-1, #cb-select-all-2' ).prop( 'checked', true );

				sinon.stub( $, 'post' ).callsFake( function( url, params, callback ) {
					callback( serverRow( 2, false ) );
				} );

				inlineEditPost.save( 2 );

				assert.strictEqual( isChecked( 2 ), true, 'The edited row remains checked.' );
				assert.strictEqual( $( '#cb-select-all-1' ).prop( 'checked' ), true, 'The header "Select all" remains checked.' );
				assert.strictEqual( $( '#cb-select-all-2' ).prop( 'checked' ), true, 'The footer "Select all" remains checked.' );
				assert.strictEqual( $( '#the-list input[name="post[]"]:checked' ).length, 3, 'Every row is still selected.' );
			} );

			QUnit.test( 'an unselected row stays unselected after Quick Edit', function( assert ) {
				$( '#post-1, #post-3' ).find( 'input[name="post[]"]' ).prop( 'checked', true );

				sinon.stub( $, 'post' ).callsFake( function( url, params, callback ) {
					callback( serverRow( 2, false ) );
				} );

				inlineEditPost.save( 2 );

				assert.strictEqual( isChecked( 2 ), false, 'The edited row remains unchecked.' );
				assert.strictEqual( isChecked( 1 ), true, 'Other selected rows are untouched.' );
				assert.strictEqual( isChecked( 3 ), true, 'Other selected rows are untouched.' );
			} );

			QUnit.test( 'the row is replaced with the server response', function( assert ) {
				$( '#post-2 input[name="post[]"]' ).prop( 'checked', true );

				sinon.stub( $, 'post' ).callsFake( function( url, params, callback ) {
					callback( serverRow( 2, false ) );
				} );

				inlineEditPost.save( 2 );

				assert.strictEqual( $( '#post-2 .row-title' ).text(), 'Saved 2', 'The updated markup is rendered.' );
				assert.strictEqual( $( '#edit-2' ).length, 0, 'The Quick Edit row is removed.' );
				assert.strictEqual( $( '#post-2' ).length, 1, 'There is exactly one row for the post.' );
			} );

			QUnit.test( 'selection is not changed when the save fails', function( assert ) {
				$( '#post-2 input[name="post[]"]' ).prop( 'checked', true );

				sinon.stub( $, 'post' ).callsFake( function( url, params, callback ) {
					callback( '<p class="error">Something went wrong.</p>' );
				} );

				inlineEditPost.save( 2 );

				assert.strictEqual( isChecked( 2 ), true, 'The original row is kept and remains checked.' );
				assert.strictEqual( $( '#edit-2' ).length, 1, 'The Quick Edit row stays open.' );
			} );

			QUnit.test( 'only the edited row is affected when the selection is partial', function( assert ) {
				$( '#post-2 input[name="post[]"]' ).prop( 'checked', true );
				$( '#post-1 input[name="post[]"]' ).prop( 'checked', true );

				sinon.stub( $, 'post' ).callsFake( function( url, params, callback ) {
					callback( serverRow( 2, false ) );
				} );

				inlineEditPost.save( 2 );

				assert.strictEqual( isChecked( 1 ), true, 'A selected row is untouched.' );
				assert.strictEqual( isChecked( 2 ), true, 'The edited row keeps its selection.' );
				assert.strictEqual( isChecked( 3 ), false, 'An unselected row is untouched.' );
				assert.strictEqual( $( '#cb-select-all-1' ).prop( 'checked' ), false, 'The header "Select all" is not changed.' );
			} );

			QUnit.test( 'the selection is kept across consecutive Quick Edit saves', function( assert ) {
				$( '#post-2 input[name="post[]"]' ).prop( 'checked', true );

				sinon.stub( $, 'post' ).callsFake( function( url, params, callback ) {
					callback( serverRow( 2, false ) );
				} );

				inlineEditPost.save( 2 );

				// Open Quick Edit again for the same row.
				$( '#post-2' ).hide().after( '<tr id="edit-2" class="inline-editor"><td><input type="text" name="post_title" value="Edited again" /></td></tr><tr class="hidden"></tr>' );

				inlineEditPost.save( 2 );

				assert.strictEqual( isChecked( 2 ), true, 'The row is still checked after a second save.' );
				assert.strictEqual( $( '#post-2' ).length, 1, 'There is exactly one row for the post.' );
			} );

			QUnit.test( 'the save succeeds when the returned row has no checkbox', function( assert ) {
				$( '#post-2 input[name="post[]"]' ).prop( 'checked', true );

				sinon.stub( $, 'post' ).callsFake( function( url, params, callback ) {
					callback( '<tr id="post-2"><td class="title column-title"><a class="row-title" href="#">No checkbox</a></td></tr>' );
				} );

				inlineEditPost.save( 2 );

				assert.strictEqual( $( '#post-2 .row-title' ).text(), 'No checkbox', 'The row is still replaced.' );
				assert.strictEqual( $( '#post-2 input[type="checkbox"]' ).length, 0, 'No checkbox is added to the row.' );
			} );

			QUnit.test( 'an unselected row is not selected when the header checkbox is checked', function( assert ) {
				$( '#cb-select-all-1, #cb-select-all-2' ).prop( 'checked', true );

				sinon.stub( $, 'post' ).callsFake( function( url, params, callback ) {
					callback( serverRow( 2, false ) );
				} );

				inlineEditPost.save( 2 );

				assert.strictEqual( isChecked( 2 ), false, 'The row state is restored as it was, not inferred from the header.' );
			} );
		} );
	} );
} );
