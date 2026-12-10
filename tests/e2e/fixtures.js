const base = require( '@playwright/test' );
const { wp, wpEval, wpJson } = require( './wp' );

// Same as the smoke test in php-compat.yml: the PHP server has no favicon, and Chrome warns about TinyMCE's unload handler.
const IGNORED = [ /favicon/, /unload is not allowed/ ];

const test = base.test.extend( {
	// Fails any test whose pages throw or log a JavaScript error.
	jsErrors: [ async ( { page }, use ) => {
		const errors = [];
		page.on( 'pageerror', error => errors.push( error.message ) );
		page.on( 'console', message => {
			const text = `${ message.text() } (${ message.location().url })`;
			if ( message.type() === 'error' && ! IGNORED.some( pattern => pattern.test( text ) ) ) {
				errors.push( text );
			}
		} );
		await use( errors );
		base.expect( errors, 'JavaScript errors' ).toEqual( [] );
	}, { auto: true } ],
} );

// Opens the classic "Add New" screen and returns the new post ID.
const newPost = async ( page, postType = 'mb_e2e' ) => {
	await page.goto( `/wp-admin/post-new.php?post_type=${ postType }` );
	return Number( await page.locator( '#post_ID' ).inputValue() );
};

// Publishes the post on the classic edit screen and waits for the page to reload.
const publish = async page => {
	await page.locator( '#publish' ).click();
	await page.locator( '#message.updated' ).waitFor();
};

const getMeta = ( postId, key ) => {
	if ( ! /^[\w-]+$/.test( key ) ) {
		throw new Error( `Invalid meta key: ${ key }` );
	}
	return wpJson( `get_post_meta( ${ Number( postId ) }, '${ key }', true )` );
};

module.exports = { test, expect: base.expect, wp, wpEval, wpJson, newPost, publish, getMeta };
