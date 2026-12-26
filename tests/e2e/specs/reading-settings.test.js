import { test, expect } from '../fixtures';
import { READING_SETTINGS } from '../utils/locks';

test.describe( 'Settings -> Reading', { lock: READING_SETTINGS }, () => {
	test.beforeEach( async ( { siteOptions } ) => {
		await siteOptions.remember( [
			'show_on_front',
			'page_on_front',
			'page_for_posts',
			'posts_per_page',
			'posts_per_rss',
			'rss_use_excerpt',
			'blog_public',
		] );
	} );

	test( 'Saves post counts and syndication feed display option', async ( {
		admin,
		page,
	} ) => {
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

	test( 'Search engine visibility checkbox is described by its help text', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'options-reading.php' );

		const blogPublic = page.locator( '#blog_public' );
		await expect( blogPublic ).toHaveAccessibleDescription(
			'It is up to search engines to honor this request.'
		);
	} );

	test( 'Discouraging search engines outputs noindex robots meta tag on the front end', async ( {
		admin,
		page,
		siteOptions,
	} ) => {
		await siteOptions.set( {
			blog_public: '1',
			posts_per_page: '10',
			posts_per_rss: '10',
		} );

		await admin.visitAdminPage( 'options-reading.php' );

		const blogPublic = page.locator( '#blog_public' );
		await expect( blogPublic ).not.toBeChecked();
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
