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

test( 'leaves WYSIWYG initialization to Meta Box, including new clones', async ( { page, editor } ) => {
	const field  = page.locator( '#e2e-block-editor .rwmb-field', { has: page.locator( '.add-clone' ) } );
	const bodies = field.locator( '.rwmb-clone:not(.rwmb-clone-template) iframe' );

	await newBlockPost( page, editor );
	await editor.canvas.getByRole( 'textbox', { name: 'Add title' } ).fill( 'E2E block editor clones' );
	await expect( bodies ).toHaveCount( 1 );

	// Whether WordPress initializes an editor twice depends on timing, so check that it's told not to.
	const skipped = await page.evaluate( () => [ 'e2e_block_editor_wysiwyg', 'e2e_block_editor_wysiwyg_clone' ].map( id => window.tinyMCEPreInit.mceInit[ id ].wp_skip_init ) );
	expect( skipped ).toEqual( [ true, true ] );

	await field.locator( '.add-clone' ).click();
	await expect( bodies ).toHaveCount( 2 );

	for ( const [ index, text ] of [ 'First clone', 'Second clone' ].entries() ) {
		await bodies.nth( index ).contentFrame().locator( 'body' ).click();
		await page.keyboard.type( text );
	}
	const id = await editor.publishPost();

	await expect.poll( () => wpJson( `get_post_meta( ${ id }, 'e2e_block_editor_wysiwyg_clone', true )` ) ).toEqual( [ "<p>First clone</p>\n", "<p>Second clone</p>\n" ] );
} );
