const { test, expect, newBlockPost, getMeta } = require( './fixtures' );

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
