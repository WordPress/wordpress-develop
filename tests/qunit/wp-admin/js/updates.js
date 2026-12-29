/*global QUnit, wp, sinon */
jQuery( function( $ ) {

	QUnit.module( 'wp.updates' );

	QUnit.test( 'Initially, the update lock should be false', function( assert ) {
		assert.strictEqual( wp.updates.ajaxLocked, false );
	});

	QUnit.test( 'The nonce should be set correctly', function( assert ) {
		assert.equal( wp.updates.ajaxNonce, window._wpUpdatesSettings.ajax_nonce );
	});

	QUnit.test( 'decrementCount correctly decreases the update number', function( assert ) {
		var menuItemCount  = $( '#menu-plugins' ).find( '.plugin-count' ).eq( 0 ).text();
		var screenReaderItemCount = $( '#wp-admin-bar-updates' ).find( '.screen-reader-text' ).text();
		var adminItemCount = $( '#wp-admin-bar-updates' ).find( '.ab-label' ).text();
		assert.equal( menuItemCount, 2, 'Initial value is correct' );
		assert.equal( screenReaderItemCount, '2 Plugin Updates', 'Initial value is correct' );
		assert.equal( adminItemCount, 2, 'Initial value is correct' );

		wp.updates.decrementCount( 'plugin' );

		// Re-read these values.
		menuItemCount  = $( '#menu-plugins' ).find( '.plugin-count' ).eq( 0 ).text();
		screenReaderItemCount = $( '#wp-admin-bar-updates' ).find( '.screen-reader-text' ).text();
		adminItemCount = $( '#wp-admin-bar-updates' ).find( '.ab-label' ).text();
		assert.equal( menuItemCount, 1 );

		// @todo: Update screen reader count.
		// Should the screenReader count change? Is that announced to the user?
		// assert.equal( screenReaderItemCount, '1 Plugin Update' );
		assert.equal( adminItemCount, 1 );
	});

	QUnit.test( '`beforeunload` should only fire when locked', function( assert ) {
		wp.updates.ajaxLocked = false;
		assert.notOk( wp.updates.beforeunload(), '`beforeunload` should not fire.' );
		wp.updates.ajaxLocked = true;
		assert.equal( wp.updates.beforeunload(), window._wpUpdatesSettings.l10n.beforeunload, '`beforeunload` should equal the localized `beforeunload` string.' );
		wp.updates.ajaxLocked = false;
	});

	// FTP creds... exist?
	// Admin notice?

	QUnit.module( 'wp.updates.plugins', {
		beforeEach: function() {
			this.oldPagenow = window.pagenow;
			window.pagenow = 'plugins';
			sinon.spy( jQuery, 'ajax' );
		},
		afterEach: function() {
			window.pagenow = this.oldPagenow;
			wp.updates.ajaxLocked = false;
			wp.updates.queue = [];
			jQuery.ajax.restore();
		}
	} );

	QUnit.test( 'Update lock is set when plugins are updating', function( assert ) {
		wp.updates.updatePlugin( {
			plugin: 'test/test.php',
			slug: 'test'
		} );
		assert.strictEqual( wp.updates.ajaxLocked, true );
	});

	QUnit.test( 'Plugins are queued when the lock is set', function( assert ) {
		var value = [
			{
				action: 'update-plugin',
				data: {
					plugin: 'test/test.php',
					slug: 'test',
					success: null,
					error: null
				}
			}
		];

		wp.updates.ajaxLocked = true;
		wp.updates.updatePlugin( {
			plugin: 'test/test.php',
			slug: 'test',
			success: null,
			error: null
		} );

		assert.deepEqual( wp.updates.queue, value );
	});

	QUnit.test( 'If plugins are installing (lock is set), the beforeUnload function should fire', function( assert ) {
		wp.updates.updatePlugin( {
			plugin: 'test/test.php',
			slug: 'test'
		} );
		assert.equal( wp.updates.beforeunload(), window._wpUpdatesSettings.l10n.beforeunload );
	} );

	QUnit.test( 'Starting a plugin update should call the update API', function( assert ) {
		wp.updates.updatePlugin( {
			plugin: 'test/test.php',
			slug: 'test'
		} );
		assert.ok( jQuery.ajax.calledOnce );
		assert.equal( jQuery.ajax.getCall( 0 ).args[0].url, '/wp-admin/admin-ajax.php' );
		assert.equal( jQuery.ajax.getCall( 0 ).args[0].data.action, 'update-plugin' );
		assert.equal( jQuery.ajax.getCall( 0 ).args[0].data.slug, 'test' );
	} );

	QUnit.test( 'Installing a plugin should call the API', function( assert ) {
		wp.updates.installPlugin( { slug: 'jetpack' } );
		assert.ok( jQuery.ajax.calledOnce );
		assert.equal( jQuery.ajax.getCall( 0 ).args[0].url, '/wp-admin/admin-ajax.php' );
		assert.equal( jQuery.ajax.getCall( 0 ).args[0].data.action, 'install-plugin' );
		assert.equal( jQuery.ajax.getCall( 0 ).args[0].data.slug, 'jetpack' );
	} );

	QUnit.test( 'Deleting a plugin should call the API', function( assert ) {
		wp.updates.deletePlugin( { slug: 'jetpack', plugin: 'jetpack/jetpack.php' } );
		assert.ok( jQuery.ajax.calledOnce );
		assert.equal( jQuery.ajax.getCall( 0 ).args[0].url, '/wp-admin/admin-ajax.php' );
		assert.equal( jQuery.ajax.getCall( 0 ).args[0].data.action, 'delete-plugin' );
		assert.equal( jQuery.ajax.getCall( 0 ).args[0].data.slug, 'jetpack' );
	} );

	QUnit.test( 'Deleting a plugin should update the counts of custom plugin groups', function( assert ) {
		var plugins = window._wpUpdatesSettings.plugins;

		$( '#qunit-fixture' ).append(
			'<script type="text/html" id="tmpl-item-deleted-row"><tr class="plugin-deleted-tr"><td colspan="{{ data.colspan }}"></td></tr></script>' +
			'<ul class="subsubsub">' +
				'<li class="all"><a href="#">All <span class="count">(3)</span></a> |</li>' +
				'<li class="inactive"><a href="#">Inactive <span class="count">(2)</span></a> |</li>' +
				'<li class="demo_group"><a href="#">Demo Group <span class="count">(2)</span></a> |</li>' +
				'<li class="single_group"><a href="#">Single Group <span class="count">(1)</span></a></li>' +
			'</ul>' +
			'<form id="bulk-action-form"><table><tbody id="the-list">' +
				'<tr data-plugin="custom-a/custom-a.php"><td></td></tr>' +
			'</tbody></table></form>'
		);

		window._wpUpdatesSettings.plugins = {
			all: [ 'custom-a/custom-a.php', 'custom-b/custom-b.php', 'other/other.php' ],
			inactive: [ 'custom-a/custom-a.php', 'other/other.php' ],
			demo_group: [ 'custom-a/custom-a.php', 'custom-b/custom-b.php' ],
			single_group: [ 'custom-a/custom-a.php' ]
		};

		// Run the fade out callback right away.
		sinon.stub( $.fn, 'fadeOut' ).callsFake( function( speed, callback ) {
			return this.each( callback );
		} );

		wp.updates.deletePluginSuccess( { slug: 'custom-a', plugin: 'custom-a/custom-a.php', pluginName: 'Custom A' } );

		$.fn.fadeOut.restore();

		assert.equal( $( '.subsubsub .all .count' ).text(), '(2)', 'The All count should go down.' );
		assert.equal( $( '.subsubsub .inactive .count' ).text(), '(1)', 'The Inactive count should go down only once.' );
		assert.equal( $( '.subsubsub .demo_group .count' ).text(), '(1)', 'The custom group count should go down.' );
		assert.strictEqual( $( '.subsubsub .single_group' ).length, 0, 'An empty custom group should be removed.' );
		assert.strictEqual( $( '.subsubsub .all' ).text(), 'All (2) |', 'Separators between views should be kept.' );
		assert.strictEqual( $( '.subsubsub .demo_group' ).text(), 'Demo Group (1)', 'The new last view should not end with a separator.' );
		assert.deepEqual( window._wpUpdatesSettings.plugins.demo_group, [ 'custom-b/custom-b.php' ], 'The deleted plugin should be removed from the custom group.' );

		window._wpUpdatesSettings.plugins = plugins;
	} );

	QUnit.test( 'Deleting a plugin should only remove the view of an emptied custom group', function( assert ) {
		var plugins = window._wpUpdatesSettings.plugins;

		$( '#qunit-fixture' ).append(
			'<script type="text/html" id="tmpl-item-deleted-row"><tr class="plugin-deleted-tr"><td colspan="{{ data.colspan }}"></td></tr></script>' +
			'<ul class="subsubsub">' +
				'<li class="all"><a href="#">All <span class="count">(2)</span></a> |</li>' +
				'<li class="count"><a href="#">Count <span class="count">(1)</span></a></li>' +
			'</ul>' +
			'<form id="bulk-action-form"><table><tbody id="the-list">' +
				'<tr data-plugin="custom-a/custom-a.php"><td></td></tr>' +
			'</tbody></table></form>'
		);

		// A group key that matches the class of the count elements.
		window._wpUpdatesSettings.plugins = {
			all: [ 'custom-a/custom-a.php', 'other/other.php' ],
			count: [ 'custom-a/custom-a.php' ]
		};

		sinon.stub( $.fn, 'fadeOut' ).callsFake( function( speed, callback ) {
			return this.each( callback );
		} );

		wp.updates.deletePluginSuccess( { slug: 'custom-a', plugin: 'custom-a/custom-a.php', pluginName: 'Custom A' } );

		$.fn.fadeOut.restore();

		assert.strictEqual( $( '.subsubsub > li.count' ).length, 0, 'The emptied group view should be removed.' );
		assert.strictEqual( $( '.subsubsub .all' ).text(), 'All (1)', 'The All view should keep its count.' );

		window._wpUpdatesSettings.plugins = plugins;
	} );

	// QUnit.test( 'A successful update changes the message?', function( assert ) {} );
	// QUnit.test( 'A failed update changes the message?', function( assert ) {} );

	QUnit.module( 'wp.updates.themes', {
		beforeEach: function() {
			this.oldPagenow = window.pagenow;
			window.pagenow = 'themes';
			sinon.spy( jQuery, 'ajax' );
		},
		afterEach: function() {
			window.pagenow = this.oldPagenow;
			wp.updates.ajaxLocked = false;
			wp.updates.queue = [];
			jQuery.ajax.restore();
		}
	} );

	QUnit.test( 'Update lock is set when themes are updating', function( assert ) {
		wp.updates.updateTheme( 'twentyeleven' );
		assert.strictEqual( wp.updates.ajaxLocked, true );
	});

	QUnit.test( 'If themes are installing (lock is set), the beforeUnload function should fire', function( assert ) {
		wp.updates.updateTheme( { slug: 'twentyeleven' } );
		assert.equal( wp.updates.beforeunload(), window._wpUpdatesSettings.l10n.beforeunload );
	} );

	QUnit.test( 'Starting a theme update should call the update API', function( assert ) {
		wp.updates.updateTheme( { slug: 'twentyeleven' } );
		assert.ok( jQuery.ajax.calledOnce );
		assert.equal( jQuery.ajax.getCall( 0 ).args[0].url, '/wp-admin/admin-ajax.php' );
		assert.equal( jQuery.ajax.getCall( 0 ).args[0].data.action, 'update-theme' );
		assert.equal( jQuery.ajax.getCall( 0 ).args[0].data.slug, 'twentyeleven' );
	} );

	QUnit.test( 'Installing a theme should call the API', function( assert ) {
		wp.updates.installTheme( { slug: 'twentyeleven' } );
		assert.ok( jQuery.ajax.calledOnce );
		assert.equal( jQuery.ajax.getCall( 0 ).args[0].url, '/wp-admin/admin-ajax.php' );
		assert.equal( jQuery.ajax.getCall( 0 ).args[0].data.action, 'install-theme' );
		assert.equal( jQuery.ajax.getCall( 0 ).args[0].data.slug, 'twentyeleven' );
	} );

	QUnit.test( 'Deleting a theme should call the API', function( assert ) {
		wp.updates.deleteTheme( { slug: 'twentyeleven' } );
		assert.ok( jQuery.ajax.calledOnce );
		assert.equal( jQuery.ajax.getCall( 0 ).args[0].url, '/wp-admin/admin-ajax.php' );
		assert.equal( jQuery.ajax.getCall( 0 ).args[0].data.action, 'delete-theme' );
		assert.equal( jQuery.ajax.getCall( 0 ).args[0].data.slug, 'twentyeleven' );
	} );

	// QUnit.test( 'A successful update changes the message?', function( assert ) {} );
	// QUnit.test( 'A failed update changes the message?', function( assert ) {} );

	QUnit.module( 'wp.updates.batch', {
		beforeEach: function() {
			this.oldPagenow = window.pagenow;
			this.oldBatchSize = wp.updates.batchSize;
			this.oldShouldRequestCreds = wp.updates.shouldRequestFilesystemCredentials;
			this.oldUpdatePlugin = wp.updates.updatePlugin;
			this.oldUpdateTheme = wp.updates.updateTheme;
			window.pagenow = 'plugins';
			this.ajaxStub = sinon.stub( jQuery, 'ajax' ).callsFake( function() {
				return $.Deferred();
			} );
		},
		afterEach: function() {
			window.pagenow = this.oldPagenow;
			wp.updates.batchSize = this.oldBatchSize;
			wp.updates.shouldRequestFilesystemCredentials = this.oldShouldRequestCreds;
			wp.updates.updatePlugin = this.oldUpdatePlugin;
			wp.updates.updateTheme = this.oldUpdateTheme;
			wp.updates.ajaxLocked = false;
			wp.updates.queue = [];
			$( document ).off( '.qunitBatch' );
			jQuery.ajax.restore();
		}
	} );

	QUnit.test( 'queueChecker keeps a single queued plugin update on update-plugin', function( assert ) {
		wp.updates.queue = [
			{ action: 'update-plugin', data: { plugin: 'a/a.php', slug: 'a' } }
		];

		wp.updates.queueChecker();

		assert.ok( this.ajaxStub.calledOnce );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.action, 'update-plugin' );
		assert.strictEqual( wp.updates.queue.length, 0 );
	} );

	QUnit.test( 'queueChecker batches consecutive plugin updates up to batchSize', function( assert ) {
		wp.updates.batchSize = 2;
		wp.updates.queue = [
			{ action: 'update-plugin', data: { plugin: 'a/a.php', slug: 'a' } },
			{ action: 'update-plugin', data: { plugin: 'b/b.php', slug: 'b' } },
			{ action: 'update-plugin', data: { plugin: 'c/c.php', slug: 'c' } },
			{ action: 'delete-plugin', data: { plugin: 'd/d.php', slug: 'd' } }
		];

		wp.updates.queueChecker();

		assert.ok( this.ajaxStub.calledOnce );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.action, 'update-plugins' );
		assert.deepEqual(
			this.ajaxStub.getCall( 0 ).args[ 0 ].data.plugins,
			[
				{ plugin: 'a/a.php', slug: 'a' },
				{ plugin: 'b/b.php', slug: 'b' }
			]
		);
		assert.strictEqual( wp.updates.queue.length, 2 );
		assert.strictEqual( wp.updates.queue[ 0 ].data.slug, 'c' );
	} );

	QUnit.test( 'queueChecker does not batch plugin jobs with custom payload keys', function( assert ) {
		wp.updates.queue = [
			{ action: 'update-plugin', data: { plugin: 'a/a.php', slug: 'a', custom: '1' } },
			{ action: 'update-plugin', data: { plugin: 'b/b.php', slug: 'b' } }
		];

		wp.updates.queueChecker();

		assert.ok( this.ajaxStub.calledOnce );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.action, 'update-plugin' );
		assert.strictEqual( wp.updates.queue.length, 1 );
	} );

	QUnit.test( 'updatePlugins dispatches mixed results and missing items without throwing on plugins screen', function( assert ) {
		var deferred = $.Deferred(),
			successSpy = sinon.spy(),
			errorSpy = sinon.spy(),
			errorEvents = [];

		this.ajaxStub.returns( deferred );

		$( '#qunit-fixture' ).append(
			'<table><tbody>' +
				'<tr class="update" data-plugin="b/b.php" data-slug="b"><td class="plugin-title"><strong>Plugin B</strong></td></tr>' +
				'<tr class="plugin-update-tr" data-plugin="b/b.php" data-slug="b"><td><div class="update-message notice-warning"><p>Update</p></div></td></tr>' +
			'</tbody></table>'
		);

		$( document ).on( 'wp-plugin-update-error.qunitBatch', function( event, response ) {
			errorEvents.push( response.slug );
		} );

		wp.updates.updatePlugins( [
			{ plugin: 'a/a.php', slug: 'a', success: successSpy, error: errorSpy },
			{ plugin: 'b/b.php', slug: 'b' },
			{ plugin: 'c/c.php', slug: 'c', success: successSpy, error: errorSpy }
		] );

		deferred.resolve( {
			success: true,
			data: {
				update: 'plugin',
				results: [
					{ success: true, data: { update: 'plugin', plugin: 'a/a.php', slug: 'a', newVersion: 'Version 2.0' } },
					{ success: false, data: { update: 'plugin', plugin: 'b/b.php', slug: 'b', pluginName: 'Plugin B', errorMessage: 'Boom' } }
				]
			}
		} );

		$( document ).off( 'wp-plugin-update-error.qunitBatch' );

		assert.ok( successSpy.calledOnce );
		assert.strictEqual( successSpy.getCall( 0 ).args[ 0 ].slug, 'a' );
		assert.deepEqual( errorEvents, [ 'b' ], 'updatePluginError should complete and fire wp-plugin-update-error on plugins screen.' );
		assert.ok( errorSpy.calledOnce, 'Missing batch item should invoke its error callback.' );
		assert.strictEqual( errorSpy.getCall( 0 ).args[ 0 ].slug, 'c' );
		assert.strictEqual( wp.updates.ajaxLocked, false );
	} );

	QUnit.test( 'updatePlugins re-queues only pending items on mid-batch credential error', function( assert ) {
		var deferred = $.Deferred(),
			successSpy = sinon.spy(),
			errorSpy = sinon.spy(),
			requestCredsStub = sinon.stub( wp.updates, 'requestFilesystemCredentials' ),
			showErrorStub = sinon.stub( wp.updates, 'showErrorInCredentialsForm' );

		this.ajaxStub.returns( deferred );
		wp.updates.shouldRequestFilesystemCredentials = true;

		wp.updates.updatePlugins( [
			{ plugin: 'a/a.php', slug: 'a', success: successSpy, error: errorSpy },
			{ plugin: 'b/b.php', slug: 'b', success: successSpy, error: errorSpy },
			{ plugin: 'c/c.php', slug: 'c', success: successSpy, error: errorSpy }
		] );

		deferred.resolve( {
			success: false,
			data: {
				update: 'plugin',
				errorCode: 'unable_to_connect_to_filesystem',
				errorMessage: 'Bad credentials.',
				results: [
					{ success: true, data: { update: 'plugin', plugin: 'a/a.php', slug: 'a' } },
					{ success: false, data: { update: 'plugin', plugin: 'b/b.php', slug: 'b', errorCode: 'unable_to_connect_to_filesystem', errorMessage: 'Bad credentials.' } },
					{ success: false, data: { update: 'plugin', plugin: 'c/c.php', slug: 'c', errorCode: 'unable_to_connect_to_filesystem', errorMessage: 'Bad credentials.' } }
				]
			}
		} );

		requestCredsStub.restore();
		showErrorStub.restore();

		assert.ok( successSpy.calledOnce );
		assert.strictEqual( successSpy.getCall( 0 ).args[ 0 ].slug, 'a' );
		assert.ok( errorSpy.notCalled );
		assert.strictEqual( wp.updates.ajaxLocked, true );
		assert.strictEqual( wp.updates.queue.length, 2 );
		assert.strictEqual( wp.updates.queue[ 0 ].action, 'update-plugin' );
		assert.strictEqual( wp.updates.queue[ 0 ].data.slug, 'b' );
		assert.strictEqual( wp.updates.queue[ 0 ].data.errorCode, undefined );
		assert.strictEqual( wp.updates.queue[ 1 ].action, 'update-plugin' );
		assert.strictEqual( wp.updates.queue[ 1 ].data.slug, 'c' );
		assert.ok( requestCredsStub.calledOnce );
	} );

	QUnit.test( 'updatePlugins queues individual jobs when locked', function( assert ) {
		wp.updates.ajaxLocked = true;

		wp.updates.updatePlugins( [
			{ plugin: 'a/a.php', slug: 'a' },
			{ plugin: 'b/b.php', slug: 'b' }
		] );

		assert.ok( this.ajaxStub.notCalled );
		assert.strictEqual( wp.updates.queue.length, 2 );
		assert.strictEqual( wp.updates.queue[ 0 ].action, 'update-plugin' );
		assert.strictEqual( wp.updates.queue[ 1 ].action, 'update-plugin' );
	} );

	QUnit.test( 'queueChecker batches theme updates on themes-network and speaks once, but skips customize', function( assert ) {
		var oldA11y = wp.a11y,
			speakSpy = sinon.spy();

		wp.a11y = { speak: speakSpy };

		try {
			window.pagenow = 'themes-network';
			wp.updates.queue = [
				{ action: 'update-theme', data: { plugin: undefined, slug: 'theme-a' } },
				{ action: 'update-theme', data: { plugin: undefined, slug: 'theme-b' } }
			];

			wp.updates.queueChecker();

			assert.ok( this.ajaxStub.calledOnce );
			assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.action, 'update-themes' );
			assert.deepEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.slugs, [ 'theme-a', 'theme-b' ] );
			assert.ok( speakSpy.calledOnce );
		} finally {
			wp.a11y = oldA11y;
		}

		wp.updates.ajaxLocked = false;
		window.pagenow = 'customize';
		wp.updates.queue = [
			{ action: 'update-theme', data: { slug: 'theme-a' } },
			{ action: 'update-theme', data: { slug: 'theme-b' } }
		];

		wp.updates.queueChecker();

		assert.ok( this.ajaxStub.calledTwice );
		assert.strictEqual( this.ajaxStub.getCall( 1 ).args[ 0 ].data.action, 'update-theme' );
		assert.strictEqual( wp.updates.queue.length, 1 );
	} );

	QUnit.test( 'updateThemes fans out top-level non-credential errors to each item', function( assert ) {
		var deferred = $.Deferred(),
			errorSpy = sinon.spy();

		window.pagenow = 'themes-network';
		this.ajaxStub.returns( deferred );

		wp.updates.updateThemes( [
			{ slug: 'theme-a', error: errorSpy },
			{ slug: 'theme-b', error: errorSpy }
		] );

		deferred.resolve( {
			success: false,
			data: {
				update: 'theme',
				errorMessage: 'Not allowed.'
			}
		} );

		assert.ok( errorSpy.calledTwice );
		assert.strictEqual( errorSpy.getCall( 0 ).args[ 0 ].slug, 'theme-a' );
		assert.strictEqual( errorSpy.getCall( 1 ).args[ 0 ].slug, 'theme-b' );
		assert.strictEqual( errorSpy.getCall( 0 ).args[ 0 ].errorMessage, 'Not allowed.' );
	} );

	QUnit.test( 'queueChecker disables batching when batchSize is 1', function( assert ) {
		wp.updates.batchSize = 1;
		wp.updates.queue = [
			{ action: 'update-plugin', data: { plugin: 'a/a.php', slug: 'a' } },
			{ action: 'update-plugin', data: { plugin: 'b/b.php', slug: 'b' } }
		];

		wp.updates.queueChecker();

		assert.ok( this.ajaxStub.calledOnce );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.action, 'update-plugin' );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.slug, 'a' );
		assert.strictEqual( wp.updates.queue.length, 1 );
	} );

	QUnit.test( 'queueChecker skips batching when updatePlugin or updateTheme is overridden', function( assert ) {
		var pluginSpy = sinon.spy(),
			themeSpy = sinon.spy();

		wp.updates.updatePlugin = pluginSpy;
		wp.updates.queue = [
			{ action: 'update-plugin', data: { plugin: 'a/a.php', slug: 'a' } },
			{ action: 'update-plugin', data: { plugin: 'b/b.php', slug: 'b' } }
		];

		wp.updates.queueChecker();

		assert.ok( pluginSpy.calledOnce );
		assert.strictEqual( pluginSpy.getCall( 0 ).args[ 0 ].slug, 'a' );
		assert.ok( this.ajaxStub.notCalled );
		assert.strictEqual( wp.updates.queue.length, 1 );

		window.pagenow = 'themes-network';
		wp.updates.updateTheme = themeSpy;
		wp.updates.queue = [
			{ action: 'update-theme', data: { slug: 'theme-a' } },
			{ action: 'update-theme', data: { slug: 'theme-b' } }
		];

		wp.updates.queueChecker();

		assert.ok( themeSpy.calledOnce );
		assert.strictEqual( themeSpy.getCall( 0 ).args[ 0 ].slug, 'theme-a' );
		assert.ok( this.ajaxStub.notCalled );
		assert.strictEqual( wp.updates.queue.length, 1 );
	} );

	QUnit.test( 'updatePlugins splits items mutated by wp-plugin-updating in order without re-firing', function( assert ) {
		var deferreds = [],
			events = [],
			mutated = {},
			$adminBar = $( '<div id="wp-admin-bar-updates"></div>' ).appendTo( '#qunit-fixture' ),
			onSuccess = function() {
				$adminBar.removeClass( 'spin' );
			};

		this.ajaxStub.callsFake( function() {
			var d = $.Deferred();
			deferreds.push( d );
			return d;
		} );

		$( document ).on( 'wp-plugin-updating.qunitBatch', function( event, args ) {
			events.push( args.slug );
			if ( mutated[ args.slug ] ) {
				args.custom_param = 'yes';
			}
		} );

		// Case 1: first item mutated -> [a*] alone, then [b, c] batched.
		mutated = { a: true };
		wp.updates.queue = [
			{ action: 'update-plugin', data: { plugin: 'a/a.php', slug: 'a', success: onSuccess } },
			{ action: 'update-plugin', data: { plugin: 'b/b.php', slug: 'b', success: onSuccess } },
			{ action: 'update-plugin', data: { plugin: 'c/c.php', slug: 'c', success: onSuccess } }
		];

		wp.updates.queueChecker();

		assert.strictEqual( this.ajaxStub.callCount, 1 );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.action, 'update-plugin' );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.slug, 'a' );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.custom_param, 'yes' );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.prepared, undefined );
		assert.deepEqual( events, [ 'a' ], 'Remaining items are not prepared until dispatched.' );

		deferreds[ 0 ].resolve( { success: true, data: { update: 'plugin', plugin: 'a/a.php', slug: 'a' } } );

		assert.strictEqual( this.ajaxStub.callCount, 2 );
		assert.strictEqual( this.ajaxStub.getCall( 1 ).args[ 0 ].data.action, 'update-plugins' );
		assert.deepEqual(
			this.ajaxStub.getCall( 1 ).args[ 0 ].data.plugins,
			[
				{ plugin: 'b/b.php', slug: 'b' },
				{ plugin: 'c/c.php', slug: 'c' }
			]
		);

		deferreds[ 1 ].resolve( {
			success: true,
			data: {
				update: 'plugin',
				results: [
					{ success: true, data: { update: 'plugin', plugin: 'b/b.php', slug: 'b' } },
					{ success: true, data: { update: 'plugin', plugin: 'c/c.php', slug: 'c' } }
				]
			}
		} );

		assert.deepEqual( events, [ 'a', 'b', 'c' ] );
		assert.strictEqual( wp.updates.queue.length, 0 );

		// Case 2: middle item mutated -> [a, b] batched, then c* alone (no re-fire), then [d, e] batched.
		events = [];
		mutated = { c: true };
		wp.updates.queue = [
			{ action: 'update-plugin', data: { plugin: 'a/a.php', slug: 'a', success: onSuccess } },
			{ action: 'update-plugin', data: { plugin: 'b/b.php', slug: 'b', success: onSuccess } },
			{ action: 'update-plugin', data: { plugin: 'c/c.php', slug: 'c', success: onSuccess } },
			{ action: 'update-plugin', data: { plugin: 'd/d.php', slug: 'd', success: onSuccess } },
			{ action: 'update-plugin', data: { plugin: 'e/e.php', slug: 'e', success: onSuccess } }
		];

		wp.updates.queueChecker();

		assert.strictEqual( this.ajaxStub.callCount, 3 );
		assert.strictEqual( this.ajaxStub.getCall( 2 ).args[ 0 ].data.action, 'update-plugins' );
		assert.deepEqual(
			this.ajaxStub.getCall( 2 ).args[ 0 ].data.plugins,
			[
				{ plugin: 'a/a.php', slug: 'a' },
				{ plugin: 'b/b.php', slug: 'b' }
			]
		);
		assert.deepEqual( events, [ 'a', 'b', 'c' ] );

		deferreds[ 2 ].resolve( {
			success: true,
			data: {
				update: 'plugin',
				results: [
					{ success: true, data: { update: 'plugin', plugin: 'a/a.php', slug: 'a' } },
					{ success: true, data: { update: 'plugin', plugin: 'b/b.php', slug: 'b' } }
				]
			}
		} );

		assert.strictEqual( this.ajaxStub.callCount, 4 );
		assert.strictEqual( this.ajaxStub.getCall( 3 ).args[ 0 ].data.action, 'update-plugin' );
		assert.strictEqual( this.ajaxStub.getCall( 3 ).args[ 0 ].data.slug, 'c' );
		assert.strictEqual( this.ajaxStub.getCall( 3 ).args[ 0 ].data.custom_param, 'yes' );
		assert.strictEqual( this.ajaxStub.getCall( 3 ).args[ 0 ].data.prepared, undefined );
		assert.ok( $adminBar.hasClass( 'spin' ), 'Admin bar spinner stays active for deferred prepared plugin job.' );
		assert.deepEqual( events, [ 'a', 'b', 'c' ], 'wp-plugin-updating should not fire a second time for c.' );

		deferreds[ 3 ].resolve( { success: true, data: { update: 'plugin', plugin: 'c/c.php', slug: 'c' } } );

		assert.strictEqual( this.ajaxStub.callCount, 5 );
		assert.strictEqual( this.ajaxStub.getCall( 4 ).args[ 0 ].data.action, 'update-plugins' );
		assert.deepEqual(
			this.ajaxStub.getCall( 4 ).args[ 0 ].data.plugins,
			[
				{ plugin: 'd/d.php', slug: 'd' },
				{ plugin: 'e/e.php', slug: 'e' }
			]
		);

		deferreds[ 4 ].resolve( {
			success: true,
			data: {
				update: 'plugin',
				results: [
					{ success: true, data: { update: 'plugin', plugin: 'd/d.php', slug: 'd' } },
					{ success: true, data: { update: 'plugin', plugin: 'e/e.php', slug: 'e' } }
				]
			}
		} );

		assert.deepEqual( events, [ 'a', 'b', 'c', 'd', 'e' ] );
		assert.strictEqual( wp.updates.queue.length, 0 );

		// Case 3: single compatible prefix before mutated item -> a alone, then b* alone, then c alone.
		events = [];
		mutated = { b: true };
		wp.updates.queue = [
			{ action: 'update-plugin', data: { plugin: 'a/a.php', slug: 'a', success: onSuccess } },
			{ action: 'update-plugin', data: { plugin: 'b/b.php', slug: 'b', success: onSuccess } },
			{ action: 'update-plugin', data: { plugin: 'c/c.php', slug: 'c', success: onSuccess } }
		];

		wp.updates.queueChecker();

		assert.strictEqual( this.ajaxStub.callCount, 6 );
		assert.strictEqual( this.ajaxStub.getCall( 5 ).args[ 0 ].data.action, 'update-plugin' );
		assert.strictEqual( this.ajaxStub.getCall( 5 ).args[ 0 ].data.slug, 'a' );

		deferreds[ 5 ].resolve( { success: true, data: { update: 'plugin', plugin: 'a/a.php', slug: 'a' } } );

		assert.strictEqual( this.ajaxStub.callCount, 7 );
		assert.strictEqual( this.ajaxStub.getCall( 6 ).args[ 0 ].data.action, 'update-plugin' );
		assert.strictEqual( this.ajaxStub.getCall( 6 ).args[ 0 ].data.slug, 'b' );
		assert.strictEqual( this.ajaxStub.getCall( 6 ).args[ 0 ].data.custom_param, 'yes' );

		deferreds[ 6 ].resolve( { success: true, data: { update: 'plugin', plugin: 'b/b.php', slug: 'b' } } );

		assert.strictEqual( this.ajaxStub.callCount, 8 );
		assert.strictEqual( this.ajaxStub.getCall( 7 ).args[ 0 ].data.action, 'update-plugin' );
		assert.strictEqual( this.ajaxStub.getCall( 7 ).args[ 0 ].data.slug, 'c' );
		assert.deepEqual( events, [ 'a', 'b', 'c' ] );
	} );

	QUnit.test( 'updateThemes splits items mutated by wp-theme-updating in order without re-firing', function( assert ) {
		var deferreds = [],
			events = [],
			onSuccess = sinon.spy();

		window.pagenow = 'themes-network';

		this.ajaxStub.callsFake( function() {
			var d = $.Deferred();
			deferreds.push( d );
			return d;
		} );

		$( document ).on( 'wp-theme-updating.qunitBatch', function( event, args ) {
			events.push( args.slug );
			if ( 'theme-b' === args.slug ) {
				args.custom_param = 'yes';
			}
		} );

		wp.updates.queue = [
			{ action: 'update-theme', data: { plugin: undefined, slug: 'theme-a', success: onSuccess } },
			{ action: 'update-theme', data: { plugin: undefined, slug: 'theme-b', success: onSuccess } },
			{ action: 'update-theme', data: { plugin: undefined, slug: 'theme-c', success: onSuccess } },
			{ action: 'update-theme', data: { plugin: undefined, slug: 'theme-d', success: onSuccess } }
		];

		wp.updates.queueChecker();

		assert.strictEqual( this.ajaxStub.callCount, 1 );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.action, 'update-theme' );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.slug, 'theme-a' );

		deferreds[ 0 ].resolve( { success: true, data: { update: 'theme', slug: 'theme-a' } } );

		assert.strictEqual( this.ajaxStub.callCount, 2 );
		assert.strictEqual( this.ajaxStub.getCall( 1 ).args[ 0 ].data.action, 'update-theme' );
		assert.strictEqual( this.ajaxStub.getCall( 1 ).args[ 0 ].data.slug, 'theme-b' );
		assert.strictEqual( this.ajaxStub.getCall( 1 ).args[ 0 ].data.custom_param, 'yes' );
		assert.strictEqual( this.ajaxStub.getCall( 1 ).args[ 0 ].data.prepared, undefined );

		deferreds[ 1 ].resolve( { success: true, data: { update: 'theme', slug: 'theme-b' } } );

		assert.strictEqual( this.ajaxStub.callCount, 3 );
		assert.strictEqual( this.ajaxStub.getCall( 2 ).args[ 0 ].data.action, 'update-themes' );
		assert.deepEqual( this.ajaxStub.getCall( 2 ).args[ 0 ].data.slugs, [ 'theme-c', 'theme-d' ] );
		assert.deepEqual( events, [ 'theme-a', 'theme-b', 'theme-c', 'theme-d' ] );
		assert.strictEqual( wp.updates.queue.length, 0 );
	} );

	QUnit.module( 'wp.updates.batchInstall', {
		beforeEach: function() {
			this.oldPagenow = window.pagenow;
			this.oldBatchSize = wp.updates.batchSize;
			this.oldShouldRequestCreds = wp.updates.shouldRequestFilesystemCredentials;
			this.oldInstallPlugin = wp.updates.installPlugin;
			this.oldInstallTheme = wp.updates.installTheme;
			window.pagenow = 'plugin-install';
			this.ajaxStub = sinon.stub( jQuery, 'ajax' ).callsFake( function() {
				return $.Deferred();
			} );
		},
		afterEach: function() {
			window.pagenow = this.oldPagenow;
			wp.updates.batchSize = this.oldBatchSize;
			wp.updates.shouldRequestFilesystemCredentials = this.oldShouldRequestCreds;
			wp.updates.installPlugin = this.oldInstallPlugin;
			wp.updates.installTheme = this.oldInstallTheme;
			wp.updates.ajaxLocked = false;
			wp.updates.queue = [];
			$( document ).off( '.qunitBatchInstall' );
			jQuery.ajax.restore();
		}
	} );

	QUnit.test( 'queueChecker keeps a single queued plugin installation on install-plugin', function( assert ) {
		wp.updates.queue = [
			{ action: 'install-plugin', data: { slug: 'a' } }
		];

		wp.updates.queueChecker();

		assert.ok( this.ajaxStub.calledOnce );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.action, 'install-plugin' );
		assert.strictEqual( wp.updates.queue.length, 0 );
	} );

	QUnit.test( 'queueChecker batches consecutive plugin installations up to batchSize', function( assert ) {
		wp.updates.batchSize = 2;
		wp.updates.queue = [
			{ action: 'install-plugin', data: { slug: 'a' } },
			{ action: 'install-plugin', data: { slug: 'b' } },
			{ action: 'install-plugin', data: { slug: 'c' } }
		];

		wp.updates.queueChecker();

		assert.ok( this.ajaxStub.calledOnce );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.action, 'install-plugins' );
		assert.deepEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.slugs, [ 'a', 'b' ] );
		assert.strictEqual( wp.updates.queue.length, 1 );
		assert.strictEqual( wp.updates.queue[ 0 ].data.slug, 'c' );
	} );

	QUnit.test( 'queueChecker does not batch plugin installations with extra payload keys', function( assert ) {
		wp.updates.queue = [
			{ action: 'install-plugin', data: { slug: 'a', pagenow: 'import' } },
			{ action: 'install-plugin', data: { slug: 'b' } }
		];

		wp.updates.queueChecker();

		assert.ok( this.ajaxStub.calledOnce );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.action, 'install-plugin' );
		assert.strictEqual( wp.updates.queue.length, 1 );
	} );

	QUnit.test( 'queueChecker does not batch theme installations in the Customizer', function( assert ) {
		window.pagenow = 'customize';
		wp.updates.queue = [
			{ action: 'install-theme', data: { slug: 'a' } },
			{ action: 'install-theme', data: { slug: 'b' } }
		];

		wp.updates.queueChecker();

		assert.ok( this.ajaxStub.calledOnce );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.action, 'install-theme' );
		assert.strictEqual( wp.updates.queue.length, 1 );
	} );

	QUnit.test( 'queueChecker batches consecutive theme installations', function( assert ) {
		window.pagenow = 'theme-install';
		wp.updates.queue = [
			{ action: 'install-theme', data: { slug: 'a' } },
			{ action: 'install-theme', data: { slug: 'b' } }
		];

		wp.updates.queueChecker();

		assert.ok( this.ajaxStub.calledOnce );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.action, 'install-themes' );
		assert.deepEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.slugs, [ 'a', 'b' ] );
		assert.strictEqual( wp.updates.queue.length, 0 );
	} );

	QUnit.test( 'installPlugins dispatches per-item results and missing items', function( assert ) {
		var deferred = $.Deferred(),
			successSpy = sinon.spy(),
			errorSpy = sinon.spy();

		this.ajaxStub.returns( deferred );

		wp.updates.installPlugins( [
			{ slug: 'a', success: successSpy, error: errorSpy },
			{ slug: 'b', success: successSpy, error: errorSpy },
			{ slug: 'c', success: successSpy, error: errorSpy }
		] );

		deferred.resolve( {
			success: true,
			data: {
				install: 'plugin',
				results: [
					{ success: true, data: { install: 'plugin', slug: 'a', pluginName: 'Plugin A' } },
					{ success: false, data: { install: 'plugin', slug: 'b', errorMessage: 'Boom' } }
				]
			}
		} );

		assert.ok( successSpy.calledOnce );
		assert.strictEqual( successSpy.getCall( 0 ).args[ 0 ].slug, 'a' );
		assert.ok( errorSpy.calledTwice );
		assert.strictEqual( errorSpy.getCall( 0 ).args[ 0 ].errorMessage, 'Boom' );
		assert.strictEqual( errorSpy.getCall( 1 ).args[ 0 ].slug, 'c', 'Missing batch item should invoke its error callback.' );
		assert.strictEqual( errorSpy.getCall( 1 ).args[ 0 ].install, 'plugin', 'The fallback error should use the installation payload shape.' );
		assert.strictEqual( typeof errorSpy.getCall( 1 ).args[ 0 ].update, 'undefined' );
		assert.strictEqual( wp.updates.ajaxLocked, false );
	} );

	QUnit.test( 'queueChecker disables install batching when batchSize is 1', function( assert ) {
		wp.updates.batchSize = 1;
		wp.updates.queue = [
			{ action: 'install-plugin', data: { slug: 'a' } },
			{ action: 'install-plugin', data: { slug: 'b' } }
		];

		wp.updates.queueChecker();

		assert.ok( this.ajaxStub.calledOnce );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.action, 'install-plugin' );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.slug, 'a' );
		assert.strictEqual( wp.updates.queue.length, 1 );
	} );

	QUnit.test( 'queueChecker skips batching when installPlugin or installTheme is overridden', function( assert ) {
		var pluginSpy = sinon.spy(),
			themeSpy = sinon.spy();

		wp.updates.installPlugin = pluginSpy;
		wp.updates.queue = [
			{ action: 'install-plugin', data: { slug: 'a' } },
			{ action: 'install-plugin', data: { slug: 'b' } }
		];

		wp.updates.queueChecker();

		assert.ok( pluginSpy.calledOnce );
		assert.strictEqual( pluginSpy.getCall( 0 ).args[ 0 ].slug, 'a' );
		assert.ok( this.ajaxStub.notCalled );
		assert.strictEqual( wp.updates.queue.length, 1 );

		window.pagenow = 'theme-install';
		wp.updates.installTheme = themeSpy;
		wp.updates.queue = [
			{ action: 'install-theme', data: { slug: 'theme-a' } },
			{ action: 'install-theme', data: { slug: 'theme-b' } }
		];

		wp.updates.queueChecker();

		assert.ok( themeSpy.calledOnce );
		assert.strictEqual( themeSpy.getCall( 0 ).args[ 0 ].slug, 'theme-a' );
		assert.ok( this.ajaxStub.notCalled );
		assert.strictEqual( wp.updates.queue.length, 1 );
	} );

	QUnit.test( 'installPlugins splits items mutated by wp-plugin-installing in order without re-firing', function( assert ) {
		var deferreds = [],
			events = [],
			onSuccess = sinon.spy();

		this.ajaxStub.callsFake( function() {
			var d = $.Deferred();
			deferreds.push( d );
			return d;
		} );

		$( document ).on( 'wp-plugin-installing.qunitBatchInstall', function( event, args ) {
			events.push( args.slug );
			if ( 'b' === args.slug ) {
				args.custom_param = 'yes';
			}
		} );

		wp.updates.queue = [
			{ action: 'install-plugin', data: { slug: 'a', success: onSuccess } },
			{ action: 'install-plugin', data: { slug: 'b', success: onSuccess } },
			{ action: 'install-plugin', data: { slug: 'c', success: onSuccess } },
			{ action: 'install-plugin', data: { slug: 'd', success: onSuccess } }
		];

		wp.updates.queueChecker();

		assert.strictEqual( this.ajaxStub.callCount, 1 );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.action, 'install-plugin' );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.slug, 'a' );

		deferreds[ 0 ].resolve( { success: true, data: { install: 'plugin', slug: 'a' } } );

		assert.strictEqual( this.ajaxStub.callCount, 2 );
		assert.strictEqual( this.ajaxStub.getCall( 1 ).args[ 0 ].data.action, 'install-plugin' );
		assert.strictEqual( this.ajaxStub.getCall( 1 ).args[ 0 ].data.slug, 'b' );
		assert.strictEqual( this.ajaxStub.getCall( 1 ).args[ 0 ].data.custom_param, 'yes' );
		assert.strictEqual( this.ajaxStub.getCall( 1 ).args[ 0 ].data.prepared, undefined );
		assert.deepEqual( events, [ 'a', 'b' ], 'wp-plugin-installing should not fire a second time for b.' );

		deferreds[ 1 ].resolve( { success: true, data: { install: 'plugin', slug: 'b' } } );

		assert.strictEqual( this.ajaxStub.callCount, 3 );
		assert.strictEqual( this.ajaxStub.getCall( 2 ).args[ 0 ].data.action, 'install-plugins' );
		assert.deepEqual( this.ajaxStub.getCall( 2 ).args[ 0 ].data.slugs, [ 'c', 'd' ] );
		assert.deepEqual( events, [ 'a', 'b', 'c', 'd' ] );
		assert.strictEqual( wp.updates.queue.length, 0 );
	} );

	QUnit.test( 'installThemes splits items mutated by wp-theme-installing in order without re-firing', function( assert ) {
		var deferreds = [],
			events = [],
			onSuccess = sinon.spy();

		window.pagenow = 'theme-install';

		this.ajaxStub.callsFake( function() {
			var d = $.Deferred();
			deferreds.push( d );
			return d;
		} );

		$( document ).on( 'wp-theme-installing.qunitBatchInstall', function( event, args ) {
			events.push( args.slug );
			if ( 'theme-b' === args.slug ) {
				args.custom_param = 'yes';
			}
		} );

		wp.updates.queue = [
			{ action: 'install-theme', data: { slug: 'theme-a', success: onSuccess } },
			{ action: 'install-theme', data: { slug: 'theme-b', success: onSuccess } },
			{ action: 'install-theme', data: { slug: 'theme-c', success: onSuccess } },
			{ action: 'install-theme', data: { slug: 'theme-d', success: onSuccess } }
		];

		wp.updates.queueChecker();

		assert.strictEqual( this.ajaxStub.callCount, 1 );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.action, 'install-theme' );
		assert.strictEqual( this.ajaxStub.getCall( 0 ).args[ 0 ].data.slug, 'theme-a' );

		deferreds[ 0 ].resolve( { success: true, data: { install: 'theme', slug: 'theme-a' } } );

		assert.strictEqual( this.ajaxStub.callCount, 2 );
		assert.strictEqual( this.ajaxStub.getCall( 1 ).args[ 0 ].data.action, 'install-theme' );
		assert.strictEqual( this.ajaxStub.getCall( 1 ).args[ 0 ].data.slug, 'theme-b' );
		assert.strictEqual( this.ajaxStub.getCall( 1 ).args[ 0 ].data.custom_param, 'yes' );
		assert.strictEqual( this.ajaxStub.getCall( 1 ).args[ 0 ].data.prepared, undefined );
		assert.deepEqual( events, [ 'theme-a', 'theme-b' ], 'wp-theme-installing should not fire a second time for theme-b.' );

		deferreds[ 1 ].resolve( { success: true, data: { install: 'theme', slug: 'theme-b' } } );

		assert.strictEqual( this.ajaxStub.callCount, 3 );
		assert.strictEqual( this.ajaxStub.getCall( 2 ).args[ 0 ].data.action, 'install-themes' );
		assert.deepEqual( this.ajaxStub.getCall( 2 ).args[ 0 ].data.slugs, [ 'theme-c', 'theme-d' ] );
		assert.deepEqual( events, [ 'theme-a', 'theme-b', 'theme-c', 'theme-d' ] );
		assert.strictEqual( wp.updates.queue.length, 0 );
	} );

	QUnit.test( 'installPlugins re-queues pending items on filesystem credential failure', function( assert ) {
		var deferred = $.Deferred(),
			successSpy = sinon.spy(),
			errorSpy = sinon.spy(),
			credsStub = sinon.stub( wp.updates, 'requestFilesystemCredentials' );

		wp.updates.shouldRequestFilesystemCredentials = true;
		this.ajaxStub.returns( deferred );

		wp.updates.installPlugins( [
			{ slug: 'a', success: successSpy, error: errorSpy },
			{ slug: 'b', success: successSpy, error: errorSpy },
			{ slug: 'c', success: successSpy, error: errorSpy }
		] );

		deferred.resolve( {
			success: false,
			data: {
				install: 'plugin',
				errorCode: 'unable_to_connect_to_filesystem',
				errorMessage: 'Unable to connect.',
				results: [
					{ success: true, data: { install: 'plugin', slug: 'a', pluginName: 'Plugin A' } },
					{ success: false, data: { install: 'plugin', slug: 'b', errorCode: 'unable_to_connect_to_filesystem', errorMessage: 'Unable to connect.' } },
					{ success: false, data: { install: 'plugin', slug: 'c', errorCode: 'unable_to_connect_to_filesystem', errorMessage: 'Unable to connect.' } }
				]
			}
		} );

		assert.ok( successSpy.calledOnce );
		assert.strictEqual( successSpy.getCall( 0 ).args[ 0 ].slug, 'a' );
		assert.ok( errorSpy.notCalled );
		assert.ok( credsStub.calledOnce );
		assert.strictEqual( wp.updates.queue.length, 2 );
		assert.strictEqual( wp.updates.queue[ 0 ].action, 'install-plugin' );
		assert.strictEqual( wp.updates.queue[ 0 ].data.slug, 'b' );
		assert.strictEqual( wp.updates.queue[ 1 ].action, 'install-plugin' );
		assert.strictEqual( wp.updates.queue[ 1 ].data.slug, 'c' );
		assert.strictEqual( wp.updates.ajaxLocked, true );

		credsStub.restore();
	} );
});
