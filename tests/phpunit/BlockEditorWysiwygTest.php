<?php
declare( strict_types=1 );

class BlockEditorWysiwygTest extends WP_UnitTestCase {
	private $captured_mce_init = [];
	private $captured_editor_settings = [];

	public function set_up(): void {
		parent::set_up();

		$this->captured_mce_init        = [];
		$this->captured_editor_settings = [];

		add_filter( 'user_can_richedit', '__return_true' );
		add_filter( 'tiny_mce_before_init', [ $this, 'capture_mce_init' ], 999, 2 );
		add_filter( 'wp_editor_settings', [ $this, 'capture_editor_settings' ], 999, 2 );
	}

	public function tear_down(): void {
		remove_filter( 'user_can_richedit', '__return_true' );
		remove_filter( 'tiny_mce_before_init', [ $this, 'capture_mce_init' ], 999 );
		remove_filter( 'wp_editor_settings', [ $this, 'capture_editor_settings' ], 999 );

		$GLOBALS['current_screen'] = null;

		parent::tear_down();
	}

	public function capture_mce_init( array $mce_init, string $editor_id ): array {
		$this->captured_mce_init[ $editor_id ] = $mce_init;
		return $mce_init;
	}

	public function capture_editor_settings( array $settings, string $editor_id ): array {
		$this->captured_editor_settings[ $editor_id ] = $settings;
		return $settings;
	}

	private function render_wysiwyg( array $field, string $meta = '' ): string {
		$field = array_merge(
			[
				'id'         => 'test_wysiwyg',
				'field_name' => 'test_wysiwyg',
				'type'       => 'wysiwyg',
			],
			$field
		);

		$field = RWMB_Wysiwyg_Field::normalize( $field );

		return (string) RWMB_Wysiwyg_Field::html( $meta, $field );
	}

	public function test_block_editor_sets_wp_skip_init(): void {
		set_current_screen( 'post' );
		get_current_screen()->is_block_editor( true );

		$this->render_wysiwyg( [ 'id' => 'hero_description', 'field_name' => 'hero_description' ] );

		$this->assertArrayHasKey( 'hero_description', $this->captured_mce_init );
		$this->assertTrue(
			! empty( $this->captured_mce_init['hero_description']['wp_skip_init'] ),
			'WYSIWYG field on block editor must set wp_skip_init so WordPress skips duplicate auto-init.'
		);
	}

	public function test_block_editor_multiple_wysiwyg_fields_all_skip_init(): void {
		set_current_screen( 'post' );
		get_current_screen()->is_block_editor( true );

		$fields = [
			[
				'id'         => 'hero_description',
				'field_name' => 'hero_description',
			],
			[
				'id'         => 'lunga_descrizione',
				'field_name' => 'banner_images_sezioni[0][text_121][lunga_descrizione]',
				'raw'        => true,
			],
			[
				'id'         => 'offer_description',
				'field_name' => 'offer_description',
			],
		];

		foreach ( $fields as $field ) {
			$this->render_wysiwyg( $field );
		}

		foreach ( $fields as $field ) {
			$id = $field['id'];
			$this->assertArrayHasKey( $id, $this->captured_mce_init, "Missing mceInit for {$id}" );
			$this->assertTrue(
				! empty( $this->captured_mce_init[ $id ]['wp_skip_init'] ),
				"Expected wp_skip_init to be truthy for {$id} on block editor."
			);
		}
	}

	public function test_block_editor_preserves_custom_tinymce_options(): void {
		set_current_screen( 'post' );
		get_current_screen()->is_block_editor( true );

		$this->render_wysiwyg(
			[
				'id'         => 'custom_mce_wysiwyg',
				'field_name' => 'custom_mce_wysiwyg',
				'options'    => [
					'tinymce' => [
						'toolbar1' => 'bold,italic',
						'height'   => 250,
					],
				],
			]
		);

		$this->assertArrayHasKey( 'custom_mce_wysiwyg', $this->captured_mce_init );
		$mce = $this->captured_mce_init['custom_mce_wysiwyg'];

		$this->assertTrue( ! empty( $mce['wp_skip_init'] ) );
		$this->assertSame( 'bold,italic', $mce['toolbar1'] ?? null );
		$this->assertSame( 250, $mce['height'] ?? null );
	}

