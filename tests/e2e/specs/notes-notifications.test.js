/**
 * External dependencies
 */
import { randomUUID } from 'node:crypto';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

test.describe( 'Note notifications', () => {
	test( 'emails the post author once when a note is added and then edited', async ( {
		admin,
		editor,
		muPlugin,
		page,
		postFactory,
		siteOptions,
		userFactory,
	} ) => {
		const { user: author, username } = await userFactory.create( {
			roles: [ 'author' ],
		} );
		const authorEmail = `${ username }@example.org`;

		// Record mail to this test's post author instead of sending it, so other workers' mail is untouched.
		const mailLog = `e2e_note_mail_${ randomUUID().replaceAll( '-', '_' ) }`;
		await siteOptions.set( { wp_notes_notify: 1, [ mailLog ]: false } );
		await muPlugin.write(
			'record-note-mail.php',
			`<?php
			add_filter(
				'pre_wp_mail',
				static function ( $short_circuit, $atts ) {
					if ( ! in_array( '${ authorEmail }', (array) $atts['to'], true ) ) {
						return $short_circuit;
					}
					$log   = get_option( '${ mailLog }', array() );
					$log[] = $atts['subject'];
					update_option( '${ mailLog }', $log, false );
					return true;
				},
				10,
				2
			);`
		);
		const getMailLog = async () =>
			( await siteOptions.get( [ mailLog ] ) )[ mailLog ] || [];

		const post = await postFactory.create( {
			title: postFactory.uniqueTitle( 'Post with a note' ),
			content:
				'<!-- wp:paragraph --><p>Note target.</p><!-- /wp:paragraph -->',
			status: 'draft',
			author: author.id,
		} );

		await admin.editPost( post.id );
		await editor.canvas
			.getByRole( 'document', { name: 'Block: Paragraph' } )
			.click();

		// Notes show floating next to the block, or in the "All notes" sidebar.
		const notes = page.getByRole( 'region', {
			name: /^(Notes|Editor settings)$/,
		} );
		const notice = ( text ) =>
			page
				.getByRole( 'button', { name: 'Dismiss this notice' } )
				.filter( { hasText: text } );

		await test.step( 'Add a note', async () => {
			await editor.clickBlockOptionsMenuItem( 'Add note' );
			await page
				.getByRole( 'textbox', { name: 'New note', exact: true } )
				.fill( 'Original note.' );
			await notes
				.getByRole( 'button', { name: 'Add note', exact: true } )
				.click();
			await expect(
				notes.getByRole( 'treeitem', { name: 'Note: Original note.' } )
			).toBeVisible();

			await expect
				.poll( getMailLog, {
					message: 'should email the post author about the new note',
				} )
				.toHaveLength( 1 );
		} );

		await test.step( 'Edit the note', async () => {
			await notes.getByRole( 'button', { name: 'Actions' } ).click();
			await page
				.getByRole( 'menuitem', { name: 'Edit', exact: true } )
				.click();
			await page
				.getByRole( 'textbox', { name: 'Edit note' } )
				.fill( 'Edited note.' );
			await notes
				.getByRole( 'button', { name: 'Update', exact: true } )
				.click();
			await expect( notice( 'Note updated.' ) ).toBeVisible();
		} );

		// The REST update has returned, so any email it sent is already logged.
		expect(
			await getMailLog(),
			'should not email the post author again when the note is edited'
		).toHaveLength( 1 );
	} );
} );
