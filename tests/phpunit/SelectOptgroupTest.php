<?php
class SelectOptgroupTest extends WP_UnitTestCase {
	private function html( array $field, $meta = '' ): string {
		$field = RWMB_Field::call( $field, 'normalize' );
		return RWMB_Field::call( $field, 'html', $meta );
	}

	public function test_grouped_html_renders_optgroup_and_keeps_flat_option(): void {
		$html = $this->html( [
			'id'      => 'sa_group',
			'type'    => 'select_advanced',
			'options' => [
				'plain'   => 'Plain',
				'Monkeys' => [ 'king_kong' => 'King Kong' ],
			],
		], 'king_kong' );

		$this->assertStringContainsString( '<option value="plain" >Plain</option>', $html );
		$this->assertMatchesRegularExpression( '/<optgroup label="Monkeys"><option value="king_kong"\s+selected=["\']selected["\']>King Kong<\/option><\/optgroup>/', $html );
	}

	public function test_select_flattens_groups_for_sanitize_and_format(): void {
		$field = RWMB_Field::call( [
			'id'      => 'sa_group',
			'type'    => 'select_advanced',
			'options' => [
				'plain'   => 'Plain',
				'Monkeys' => [ 'king_kong' => 'King Kong' ],
			],
		], 'normalize' );

		$this->assertSame( [ 'plain' ], array_keys( RWMB_Choice_Field::transform_options( $field['options'] ) ) );
		$this->assertEquals( RWMB_Choice_Field::transform_options( [ 'java' => 'Java', 'php' => 'PHP' ] ), RWMB_Select_Field::flatten_options( [ 'java' => 'Java', 'php' => 'PHP' ] ) );
		$this->assertSame( 'king_kong', apply_filters( 'rwmb_sanitize', 'king_kong', $field, '', 0 ) );
		$this->assertSame( '', apply_filters( 'rwmb_sanitize', 'not_a_choice', $field, '', 0 ) );
		$this->assertSame( 'King Kong', RWMB_Select_Field::format_single_value( $field, 'king_kong', [], 0 ) );
	}

	public function test_null_option_keys_are_not_groups(): void {
		$this->assertFalse( RWMB_Choice_Field::is_option_group( [ 'label' => null ] ) );
		$this->assertFalse( RWMB_Choice_Field::is_option_group( [ 'value' => null ] ) );
		$this->assertFalse( RWMB_Choice_Field::is_option_group( [ 'value' => 'a', 'label' => null ] ) );
		$this->assertFalse( RWMB_Choice_Field::is_option_group( [ 'label' => 'Nhãn', 'value' => 'Giá trị' ] ) );
		$this->assertFalse( RWMB_Choice_Field::is_option_group( [ 'value' => 'a', 'label' => 'A', 'disabled' => true ] ) );
		$this->assertTrue( RWMB_Choice_Field::is_option_group( [ 'label' => 'Nhãn', 'foo' => 'Foo' ] ) );
		$this->assertTrue( RWMB_Choice_Field::is_option_group( [ 'value' => 'Chỉ một' ] ) );
	}

