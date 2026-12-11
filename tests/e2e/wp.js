const { execFileSync } = require( 'child_process' );
const path = require( 'path' );

// meta-box/tests/e2e → WordPress root.
const WP_PATH = process.env.WP_PATH || path.resolve( __dirname, '../../../../..' );

// wp-cli on newer PHP prints its own deprecation notices to stdout.
const clean = output => output
	.split( '\n' )
	.filter( line => line.trim() && ! /^(PHP )?Deprecated:/.test( line.trim() ) )
	.join( '\n' );

const wp = ( ...args ) => clean( execFileSync( 'wp', [ ...args, `--path=${ WP_PATH }` ], {
	encoding: 'utf8',
	stdio: [ 'ignore', 'pipe', 'pipe' ],
} ) );

const wpEval = php => wp( 'eval', php );

// Returns the value of a PHP expression.
const wpJson = expression => JSON.parse( wpEval( `echo "\\n", wp_json_encode( ${ expression } );` ).split( '\n' ).pop() );

module.exports = { WP_PATH, wp, wpEval, wpJson };
