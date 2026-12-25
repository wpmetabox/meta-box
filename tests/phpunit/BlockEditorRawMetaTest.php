<?php
class BlockEditorRawMetaTest extends WP_UnitTestCase {
	private const DIRTY = '<!-- wp:paragraph {"a":"b"} --><p class="k">O\'k \\ "q"</p><!-- /wp:paragraph --><img src="x" onerror="alert(1)">';
	private const CLEAN = '<!-- wp:paragraph {"a":"b"} --><p class="k">O\'k \\ "q"</p><!-- /wp:paragraph --><img src="x">';

	private $admin;
	private $contributor;

	public function set_up(): void {
		parent::set_up();
		$this->admin       = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$this->contributor = self::factory()->user->create( [ 'role' => 'contributor' ] );
	}

	public function shapes(): array {
		$block = [
			'id'   => 'b',
			'type' => 'block_editor',
		];
		$text  = [
			'id'   => 't',
			'type' => 'text',
		];
		$group = [
			'type'   => 'group',
			'fields' => [ $block, $text ],
		];
		$item  = fn( $html ) => [
			'b' => $html,
			't' => 'a < b & "c"',
		];

		return [
			'single'       => [ $block, fn( $html ) => $html ],
			'clone'        => [ [ 'clone' => true ] + $block, fn( $html ) => [ $html, $html ] ],
			'group'        => [ $group, $item ],
			'clone group'  => [ [ 'clone' => true ] + $group, fn( $html ) => [ $item( $html ), $item( $html ) ] ],
			'nested group' => [
				[
					'type'   => 'group',
					'fields' => [
						[
							'id'    => 'g',
							'clone' => true,
						] + $group,
					],
				],
				fn( $html ) => [ 'g' => [ $item( $html ) ] ],
			],
		];
	}

	/**
	 * @dataProvider shapes
	 */
	public function testCoreWriteIsFiltered( array $field, callable $value ): void {
		$id = $this->register( $field )['id'];

		$this->assertSame( $value( self::CLEAN ), $this->write( $this->contributor, $id, $value( self::DIRTY ) ) );
		$this->assertSame( $value( self::DIRTY ), $this->write( $this->admin, $id, $value( self::DIRTY ) ) );
	}

	/**
	 * @dataProvider shapes
	 */
	public function testStoredValueIsFilteredByPostAuthor( array $field, callable $value ): void {
		$field = $this->register( $field );
		wp_set_current_user( $this->admin );

		$this->assertSame( $value( self::CLEAN ), $this->read( $this->contributor, $field, $value( self::DIRTY ) ) );
		$this->assertSame( $value( self::DIRTY ), $this->read( $this->admin, $field, $value( self::DIRTY ) ) );
	}

	public function html_types(): array {
		return [
			'textarea' => [ 'textarea' ],
			'wysiwyg'  => [ 'wysiwyg' ],
		];
	}

	/**
	 * @dataProvider html_types
	 */
	public function testOtherHtmlFieldsAreFilteredOnWriteOnly( string $type ): void {
		$field = $this->register( [ 'type' => $type ] );
		$clone = $this->register( [
			'type'  => $type,
			'clone' => true,
		] );
		$group = $this->register( [
			'type'   => 'group',
			'fields' => [
				[
					'id'   => 'h',
					'type' => $type,
				],
			],
		] );

		$this->assertSame( self::CLEAN, $this->write( $this->contributor, $field['id'], self::DIRTY ) );
		$this->assertSame( [ self::CLEAN ], $this->write( $this->contributor, $clone['id'], [ self::DIRTY ] ) );
		$this->assertSame( [ 'h' => self::CLEAN ], $this->write( $this->contributor, $group['id'], [ 'h' => self::DIRTY ] ) );
		$this->assertSame( self::DIRTY, $this->write( $this->admin, $field['id'], self::DIRTY ) );

		$this->assertSame( self::DIRTY, $this->read( $this->contributor, $field, self::DIRTY ) );
		$this->assertSame( [ 'h' => self::DIRTY ], $this->read( $this->contributor, $group, [ 'h' => self::DIRTY ] ) );
	}

