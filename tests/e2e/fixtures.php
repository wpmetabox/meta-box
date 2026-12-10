<?php
add_filter( 'rwmb_meta_boxes', function ( $meta_boxes ) {
	$meta_boxes[] = [
		'title'      => 'E2E Basic',
		'id'         => 'e2e-basic',
		'post_types' => 'mb_e2e',
		'fields'     => [
			[
				'id'   => 'e2e_text',
				'name' => 'Text',
				'type' => 'text',
			],
		],
	];
	return $meta_boxes;
} );
