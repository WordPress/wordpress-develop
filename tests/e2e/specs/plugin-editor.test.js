/**
 * External dependencies
 */
import { mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { PLUGINS } from '../utils/locks';

test.describe( 'Plugin file editor', { lock: PLUGINS }, () => {
	const documentRoot = join( process.cwd(), process.env.LOCAL_DIR ?? 'src' );
	const pluginSlug = 'e2e-editable-extensions';
	const pluginDirectory = join( documentRoot, 'wp-content/plugins', pluginSlug );
	const muPluginFile = join(
		documentRoot,
		'wp-content/mu-plugins/e2e-disallow-php-editing.php'
	);
	const readmeMarker = 'E2E editable readme marker';

	test.beforeAll( async () => {
		mkdirSync( pluginDirectory, { recursive: true } );
		writeFileSync(
			join( pluginDirectory, `${ pluginSlug }.php` ),
			'<?php\n/**\n * Plugin Name: E2E Editable Extensions\n */\n'
		);
		writeFileSync( join( pluginDirectory, 'readme.txt' ), readmeMarker );
		writeFileSync(
			muPluginFile,
			"<?php\nadd_filter( 'editable_extensions', static fn ( $types ) => array_values( array_diff( $types, array( 'php' ) ) ) );\n"
		);
	} );

	test.afterAll( async () => {
		rmSync( muPluginFile, { force: true } );
		rmSync( pluginDirectory, { recursive: true, force: true } );
	} );

	test( 'should open the first editable file when the main plugin file is not editable', async ( {
		admin,
		page,
	} ) => {
		// A Docker file share can take a moment to show the new files.
		await expect( async () => {
			await admin.visitAdminPage(
				'plugin-editor.php',
				`plugin=${ pluginSlug }/${ pluginSlug }.php`
			);
			await expect( page.locator( '#newcontent' ) ).toHaveValue(
				new RegExp( readmeMarker ),
				{ timeout: 1000 }
			);
		} ).toPass( { timeout: 10_000 } );

		await expect(
			page.getByText( 'Files of this type are not editable.' )
		).toHaveCount( 0 );

		const fileTree = page.locator( '#templateside' );
		await expect( fileTree.getByText( 'readme.txt' ) ).toBeVisible();
		await expect(
			fileTree.getByText( `${ pluginSlug }.php` )
		).toHaveCount( 0 );
	} );
} );
