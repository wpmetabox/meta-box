const fs = require( 'fs' );
const path = require( 'path' );
const { WP_PATH, wpEval } = require( './wp' );
const cleanup = require( './cleanup' );

module.exports = async () => {
	// Turn the mu-plugin off first, so a broken fixtures.php can't stop the cleanup. The file goes first: it doesn't need wp-cli.
	fs.rmSync( path.join( WP_PATH, 'wp-content/mu-plugins/mb-e2e.php' ), { force: true } );
	wpEval( 'delete_option( "mb_e2e" );' );
	cleanup();
};
