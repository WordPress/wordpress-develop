/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

const FOOTNOTE_ID = '3a7c5f0e-8d1b-4f6a-9c2e-5b4d7e8f9a01';

/**
 * Builds the content and the footnotes meta of a post with one footnote.
 *
 * @param {string} text     Text of the paragraph.
 * @param {string} footnote Text of the footnote.
 * @return {{content: string, meta: {footnotes: string}}} Post data.
 */
function postWithFootnote( text, footnote ) {
	return {
		content: `<!-- wp:paragraph -->
<p>${ text }<sup data-fn="${ FOOTNOTE_ID }" class="fn"><a href="#${ FOOTNOTE_ID }" id="${ FOOTNOTE_ID }-link">1</a></sup></p>
<!-- /wp:paragraph -->

<!-- wp:footnotes /-->`,
		meta: {
			footnotes: JSON.stringify( [
				{ id: FOOTNOTE_ID, content: footnote },
			] ),
		},
	};
}

/**
 * Gets the footnotes stored in a post or in a revision.
 *
 * @param {{meta: {footnotes: string}}} record Post or revision, as returned by the REST API.
 * @return {string[]} Text of each footnote.
 */
function footnotesOf( record ) {
	return JSON.parse( record.meta.footnotes || '[]' ).map(
		( footnote ) => footnote.content
	);
}

test.describe( 'Restoring a revision of a post with footnotes', () => {
	test( 'stores the restored footnotes in the new revision', async ( {
		page,
		admin,
		postFactory,
		requestUtils,
	} ) => {
		const post = await postFactory.create( {
			title: postFactory.uniqueTitle( 'Restore footnotes' ),
			status: 'publish',
		} );
		const postPath = `/wp/v2/posts/${ post.id }`;

		// Two saves, so that a revision holds each version of the footnote.
		for ( const data of [
			postWithFootnote( 'First text.', 'First footnote' ),
			postWithFootnote( 'Second text.', 'Second footnote' ),
		] ) {
			await requestUtils.rest( { method: 'POST', path: postPath, data } );
		}

		const revisionsBefore = await requestUtils.rest( {
			path: `${ postPath }/revisions`,
			params: { context: 'edit' },
		} );
		const firstRevision = revisionsBefore.find( ( revision ) =>
			revision.content.raw.includes( 'First text.' )
		);
		expect( footnotesOf( firstRevision ) ).toEqual( [ 'First footnote' ] );

		await admin.visitAdminPage(
			'revision.php',
			`revision=${ firstRevision.id }`
		);
		await page
			.getByRole( 'button', { name: 'Restore This Revision' } )
			.click();
		await page.waitForURL( /post\.php\?.*message=5/ );

		const restoredPost = await requestUtils.rest( {
			path: postPath,
			params: { context: 'edit' },
		} );
		expect( restoredPost.content.raw ).toContain( 'First text.' );
		expect( footnotesOf( restoredPost ) ).toEqual( [ 'First footnote' ] );

		const revisionsAfter = await requestUtils.rest( {
			path: `${ postPath }/revisions`,
			params: { context: 'edit' },
		} );
		expect( revisionsAfter ).toHaveLength( revisionsBefore.length + 1 );

		// The restore is recorded as a new revision, which has to match the post.
		const latestRevision = revisionsAfter.reduce( ( latest, revision ) =>
			revision.id > latest.id ? revision : latest
		);
		expect( latestRevision.content.raw ).toContain( 'First text.' );
		expect( footnotesOf( latestRevision ) ).toEqual( [ 'First footnote' ] );
	} );
} );
