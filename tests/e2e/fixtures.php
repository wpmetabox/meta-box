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
	$meta_boxes[] = [
		'title'      => 'E2E Block Editor',
		'id'         => 'e2e-block-editor',
		'post_types' => 'post',
		'fields'     => [
			[
				'id'   => 'e2e_block_editor_text',
				'name' => 'Text',
				'type' => 'text',
			],
		],
	];
	return $meta_boxes;
} );
