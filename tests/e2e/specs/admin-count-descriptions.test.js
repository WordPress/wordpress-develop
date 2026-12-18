/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

test.describe( 'Menu and toolbar count descriptions', () => {
	test( 'stay hidden when other styles target spans', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'index.php' );
		await page.addStyleTag( {
			content: '#wpadminbar span, #adminmenu span { display: inline; }',
		} );

		for ( const id of [
			'wp-admin-bar-comments-count-description',
			'wp-menu-comments-count-description',
		] ) {
			await expect( page.locator( `#${ id }` ) ).toHaveCSS(
				'display',
				'none'
			);
		}
	} );
} );
