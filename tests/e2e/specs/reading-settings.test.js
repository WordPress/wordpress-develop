import { test, expect } from '../fixtures';
import { READING_SETTINGS } from '../utils/locks';

test.describe( 'Settings -> Reading', { lock: READING_SETTINGS }, () => {
	test( 'Saves post counts and syndication feed display option', async ( {
		admin,
		page,
		siteOptions,
	} ) => {
		await siteOptions.remember( [
			'posts_per_page',
			'posts_per_rss',
			'rss_use_excerpt',
		] );

		await admin.visitAdminPage( 'options-reading.php' );

		const postsPerPage = page.locator( '#posts_per_page' );
		const postsPerRss = page.locator( '#posts_per_rss' );
		const rssUseExcerpt = page.locator( '#rss-use-excerpt' );

		await postsPerPage.fill( '5' );
		await postsPerRss.fill( '7' );
		await rssUseExcerpt.check();

		await page.getByRole( 'button', { name: 'Save Changes' } ).click();

		await expect(
			page.locator( '#setting-error-settings_updated' )
		).toContainText( 'Settings saved.' );
		await expect( postsPerPage ).toHaveValue( '5' );
		await expect( postsPerRss ).toHaveValue( '7' );
		await expect( rssUseExcerpt ).toBeChecked();
	} );

	test( 'Discouraging search engines outputs noindex robots meta tag on the front end', async ( {
		admin,
		page,
		siteOptions,
	} ) => {
		await siteOptions.remember( [ 'blog_public' ] );

		await admin.visitAdminPage( 'options-reading.php' );

		const blogPublic = page.locator( '#blog_public' );
		await blogPublic.check();

		await page.getByRole( 'button', { name: 'Save Changes' } ).click();

		await expect(
			page.locator( '#setting-error-settings_updated' )
		).toContainText( 'Settings saved.' );
		await expect( blogPublic ).toBeChecked();

		await page.goto( '/' );
		await expect( page.locator( 'meta[name="robots"]' ) ).toHaveAttribute(
			'content',
			/noindex/i
		);
	} );
} );
