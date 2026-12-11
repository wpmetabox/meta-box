const { test, expect, newPost, publish, getMeta } = require( './fixtures' );

test( 'saves a text field', async ( { page } ) => {
	const id    = await newPost( page );
	const value = 'Tom\'s "quote" & co';

	await page.locator( '#title' ).fill( 'E2E basic' );
	await page.locator( '#e2e_text' ).fill( value );
	await publish( page );

	await page.reload();
	await expect( page.locator( '#e2e_text' ) ).toHaveValue( value );
	expect( getMeta( id, 'e2e_text' ) ).toBe( value );
} );
