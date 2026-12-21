<?php
class SelectOptgroupTest extends WP_UnitTestCase {
	private function grouped_options(): array {
		return [
			'plain'   => 'Plain',
			'Monkeys' => [
				'king_kong'      => 'King Kong',
				'curious_george' => 'Curious George',
			],
		];
	}

	private function hier_options(): array {
		return [
			[
				'value' => 'option1',
				'label' => 'Option 1',
			],
			[
				'value' => 'option2',
				'label' => 'Option 2',
			],
			[
				'value' => 'option3',
				'label' => 'Option 3',
			],
			[
				'value'  => 'suboption11',
				'label'  => 'SubOption 1',
				'parent' => 'option1',
			],
			[
				'value'  => 'suboption12',
				'label'  => 'SubOption 2',
				'parent' => 'option1',
			],
			[
				'value'  => 'suboption13',
				'label'  => 'SubOption 3',
				'parent' => 'option2',
			],
		];
	}

	private function html( array $field, $meta = '' ): string {
		$field = RWMB_Field::call( $field, 'normalize' );
		return RWMB_Field::call( $field, 'html', $meta );
	}

	public function test_grouped_html_renders_optgroup_and_keeps_flat_option(): void {
		$html = $this->html( [
			'id'      => 'sa_group',
			'type'    => 'select_advanced',
			'options' => $this->grouped_options(),
		], 'king_kong' );

		$this->assertStringContainsString( '<optgroup label="Monkeys">', $html );
		$this->assertStringContainsString( '<option value="plain" >Plain</option>', $html );
		$this->assertMatchesRegularExpression( '/<option value="king_kong"\s+selected=["\']selected["\']>King Kong<\/option>/', $html );
		$this->assertStringContainsString( '<option value="curious_george" >Curious George</option>', $html );
		$this->assertTrue( strpos( $html, '<option value="plain"' ) < strpos( $html, '<optgroup' ) );
	}

	public function test_select_flattens_groups_for_sanitize_and_format(): void {
		$options = $this->grouped_options();
		$this->assertSame( [ 'plain' ], array_keys( RWMB_Choice_Field::transform_options( $options ) ) );

		$flat = RWMB_Select_Field::flatten_options( $options );
		$this->assertSame( 'King Kong', $flat['king_kong']->label );
		$this->assertArrayNotHasKey( 'Monkeys', $flat );

		$field = RWMB_Field::call( [
			'id'      => 'sa_group',
			'type'    => 'select_advanced',
			'options' => $options,
		], 'normalize' );

		$this->assertSame( 'king_kong', apply_filters( 'rwmb_sanitize', 'king_kong', $field, '', 0 ) );
		$this->assertSame( '', apply_filters( 'rwmb_sanitize', 'not_a_choice', $field, '', 0 ) );
		$this->assertSame( 'King Kong', RWMB_Select_Field::format_single_value( $field, 'king_kong', [], 0 ) );
	}

	public function test_null_option_keys_are_not_groups(): void {
		$this->assertFalse( RWMB_Choice_Field::is_option_group( [ 'label' => null ] ) );
		$this->assertFalse( RWMB_Choice_Field::is_option_group( [ 'value' => null ] ) );

		$transformed = RWMB_Choice_Field::transform_options( [
			[ 'label' => null ],
			[ 'value' => null ],
			'plain'   => 'Plain',
		] );
		$this->assertSame( [ 'plain' ], array_keys( $transformed ) );
	}

	public function test_flatten_false_still_renders_optgroup(): void {
		$html = $this->html( [
			'id'      => 's_group',
			'type'    => 'select',
			'flatten' => false,
			'options' => [
				'Fruits'  => [ 'apple' => 'Apple' ],
				'Animals' => [ 'cat' => 'Cat' ],
			],
		] );

		$this->assertStringContainsString( '<optgroup label="Fruits">', $html );
		$this->assertStringContainsString( '<optgroup label="Animals">', $html );
	}

	public function test_flat_and_hierarchical_html_unchanged(): void {
		$flat = $this->html( [
			'id'      => 's_flat',
			'type'    => 'select',
			'options' => [
				'java' => 'Java',
				'php'  => 'PHP',
			],
		] );
		$this->assertSame(
			'<select  id="s_flat" class="rwmb-select" name="s_flat"><option value="java" >Java</option><option value="php" >PHP</option></select>',
			$flat
		);

		$hier = $this->html( [
			'id'      => 's_hier',
			'type'    => 'select',
			'flatten' => false,
			'options' => $this->hier_options(),
		] );
		$this->assertSame(
			'<select  id="s_hier" class="rwmb-select" name="s_hier"><option value="option1" >Option 1</option><option value="suboption11" >&nbsp;&nbsp;&nbsp;&nbsp;SubOption 1</option><option value="suboption12" >&nbsp;&nbsp;&nbsp;&nbsp;SubOption 2</option><option value="option2" >Option 2</option><option value="suboption13" >&nbsp;&nbsp;&nbsp;&nbsp;SubOption 3</option><option value="option3" >Option 3</option></select>',
			$hier
		);
	}
}
