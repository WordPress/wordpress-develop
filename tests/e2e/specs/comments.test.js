/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { commentRow } from '../utils/admin';

test.describe( 'Front-end comments', () => {
	let postId;

	test.afterEach( async ( { requestUtils } ) => {
		if ( ! postId ) {
			return;
		}
		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/posts/${ postId }`,
			params: { force: true },
		} );
		postId = undefined;
	} );

	test( 'submits a comment on a post and shows it in Comments', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const commentContent = `Front-end comment ${ randomUUID() }`;
		const post = await requestUtils.createPost( {
			title: `Post for front-end comment ${ randomUUID() }`,
			content: '<!-- wp:paragraph --><p>Comment target.</p><!-- /wp:paragraph -->',
			status: 'publish',
			comment_status: 'open',
		} );
		postId = post.id;

		await page.goto( new URL( post.link ).pathname + new URL( post.link ).search );
		await expect(
			page.getByRole( 'heading', { name: post.title.rendered, level: 1 } )
		).toBeVisible();

		const commentField = page.getByRole( 'textbox', {
			name: 'Comment *',
			exact: true,
		} );
		await expect( commentField ).toBeVisible();
		await commentField.fill( commentContent );
		await page
			.getByRole( 'button', { name: 'Post Comment', exact: true } )
			.click();

		let commentId;
		await expect
			.poll(
				async () => {
					const comments = await requestUtils.rest( {
						path: '/wp/v2/comments',
						params: {
							post: post.id,
							search: commentContent,
							context: 'edit',
						},
					} );
					const match = comments.find(
						( item ) => item.content?.raw === commentContent
					);
					commentId = match?.id;
					return {
						id: commentId,
						content: match?.content?.raw,
						status: match?.status,
					};
				},
				{
					message:
						'the front-end comment should be saved for the post',
				}
			)
			.toEqual( {
				id: expect.any( Number ),
				content: commentContent,
				status: 'approved',
			} );

		await admin.visitAdminPage( '/edit-comments.php', `p=${ post.id }` );
		const row = commentRow( page, commentId );
		await expect( row ).toBeVisible();
		await expect(
			row
				.getByRole( 'paragraph' )
				.filter( { hasText: commentContent } )
		).toBeVisible();
	} );

	test.describe( 'with the email of a registered user', () => {
		// Start logged out.
		test.use( { storageState: { cookies: [], origins: [] } } );

		let user;

		test.beforeEach( async ( { requestUtils } ) => {
			const username = `commenter-${ randomUUID() }`;
			user = {
				username,
				email: `${ username }@example.org`,
				password: randomUUID(),
			};
			const { id } = await requestUtils.createUser( {
				...user,
				roles: [ 'subscriber' ],
			} );
			user.id = id;

			const post = await requestUtils.createPost( {
				title: `Post for registered email ${ randomUUID() }`,
				status: 'publish',
				comment_status: 'open',
			} );
			postId = post.id;
		} );

		test.afterEach( async ( { requestUtils } ) => {
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/users/${ user.id }`,
				params: { force: true, reassign: 1 },
			} );
		} );

		async function submitComment( page, content ) {
			await page.locator( '#comment' ).fill( content );
			await page.locator( '#author' ).fill( 'Commenter' );
			await page.locator( '#email' ).fill( user.email );
			await page
				.getByRole( 'button', { name: 'Post Comment', exact: true } )
				.click();
		}

		async function logInFromError( page ) {
			await page.getByRole( 'link', { name: 'log in' } ).click();
			await page.locator( '#user_login' ).fill( user.username );
			await page.locator( '#user_pass' ).fill( user.password );
			await page.locator( '#wp-submit' ).click();
			await expect( page ).toHaveURL( /#respond$/ );
		}

		test( 'restores the comment text after logging in', async ( { page } ) => {
			const content = `It's <b>"kept"</b> \\ </script>\n\nSecond line ${ randomUUID() }`;

			await page.goto( `/?p=${ postId }` );
			await submitComment( page, content );
			await logInFromError( page );

			await expect( page.locator( '#comment' ) ).toHaveValue( content );

			// The saved text is used once.
			await page.goto( `/?p=${ postId }` );
			await expect( page.locator( '#comment' ) ).toHaveValue( '' );
		} );

		test( 'restores a reply to the same comment', async ( {
			page,
			requestUtils,
		} ) => {
			const parent = await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/comments',
				data: {
					post: postId,
					content: `Parent ${ randomUUID() }`,
					status: 'approved',
				},
			} );

			await page.goto( `/?p=${ postId }&replytocom=${ parent.id }` );
			await submitComment( page, 'A reply.' );
			await logInFromError( page );

			await expect( page.locator( '#comment' ) ).toHaveValue( 'A reply.' );
			await expect( page.locator( '#comment_parent' ) ).toHaveValue(
				String( parent.id )
			);
		} );

		test( 'does not keep text submitted from another site', async ( {
			page,
			baseURL,
		} ) => {
			const submit = async ( origin ) => {
				const response = await page.request.post(
					'/wp-comments-post.php',
					{
						headers: { Origin: origin },
						form: {
							comment_post_ID: postId,
							comment: 'Submitted text.',
							author: 'Commenter',
							email: user.email,
						},
					}
				);
				expect( response.status() ).toBe( 403 );
				return response.text();
			};

			expect( await submit( new URL( baseURL ).origin ) ).toContain(
				'wp-comment-draft-'
			);
			expect( await submit( 'https://example.com' ) ).not.toContain(
				'wp-comment-draft-'
			);
		} );

		test( 'does not save the text unless the login link is followed', async ( {
			page,
		} ) => {
			await page.goto( `/?p=${ postId }` );
			await submitComment( page, 'Not saved.' );
			await expect(
				page.getByRole( 'link', { name: 'log in' } )
			).toBeVisible();

			const keys = await page.evaluate( () =>
				Object.keys( window.localStorage )
			);
			expect(
				keys.filter( ( key ) => key.startsWith( 'wp-comment-draft-' ) )
			).toEqual( [] );
		} );
	} );
} );
