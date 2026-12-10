const { defineConfig } = require( '@playwright/test' );
const path = require( 'path' );
const { wp } = require( './wp' );

const output = path.join( __dirname, '.output' );

module.exports = defineConfig( {
	// Run from a plugin folder to test that plugin: its specs live in tests/e2e.
	testDir: process.env.E2E_DIR || path.join( process.cwd(), 'tests/e2e' ),
	outputDir: path.join( output, 'results' ),
	globalSetup: require.resolve( './global-setup' ),
	globalTeardown: require.resolve( './global-teardown' ),
	// All tests share one WordPress site.
	workers: 1,
	retries: process.env.CI ? 1 : 0,
	timeout: 60000,
	reporter: [ [ 'list' ], [ 'html', { outputFolder: path.join( output, 'report' ), open: 'never' } ] ],
	use: {
		// siteurl, not home: specs open /wp-admin, which follows siteurl when WordPress is in a subfolder.
		baseURL: process.env.WP_BASE_URL || wp( 'option', 'get', 'siteurl' ),
		storageState: path.join( output, 'auth.json' ),
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
		// GitHub runners have Chrome installed, so no browser download there.
		channel: process.env.CI ? 'chrome' : undefined,
	},
} );