	/**
	 * @dataProvider html_types
	 */
	public function testFormSaveOfOtherHtmlFieldsIsUnchanged( string $type ): void {
		$field   = $this->register( [ 'type' => $type ] );
		$html    = 'a < b & "c" \ <b>d</b><img src="x" onerror="alert(1)">';
		$post_id = self::factory()->post->create( [ 'post_author' => $this->contributor ] );
		wp_set_current_user( $this->contributor );

		$value = RWMB_Field::process_value( wp_slash( $html ), $post_id, $field );
		RWMB_Field::call( $field, 'save', $value, '', $post_id );

		$this->assertSame( wp_unslash( $value ), get_post_meta( $post_id, $field['id'], true ) );
	}

	public function testCloneGroupIsFilteredWithUnexpectedKeys(): void {
		$field = [
			'type'   => 'group',
			'clone'  => true,
			'fields' => [
				[
					'id'   => 'b',
					'type' => 'block_editor',
				],
			],
		];
		$id    = $this->register( $field )['id'];
		$value = $this->write( $this->contributor, $id, [
			'b' => 'x',
			0   => [ 'b' => self::DIRTY ],
		] );

		$this->assertSame( self::CLEAN, $value[0]['b'] );
	}

	public function testSelectWithSameIdInAnotherPostTypeIsUnchanged(): void {
		$id       = $this->register( [ 'type' => 'textarea' ] )['id'];
		$meta_box = new RW_Meta_Box( [
			'id'         => uniqid( 'box_' ),
			'title'      => 'Test',
			'post_types' => 'page',
			'fields'     => [
				[
					'id'      => $id,
					'type'    => 'select',
					'options' => [ 'R&D' => 'R&D' ],
				],
			],
		] );
		$meta_box->register_fields();

		$field     = reset( $meta_box->meta_box['fields'] );
		$author_id = self::factory()->user->create( [ 'role' => 'author' ] );
		$page_id   = self::factory()->post->create( [
			'post_type'   => 'page',
			'post_author' => $author_id,
		] );
		wp_set_current_user( $author_id );

		$value = RWMB_Field::process_value( 'R&D', $page_id, $field );
		RWMB_Field::call( $field, 'save', $value, '', $page_id );

		$this->assertSame( 'R&D', get_post_meta( $page_id, $id, true ) );
	}

	public function malformed_groups(): array {
		return [
			'unknown key'            => [ false, fn( $html ) => [ 'zzz' => $html ] ],
			'empty key'              => [ false, fn( $html ) => [ '' => $html ] ],
			'unknown nested key'     => [ false, fn( $html ) => [ 'g' => [ 'zzz' => [ $html ] ] ] ],
			'clones in single group' => [ false, fn( $html ) => [ [ 'b' => $html ] ] ],
			'string group'           => [ false, fn( $html ) => $html ],
			'string sub-group'       => [ false, fn( $html ) => [ 'g' => $html ] ],
			'unknown key in clone'   => [ true, fn( $html ) => [ [ 'zzz' => $html ] ] ],
			'string clone'           => [ true, fn( $html ) => [ $html ] ],
			'single in clone group'  => [ true, fn( $html ) => [ 'b' => $html ] ],
			'string clone group'     => [ true, fn( $html ) => $html ],
		];
	}

	/**
	 * @dataProvider malformed_groups
	 */
	public function testMalformedGroupIsFilteredOnWrite( bool $clone, callable $value ): void {
		$block = [
			'id'   => 'b',
			'type' => 'block_editor',
		];
		$id    = $this->register( [
			'type'   => 'group',
			'clone'  => $clone,
			'fields' => [
				[
					'id'   => '',
					'type' => 'heading',
				],
				$block,
				[
					'id'     => 'g',
					'type'   => 'group',
					'fields' => [ $block ],
				],
			],
		] )['id'];

		$this->assertSame( $value( self::CLEAN ), $this->write( $this->contributor, $id, $value( self::DIRTY ) ) );
		$this->assertSame( $value( self::DIRTY ), $this->write( $this->admin, $id, $value( self::DIRTY ) ) );
	}

	public function testIncompleteGroupSettingsCauseNoWarnings(): void {
		$value     = [ 'a' => '<b>x</b>' ];
		$no_fields = $this->register( [ 'type' => 'group' ] )['id'];
		$no_type   = $this->register( [
			'type'   => 'group',
			'fields' => [ [ 'id' => 'a' ] ],
		] )['id'];

		$this->assertSame( $value, $this->write( $this->contributor, $no_fields, $value ) );
		$this->assertSame( $value, $this->write( $this->contributor, $no_type, $value ) );
	}

