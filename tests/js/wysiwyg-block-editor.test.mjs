import test, { before, after } from 'node:test';
import assert from 'node:assert/strict';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';

const __dirname = path.dirname( fileURLToPath( import.meta.url ) );
const pluginRoot = path.resolve( __dirname, '../..' );
const wpRoot = path.resolve( pluginRoot, '../../..' );
const jqueryPath = path.join( wpRoot, 'wp-includes/js/jquery/jquery.min.js' );
const wysiwygScriptPath = path.join( pluginRoot, 'js/wysiwyg.js' );

const require = createRequire( import.meta.url );
const { chromium } = require( path.join( pluginRoot, 'node_modules/@playwright/test' ) );

let browser;

before( async () => {
	browser = await chromium.launch();
} );

after( async () => {
	if ( browser ) {
		await browser.close();
	}
} );

/**
 * Create a clean DOM page with jQuery, TinyMCE/QTags spies, and wysiwyg.js loaded.
 */
async function setupWysiwygPage( { html, preInitIds = [], preExistingTinyMceIds = [], isBlockEditor = true } ) {
	const page = await browser.newPage();
	const pageErrors = [];
	page.on( 'pageerror', ( err ) => pageErrors.push( err.message ) );
	page.__pageErrors = pageErrors;

	await page.setContent( `
		<!doctype html>
		<html>
			<body class="${ isBlockEditor ? 'block-editor-page' : '' }">
				${ html }
			</body>
		</html>
	` );

	await page.addScriptTag( { path: jqueryPath } );

	await page.evaluate( ( { preInitIds, preExistingTinyMceIds, isBlockEditor } ) => {
		window.rwmb = {
			$document: window.jQuery( document ),
		};

		const spies = {
			tinymceInit: [],
			tinymceRemove: [],
			quicktags: [],
			qtagsButtonsInit: [],
		};
		window.__spies = spies;

		const editors = new Map();
		for ( const id of preExistingTinyMceIds ) {
			editors.set( id, {
				id,
				remove() {
					spies.tinymceRemove.push( id );
					editors.delete( id );
				},
			} );
		}

		window.tinymce = window.tinyMCE = {
			get( id ) {
				return editors.get( id ) || null;
			},
			init( settings ) {
				const id = settings.id || ( settings.selector ? settings.selector.replace( /^#/, '' ) : '' );
				spies.tinymceInit.push( id );
				editors.set( id, {
					id,
					remove() {
						spies.tinymceRemove.push( id );
						editors.delete( id );
					},
				} );
			},
			remove( editor ) {
				const id = typeof editor === 'string' ? editor.replace( /^#/, '' ) : editor?.id;
				spies.tinymceRemove.push( id );
				editors.delete( id );
			},
			execCommand( cmd, _ui, id ) {
				if ( cmd === 'mceRemoveEditor' ) {
					spies.tinymceRemove.push( id );
					editors.delete( id );
				} else if ( cmd === 'mceAddEditor' ) {
					spies.tinymceInit.push( id );
					editors.set( id, { id } );
				}
			},
			EditorManager: {
				execCommand( cmd, ui, id ) {
					window.tinymce.execCommand( cmd, ui, id );
				},
			},
		};

		const mceInit = {};
		const qtInit = {};
		for ( const id of preInitIds ) {
			mceInit[ id ] = { selector: '#' + id, wp_skip_init: isBlockEditor };
			qtInit[ id ] = { id, buttons: 'strong,em,link' };
		}
		window.tinyMCEPreInit = { mceInit, qtInit };

		window.QTags = {
			instances: {},
			_buttonsInit( id ) {
				spies.qtagsButtonsInit.push( {
					argCount: arguments.length,
					id,
				} );
			},
		};

		window.quicktags = function ( settings ) {
			const id = typeof settings === 'string' ? settings : settings?.id;
			spies.quicktags.push( id );
			window.QTags.instances[ id ] = { id };
		};

		window.wp = {
			blocks: isBlockEditor ? {} : undefined,
			domReady( cb ) {
				cb();
			},
			editor: {
				getDefaultSettings() {
					return {
						tinymce: { toolbar1: 'bold,italic' },
						quicktags: { buttons: 'strong,em,link' },
					};
				},
			},
			data: isBlockEditor
				? {
					select() {
						return {
							getCurrentPostId: () => 1,
						};
					},
					subscribe() {
						return () => {};
					},
				}
				: undefined,
		};
	}, { preInitIds, preExistingTinyMceIds, isBlockEditor } );

	await page.addScriptTag( { path: wysiwygScriptPath } );
	await page.evaluate( () => {
		window.jQuery( window ).trigger( 'load' );
	} );

	return page;
}

function editorMarkup( id, { hidden = false, extraClass = '' } = {} ) {
	const options = JSON.stringify( { tinymce: true, quicktags: true } );
	return `
		<div class="rwmb-field rwmb-wysiwyg-wrapper ${ extraClass }" data-options='${ options }' ${ hidden ? 'style="display:none"' : '' }>
			<div class="rwmb-input" data-options='${ options }'>
				<div id="wp-${ id }-wrap" class="wp-core-ui wp-editor-wrap tmce-active">
					<div id="wp-${ id }-editor-container" class="wp-editor-container">
						<div id="qt_${ id }_toolbar" class="quicktags-toolbar"></div>
						<textarea class="rwmb-wysiwyg wp-editor-area" id="${ id }" name="${ id }" data-options='${ options }'>Initial content for ${ id }</textarea>
					</div>
				</div>
				<script class="rwmb-wysiwyg-id" type="text/html" data-id="${ id }" data-options='${ options }'></script>
			</div>
		</div>
	`;
}

test( 'does not initialize WYSIWYG editors inside .rwmb-clone-template', async () => {
	const page = await setupWysiwygPage( {
		html: `
			${ editorMarkup( 'active_editor' ) }
			<div class="rwmb-clone-template" style="display:none">
				${ editorMarkup( 'template_editor' ) }
			</div>
		`,
		preInitIds: [ 'active_editor', 'template_editor' ],
		isBlockEditor: true,
	} );

	try {
		await page.evaluate( () => {
			window.jQuery( document ).trigger( 'mb_init_editors' );
		} );
		await page.waitForTimeout( 350 );

		const spies = await page.evaluate( () => window.__spies );

		assert.ok(
			spies.tinymceInit.includes( 'active_editor' ),
			`Expected active_editor to be initialized, got: ${ JSON.stringify( spies.tinymceInit ) }`
		);
		assert.ok(
			! spies.tinymceInit.includes( 'template_editor' ),
			`Expected template_editor inside .rwmb-clone-template NOT to be initialized, got: ${ JSON.stringify( spies.tinymceInit ) }`
		);
		assert.ok(
			! spies.quicktags.includes( 'template_editor' ),
			'Expected quicktags NOT to be initialized for template_editor'
		);
	} finally {
		await page.close();
	}
} );

test( 'calls QTags._buttonsInit scoped to specific editor ID (never globally with no args)', async () => {
	const ids = [ 'hero_description', 'lunga_descrizione_0', 'offer_description' ];
	const page = await setupWysiwygPage( {
		html: ids.map( ( id ) => editorMarkup( id ) ).join( '\n' ),
		preInitIds: ids,
		isBlockEditor: true,
	} );

	try {
		await page.evaluate( () => {
			window.jQuery( document ).trigger( 'mb_init_editors' );
		} );
		await page.waitForTimeout( 350 );

		const spies = await page.evaluate( () => window.__spies );

		assert.ok(
			spies.qtagsButtonsInit.length > 0,
			'Expected QTags._buttonsInit to be called for initialized editors'
		);

		const globalCalls = spies.qtagsButtonsInit.filter( ( c ) => c.argCount === 0 || ! c.id );
		assert.equal(
			globalCalls.length,
			0,
			`QTags._buttonsInit must never be called without an editor ID, got: ${ JSON.stringify( spies.qtagsButtonsInit ) }`
		);

		const initializedQtIds = new Set( spies.qtagsButtonsInit.map( ( c ) => c.id ) );
		for ( const id of ids ) {
			assert.ok(
				initializedQtIds.has( id ),
				`Expected QTags._buttonsInit('${ id }') to be called, got: ${ JSON.stringify( spies.qtagsButtonsInit ) }`
			);
		}
	} finally {
		await page.close();
	}
} );

test( 'initializes hidden WYSIWYG editors (e.g. hidden by Conditional Logic or collapsed group) on block editor', async () => {
	const page = await setupWysiwygPage( {
		html: `
			${ editorMarkup( 'visible_editor' ) }
			<div class="rwmb-group-wrapper" style="display:none">
				${ editorMarkup( 'hidden_cl_editor' ) }
			</div>
		`,
		preInitIds: [ 'visible_editor', 'hidden_cl_editor' ],
		preExistingTinyMceIds: [ 'hidden_cl_editor' ],
		isBlockEditor: true,
	} );

	try {
		await page.evaluate( () => {
			window.jQuery( document ).trigger( 'mb_init_editors' );
		} );
		await page.waitForTimeout( 350 );

		const spies = await page.evaluate( () => window.__spies );

		assert.ok(
			spies.tinymceInit.includes( 'visible_editor' ),
			'Expected visible_editor to be initialized'
		);
		assert.ok(
			spies.tinymceInit.includes( 'hidden_cl_editor' ),
			`Expected hidden_cl_editor to be initialized (not skipped by lazy init), got: ${ JSON.stringify( spies.tinymceInit ) }`
		);
	} finally {
		await page.close();
	}
} );

test( 'handles 12 cloned sections with WYSIWYG editors and clone templates without global QTags re-init', async () => {
	const activeIds = Array.from( { length: 12 }, ( _, i ) => `section_${ i }_wysiwyg` );
	const templateIds = [ 'template_section_wysiwyg_1', 'template_section_wysiwyg_2' ];

	const html = [
		...activeIds.map( ( id ) => editorMarkup( id ) ),
		`<div class="rwmb-clone-template" style="display:none">${ templateIds.map( ( id ) => editorMarkup( id ) ).join( '' ) }</div>`,
	].join( '\n' );

	const page = await setupWysiwygPage( {
		html,
		preInitIds: [ ...activeIds, ...templateIds ],
		isBlockEditor: true,
	} );

	try {
		await page.evaluate( () => {
			window.jQuery( document ).trigger( 'mb_init_editors' );
		} );
		await page.waitForTimeout( 350 );

		const spies = await page.evaluate( () => window.__spies );

		for ( const id of activeIds ) {
			assert.ok(
				spies.tinymceInit.includes( id ),
				`Expected active editor ${ id } to be initialized`
			);
		}
		for ( const id of templateIds ) {
			assert.ok(
				! spies.tinymceInit.includes( id ),
				`Expected template editor ${ id } NOT to be initialized`
			);
		}

		const globalQtagsCalls = spies.qtagsButtonsInit.filter( ( c ) => c.argCount === 0 || ! c.id );
		assert.equal( globalQtagsCalls.length, 0, 'Must not trigger global QTags._buttonsInit()' );
	} finally {
		await page.close();
	}
} );

test( 'initializing a cloned WYSIWYG container initializes only that editor with scoped QTags._buttonsInit(id)', async () => {
	const page = await setupWysiwygPage( {
		html: `
			${ editorMarkup( 'existing_wysiwyg' ) }
			<div class="rwmb-clone" id="new_clone">${ editorMarkup( 'cloned_wysiwyg' ) }</div>
		`,
		preInitIds: [ 'existing_wysiwyg', 'cloned_wysiwyg' ],
		isBlockEditor: false,
	} );

	try {
		await page.evaluate( () => {
			window.__spies.tinymceInit.length = 0;
			window.__spies.qtagsButtonsInit.length = 0;
			window.jQuery( '#new_clone' ).trigger( 'mb_init_editors' );
		} );

		const spies = await page.evaluate( () => window.__spies );

		assert.deepEqual( spies.tinymceInit, [ 'cloned_wysiwyg' ], 'Scoped mb_init_editors on clone should initialize only the cloned editor' );

		const globalCalls = spies.qtagsButtonsInit.filter( ( c ) => c.argCount === 0 || ! c.id );
		assert.equal( globalCalls.length, 0, 'Cloning must not call global QTags._buttonsInit()' );
		assert.ok(
			spies.qtagsButtonsInit.some( ( c ) => c.id === 'cloned_wysiwyg' ),
			`Expected QTags._buttonsInit('cloned_wysiwyg') to be called, got: ${ JSON.stringify( spies.qtagsButtonsInit ) }`
		);
	} finally {
		await page.close();
	}
} );
