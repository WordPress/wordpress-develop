/* global sinon, ajaxurl, inlineEditTax */
var ajaxurl;

jQuery( document ).ready( function () {
	var $ = jQuery,
		serverRow = function( id ) {
			// Mirrors the markup `WP_Terms_List_Table::single_row()` sends back after a Quick Edit save.
			return '<tr id="tag-' + id + '">' +
				'<th scope="row" class="check-column">' +
					'<input id="cb-select-' + id + '" type="checkbox" name="delete_tags[]" value="' + id + '" />' +
				'</th>' +
				'<td class="name column-name"><strong><a class="row-title" href="#">Saved ' + id + '</a></strong></td>' +
			'</tr>';
		},
		isChecked = function( id ) {
			return $( '#tag-' + id + ' .check-column input[type="checkbox"]' ).prop( 'checked' );
		};

	QUnit.module( 'inline-edit-tax', function( hooks ) {
		hooks.beforeEach( function() {
			this.oldAjaxurl = ajaxurl;
			this.oldFxOff = $.fx.off;
			this.oldType = inlineEditTax.type;
			this.oldWhat = inlineEditTax.what;

			ajaxurl = '/wp-admin/admin-ajax.php';
			$.fx.off = true;
			inlineEditTax.type = 'tag';
			inlineEditTax.what = '#tag-';

			$( '#qunit-fixture' ).append(
				'<input type="hidden" name="taxonomy" value="post_tag" />' +
				'<select id="parent"><option value="1">One</option><option value="2">Two</option><option value="3">Three</option></select>' +
				'<table class="widefat">' +
					'<thead><tr><td class="check-column"><input id="cb-select-all-1" type="checkbox" /></td></tr></thead>' +
					'<tbody id="the-list" data-wp-lists="list:tag">' +
						'<tr id="tag-1"><th class="check-column"><input type="checkbox" name="delete_tags[]" value="1" /></th></tr>' +
						'<tr id="tag-2" style="display:none"><th class="check-column"><input type="checkbox" name="delete_tags[]" value="2" /></th></tr>' +
						'<tr id="edit-2" class="inline-editor"><td><input type="text" name="name" value="Edited" /></td></tr>' +
						'<tr class="hidden"></tr>' +
						'<tr id="tag-3"><th class="check-column"><input type="checkbox" name="delete_tags[]" value="3" /></th></tr>' +
					'</tbody>' +
					'<tfoot><tr><td class="check-column"><input id="cb-select-all-2" type="checkbox" /></td></tr></tfoot>' +
				'</table>'
			);
		} );

		hooks.afterEach( function() {
			ajaxurl = this.oldAjaxurl;
			$.fx.off = this.oldFxOff;
			inlineEditTax.type = this.oldType;
			inlineEditTax.what = this.oldWhat;

			if ( $.post.restore ) {
				$.post.restore();
			}
		} );

		QUnit.module( 'inlineEditTax.save', function() {
			QUnit.test( 'a selected row stays selected after Quick Edit', function( assert ) {
				$( 'input[name="delete_tags[]"]' ).prop( 'checked', true );
				$( '#cb-select-all-1, #cb-select-all-2' ).prop( 'checked', true );

				sinon.stub( $, 'post' ).callsFake( function( url, params, callback ) {
					callback( serverRow( 2 ) );
				} );

				inlineEditTax.save( 2 );

				assert.strictEqual( isChecked( 2 ), true, 'The edited row remains checked.' );
				assert.strictEqual( $( '#cb-select-all-1' ).prop( 'checked' ), true, 'The header "Select all" remains checked.' );
				assert.strictEqual( $( '#cb-select-all-2' ).prop( 'checked' ), true, 'The footer "Select all" remains checked.' );
				assert.strictEqual( $( '#the-list input[name="delete_tags[]"]:checked' ).length, 3, 'Every row is still selected.' );
			} );

			QUnit.test( 'an unselected row stays unselected after Quick Edit', function( assert ) {
				$( '#tag-1, #tag-3' ).find( 'input[name="delete_tags[]"]' ).prop( 'checked', true );

				sinon.stub( $, 'post' ).callsFake( function( url, params, callback ) {
					callback( serverRow( 2 ) );
				} );

				inlineEditTax.save( 2 );

				assert.strictEqual( isChecked( 2 ), false, 'The edited row remains unchecked.' );
				assert.strictEqual( isChecked( 1 ), true, 'Other selected rows are untouched.' );
				assert.strictEqual( isChecked( 3 ), true, 'Other selected rows are untouched.' );
			} );

			QUnit.test( 'the row is replaced and the parent dropdown is updated', function( assert ) {
				$( '#tag-2 input[name="delete_tags[]"]' ).prop( 'checked', true );

				sinon.stub( $, 'post' ).callsFake( function( url, params, callback ) {
					callback( serverRow( 2 ) );
				} );

				inlineEditTax.save( 2 );

				assert.strictEqual( $( '#tag-2 .row-title' ).text(), 'Saved 2', 'The updated markup is rendered.' );
				assert.strictEqual( $( '#edit-2' ).length, 0, 'The Quick Edit row is removed.' );
				assert.strictEqual( $( '#tag-2' ).length, 1, 'There is exactly one row for the term.' );
				assert.strictEqual( $( '#parent option[value="2"]' ).text(), 'Saved 2', 'The Parent dropdown reflects the new name.' );
			} );

			QUnit.test( 'selection is not changed when the save fails', function( assert ) {
				$( '#tag-2 input[name="delete_tags[]"]' ).prop( 'checked', true );

				sinon.stub( $, 'post' ).callsFake( function( url, params, callback ) {
					callback( 'Something went wrong.' );
				} );

				inlineEditTax.save( 2 );

				assert.strictEqual( isChecked( 2 ), true, 'The original row is kept and remains checked.' );
				assert.strictEqual( $( '#edit-2' ).length, 1, 'The Quick Edit row stays open.' );
			} );

			QUnit.test( 'only the edited row is affected when the selection is partial', function( assert ) {
				$( '#tag-2 input[name="delete_tags[]"]' ).prop( 'checked', true );
				$( '#tag-1 input[name="delete_tags[]"]' ).prop( 'checked', true );

				sinon.stub( $, 'post' ).callsFake( function( url, params, callback ) {
					callback( serverRow( 2 ) );
				} );

				inlineEditTax.save( 2 );

				assert.strictEqual( isChecked( 1 ), true, 'A selected row is untouched.' );
				assert.strictEqual( isChecked( 2 ), true, 'The edited row keeps its selection.' );
				assert.strictEqual( isChecked( 3 ), false, 'An unselected row is untouched.' );
				assert.strictEqual( $( '#cb-select-all-1' ).prop( 'checked' ), false, 'The header "Select all" is not changed.' );
			} );

			QUnit.test( 'the selection is kept across consecutive Quick Edit saves', function( assert ) {
				$( '#tag-2 input[name="delete_tags[]"]' ).prop( 'checked', true );

				sinon.stub( $, 'post' ).callsFake( function( url, params, callback ) {
					callback( serverRow( 2 ) );
				} );

				inlineEditTax.save( 2 );

				// Open Quick Edit again for the same row.
				$( '#tag-2' ).hide().after( '<tr id="edit-2" class="inline-editor"><td><input type="text" name="name" value="Edited again" /></td></tr><tr class="hidden"></tr>' );

				inlineEditTax.save( 2 );

				assert.strictEqual( isChecked( 2 ), true, 'The row is still checked after a second save.' );
				assert.strictEqual( $( '#tag-2' ).length, 1, 'There is exactly one row for the term.' );
			} );

			QUnit.test( 'the save succeeds when the returned row has no checkbox', function( assert ) {
				$( '#tag-2 input[name="delete_tags[]"]' ).prop( 'checked', true );

				sinon.stub( $, 'post' ).callsFake( function( url, params, callback ) {
					callback( '<tr id="tag-2"><td class="name column-name"><a class="row-title" href="#">No checkbox</a></td></tr>' );
				} );

				inlineEditTax.save( 2 );

				assert.strictEqual( $( '#tag-2 .row-title' ).text(), 'No checkbox', 'The row is still replaced.' );
				assert.strictEqual( $( '#tag-2 input[type="checkbox"]' ).length, 0, 'No checkbox is added to the row.' );
			} );

			QUnit.test( 'an unselected row is not selected when the header checkbox is checked', function( assert ) {
				$( '#cb-select-all-1, #cb-select-all-2' ).prop( 'checked', true );

				sinon.stub( $, 'post' ).callsFake( function( url, params, callback ) {
					callback( serverRow( 2 ) );
				} );

				inlineEditTax.save( 2 );

				assert.strictEqual( isChecked( 2 ), false, 'The row state is restored as it was, not inferred from the header.' );
			} );
		} );
	} );
} );
