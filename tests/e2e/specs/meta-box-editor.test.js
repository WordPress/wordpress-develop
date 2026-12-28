/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

/**
 * Returns whether an editor still uses the iframe on screen, and the text that iframe shows.
 *
 * @param {import('@playwright/test').Page} page Page showing the editor.
 * @param {string}                          id   Editor ID.
 */
function editorState( page, id ) {
	return page.evaluate( ( editorId ) => {
		const editor = window.tinymce.get( editorId );
		const iframe = document.getElementById( editorId + '_ifr' );

		return {
			sameDoc:
				!! editor &&
				!! iframe &&
				editor.getDoc() === iframe.contentDocument,
			body: iframe ? iframe.contentDocument.body.textContent : '',
		};
	}, id );
}

/**
 * Types text into a Visual editor.
 *
 * @param {import('@playwright/test').Page} page Page showing the editor.
 * @param {string}                          id   Editor ID.
 * @param {string}                          text Text to type.
 */
async function typeInEditor( page, id, text ) {
	await page.frameLocator( `#${ id }_ifr` ).locator( 'body' ).click();
	await page.keyboard.type( text );
}

/**
 * Drags a meta box by its title onto another element.
 *
 * @param {import('@playwright/test').Page}    page   Page showing the meta boxes.
 * @param {string}                             boxId  ID of the meta box to drag.
 * @param {import('@playwright/test').Locator} target Element to drop on.
 */
async function dragBox( page, boxId, target ) {
	const from = await page.locator( `#${ boxId } .hndle` ).boundingBox();
	const to = await target.boundingBox();

	// Grabbing near the left edge keeps the pointer off the dragged copy's editor iframe, which would swallow the mouseup.
	await page.mouse.move( from.x + 5, from.y + from.height / 2 );
	await page.mouse.down();
	await page.mouse.move( to.x + 5, to.y + to.height / 2, { steps: 20 } );
	await page.mouse.up();
}

