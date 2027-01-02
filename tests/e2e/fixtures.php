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
			[
				'id'   => 'e2e_block_editor_wysiwyg',
				'name' => 'WYSIWYG',
				'type' => 'wysiwyg',
			],
			[
				'id'      => 'e2e_block_editor_wysiwyg_clone',
				'name'    => 'Cloneable WYSIWYG',
				'type'    => 'wysiwyg',
				'clone'   => true,
				'options' => [ 'tinymce' => true ],
			],
		],
	];
	$meta_boxes[] = [
		'title'      => 'E2E Validation',
		'id'         => 'e2e-validation',
		'post_types' => 'mb_e2e_validation',
		'fields'     => [
			[
				'id'   => 'e2e_validation_text',
				'name' => 'Text',
				'type' => 'text',
			],
		],
		'validation' => [
			'rules' => [
				'e2e_validation_text' => [ 'required' => true ],
			],
		],
	];
	return $meta_boxes;
} );

// A separate post type, so the required field doesn't block saving posts in other tests.
add_action( 'init', function (): void {
	register_post_type( 'mb_e2e_validation', [
		'label'        => 'E2E Validation',
		'public'       => false,
		'show_ui'      => true,
		'show_in_rest' => false,
		'supports'     => [ 'title' ],
	] );
} );
