/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';
import { signIn } from '../fixtures/user';

test.describe( 'Quick Draft', () => {
	// Recent Drafts and the author-filtered post list show only this user's posts.
	test.use( { storageState: { cookies: [], origins: [] } } );
	let userId;

	test.beforeEach( async ( { page, userFactory } ) => {
		userId = undefined;
		const { user, username, password } = await userFactory.create( {
			roles: [ 'administrator' ],
		} );
		userId = user.id;
		await signIn( page, username, password );
		await expect(
			page.getByRole( 'heading', { name: 'Dashboard', exact: true } )
		).toBeVisible();
	} );

	// Deleting the user would move its saved drafts to the trash.
	test.afterEach( async ( { requestUtils } ) => {
		// Without an author, the query would match other workers' drafts.
		if ( ! userId ) {
			return;
		}
		const drafts = await requestUtils.rest( {
			path: '/wp/v2/posts',
			params: { author: userId, status: 'draft', per_page: 100 },
		} );
		for ( const draft of drafts ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/posts/${ draft.id }`,
				params: { force: true },
			} );
		}
	} );

	test( 'should allow Quick Draft to be created with Title and Content', async ( {
	   admin,
	   page
	} ) => {
		await admin.visitAdminPage( '/' );

		// Wait for the Quick Draft title field to appear.
		const draftTitleField = page.locator(
			'#quick-press'
		).getByRole( 'textbox', { name: 'Title' } );

		await expect( draftTitleField ).toBeVisible();

		// Focus and fill in a title.
		await draftTitleField.fill( 'Quick Draft test title' );

		// Wait for the Quick Draft content textarea to appear.
		const quickDraftContentTextarea = page.locator(
			'#quick-press'
		).getByRole( 'textbox', { name: 'Content' } );

		await expect( quickDraftContentTextarea ).toBeVisible();

		// Focus and fill in some content.
		await quickDraftContentTextarea.fill( 'Quick Draft test content' );

		// Wait for the Save Draft button to appear and click it.
		const saveDraftButton = page.locator(
			'#quick-press'
		).getByRole( 'button', { name: 'Save Draft' } );

		await expect( saveDraftButton ).toBeVisible();
		await saveDraftButton.click();

		// Check that the new draft title appears in the 'Your Recent Drafts' section.
		await expect(
			page.getByRole( 'link', {
				name: 'Edit “Quick Draft test title”',
				exact: true,
			} )
		).toHaveText( 'Quick Draft test title' );

		// Check that the new draft content appears in the 'Your Recent Drafts' section.
		await expect(
			page.getByText( 'Quick Draft test content', { exact: true } )
		).toBeVisible();

		// Check that the new draft appears in the Posts page.
		await admin.visitAdminPage( '/edit.php', `author=${ userId }` );

		await expect(
			page
				.getByRole( 'row' )
				.filter( {
					has: page.getByRole( 'link', {
						name: 'Quick Draft test title',
						exact: true,
					} ),
				} )
				.getByText( 'Draft', { exact: true } )
		).toBeVisible();
	} );

	test( 'should prevent Quick Draft from being created without Title and Content', async ( {
		 admin,
		 page
	} ) => {
		await admin.visitAdminPage( '/' );

		// Wait for the Save Draft button to appear and click it.
		const saveDraftButton = page.locator(
			'#quick-press'
		).getByRole( 'button', { name: 'Save Draft' } );

		await expect( saveDraftButton ).toBeVisible();
		await saveDraftButton.click();

		// Check that an admin notice with ARIA role 'alert' appears.
		await expect(
			page.locator( '#quick-press' ).getByRole( 'alert' )
		).toHaveText( 'Cannot create a draft post with empty title and content.' );

		// Check that no new draft appears in the Posts page.
		await admin.visitAdminPage( '/edit.php', `author=${ userId }` );

		await expect(
			page.getByRole( 'cell', { name: 'No posts found.' } )
		).toBeVisible();
	} );

	test( 'should allow Quick Draft to be created with only the Title', async ( {
		 admin,
		 page
	} ) => {
		await admin.visitAdminPage( '/' );

		// Wait for the Quick Draft title field to appear.
		const quickDraftTitleField = page.locator(
			'#quick-press'
		).getByRole( 'textbox', { name: 'Title' } );

		await expect( quickDraftTitleField ).toBeVisible();

		// Focus and fill in a title.
		await quickDraftTitleField.fill( 'Quick Draft test title' );

		// Wait for the Save Draft button to appear and click it.
		const saveDraftButton = page.locator(
			'#quick-press'
		).getByRole( 'button', { name: 'Save Draft' } );

		await expect( saveDraftButton ).toBeVisible();
		await saveDraftButton.click();

		// Check that the new draft title appears in the 'Your Recent Drafts' section.
		await expect(
			page.getByRole( 'link', {
				name: 'Edit “Quick Draft test title”',
				exact: true,
			} )
		).toHaveText( 'Quick Draft test title' );

		// Check that the new draft appears in the Posts page.
		await admin.visitAdminPage( '/edit.php', `author=${ userId }` );

		await expect(
			page
				.getByRole( 'row' )
				.filter( {
					has: page.getByRole( 'link', {
						name: 'Quick Draft test title',
						exact: true,
					} ),
				} )
				.getByText( 'Draft', { exact: true } )
		).toBeVisible();
	} );

	test( 'should allow Quick Draft to be created with only the Content', async ( {
		 admin,
		 page
	} ) => {
		await admin.visitAdminPage( '/' );

		// Wait for the Quick Draft content textarea to appear.
		const quickDraftContentTextarea = page.locator(
			'#quick-press'
		).getByRole( 'textbox', { name: 'Content' } );

		await expect( quickDraftContentTextarea ).toBeVisible();

		// Focus and fill in some content.
		await quickDraftContentTextarea.fill( 'Quick Draft test content' );

		// Wait for the Save Draft button to appear and click it.
		const saveDraftButton = page.locator(
			'#quick-press'
		).getByRole( 'button', { name: 'Save Draft' } );

		await expect( saveDraftButton ).toBeVisible();
		await saveDraftButton.click();

		// Check that the new draft title appears in the 'Your Recent Drafts' section.
		await expect(
			page.getByRole( 'link', { name: 'Edit “(no title)”', exact: true } )
		).toHaveText( '(no title)' );

		await expect(
			page.getByText( 'Quick Draft test content', { exact: true } )
		).toBeVisible();

		// Check that the new draft appears in the Posts page.
		await admin.visitAdminPage( '/edit.php', `author=${ userId }` );

		await expect(
			page
				.getByRole( 'row' )
				.filter( {
					has: page.getByRole( 'link', { name: '(no title)' } ),
				} )
				.getByText( 'Draft', { exact: true } )
		).toBeVisible();
	} );

	test( 'should keep the Title and Content when the form is rejected', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( '/' );

		const quickPress = page.locator( '#quick-press' );
		const title = quickPress.getByRole( 'textbox', { name: 'Title' } );
		const content = quickPress.getByRole( 'textbox', { name: 'Content' } );

		await title.fill( 'Quick Draft test title' );
		await content.fill( 'Quick Draft test content' );

		// An outdated nonce, as after signing in again in another tab.
		await quickPress
			.locator( 'input[name="_wpnonce"]' )
			.evaluate( ( input ) => ( input.value = 'outdated' ) );

		await quickPress.getByRole( 'button', { name: 'Save Draft' } ).click();

		await expect( quickPress.getByRole( 'alert' ) ).toHaveText(
			'Unable to submit this form, please refresh and try again.'
		);
		await expect( title ).toHaveValue( 'Quick Draft test title' );
		await expect( content ).toHaveValue( 'Quick Draft test content' );
	} );

	test( 'should keep the Title and Content when the session has expired', async ( {
		admin,
		context,
		page,
	} ) => {
		await admin.visitAdminPage( '/' );

		const quickPress = page.locator( '#quick-press' );
		const title = quickPress.getByRole( 'textbox', { name: 'Title' } );
		const content = quickPress.getByRole( 'textbox', { name: 'Content' } );
		const saveDraftButton = quickPress.getByRole( 'button', {
			name: 'Save Draft',
		} );

		await title.fill( 'Quick Draft test title' );
		await content.fill( 'Quick Draft test content' );

		// The request is redirected to the login screen.
		await context.clearCookies();
		await saveDraftButton.click();

		await expect( quickPress.getByRole( 'alert' ) ).toHaveText(
			'An error occurred. Please try again.'
		);
		await expect( title ).toHaveValue( 'Quick Draft test title' );
		await expect( content ).toHaveValue( 'Quick Draft test content' );
		await expect( saveDraftButton ).toBeEnabled();
		await expect( title ).toBeFocused();
	} );

	test( 'should keep the Title and Content when the request fails', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( '/' );

		const quickPress = page.locator( '#quick-press' );
		const title = quickPress.getByRole( 'textbox', { name: 'Title' } );
		const content = quickPress.getByRole( 'textbox', { name: 'Content' } );
		const saveDraftButton = quickPress.getByRole( 'button', {
			name: 'Save Draft',
		} );

		await title.fill( 'Quick Draft test title' );
		await content.fill( 'Quick Draft test content' );

		await page.route( '**/wp-admin/post.php', ( route ) => route.abort() );
		await saveDraftButton.click();

		await expect( quickPress.getByRole( 'alert' ) ).toHaveText(
			'An error occurred. Please try again.'
		);
		await expect( title ).toHaveValue( 'Quick Draft test title' );
		await expect( content ).toHaveValue( 'Quick Draft test content' );
		await expect( saveDraftButton ).toBeEnabled();
		await expect( title ).toBeFocused();
	} );
} );

// Wait for the matching save before reloading, rather than racing the Ajax request.
async function saveDashboardPreference( page, action, change ) {
	const [ response ] = await Promise.all( [
		page.waitForResponse(
			( result ) =>
				new URL( result.url() ).pathname.endsWith(
					'/admin-ajax.php'
				) &&
				new URLSearchParams( result.request().postData() || '' ).get(
					'action'
				) === action
		),
		change(),
	] );
	expect( response.ok() ).toBe( true );
}

test.describe( 'Dashboard preferences', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );
	let dashboard;

	test.beforeEach( async ( { page, userFactory, baseURL } ) => {
		const { username, password } = await userFactory.create( {
			roles: [ 'administrator' ],
		} );
		dashboard = page;
		await signIn( dashboard, username, password );
		await expect(
			dashboard.getByRole( 'heading', { name: 'Dashboard', exact: true } )
		).toBeVisible();
		// Set a known Welcome state for this user's first visit without altering shared preferences.
		const response = await dashboard.request.get(
			new URL( 'wp-admin/index.php?welcome=1', baseURL ).href
		);
		expect( response.ok() ).toBe( true );
		await response.dispose();
		await dashboard.goto( new URL( 'wp-admin/index.php', baseURL ).href );
	} );

	test( 'keeps the Welcome panel dismissed after reload', async () => {
		const panel = dashboard.locator( '#welcome-panel' );
		await expect( panel ).toBeVisible();
		await saveDashboardPreference( dashboard, 'update-welcome-panel', () =>
			dashboard
				.getByRole( 'link', {
					name: 'Dismiss the welcome panel',
					exact: true,
				} )
				.click()
		);
		await expect( panel ).toBeHidden();
		await dashboard.reload();
		await expect( panel ).toBeHidden();
		await dashboard
			.getByRole( 'button', { name: 'Screen Options', exact: true } )
			.click();
		await expect(
			dashboard.getByLabel( 'Welcome', { exact: true } )
		).not.toBeChecked();
	} );

	test( 'saves Welcome visibility from Screen Options', async () => {
		const panel = dashboard.locator( '#welcome-panel' );
		await expect( panel ).toBeVisible();
		await dashboard
			.getByRole( 'button', { name: 'Screen Options', exact: true } )
			.click();
		const checkbox = dashboard.getByLabel( 'Welcome', { exact: true } );
		await saveDashboardPreference( dashboard, 'update-welcome-panel', () =>
			checkbox.uncheck()
		);
		await expect( panel ).toBeHidden();
		await dashboard.reload();
		await expect( panel ).toBeHidden();
		await dashboard
			.getByRole( 'button', { name: 'Screen Options', exact: true } )
			.click();
		await expect( checkbox ).not.toBeChecked();
		await saveDashboardPreference( dashboard, 'update-welcome-panel', () =>
			checkbox.check()
		);
		await expect( panel ).toBeVisible();
		await dashboard.reload();
		await expect( panel ).toBeVisible();
	} );

	test( 'saves widget visibility from Screen Options', async () => {
		const widget = dashboard.locator( '#dashboard_right_now' );
		await expect( widget ).toBeVisible();
		await dashboard
			.getByRole( 'button', { name: 'Screen Options', exact: true } )
			.click();
		const checkbox = dashboard.getByRole( 'checkbox', {
			name: 'At a Glance',
			exact: true,
		} );
		await saveDashboardPreference( dashboard, 'closed-postboxes', () =>
			checkbox.uncheck()
		);
		await expect( widget ).toBeHidden();
		await dashboard.reload();
		await expect( widget ).toBeHidden();
		await dashboard
			.getByRole( 'button', { name: 'Screen Options', exact: true } )
			.click();
		await expect( checkbox ).not.toBeChecked();
		await saveDashboardPreference( dashboard, 'closed-postboxes', () =>
			checkbox.check()
		);
		await expect( widget ).toBeVisible();
		await dashboard.reload();
		await expect( widget ).toBeVisible();
	} );

	test( 'saves a widget collapse and expansion', async () => {
		const widget = dashboard.locator( '#dashboard_right_now' );
		const content = widget.locator( '#wp-version-message' );
		const toggle = widget.getByRole( 'button', {
			name: 'Show or hide panel',
			exact: true,
		} );
		await expect( content ).toBeVisible();
		await saveDashboardPreference( dashboard, 'closed-postboxes', () =>
			toggle.click()
		);
		await expect( content ).toBeHidden();
		await dashboard.reload();
		await expect( content ).toBeHidden();
		await saveDashboardPreference( dashboard, 'closed-postboxes', () =>
			toggle.click()
		);
		await expect( content ).toBeVisible();
		await dashboard.reload();
		await expect( content ).toBeVisible();
	} );

	test( 'saves widget order after moving down and up', async () => {
		await dashboard
			.getByRole( 'button', { name: 'Screen Options', exact: true } )
			.click();
		const reordering = dashboard.locator( '#meta-box-reordering' );
		if ( ! ( await reordering.isChecked() ) ) {
			await saveDashboardPreference(
				dashboard,
				'meta-box-reordering',
				() => reordering.check()
			);
		}
		await dashboard
			.getByRole( 'button', { name: 'Screen Options', exact: true } )
			.click();
		const widget = dashboard.locator( '#dashboard_right_now' );
		const normal = dashboard.locator( '#normal-sortables > .postbox' );
		const originalOrder = await normal.evaluateAll( ( boxes ) =>
			boxes.map( ( box ) => box.id )
		);
		const index = originalOrder.indexOf( 'dashboard_right_now' );
		expect( index ).toBeGreaterThanOrEqual( 0 );
		expect( index ).toBeLessThan( originalOrder.length - 1 );
		const movedOrder = [ ...originalOrder ];
		[ movedOrder[ index ], movedOrder[ index + 1 ] ] = [
			movedOrder[ index + 1 ],
			movedOrder[ index ],
		];
		await saveDashboardPreference( dashboard, 'meta-box-order', () =>
			widget
				.getByRole( 'button', { name: 'Move down', exact: true } )
				.click()
		);
		await dashboard.reload();
		expect(
			await normal.evaluateAll( ( boxes ) =>
				boxes.map( ( box ) => box.id )
			)
		).toEqual( movedOrder );
		await saveDashboardPreference( dashboard, 'meta-box-order', () =>
			widget
				.getByRole( 'button', { name: 'Move up', exact: true } )
				.click()
		);
		await dashboard.reload();
		expect(
			await normal.evaluateAll( ( boxes ) =>
				boxes.map( ( box ) => box.id )
			)
		).toEqual( originalOrder );
	} );
} );