	public function test_option_array_with_label_and_value_is_not_a_group(): void {
		$field = RWMB_Field::call( [
			'id'      => 's_disabled',
			'type'    => 'select',
			'options' => [
				[ 'value' => 'a', 'label' => 'A', 'disabled' => true ],
			],
		], 'normalize' );

		$this->assertSame(
			'<select  id="s_disabled" class="rwmb-select" name="s_disabled"><option value="a" >A</option></select>',
			RWMB_Field::call( $field, 'html', '' )
		);
		$this->assertSame( 'a', apply_filters( 'rwmb_sanitize', 'a', $field, '', 0 ) );
		$this->assertSame(
			'<select  id="s_keys" class="rwmb-select" name="s_keys"><option value="Giá trị" >Nhãn</option></select>',
			$this->html( [
				'id'      => 's_keys',
				'type'    => 'select',
				'options' => [
					'Nhóm' => [ 'label' => 'Nhãn', 'value' => 'Giá trị' ],
				],
			] )
		);
		$field = RWMB_Field::call( [
			'id'      => 's_value_only',
			'type'    => 'select',
			'options' => [
				'Nhóm' => [ 'value' => 'Chỉ một' ],
			],
		], 'normalize' );
		$this->assertSame(
			'<select  id="s_value_only" class="rwmb-select" name="s_value_only"><optgroup label="Nhóm"><option value="value" >Chỉ một</option></optgroup></select>',
			RWMB_Field::call( $field, 'html', '' )
		);
		$this->assertSame( 'value', apply_filters( 'rwmb_sanitize', 'value', $field, '', 0 ) );
		$this->assertSame(
			'<select  id="s_label_key" class="rwmb-select" name="s_label_key"><optgroup label="Nhóm"><option value="label" >Nhãn</option><option value="foo" >Foo</option></optgroup></select>',
			$this->html( [
				'id'      => 's_label_key',
				'type'    => 'select',
				'options' => [
					'Nhóm' => [ 'label' => 'Nhãn', 'foo' => 'Foo' ],
				],
			] )
		);
		$field = RWMB_Field::call( [
			'id'      => 's_incomplete',
			'type'    => 'select',
			'options' => [
				[ 'value' => 'a', 'label' => null ],
			],
		], 'normalize' );
		$this->assertSame(
			'<select  id="s_incomplete" class="rwmb-select" name="s_incomplete"></select>',
			RWMB_Field::call( $field, 'html', '' )
		);
		$this->assertSame( '', apply_filters( 'rwmb_sanitize', 'a', $field, '', 0 ) );
	}

	public function test_null_options_render_an_empty_select(): void {
		$this->assertSame(
			'<select  id="s_null" class="rwmb-select" name="s_null"></select>',
			$this->html( [
				'id'      => 's_null',
				'type'    => 'select',
				'options' => null,
			] )
		);
	}

