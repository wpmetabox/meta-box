const { test, expect, wp, wpEval, createPost } = require( './fixtures' );
const cleanup = require( './cleanup' );

// get_post() finds a post whatever its type and status.
const exists = id => wpEval( `echo get_post( ${ Number( id ) } ) ? 1 : 0;` ) === '1';

test( 'cleanup deletes only test posts', async () => {
	const real   = wp( 'post', 'create', '--post_title=E2E real post', '--porcelain' );
	const typed  = wp( 'post', 'create', '--post_type=mb_e2e', '--post_title=E2E typed', '--porcelain' );
	const marked = createPost( 'post', 'E2E marked' );

	try {
		cleanup();
		expect( exists( real ) ).toBe( true );
		expect( exists( typed ) ).toBe( false );
		expect( exists( marked ) ).toBe( false );
	} finally {
		wp( 'post', 'delete', real, '--force' );
	}
} );