test.describe( 'Editors inside a moved meta box', () => {
	// Keeps every meta box on screen, so a drag can reach its drop target.
	test.use( { viewport: { width: 1280, height: 2000 } } );

	let errors;

	test.beforeEach( async ( { muPlugin, page, baseURL } ) => {
		errors = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );

		// Other workers share the site, so only this page's requests get the meta boxes.
		const key = randomUUID();
		await muPlugin.write(
			'meta-box-editors.php',
			`<?php
			if ( '${ key }' === ( $_COOKIE['e2e_meta_box_editors'] ?? '' ) ) {
				add_filter( 'use_block_editor_for_post', '__return_false' );
				add_filter( 'wp_default_editor', function () {
					return 'tinymce';
				} );
				add_filter( 'get_user_option_meta-box-order_post', '__return_false' );
				add_filter( 'get_user_option_closedpostboxes_post', '__return_false' );
				add_action( 'add_meta_boxes_post', function () {
					wp_enqueue_editor();
					add_meta_box( 'e2e-php-editor', 'PHP editor', function () {
						wp_editor( '', 'e2ephp' );
					} );
					add_meta_box( 'e2e-js-editor', 'JS editor', function () {
						echo '<textarea id="e2ejs"></textarea>';
					} );
					add_meta_box( 'e2e-plain', 'Plain', '__return_null' );
					add_meta_box( 'e2e-added-editor', 'Added editor', function () {
						echo '<textarea id="e2eadd"></textarea>';
					} );
				} );
				add_action( 'admin_print_footer_scripts', function () {
					echo '<script>jQuery( function () { wp.editor.initialize( "e2ejs", { tinymce: true, quicktags: true } ); } );</script>';
					echo '<script>jQuery( window ).on( "load", function () { tinymce.execCommand( "mceAddEditor", false, "e2eadd" ); } );</script>';
				}, 100 );
			}`
		);
		await page
			.context()
			.addCookies( [
				{ name: 'e2e_meta_box_editors', value: key, url: baseURL },
			] );
	} );

	test.afterEach( () => {
		expect( errors ).toEqual( [] );
	} );

	for ( const id of [ 'e2ephp', 'e2ejs' ] ) {
		const box = 'e2ephp' === id ? 'e2e-php-editor' : 'e2e-js-editor';

		test( `${ id } survives the Move down arrow`, async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'post-new.php' );
			await typeInEditor( page, id, 'Arrow text' );
			// The main content editor is outside the moved box.
			await page.evaluate( () => {
				window.contentEditor = window.tinymce.get( 'content' );
			} );

			await page.locator( `#${ box } .handle-order-lower` ).click();

			await expect
				.poll( () => editorState( page, id ) )
				.toEqual( { sameDoc: true, body: 'Arrow text' } );
			expect(
				await page.evaluate(
					() =>
						window.tinymce.get( 'content' ) === window.contentEditor
				)
			).toBe( true );
		} );

		test( `${ id } survives a drag within its column`, async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'post-new.php' );
			await typeInEditor( page, id, 'Drag text' );

			const boxes = page.locator( '#advanced-sortables > .postbox' );
			const before = await boxes.evaluateAll( ( els ) =>
				els.map( ( el ) => el.id )
			);

			const other =
				'e2ephp' === id ? '#e2e-js-editor' : '#e2e-php-editor';
			await dragBox( page, box, page.locator( other ) );
			await expect
				.poll( () =>
					boxes.evaluateAll( ( els ) => els.map( ( el ) => el.id ) )
				)
				.not.toEqual( before );
			await expect(
				page.locator( `#advanced-sortables #${ box }` )
			).toBeVisible();

			await expect
				.poll( () => editorState( page, id ) )
				.toEqual( { sameDoc: true, body: 'Drag text' } );
		} );

		test( `${ id } survives a drag to another column`, async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'post-new.php' );
			await typeInEditor( page, id, 'Column text' );
			await page.evaluate( () => {
				window.movedCount = 0;
				window.jQuery( document ).on( 'postbox-moved', () => {
					window.movedCount++;
				} );
			} );

			await dragBox( page, box, page.locator( '#postimagediv' ) );
			await expect(
				page.locator( `#side-sortables #${ box }` )
			).toBeVisible();
			expect( await page.evaluate( () => window.movedCount ) ).toBe( 1 );

			await expect
				.poll( () => editorState( page, id ) )
				.toEqual( { sameDoc: true, body: 'Column text' } );
		} );

		test( `${ id } moved in Code mode switches back to Visual`, async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'post-new.php' );
			await page.locator( `#${ id }-html` ).click();
			await page.locator( `#${ id }` ).fill( 'Code text' );

			await page.locator( `#${ box } .handle-order-lower` ).click();
			await page.locator( `#${ id }-tmce` ).click();

			await expect
				.poll( () => editorState( page, id ) )
				.toEqual( { sameDoc: true, body: 'Code text' } );
		} );
	}
	test( 'the Move up arrow into another area keeps the editor', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'post-new.php' );
		await typeInEditor( page, 'e2ephp', 'Area text' );
		await page.evaluate( () => {
			window.movedCount = 0;
			window.jQuery( document ).on( 'postbox-moved', () => {
				window.movedCount++;
			} );
		} );

		await page.locator( '#e2e-php-editor .handle-order-higher' ).click();
		await expect(
			page.locator( '#normal-sortables #e2e-php-editor' )
		).toBeVisible();

		await expect
			.poll( () => editorState( page, 'e2ephp' ) )
			.toEqual( { sameDoc: true, body: 'Area text' } );
		expect( await page.evaluate( () => window.movedCount ) ).toBe( 1 );
	} );

	test( 'an editor added with mceAddEditor survives the Move up arrow', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'post-new.php' );
		await page.waitForFunction(
			() => window.tinymce.get( 'e2eadd' )?.initialized
		);
		await typeInEditor( page, 'e2eadd', 'Added text' );

		await page.locator( '#e2e-added-editor .handle-order-higher' ).click();

		await expect
			.poll( () => editorState( page, 'e2eadd' ) )
			.toEqual( { sameDoc: true, body: 'Added text' } );
	} );

	test( 'an open box keeps its editor height after repeated moves', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'post-new.php' );
		const iframe = page.locator( '#e2ephp_ifr' );
		const height = await iframe.evaluate( ( el ) => el.style.height );

		for ( const arrow of [ 'lower', 'higher', 'lower' ] ) {
			await page
				.locator( `#e2e-php-editor .handle-order-${ arrow }` )
				.click();
			await expect
				.poll( () => editorState( page, 'e2ephp' ) )
				.toEqual( { sameDoc: true, body: '' } );
		}

		await expect( iframe ).toHaveCSS( 'height', height );
	} );

	test( 'a resized editor keeps its height through quick repeated moves', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'post-new.php' );
		await page.evaluate( () => {
			window.tinymce.get( 'e2ephp' ).theme.resizeTo( null, 600 );
			// Both moves land before the first re-created editor initializes.
			document
				.querySelector( '#e2e-php-editor .handle-order-lower' )
				.click();
			document
				.querySelector( '#e2e-php-editor .handle-order-higher' )
				.click();
		} );

		await page.waitForFunction(
			() => window.tinymce.get( 'e2ephp' )?.initialized
		);
		await expect( page.locator( '#e2ephp_ifr' ) ).toHaveCSS(
			'height',
			'600px'
		);

		// A later resize wins over the height carried through the quick moves.
		await page.evaluate( () =>
			window.tinymce.get( 'e2ephp' ).theme.resizeTo( null, 300 )
		);
		await page.locator( '#e2e-php-editor .handle-order-lower' ).click();
		await page.waitForFunction(
			() => window.tinymce.get( 'e2ephp' )?.initialized
		);
		await expect( page.locator( '#e2ephp_ifr' ) ).toHaveCSS(
			'height',
			'300px'
		);
	} );

	test( 'a collapsed box keeps its editor height', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'post-new.php' );
		const iframe = page.locator( '#e2ephp_ifr' );
		const height = await iframe.evaluate( ( el ) => el.style.height );

		await page.locator( '#e2e-php-editor .handlediv' ).click();
		await page.locator( '#e2e-php-editor .handle-order-lower' ).click();
		await page.locator( '#e2e-php-editor .handlediv' ).click();

		await expect
			.poll( () => editorState( page, 'e2ephp' ) )
			.toEqual( { sameDoc: true, body: '' } );
		await expect( iframe ).toHaveCSS( 'height', height );
	} );

	test( 'a Code mode resize carries over to Visual after a move', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'post-new.php' );
		await page.locator( '#e2ephp-html' ).click();
		await page.locator( '#e2ephp' ).evaluate( ( textarea ) => {
			textarea.style.height = '700px';
		} );

		await page.locator( '#e2e-php-editor .handle-order-lower' ).click();
		await page.locator( '#e2ephp-tmce' ).click();

		await expect
			.poll( () =>
				page
					.locator( '#e2ephp_ifr' )
					.evaluate( ( iframe ) => iframe.offsetHeight )
			)
			.toBeGreaterThan( 600 );
	} );
} );
