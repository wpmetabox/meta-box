<?php
use MetaBox\Support\Arr;

class StdTest extends WP_UnitTestCase {
	public function testTextStd() {
		if ( ! defined( 'RWMB_VER' ) ) {
			$this->markTestSkipped( 'Meta Box is not active' );
		}

		$field = [
			'id'   => 'text',
			'type' => 'text',
		];

		$field = RWMB_Field::call( 'normalize', $field );

		// 1. Empty std if no std is set
		$std = RWMB_Field::call( 'get_std', $field );

		$this->assertEquals( '', $std );

		// 2. If we set the std value to 'default', it should return the std value
		$std = RWMB_Field::call( 'get_std', [
			...$field,
			'std' => 'default',
		] );

		$this->assertEquals( 'default', $std );

		// 3. If clone is set, the std value should be an array
		$std = RWMB_Field::call( 'get_std', [
			...$field,
			'clone' => true,
			'std'   => 'default',
		] );

		$this->assertIsArray( $std );
		$this->assertEquals( [ 'default' ], $std );

		// 4. If std is set to an array, it should return the array
		$field = RWMB_Field::call( 'normalize', [
			...$field,
			'clone' => true,
			'std'   => [ 'default' ],
		] );

		$std = RWMB_Field::call( 'get_std', $field );
		$this->assertIsArray( $std );
		$this->assertEquals( [ 'default' ], $std );

		// Multiple values in std
		$field = RWMB_Field::call( 'normalize', [
			...$field,
			'clone' => true,
			'std'   => [ 'default', 'default2' ],
		] );

		$std = RWMB_Field::call( 'get_std', $field );
		$this->assertIsArray( $std );
		$this->assertEquals( [ 'default', 'default2' ], $std );
	}

	public function testStdForCheckboxList() {
		if ( ! defined( 'RWMB_VER' ) ) {
			$this->markTestSkipped( 'Meta Box is not active' );
		}

		$std_case_1 = 'a';
		$std_case_2 = [ 'a' ];
		$std_case_3 = [ 'a', 'b' ];
		$std_case_4 = [
			[ 'a', 'b' ],
			[ 'c', 'd' ],
		];

		$field = [
			'id'      => 'checkbox_list',
			'type'    => 'checkbox_list',
			'clone'   => true,
			'options' => [
				'a' => 'A',
				'b' => 'B',
				'c' => 'C',
				'd' => 'D',
			],
			'std'     => $std_case_1,
		];

		$field = RWMB_Field::call( 'normalize', $field );

		$this->assertEquals( [ [ 'a' ] ], RWMB_Field::call( 'get_std', $field ) );

		$field = RWMB_Field::call( 'normalize', [
			...$field,
			'std' => $std_case_2,
		] );

		$this->assertEquals( [ [ 'a' ] ], RWMB_Field::call( 'get_std', $field ) );

		$field = RWMB_Field::call( 'normalize', [
			...$field,
			'std' => $std_case_3,
		] );

		$this->assertEquals( [ [ 'a', 'b' ] ], RWMB_Field::call( 'get_std', $field ) );

		$field = RWMB_Field::call( 'normalize', [
			...$field,
			'std' => $std_case_4,
		] );

		$this->assertEquals( [ [ 'a', 'b' ], [ 'c', 'd' ] ], RWMB_Field::call( 'get_std', $field ) );
	}

	public function testStdForGroup() {
		if ( ! class_exists( 'RWMB_Group' ) ) {
			$this->markTestSkipped( 'Meta Box Group is not active' );
		}

		$group_std = [
			[
				'text'   => 'a',
				'group2' => [
					[ 'text2' => 'b' ],
					[ 'text2' => 'c' ],
				],
			],
			[
				'text'   => 'd',
				'group2' => [
					[ 'text2' => 'e' ],
					[ 'text2' => 'f' ],
				],
			],
		];
		$field     = [
			'type'   => 'group',
			'id'     => 'group',
			'clone'  => true,
			'name'   => 'Group 1',
			'std'    => $group_std,
			'fields' => [
				[
					'id'                => 'text',
					'type'              => 'text',
					'name'              => 'Text 1',
					'clone'             => true,
					'clone_empty_start' => true,
				],
				[
					'id'     => 'group2',
					'type'   => 'group',
					'clone'  => true,
					'name'   => 'Group 2',
					'fields' => [
						[
							'id'                => 'text2',
							'type'              => 'text',
							'name'              => 'Text 2',
							'clone'             => true,
							'clone_empty_start' => true,
						],
					],
				],
			],
		];

		$field = RWMB_Field::call( 'normalize', $field );

		$std = RWMB_Field::call( 'get_std', $field );

		$this->assertEquals( $group_std, $std );
	}

