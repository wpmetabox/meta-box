<?php

class KsesSlashedInputTest extends WP_UnitTestCase {
	private RWMB_Sanitizer $sanitizer;

	public function set_up(): void {
		parent::set_up();
		$this->sanitizer = new RWMB_Sanitizer();

		// block_editor only runs kses for users without unfiltered_html.
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * @dataProvider htmlFieldTypes
	 */
	public function testKeepsAttributesOfSlashedInput( string $type ): void {
		$html   = '<p><a href="https://example.com" class="btn" target="_blank">link</a> <span style="color: red">red</span></p>';
		$stored = wp_unslash( $this->sanitize( wp_slash( $html ), $type ) );

		$this->assert_attributes_kept( $stored );
	}

	/**
	 * @dataProvider htmlFieldTypes
	 */
	public function testKeepsBackslashesOfSlashedInput( string $type ): void {
		$text = 'C:\\path\\to "quoted" it\'s';

		$this->assertSame( wp_slash( $text ), $this->sanitize( wp_slash( $text ), $type ) );
	}

	/**
	 * @dataProvider htmlFieldTypes
	 */
	public function testStillStripsUnsafeMarkup( string $type ): void {
		$stored = wp_unslash( $this->sanitize( wp_slash( '<p onclick="x()">ok</p><script>alert(1)</script>' ), $type ) );

		$this->assertStringNotContainsString( '<script', $stored );
		$this->assertStringNotContainsString( 'onclick', $stored );
	}

	public function testDropsNonScalarValue(): void {
		foreach ( [ 'textarea', 'wysiwyg' ] as $type ) {
			$this->assertSame( '', $this->sanitizer->sanitize( [ '<b>x</b>' ], $this->field( $type ) ), $type );
		}
	}

	public function testSanitizesEachCloneOfSlashedInput(): void {
		$html  = '<a href="https://example.com" class="btn">link</a> <span style="color: red">red</span>';
		$field = $this->field( 'textarea', [ 'clone' => true ] );
		$clone = RWMB_Clone::value( wp_slash( [ $html, "second $html" ] ), [], 0, $field );

		$this->assertCount( 2, $clone );
		foreach ( wp_unslash( $clone ) as $stored ) {
			$this->assert_attributes_kept( $stored );
		}
	}

	public function htmlFieldTypes(): array {
		return [
			'textarea'     => [ 'textarea' ],
			'wysiwyg'      => [ 'wysiwyg' ],
			'block_editor' => [ 'block_editor' ],
		];
	}

	private function sanitize( string $value, string $type ): string {
		return $this->sanitizer->sanitize( $value, $this->field( $type ) );
	}

	private function field( string $type, array $settings = [] ): array {
		return RWMB_Field::call( 'normalize', array_merge( [
			'id'   => 'kses_slashed',
			'type' => $type,
		], $settings ) );
	}

	private function assert_attributes_kept( string $stored ): void {
		$this->assertStringNotContainsString( '&quot;', $stored );
		$this->assertStringContainsString( 'href="https://example.com"', $stored );
		$this->assertStringContainsString( 'class="btn"', $stored );
		$this->assertStringContainsString( 'style="color: red"', $stored );
	}
}
