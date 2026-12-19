/* globals Backbone, wp, sinon */
/* jshint qunit: true */
/* eslint-env qunit */

( function() {
	'use strict';

	var l10n = wp.media.view.l10n,
		attachment = { id: 25103, title: 'Landscape', mime: 'image/jpeg' },
		infiniteScrolling = wp.media.view.settings.infiniteScrolling,
		moreResultsMessage = infiniteScrolling ?
			'Number of media items displayed: %d. Scroll the page for more results.' :
			'Number of media items displayed: %d. Click load more for more results.',
		// Keep the browser lifecycle and pagination controls without unrelated templates.
		Browser = wp.media.view.AttachmentsBrowser.extend( {
			createUploader: function() {
				this.uploader = new wp.media.View();
				this.views.add( this.uploader );
			},
			createAttachments: function() {}
		} );

	QUnit.module( 'wp.media.view.AttachmentsBrowser', {
		beforeEach: function() {
			var requests = this.requests = [],
				selection = new wp.media.model.Selection();

			this.a11y = wp.a11y;
			this.speak = sinon.stub();
			wp.a11y = { speak: this.speak };
			this.ajax = sinon.stub( wp.media, 'ajax' ).callsFake( function( options ) {
				var deferred = jQuery.Deferred();

				deferred.done( options.success );
				requests.push( { deferred: deferred, query: options.context } );
				return deferred.promise();
			} );
			this.collection = new wp.media.model.Attachments( [], { props: { query: true } } );
			this.browser = new Browser( {
				controller: _.extend( {
					state: function() {
						return new Backbone.Model( { selection: selection } );
					},
					isModeActive: function() {
						return false;
					}
				}, Backbone.Events ),
				collection: this.collection,
				selection: selection,
				search: false,
				date: false,
				sidebar: false
			} ).render();
			this.browser.$el.appendTo( '#qunit-fixture' );
		},
		afterEach: function() {
			if ( this.gallery ) {
				this.gallery.deactivate();
			}
			this.browser.announceSearchResults.cancel();
			this.browser.updateLoadMoreView.cancel();
			this.browser.remove();
			this.requests.forEach( function( request ) {
				request.query.unobserve();
			} );
			this.collection.unmirror();
			this.collection.unobserve();
			this.ajax.restore();
			wp.a11y = this.a11y;
		}
	} );

	function resolveQuery( context, response ) {
		var request = context.requests[ context.requests.length - 1 ];

		request.deferred.resolveWith( request.query, [ response ] );
	}

	function waitForAnnouncement() {
		return new Promise( function( resolve ) {
			setTimeout( resolve, 250 );
		} );
	}

	QUnit.test( 'filter changes announce completed counts and empty results', function( assert ) {
		var context = this;

		// Underscore caches Date.now before Sinon installs its fake clock.
		this.clock.restore();
		this.collection.props.set( 'type', 'image' );
		resolveQuery( this, [ attachment ] );

		return waitForAnnouncement().then( function() {
			assert.ok( context.speak.calledOnceWithExactly( l10n.mediaFound.replace( '%d', 1 ) ), 'Announces the filter result count once.' );
			context.collection.props.set( 'type', 'audio' );
			resolveQuery( context, [] );
			return waitForAnnouncement();
		} ).then( function() {
			assert.strictEqual( context.speak.callCount, 2, 'Announces the second filter once.' );
			assert.ok( context.speak.calledWithExactly( l10n.noMedia ), 'Uses the generic empty-results message without a search.' );
		} );
	} );

	QUnit.test( 'search announcements wait for completed matching or empty results', function( assert ) {
		var context = this;

		this.clock.restore();
		this.collection.props.set( 'search', 'Landscape' );

		return waitForAnnouncement().then( function() {
			assert.notOk( context.speak.called, 'Does not announce an empty collection while loading.' );
			resolveQuery( context, [ attachment ] );
			return waitForAnnouncement();
		} ).then( function() {
			assert.ok( context.speak.calledOnceWithExactly( l10n.mediaFound.replace( '%d', 1 ) ), 'Announces only the completed matching results.' );
			context.collection.props.set( 'search', 'Missing' );
			resolveQuery( context, [] );
			return waitForAnnouncement();
		} ).then( function() {
			assert.strictEqual( context.speak.callCount, 2, 'Announces the completed empty search once.' );
			assert.ok( context.speak.calledWithExactly( l10n.noMediaTryNewSearch ), 'Uses the empty-search message.' );
		} );
	} );

	QUnit.test( 'excluded gallery results keep pagination usable and announcements accurate', function( assert ) {
		var context = this,
			response = _.times( wp.media.model.Query.defaultArgs.posts_per_page, function( index ) {
				return _.extend( {}, attachment, { id: 25104 + index } );
			} ),
			edit = new Backbone.Model( {
				library: new wp.media.model.Attachments( response.map( function( attributes ) {
					return wp.media.model.Attachment.get( attributes.id );
				} ) )
			} );

		this.clock.restore();
		this.gallery = new wp.media.controller.GalleryAdd( { library: this.collection, contentUserSetting: false } );
		this.gallery.frame = _.extend( { state: function() { return edit; } }, Backbone.Events );
		this.gallery.activate();
		this.collection.props.set( { type: 'image', search: 'Landscape' } );

		return waitForAnnouncement().then( function() {
			assert.notOk( context.speak.called, 'Does not announce results while loading.' );
			resolveQuery( context, response );
			return waitForAnnouncement();
		} ).then( function() {
			assert.strictEqual( context.collection.length, 0, 'Existing gallery items are excluded.' );
			assert.ok( context.collection.hasMore(), 'More pages remain after the completed response.' );
			assert.ok( context.speak.calledOnceWithExactly( wp.i18n.__( moreResultsMessage ).replace( '%d', 0 ) ), 'Announces zero displayed items and how to load more.' );
			if ( ! infiniteScrolling ) {
				assert.notOk( context.browser.loadMoreButton.$el.hasClass( 'hidden' ), 'The announced Load More button is available.' );
				context.browser.loadMoreButton.$el.trigger( 'click' );
			} else {
				context.collection.more();
			}
			resolveQuery( context, [] );
			return waitForAnnouncement();
		} ).then( function() {
			assert.strictEqual( context.speak.callCount, 2, 'Announces the exhausted query once.' );
			assert.ok( context.speak.calledWithExactly( l10n.noMediaTryNewSearch ), 'Announces no matches after all pages have loaded.' );
			if ( ! infiniteScrolling ) {
				assert.ok( context.browser.loadMoreButton.$el.hasClass( 'hidden' ), 'Hides Load More after the query is exhausted.' );
			}
		} );
	} );
} )();
