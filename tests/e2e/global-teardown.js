const fs = require( 'fs' );
const path = require( 'path' );
const { WP_PATH, wp } = require( './wp' );
const cleanup = require( './cleanup' );

module.exports = async () => {
	try {
		// Clean up while the mu-plugin still registers the "mb_e2e" post type.
		cleanup();
	} finally {
		// Always turn the mu-plugin off, even if the cleanup fails. The file goes first: it doesn't need wp-cli.
		fs.rmSync( path.join( WP_PATH, 'wp-content/mu-plugins/mb-e2e.php' ), { force: true } );
		wp( 'option', 'delete', 'mb_e2e' );
	}
};
