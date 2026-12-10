const fs = require( 'fs' );
const path = require( 'path' );
const { WP_PATH, wp, wpJson } = require( './wp' );
const cleanup = require( './cleanup' );

module.exports = async config => {
	// A run killed before its teardown leaves the mu-plugin on. Remove it first: every wp-cli call below loads it.
	const muPlugin = path.join( WP_PATH, 'wp-content/mu-plugins/mb-e2e.php' );
	fs.rmSync( muPlugin, { force: true } );

	// Log in without a password: wp-cli makes the auth cookies. E2E_USER picks the user, otherwise the first admin.
	// Done first, so a wrong user stops the run before the site is changed.
	const cookies = wpJson( `( function () {
		$user = getenv( 'E2E_USER' ) ? get_user_by( 'login', getenv( 'E2E_USER' ) ) : current( get_users( [ 'role' => 'administrator', 'number' => 1, 'orderby' => 'ID' ] ) );
		if ( ! $user ) {
			return null;
		}
		$expires = time() + DAY_IN_SECONDS;
		return [
			AUTH_COOKIE        => wp_generate_auth_cookie( $user->ID, $expires, 'auth' ),
			SECURE_AUTH_COOKIE => wp_generate_auth_cookie( $user->ID, $expires, 'secure_auth' ),
			LOGGED_IN_COOKIE   => wp_generate_auth_cookie( $user->ID, $expires, 'logged_in' ),
			// Tells the mu-plugin to mark posts created by the tests, for the cleanup.
			'mb_e2e'           => '1',
		];
	} )()` );
	if ( ! cookies ) {
		throw new Error( process.env.E2E_USER ? `E2E: user "${ process.env.E2E_USER }" not found.` : 'E2E: no administrator found.' );
	}

	const { baseURL, storageState } = config.projects[ 0 ].use;
	const state = {
		cookies: Object.entries( cookies ).map( ( [ name, value ] ) => ( {
			name,
			value,
			domain: new URL( baseURL ).hostname,
			path: '/',
			expires: -1,
			httpOnly: true,
			secure: false,
			sameSite: 'Lax',
		} ) ),
		origins: [],
	};
	fs.mkdirSync( path.dirname( storageState ), { recursive: true } );
	fs.writeFileSync( storageState, JSON.stringify( state ) );

	// Before the mu-plugin is on, so a broken fixtures.php can't stop it. wp_delete_post() doesn't need the post type registered.
	cleanup();

	fs.mkdirSync( path.dirname( muPlugin ), { recursive: true } );
	fs.copyFileSync( path.join( __dirname, 'mu-plugin.php' ), muPlugin );
	wp( 'option', 'update', 'mb_e2e', '1' );
};
