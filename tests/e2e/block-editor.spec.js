const { test, expect, newBlockPost, getMeta, wpJson } = require( './fixtures' );

test( 'saves a field in the block editor', async ( { page, editor } ) => {
	const value = 'Tom\'s "quote" & co';

	await newBlockPost( page, editor );
	await editor.canvas.getByRole( 'textbox', { name: 'Add title' } ).fill( 'E2E block editor' );
	await editor.insertBlock( { name: 'core/paragraph', attributes: { content: 'Hello' } } );
	await page.locator( '#e2e_block_editor_text' ).fill( value );
	const id = await editor.publishPost();

	await page.reload();
	await expect( page.locator( '#e2e_block_editor_text' ) ).toHaveValue( value );
	expect( getMeta( id, 'e2e_block_editor_text' ) ).toBe( value );
} );

test( 'saves a WYSIWYG field in the block editor', async ( { page, editor } ) => {
	// WordPress doesn't initialize these editors, so this fails if Meta Box doesn't either.
	const body = page.frameLocator( '#e2e_block_editor_wysiwyg_ifr' ).locator( 'body' );

	await newBlockPost( page, editor );
	await editor.canvas.getByRole( 'textbox', { name: 'Add title' } ).fill( 'E2E block editor WYSIWYG' );
	await body.click();
	await page.keyboard.type( 'Hello editor' );
	const id = await editor.publishPost();

	// The meta boxes are saved by a separate request after the post.
	await expect.poll( () => wpJson( `get_post_meta( ${ id }, 'e2e_block_editor_wysiwyg', true )` ) ).toBe( "<p>Hello editor</p>\n" );
	await page.reload();
	await expect( body ).toHaveText( 'Hello editor' );
} );
