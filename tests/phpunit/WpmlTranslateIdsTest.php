<?php

class WpmlTranslateIdsTest extends WP_UnitTestCase {
	/**
	 * Object types received by the wpml_object_id filter.
	 *
	 * @var array
	 */
	protected $received_types = [];

	public function set_up(): void {
		parent::set_up();

		$this->received_types = [];

		add_filter( 'wpml_object_id', [ $this, 'mock_wpml_object_id' ], 10, 4 );
	}

	public function tear_down(): void {
		remove_filter( 'wpml_object_id', [ $this, 'mock_wpml_object_id' ], 10 );

		parent::tear_down();
	}

	/**
	 * Simulate WPML: record the object type and "translate" ID by adding 1000.
	 */
	public function mock_wpml_object_id( $id, $type, $return_original, $language ) {
		$this->received_types[] = $type;

		return is_string( $type ) ? (int) $id + 1000 : $id;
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
		$this->register_meta_box( 'wpml-ids-post', [
			'id'        => 'wpml_ids_post',
			'type'      => 'post',
			'post_type' => 'page',
		] );

		$this->assertSame( 1010, $this->translate( 'wpml_ids_post', '10' ) );
		$this->assertSame( [ 'page' ], $this->received_types );
	}

	public function test_post_field_comma_separated_ids(): void {
		$this->register_meta_box( 'wpml-ids-post-multi', [
			'id'        => 'wpml_ids_post_multi',
			'type'      => 'post',
			'post_type' => 'page',
		] );

		$this->assertSame( '1010,1020', $this->translate( 'wpml_ids_post_multi', '10,20' ) );
		$this->assertSame( [ 'page', 'page' ], $this->received_types );
	}

	public function test_taxonomy_advanced_field_passes_single_taxonomy(): void {
		$this->register_meta_box( 'wpml-ids-tax', [
			'id'       => 'wpml_ids_tax',
			'type'     => 'taxonomy_advanced',
			'taxonomy' => 'category',
		] );

		$this->assertSame( 1010, $this->translate( 'wpml_ids_tax', '10' ) );
		$this->assertSame( [ 'category' ], $this->received_types );
	}
}