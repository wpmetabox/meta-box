const { wpEval } = require( './wp' );

// Deletes everything the tests create: posts of the "mb_e2e" type and posts the mu-plugin marked with "_mb_e2e".
module.exports = () => wpEval( `
	global $wpdb;
	$ids = $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE post_type = 'mb_e2e' UNION SELECT post_id FROM $wpdb->postmeta WHERE meta_key = '_mb_e2e'" );
	foreach ( $ids as $id ) {
		wp_delete_post( (int) $id, true );
	}
` );
