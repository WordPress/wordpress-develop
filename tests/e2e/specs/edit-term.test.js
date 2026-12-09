/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

test.describe( 'Edit Term', () => {
	let existingCategory;
	let categoryToEdit;

	test.beforeEach( async ( { requestUtils } ) => {
		existingCategory = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/categories',
			data: { name: 'Existing Category', slug: 'existing-category' },
		} );

		categoryToEdit = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/categories',
			data: { name: 'Category To Edit', slug: 'category-to-edit' },
		} );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		for ( const category of [ existingCategory, categoryToEdit ] ) {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/categories/${ category.id }`,
				params: { force: true },
			} );
		}
	} );

	test( 'explains that a term was not updated because its slug is already in use', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage(
			'term.php',
			`taxonomy=category&tag_ID=${ categoryToEdit.id }`
		);

		const slugField = page.getByRole( 'textbox', { name: 'Slug', exact: true } );
		const updateButton = page.getByRole( 'button', { name: 'Update', exact: true } );
		const notice = page.locator( '#message' );

		// Try to use the slug of another category.
		await slugField.fill( existingCategory.slug );
		await updateButton.click();

		await expect( notice ).toHaveClass( /notice-error/ );
		await expect( notice ).toContainText(
			'Category not updated. The slug is already in use by another term.'
		);

		// The category keeps its own slug.
		await expect( slugField ).toHaveValue( categoryToEdit.slug );

		// A successful update afterwards does not repeat the reason.
		await updateButton.click();

		await expect( notice ).toHaveClass( /notice-success/ );
		await expect( notice ).toContainText( 'Category updated.' );
		await expect( notice ).not.toContainText( 'already in use' );
	} );
} );
