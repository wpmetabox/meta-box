const { test, expect, newPost, publish } = require( './fixtures' );

const POST_TYPE = 'mb_e2e_validation';

// Clicks Publish and checks the validation stops it.
const expectBlocked = async page => {
	await page.locator( '#publish' ).click();
	await expect( page.locator( '#rwmb-validation-message' ) ).toBeVisible();
};

const field = page => page.locator( '.rwmb-field:has(#e2e_validation_text)' );

test( 'blocks saving when a required field is empty', async ( { page } ) => {
	await newPost( page, POST_TYPE );
	await expectBlocked( page );
} );

// Like fields in collapsed groups or inactive tabs.
test( 'validates fields hidden with CSS', async ( { page } ) => {
	await newPost( page, POST_TYPE );
	await field( page ).evaluate( el => el.style.display = 'none' );
	await expectBlocked( page );
} );

// MB Conditional Logic marks hidden fields with data-visible="hidden".
test( 'skips fields hidden by MB Conditional Logic', async ( { page } ) => {
	await newPost( page, POST_TYPE );
	await field( page ).evaluate( el => el.dataset.visible = 'hidden' );
	await publish( page );
} );
