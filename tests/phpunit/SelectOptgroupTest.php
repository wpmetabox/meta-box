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
		$this->assertFalse( RWMB_Choice_Field::is_option_group( [ 'label' => 'Nhãn', 'value' => 'Giá trị' ] ) );
		$this->assertTrue( RWMB_Choice_Field::is_option_group( [ 'label' => 'Nhãn', 'foo' => 'Foo' ] ) );
	}

	public function test_option_array_with_label_and_value_is_not_a_group(): void {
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

	public function test_flatten_false_keeps_child_indent_beside_optgroup(): void {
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
			'<select  id="s_after" class="rwmb-select" name="s_after"><option value="p" >Parent</option><optgroup label="Nhóm"><option value="a" >A</option></optgroup><option value="c" >&nbsp;&nbsp;&nbsp;&nbsp;Child</option></select>',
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