	public function test_block_editor_respects_tinymce_disabled(): void {
		set_current_screen( 'post' );
		get_current_screen()->is_block_editor( true );

		$html = $this->render_wysiwyg(
			[
				'id'         => 'no_tinymce_wysiwyg',
				'field_name' => 'no_tinymce_wysiwyg',
				'options'    => [
					'tinymce' => false,
				],
			],
			'Plain content'
		);

		$this->assertStringContainsString( 'textarea', $html );
		$this->assertStringContainsString( 'Plain content', $html );
		$this->assertArrayHasKey( 'no_tinymce_wysiwyg', $this->captured_editor_settings );
		$this->assertFalse( $this->captured_editor_settings['no_tinymce_wysiwyg']['tinymce'] );
		$this->assertArrayNotHasKey( 'no_tinymce_wysiwyg', $this->captured_mce_init );
	}

	public function test_block_editor_keeps_falsy_tinymce_disabled(): void {
		set_current_screen( 'post' );
		get_current_screen()->is_block_editor( true );

		foreach ( [ 'zero' => 0, 'empty_string' => '', 'null_value' => null ] as $id => $value ) {
			$this->render_wysiwyg( [ 'id' => $id, 'field_name' => $id, 'options' => [ 'tinymce' => $value ] ] );
			$this->assertArrayNotHasKey( $id, $this->captured_mce_init, "TinyMCE must stay disabled for {$id}." );
		}
	}

	public function test_block_editor_renders_textarea_and_preserves_saved_content(): void {
		set_current_screen( 'post' );
		get_current_screen()->is_block_editor( true );

		$content = '<p>Saved editor content</p>';
		$html    = $this->render_wysiwyg(
			[
				'id'         => 'saved_content_wysiwyg',
				'field_name' => 'saved_content_wysiwyg',
			],
			$content
		);

		$this->assertStringContainsString( 'wp-editor-wrap', $html );
		$this->assertStringContainsString( 'rwmb-wysiwyg', $html );
		$this->assertStringContainsString( 'Saved editor content', $html );
	}

	public function test_classic_editor_does_not_force_wp_skip_init(): void {
		set_current_screen( 'post' );
		get_current_screen()->is_block_editor( false );

		$this->render_wysiwyg( [ 'id' => 'classic_wysiwyg', 'field_name' => 'classic_wysiwyg' ] );

		$this->assertArrayHasKey( 'classic_wysiwyg', $this->captured_mce_init );
		$this->assertEmpty(
			$this->captured_mce_init['classic_wysiwyg']['wp_skip_init'] ?? false,
			'Classic editor must not force wp_skip_init so WordPress initializes TinyMCE normally.'
		);
	}

	public function test_non_post_admin_screens_do_not_force_wp_skip_init(): void {
		$screens = [
			'edit-tags'       => 'term_wysiwyg',
			'profile'         => 'user_wysiwyg',
			'options-general' => 'settings_wysiwyg',
		];

		foreach ( $screens as $screen_id => $field_id ) {
			set_current_screen( $screen_id );
			$this->render_wysiwyg( [ 'id' => $field_id, 'field_name' => $field_id ] );

			$this->assertArrayHasKey( $field_id, $this->captured_mce_init );
			$this->assertEmpty(
				$this->captured_mce_init[ $field_id ]['wp_skip_init'] ?? false,
				"Screen '{$screen_id}' must not force wp_skip_init."
			);
		}
	}

	public function test_frontend_without_current_screen_does_not_force_wp_skip_init(): void {
		$GLOBALS['current_screen'] = null;

		$this->render_wysiwyg( [ 'id' => 'frontend_wysiwyg', 'field_name' => 'frontend_wysiwyg' ] );

		$this->assertArrayHasKey( 'frontend_wysiwyg', $this->captured_mce_init );
		$this->assertEmpty(
			$this->captured_mce_init['frontend_wysiwyg']['wp_skip_init'] ?? false,
			'Frontend rendering (no current screen) must not force wp_skip_init.'
		);
	}

	public function test_classic_editor_respects_explicit_wp_skip_init_true(): void {
		set_current_screen( 'post' );
		get_current_screen()->is_block_editor( false );

		$this->render_wysiwyg(
			[
				'id'         => 'explicit_skip_wysiwyg',
				'field_name' => 'explicit_skip_wysiwyg',
				'options'    => [
					'tinymce' => [
						'wp_skip_init' => true,
					],
				],
			]
		);

		$this->assertArrayHasKey( 'explicit_skip_wysiwyg', $this->captured_mce_init );
		$this->assertTrue( ! empty( $this->captured_mce_init['explicit_skip_wysiwyg']['wp_skip_init'] ) );
	}
}
