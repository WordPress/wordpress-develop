/* globals wp, jQuery */
/* jshint qunit: true */
/* eslint-env qunit */

( function() {
	'use strict';

	var $input, originalUrl;

	QUnit.module( 'wp.media.view.MediaFrame.Manage.Router', {
		beforeEach: function() {
			originalUrl = window.location.href;
			$input = jQuery( '<input type="search" id="media-search-input" />' ).appendTo( 'body' );
		},
		afterEach: function() {
			$input.remove();
			window.history.replaceState( null, '', originalUrl );
		}
	} );

	/**
	 * Runs the search route handler as Backbone would for the given URL query string.
	 *
	 * @since 7.3.0
	 *
	 * @param {string} search The URL query string, including the leading `?`.
	 * @param {string} query  The value Backbone passes for the `:query` route parameter.
	 * @return {string} The value of the media search field after the route ran.
	 */
	function runSearchRoute( search, query ) {
		window.history.replaceState( null, '', window.location.pathname + search );
		wp.media.view.MediaFrame.Manage.Router.prototype.search( query );
		return $input.val();
	}

	QUnit.test( 'Ignores query args added after the search term', function( assert ) {
		assert.strictEqual( runSearchRoute( '?search=logo&foo=bar', 'logo&foo=bar' ), 'logo' );
	} );

	QUnit.test( 'Keeps an encoded ampersand in the search term', function( assert ) {
		assert.strictEqual( runSearchRoute( '?search=rock%26roll', 'rock&roll' ), 'rock&roll' );
	} );

	QUnit.test( 'Decodes a plus sign in the search term as a space', function( assert ) {
		assert.strictEqual( runSearchRoute( '?search=my+logo', 'my+logo' ), 'my logo' );
	} );

	QUnit.test( 'Falls back to the route parameter without a search arg', function( assert ) {
		assert.strictEqual( runSearchRoute( '?foo=bar', 'logo' ), 'logo' );
	} );
}() );
