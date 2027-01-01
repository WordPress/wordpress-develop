/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

/**
 * Keeps the Widgets screen open when a single-widget screen link is activated.
 *
 * @param {import('@playwright/test').Page} page Page showing the Widgets screen.
 */
async function stayOnPage( page ) {
	await page.evaluate( () => {
		document.addEventListener(
			'click',
			( event ) => {
				if ( event.target.closest( '.widget-control-edit' ) ) {
					event.preventDefault();
				}
			},
			true
		);
	} );
}

test.describe( 'Classic widgets screen', () => {
	// The tests share the widgets set up below.
	test.describe.configure( { mode: 'serial' } );

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllWidgets();
		const created = await requestUtils.rest( {
			method: 'POST',
			path: 'wp/v2/widgets',
			data: {
				id_base: 'search',
				sidebar: 'sidebar-1',
				instance: { raw: {} },
			},
		} );
		await requestUtils.rest( {
			method: 'POST',
			path: 'wp/v2/sidebars/sidebar-1',
			data: { widgets: [ created.id ] },
		} );
	} );

	test.beforeEach( async ( { muPlugin, page, baseURL } ) => {
		// Other workers share the site, so only this page's requests get the classic screen.
		const key = randomUUID();
		await muPlugin.write(
			'classic-widgets-screen.php',
			`<?php
			if ( '${ key }' === ( $_COOKIE['e2e_classic_widgets'] ?? '' ) ) {
				add_filter( 'use_widgets_block_editor', '__return_false' );
			}`
		);
		await page
			.context()
			.addCookies( [
				{ name: 'e2e_classic_widgets', value: key, url: baseURL },
			] );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.deleteAllWidgets();
	} );

	for ( const [ column, label ] of [
		[ '#widgets-right', '.edit' ],
		[ '#available-widgets', '.add' ],
	] ) {
		test( `${ column } link is only shown on focus`, async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'widgets.php' );

			const link = page
				.locator( `${ column } .widget-control-edit` )
				.first();

			await expect( link ).toHaveClass( /screen-reader-text/ );
			await expect( link ).toHaveAttribute( 'href', /editwidget=/ );
			// boundingBox ignores clip-path, so check the clipping itself.
			await expect( link ).toHaveCSS( 'clip-path', 'inset(50%)' );

			await link.focus();

			await expect( link ).toHaveCSS( 'clip-path', 'none' );
			await expect( link ).not.toHaveCSS( 'box-shadow', 'none' );

			await link.hover();
			await expect( link ).toHaveCSS( 'border-left-width', '1px' );
			expect( ( await link.boundingBox() ).width ).toBeGreaterThan( 20 );
			expect(
				( await link.locator( label ).boundingBox() ).width
			).toBeGreaterThan( 10 );
		} );
	}

	for ( const column of [ '#widgets-right', '#available-widgets' ] ) {
		test( `${ column } link comes before the toggle in the focus order`, async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'widgets.php' );

			const widget = page.locator( `${ column } .widget` ).first();

			await widget.locator( '.widget-control-edit' ).focus();
			await page.keyboard.press( 'Tab' );

			await expect(
				widget.locator( 'button.widget-action' )
			).toBeFocused();
		} );
	}

	test( 'Accessibility Mode keeps the visible link', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'widgets.php' );
		// Wait for the load event, so the check runs after the widgets script would have.
		await Promise.all( [
			page.waitForURL( /widgets-access=on/ ),
			page.locator( '#access-on' ).click(),
		] );

		try {
			const link = page
				.locator( '#widgets-right .widget-control-edit' )
				.first();

			await expect( link ).not.toHaveClass( /screen-reader-text/ );
			await expect( link ).toBeVisible();
		} finally {
			await page.locator( '#access-off' ).click();
			await expect( page.locator( 'body' ) ).not.toHaveClass(
				/widgets_access/
			);
		}
	} );

	test( 'activating a link does not toggle its widget', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'widgets.php' );
		await stayOnPage( page );

		const widget = page.locator( '#widgets-right .widget' ).first();
		await widget.locator( '.widget-control-edit' ).focus();
		await page.keyboard.press( 'Enter' );
		await expect(
			widget.locator( 'button.widget-action' )
		).toHaveAttribute( 'aria-expanded', 'false' );

		await page
			.locator( '#available-widgets .widget .widget-control-edit' )
			.first()
			.focus();
		await page.keyboard.press( 'Enter' );
		await expect( page.locator( '#widgets-left' ) ).not.toHaveClass(
			/chooser/
		);
	} );

	test( 'links follow a widget added without a reload', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'widgets.php' );
		await page
			.locator( '#available-widgets .widget-top' )
			.filter( { hasText: 'Archives' } )
			.click();
		await page.locator( '.widgets-chooser-add' ).click();

		const added = page.locator( '#widgets-right .widget' ).last();
		await expect( added.locator( 'input.widget-id' ) ).toHaveValue(
			/^archives-\d+$/
		);
		const addedId = await added.locator( 'input.widget-id' ).inputValue();

		const addedLink = added.locator( '.widget-control-edit' );
		await addedLink.focus();
		await expect( addedLink ).toHaveAttribute(
			'href',
			new RegExp( `editwidget=${ addedId }&sidebar=sidebar-1&key=1$` )
		);
		await page.keyboard.press( 'Tab' );
		await expect( added.locator( 'button.widget-action' ) ).toBeFocused();

		const paletteWidget = page
			.locator( '#available-widgets .widget' )
			.filter( { hasText: 'Archives' } );
		const nextNumber = await paletteWidget
			.locator( 'input.multi_number' )
			.inputValue();
		// Assistive technology can activate a link without focusing it.
		await stayOnPage( page );
		await paletteWidget
			.locator( '.widget-control-edit' )
			.evaluate( ( link ) => link.click() );
		await expect(
			paletteWidget.locator( '.widget-control-edit' )
		).toHaveAttribute( 'href', new RegExp( `num=${ nextNumber }&` ) );
	} );
} );
