<?php
/**
 * Plugin Name: Meta Box E2E fixtures
 * Description: Loads tests/e2e/fixtures.php from active plugins. The E2E global setup copies this file to mu-plugins and the teardown removes it.
 */

// A run killed before its teardown (kill -9, CI timeout) leaves this file until the next run: delete it to turn it off by hand.

add_action( 'init', function () {
	register_post_type( 'mb_e2e', [
		'label'        => 'E2E',
		'public'       => true,
		'show_in_rest' => false,
		'supports'     => [ 'title' ],
	] );
} );

// Marks posts created by the test browser (it sends the "mb_e2e" cookie), so the cleanup deletes only them.
add_action( 'wp_insert_post', function ( int $post_id, WP_Post $post, bool $update ): void {
	if ( ! $update && isset( $_COOKIE['mb_e2e'] ) ) {
		add_post_meta( $post_id, '_mb_e2e', 1, true );
	}
}, 10, 3 );

// After all plugins are loaded, so fixtures can use their classes and functions.
add_action( 'plugins_loaded', function (): void {
	foreach ( (array) get_option( 'active_plugins', [] ) as $plugin ) {
		$file = WP_PLUGIN_DIR . '/' . dirname( $plugin ) . '/tests/e2e/fixtures.php';
		if ( file_exists( $file ) ) {
			require $file;
		}
	}
} );
