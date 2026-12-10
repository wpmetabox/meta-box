const fs = require( 'fs' );
const path = require( 'path' );
const { WP_PATH, wp } = require( './wp' );
const cleanup = require( './cleanup' );

module.exports = async () => {
	// Clean up while the mu-plugin still registers the "mb_e2e" post type.
	cleanup();
	wp( 'option', 'delete', 'mb_e2e' );
	fs.rmSync( path.join( WP_PATH, 'wp-content/mu-plugins/mb-e2e.php' ), { force: true } );
};
