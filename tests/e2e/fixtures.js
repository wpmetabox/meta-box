const base = require( '@playwright/test' );
const { Editor } = require( '@wordpress/e2e-test-utils-playwright' );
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

	// Block editor helpers from WordPress: editor.insertBlock(), editor.canvas, editor.publishPost()...
	editor: async ( { page }, use ) => use( new Editor( { page } ) ),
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

// Opens the block editor "Add New" screen without the welcome guide, and with the meta box pane open:
// it's closed by default for users who never opened it, which hides Meta Box fields.
// The height keeps the pane from covering the editor canvas.
const newBlockPost = async ( page, editor, postType = 'post' ) => {
	await page.goto( `/wp-admin/post-new.php?post_type=${ postType }` );
	await editor.setPreferences( 'core/edit-post', { welcomeGuide: false, metaBoxesMainIsOpen: true, metaBoxesMainOpenHeight: 300 } );
	// Blocks inserted before the editor renders are lost when it loads the post content.
	await editor.canvas.locator( 'body > *' ).first().waitFor( { state: 'attached' } );
};

// Creates a published post with wp-cli (e.g. a post to connect to), marked so the cleanup deletes it. Returns its ID.
const createPost = ( postType = 'mb_e2e', title = 'E2E post' ) => Number( wp(
	'post', 'create', `--post_type=${ postType }`, `--post_title=${ title }`, '--post_status=publish', '--meta_input={"_mb_e2e":1}', '--porcelain'
) );

const getMeta = ( postId, key ) => JSON.parse( wp( 'post', 'meta', 'get', String( postId ), key, '--format=json' ) );

module.exports = { test, expect: base.expect, wp, wpEval, wpJson, newPost, publish, newBlockPost, createPost, getMeta };