	public function testIsSavedIgnoresTaxonomyField() {
		if ( ! defined( 'RWMB_VER' ) ) {
			$this->markTestSkipped( 'Meta Box is not active' );
		}

		$post_id = $this->factory->post->create();
		$term_id = $this->factory->term->create( [ 'taxonomy' => 'category' ] );
		wp_set_object_terms( $post_id, [ $term_id ], 'category' );

		$meta_box = new RW_Meta_Box( [
			'id'     => 'test-std-taxonomy',
			'title'  => 'Test std',
			'fields' => [
				[
					'id'   => 'my_text',
					'name' => 'Text',
					'type' => 'text',
					'std'  => 'DEFAULT',
				],
				[
					'id'       => 'my_tax',
					'name'     => 'Category',
					'type'     => 'taxonomy',
					'taxonomy' => 'category',
				],
			],
		] );
		$meta_box->set_object_id( $post_id );

		$this->assertFalse( $meta_box->is_saved() );

		update_post_meta( $post_id, 'my_text', 'abc' );

		$this->assertTrue( $meta_box->is_saved() );
	}

	public function testIsSavedWithCloneableMultipleTaxonomyAdvanced() {
		if ( ! defined( 'RWMB_VER' ) ) {
			$this->markTestSkipped( 'Meta Box is not active' );
		}

		$post_id    = $this->factory->post->create();
		$text_field = [
			'id'   => 'my_text',
			'name' => 'Text',
			'type' => 'text',
			'std'  => 'DEFAULT',
		];

		$meta_box_tree = new RW_Meta_Box( [
			'id'     => 'test-std-tax-adv-tree',
			'title'  => 'Test std',
			'fields' => [
				$text_field,
				[
					'id'         => 'my_tax_tree',
					'name'       => 'Category',
					'type'       => 'taxonomy_advanced',
					'taxonomy'   => 'category',
					'field_type' => 'select_tree',
					'clone'      => true,
				],
			],
		] );
		$meta_box_tree->set_object_id( $post_id );

		$this->assertFalse( $meta_box_tree->is_saved() );

		$meta_box_multiple = new RW_Meta_Box( [
			'id'     => 'test-std-tax-adv-multiple',
			'title'  => 'Test std',
			'fields' => [
				$text_field,
				[
					'id'       => 'my_tax_multiple',
					'name'     => 'Category',
					'type'     => 'taxonomy_advanced',
					'taxonomy' => 'category',
					'multiple' => true,
					'clone'    => true,
				],
			],
		] );
		$meta_box_multiple->set_object_id( $post_id );

		$this->assertFalse( $meta_box_multiple->is_saved() );
	}

	public function testTaxonomyMetaWhenMetaBoxNotSaved() {
		if ( ! defined( 'RWMB_VER' ) ) {
			$this->markTestSkipped( 'Meta Box is not active' );
		}

		$post_id     = $this->factory->post->create();
		$term_id     = $this->factory->term->create( [ 'taxonomy' => 'category' ] );
		$std_term_id = $this->factory->term->create( [ 'taxonomy' => 'category' ] );
		wp_set_object_terms( $post_id, [ $term_id ], 'category' );

		$taxonomy_field = RWMB_Field::call( 'normalize', [
			'id'       => 'my_tax',
			'type'     => 'taxonomy',
			'taxonomy' => 'category',
		] );

		$this->assertEquals( $term_id, RWMB_Field::call( $taxonomy_field, 'meta', $post_id, false ) );

		$taxonomy_advanced_field = RWMB_Field::call( 'normalize', [
			'id'       => 'my_tax_adv',
			'type'     => 'taxonomy_advanced',
			'taxonomy' => 'category',
			'std'      => $std_term_id,
		] );

		$this->assertEquals( $std_term_id, RWMB_Field::call( $taxonomy_advanced_field, 'meta', $post_id, false ) );
	}
}
