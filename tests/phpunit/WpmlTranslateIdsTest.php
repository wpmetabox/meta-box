<?php

class WpmlTranslateIdsTest extends WP_UnitTestCase {
	/**
	 * Translation map of the fake WPML: [ type => [ original ID => translated ID ] ].
	 *
	 * @var array
	 */
	protected $map = [];

	/**
	 * Object types received by the wpml_object_id filter.
	 *
	 * @var array
	 */
	protected $received_types = [];

	public function set_up(): void {
		parent::set_up();

		$this->map            = [];
		$this->received_types = [];

		add_filter( 'wpml_object_id', [ $this, 'mock_wpml_object_id' ], 10, 4 );
	}

	public function tear_down(): void {
		remove_filter( 'wpml_object_id', [ $this, 'mock_wpml_object_id' ], 10 );

		parent::tear_down();
	}

	/**
	 * Simulate WPML: accept only a string type, return the original ID when no translation exists.
	 */
	public function mock_wpml_object_id( $id, $type, $return_original, $language ) {
		$this->received_types[] = $type;

		if ( ! is_string( $type ) ) {
			return $id;
		}

		return $this->map[ $type ][ (int) $id ] ?? $id;
	}

	protected function register_meta_box( string $id, array $field ): void {
		$meta_box = rwmb_get_registry( 'meta_box' )->make( [
			'id'         => $id,
			'post_types' => 'post',
			'fields'     => [ $field ],
		] );
		$meta_box->register_fields();
	}

	protected function translate( string $field_id, string $value ) {
		$post_id = self::factory()->post->create();
		$wpml    = new \MetaBox\Integrations\WPML();

		return $wpml->translate_ids( $value, 'fr', [
			'context'        => 'custom_field',
			'key'            => $field_id,
			'master_post_id' => $post_id,
		] );
	}

	public function test_post_field_passes_single_post_type(): void {
		$this->map = [ 'page' => [ 10 => 1010 ] ];
		$this->register_meta_box( 'wpml-ids-post', [
			'id'        => 'wpml_ids_post',
			'type'      => 'post',
			'post_type' => 'page',
		] );

		$this->assertSame( 1010, $this->translate( 'wpml_ids_post', '10' ) );
		$this->assertSame( [ 'page' ], $this->received_types );
	}

	public function test_post_field_comma_separated_ids(): void {
		$this->map = [ 'page' => [ 10 => 1010, 20 => 1020 ] ];
		$this->register_meta_box( 'wpml-ids-post-list', [
			'id'        => 'wpml_ids_post_list',
			'type'      => 'post',
			'post_type' => 'page',
		] );

		$this->assertSame( '1010,1020', $this->translate( 'wpml_ids_post_list', '10,20' ) );
	}

	public function test_post_field_multiple_post_types(): void {
		$this->map = [
			'post' => [ 7 => 1007 ],
			'page' => [ 42 => 1042 ],
		];
		$this->register_meta_box( 'wpml-ids-post-multi', [
			'id'        => 'wpml_ids_post_multi',
			'type'      => 'post',
			'post_type' => [ 'post', 'page' ],
		] );

		// The ID of a page is translated even though 'post' is the first type.
		$this->assertSame( 1042, $this->translate( 'wpml_ids_post_multi', '42' ) );
		// Mixed types in one value.
		$this->assertSame( '1007,1042', $this->translate( 'wpml_ids_post_multi', '7,42' ) );
		// No translation for any type: keep the original ID.
		$this->assertSame( '99', $this->translate( 'wpml_ids_post_multi', '99' ) );
	}

	public function test_taxonomy_advanced_single_taxonomy(): void {
		$this->map = [ 'category' => [ 10 => 1010 ] ];
		$this->register_meta_box( 'wpml-ids-tax', [
			'id'       => 'wpml_ids_tax',
			'type'     => 'taxonomy_advanced',
			'taxonomy' => 'category',
		] );

		$this->assertSame( 1010, $this->translate( 'wpml_ids_tax', '10' ) );
		$this->assertSame( [ 'category' ], $this->received_types );
	}

	public function test_taxonomy_advanced_multiple_taxonomies(): void {
		$this->map = [ 'post_tag' => [ 5 => 1005 ] ];
		$this->register_meta_box( 'wpml-ids-tax-multi', [
			'id'       => 'wpml_ids_tax_multi',
			'type'     => 'taxonomy_advanced',
			'taxonomy' => [ 'category', 'post_tag' ],
		] );

		$this->assertSame( 1005, $this->translate( 'wpml_ids_tax_multi', '5' ) );
	}

	public function test_get_translated_value_single_and_multiple_post_types(): void {
		$this->map = [
			'post' => [ 7 => 1007 ],
			'page' => [ 42 => 1042 ],
		];
		$wpml  = new \MetaBox\Integrations\WPML();
		$field = [
			'type'      => 'post',
			'post_type' => [ 'post', 'page' ],
		];

		$this->assertSame( 1042, $wpml->get_translated_value( 42, $field ) );
		$this->assertSame( [ 1007, 1042 ], $wpml->get_translated_value( [ 7, 42 ], $field ) );
		$this->assertSame( 'abc', $wpml->get_translated_value( 'abc', $field ) );

		$single = [
			'type'      => 'post',
			'post_type' => [ 'page' ],
		];
		$this->assertSame( 1042, $wpml->get_translated_value( 42, $single ) );
	}

	public function test_get_translated_value_ignores_other_field_types(): void {
		$this->map = [ 'page' => [ 42 => 1042 ] ];
		$wpml      = new \MetaBox\Integrations\WPML();

		$this->assertSame( 42, $wpml->get_translated_value( 42, [ 'type' => 'text' ] ) );
		$this->assertSame( 42, $wpml->get_translated_value( 42, 'not-a-field' ) );
	}
}