	public function testStoredIframeIsKeptWithoutScripts(): void {
		$field = $this->register( [ 'type' => 'block_editor' ] );
		$safe  = '<iframe sandbox="allow-scripts" src="https://example.com" width="560"></iframe>';

		$this->assertSame( $safe, $this->read( $this->contributor, $field, $safe ) );

		$value = $this->read( $this->contributor, $field, '<iframe src="javascript:alert(1)" srcdoc="x" onload="alert(1)"></iframe>' );

		$this->assertSame( '<iframe src="alert(1)"></iframe>', $value );
	}

	public function testCustomSanitizeCallbackIsRespected(): void {
		$id = $this->register( [
			'type'              => 'block_editor',
			'sanitize_callback' => 'none',
		] )['id'];

		$this->assertSame( self::DIRTY, $this->write( $this->contributor, $id, self::DIRTY ) );
	}

	public function testInvalidSanitizeCallbackIsFiltered(): void {
		$field = $this->register( [
			'type'              => 'block_editor',
			'sanitize_callback' => 'not_a_function',
		] );

		$this->assertSame( self::CLEAN, $this->write( $this->contributor, $field['id'], self::DIRTY ) );
		$this->assertSame( self::CLEAN, $this->read( $this->contributor, $field, self::DIRTY ) );
	}

	public function testCloneAsMultipleGroupIsFiltered(): void {
		$field = $this->register( [
			'type'              => 'group',
			'clone'             => true,
			'clone_as_multiple' => true,
			'fields'            => [
				[
					'id'   => 'b',
					'type' => 'block_editor',
				],
			],
		] );

		$this->assertSame( [ 'b' => self::CLEAN ], $this->write( $this->contributor, $field['id'], [ 'b' => self::DIRTY ] ) );
		$this->assertSame( [ [ 'b' => self::CLEAN ] ], $this->read( $this->contributor, $field, [ 'b' => self::DIRTY ] ) );
	}

	public function testStoredValueIsFilteredWithoutFieldStorage(): void {
		$field = $this->register( [ 'type' => 'block_editor' ] );
		unset( $field['storage'] );

		$this->assertSame( self::CLEAN, $this->read( $this->contributor, $field, self::DIRTY ) );
	}

	public function testStoredValueOfAnotherTypeWithSameIdIsNotFiltered(): void {
		$field         = $this->register( [ 'type' => 'block_editor' ] );
		$field['type'] = 'text';

		$this->assertSame( 'a < b & c', $this->read( $this->contributor, $field, 'a < b & c' ) );
	}

	public function testSameFieldIdInAnotherStorageIsNotFiltered(): void {
		$field            = $this->register( [ 'type' => 'block_editor' ] );
		$field['storage'] = new class extends RWMB_Base_Storage {
			public function get( $object_id, $meta_key, $args = false ) {
				return '<script>1</script>';
			}
		};

		$post_id = self::factory()->post->create( [ 'post_author' => $this->contributor ] );

		$this->assertSame( '<script>1</script>', RWMB_Field::call( $field, 'raw_meta', $post_id ) );
	}

	private function register( array $field ): array {
		$field    = [ 'id' => uniqid( 'raw_' ) ] + $field;
		$meta_box = new RW_Meta_Box( [
			'id'     => uniqid( 'box_' ),
			'title'  => 'Test',
			'fields' => [ $field ],
		] );
		$meta_box->register_fields();

		return reset( $meta_box->meta_box['fields'] );
	}

	private function write( int $user_id, string $key, $value ) {
		wp_set_current_user( $user_id );
		$post_id = self::factory()->post->create( [ 'post_author' => $user_id ] );
		add_post_meta( $post_id, $key, wp_slash( $value ) );

		return get_post_meta( $post_id, $key, true );
	}

	private function read( int $author, array $field, $value ) {
		global $wpdb;

		$post_id = self::factory()->post->create( [ 'post_author' => $author ] );
		$wpdb->insert( $wpdb->postmeta, [
			'post_id'    => $post_id,
			'meta_key'   => $field['id'],
			'meta_value' => maybe_serialize( $value ),
		] );
		wp_cache_delete( $post_id, 'post_meta' );

		return RWMB_Field::call( $field, 'raw_meta', $post_id );
	}
}
