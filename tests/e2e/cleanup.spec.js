const { test, expect, wp } = require( './fixtures' );
const cleanup = require( './cleanup' );

const exists = id => wp( 'post', 'list', `--post__in=${ id }`, '--post_type=any', '--post_status=any', '--format=ids' ) === id;

test( 'cleanup deletes only test posts', async () => {
	const real   = wp( 'post', 'create', '--post_title=E2E real post', '--porcelain' );
	const typed  = wp( 'post', 'create', '--post_type=mb_e2e', '--post_title=E2E typed', '--porcelain' );
	const marked = wp( 'post', 'create', '--post_title=E2E marked', '--meta_input={"_mb_e2e":1}', '--porcelain' );

	try {
		cleanup();
		expect( exists( real ) ).toBe( true );
		expect( exists( typed ) ).toBe( false );
		expect( exists( marked ) ).toBe( false );
	} finally {
		wp( 'post', 'delete', real, '--force' );
	}
} );