	public function test_flatten_false_with_option_groups(): void {
		$html = $this->html( [
			'id'      => 's_mixed',
			'type'    => 'select',
			'flatten' => false,
			'options' => [
				[ 'value' => 'p', 'label' => 'Parent' ],
				[ 'value' => 'c', 'label' => 'Child', 'parent' => 'p' ],
				'Group' => [ 'a' => 'A' ],
			],
		] );

		$this->assertSame(
			'<select  id="s_mixed" class="rwmb-select" name="s_mixed"><option value="p" >Parent</option><option value="c" >&nbsp;&nbsp;&nbsp;&nbsp;Child</option><optgroup label="Group"><option value="a" >A</option></optgroup></select>',
			$html
		);

		$this->assertSame(
			'<select  id="s_after" class="rwmb-select" name="s_after"><option value="p" >Parent</option><optgroup label="Nhóm"><option value="a" >A</option></optgroup><option value="c" >Child</option></select>',
			$this->html( [
				'id'      => 's_after',
				'type'    => 'select',
				'flatten' => false,
				'options' => [
					[ 'value' => 'p', 'label' => 'Parent' ],
					'Nhóm' => [ 'a' => 'A' ],
					[ 'value' => 'c', 'label' => 'Child', 'parent' => 'p' ],
				],
			] )
		);
		$this->assertSame(
			'<select  id="s_order" class="rwmb-select" name="s_order"><option value="p" >Parent</option><option value="c" >&nbsp;&nbsp;&nbsp;&nbsp;Child</option><option value="o" >Other</option><optgroup label="Group"><option value="a" >A</option></optgroup></select>',
			$this->html( [
				'id'      => 's_order',
				'type'    => 'select',
				'flatten' => false,
				'options' => [
					[ 'value' => 'p', 'label' => 'Parent' ],
					[ 'value' => 'o', 'label' => 'Other' ],
					[ 'value' => 'c', 'label' => 'Child', 'parent' => 'p' ],
					'Group' => [ 'a' => 'A' ],
				],
			] )
		);
		$this->assertSame(
			'<select  id="s_child_first" class="rwmb-select" name="s_child_first"><option value="p" >Parent</option><option value="c" >&nbsp;&nbsp;&nbsp;&nbsp;Child</option><optgroup label="Group"><option value="gp" >Group parent</option><option value="gc" >&nbsp;&nbsp;&nbsp;&nbsp;Group child</option></optgroup></select>',
			$this->html( [
				'id'      => 's_child_first',
				'type'    => 'select',
				'flatten' => false,
				'options' => [
					[ 'value' => 'c', 'label' => 'Child', 'parent' => 'p' ],
					[ 'value' => 'p', 'label' => 'Parent' ],
					'Group' => [
						[ 'value' => 'gc', 'label' => 'Group child', 'parent' => 'gp' ],
						[ 'value' => 'gp', 'label' => 'Group parent' ],
					],
				],
			] )
		);
		$this->assertSame(
			'<select  id="s_in" class="rwmb-select" name="s_in"><optgroup label="Nhóm"><option value="p" >Parent</option><option value="c" >&nbsp;&nbsp;&nbsp;&nbsp;Child</option></optgroup></select>',
			$this->html( [
				'id'      => 's_in',
				'type'    => 'select',
				'flatten' => false,
				'options' => [
					'Nhóm' => [
						[ 'value' => 'p', 'label' => 'Parent' ],
						[ 'value' => 'c', 'label' => 'Child', 'parent' => 'p' ],
					],
				],
			] )
		);
		$this->assertSame(
			'<select  id="s_cross" class="rwmb-select" name="s_cross"><option value="p" >Parent</option><optgroup label="Nhóm"><option value="c" >Child</option></optgroup></select>',
			$this->html( [
				'id'      => 's_cross',
				'type'    => 'select',
				'flatten' => false,
				'options' => [
					[ 'value' => 'p', 'label' => 'Parent' ],
					'Nhóm' => [
						[ 'value' => 'c', 'label' => 'Child', 'parent' => 'p' ],
					],
				],
			] )
		);
		$this->assertSame(
			'<select  id="s_cross_rev" class="rwmb-select" name="s_cross_rev"><optgroup label="Nhóm"><option value="p" >Parent</option></optgroup><option value="c" >Child</option></select>',
			$this->html( [
				'id'      => 's_cross_rev',
				'type'    => 'select',
				'flatten' => false,
				'options' => [
					'Nhóm' => [
						[ 'value' => 'p', 'label' => 'Parent' ],
					],
					[ 'value' => 'c', 'label' => 'Child', 'parent' => 'p' ],
				],
			] )
		);
		$this->assertSame(
			'<select  id="s_cross_first" class="rwmb-select" name="s_cross_first"><optgroup label="Nhóm"><option value="c" >Child</option></optgroup><option value="p" >Parent</option></select>',
			$this->html( [
				'id'      => 's_cross_first',
				'type'    => 'select',
				'flatten' => false,
				'options' => [
					'Nhóm' => [
						[ 'value' => 'c', 'label' => 'Child', 'parent' => 'p' ],
					],
					[ 'value' => 'p', 'label' => 'Parent' ],
				],
			] )
		);
		$this->assertSame(
			'<select  id="s_zero" class="rwmb-select" name="s_zero"><option value="0" >Zero</option><optgroup label="Nhóm"><option value="a" >A</option></optgroup><option value="5" >Five</option></select>',
			$this->html( [
				'id'      => 's_zero',
				'type'    => 'select',
				'flatten' => false,
				'options' => [
					[ 'value' => 0, 'label' => 'Zero' ],
					'Nhóm' => [ 'a' => 'A' ],
					[ 'value' => 5, 'label' => 'Five', 'parent' => 0 ],
				],
			] )
		);
	}

	public function test_flat_and_hierarchical_html_unchanged(): void {
		$this->assertSame(
			'<select  id="s_flat" class="rwmb-select" name="s_flat"><option value="java" >Java</option><option value="php" >PHP</option></select>',
			$this->html( [
				'id'      => 's_flat',
				'type'    => 'select',
				'options' => [ 'java' => 'Java', 'php' => 'PHP' ],
			] )
		);
		$this->assertSame(
			'<select  id="s_hier" class="rwmb-select" name="s_hier"><option value="p" >Parent</option><option value="c" >&nbsp;&nbsp;&nbsp;&nbsp;Child</option></select>',
			$this->html( [
				'id'      => 's_hier',
				'type'    => 'select',
				'flatten' => false,
				'options' => [
					[ 'value' => 'p', 'label' => 'Parent' ],
					[ 'value' => 'c', 'label' => 'Child', 'parent' => 'p' ],
				],
			] )
		);
	}
}
