const fs = require( 'fs' );
const path = require( 'path' );
const { WP_PATH } = require( './wp' );
const cleanup = require( './cleanup' );

module.exports = async () => {
	// Turn the mu-plugin off first, so a broken fixtures.php can't stop the cleanup.
	fs.rmSync( path.join( WP_PATH, 'wp-content/mu-plugins/mb-e2e.php' ), { force: true } );
	cleanup();
};
