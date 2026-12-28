<?php

class IconFieldTest extends WP_UnitTestCase {
	private function field( array $args = [] ): array {
		return RWMB_Icon_Field::normalize( array_merge( [
			'id'   => 'icon',
			'type' => 'icon',
		], $args ) );
	}

	/**
	 * Run the Ajax handler and return the items it gives to the filter.
	 * A status code is returned instead if the request stops with wp_die().
	 *
	 * @return array|int
	 */
	private function ajax( array $post ) {
		rwmb_request()->set_post_data( $post );

		$result = 0;
		$filter = static function ( $items ) use ( &$result ) {
			$result = $items;
			throw new RuntimeException( 'captured' );
		};
		$die    = static function () use ( &$result ) {
			return static function ( $message, $title, $args ) use ( &$result ) {
				$result = (int) ( $args['response'] ?? $title );
				throw new RuntimeException( 'wp_die' );
			};
		};

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', $die );
		add_filter( 'rwmb_ajax_get_icons', $filter );
		ob_start();
		try {
			RWMB_Icon_Field::ajax_get_icons();
		} catch ( RuntimeException $e ) {
			// Expected: stop before the response is sent.
		} finally {
			ob_end_clean();
			remove_filter( 'wp_doing_ajax', '__return_true' );
			remove_filter( 'wp_die_ajax_handler', $die );
			remove_filter( 'rwmb_ajax_get_icons', $filter );
			// set_post_data() merges, so clear each key.
			rwmb_request()->set_post_data( array_fill_keys( array_keys( $post ), '' ) );
			unset( $_REQUEST['_wpnonce'] );
		}

		return $result;
	}

	private function ajax_post( array $field, array $extra = [] ): array {
		$data                 = $field['js_options']['ajax_data'];
		$_REQUEST['_wpnonce'] = $data['_wpnonce'];

		return array_merge( [
			'field'  => wp_slash( $data['field'] ),
			'action' => 'rwmb_get_icons',
		], $extra );
	}

	public function testAjaxFieldDoesNotOutputAllIcons(): void {
		$field = $this->field();

		$this->assertSame( [], $field['options'] );
		$this->assertArrayHasKey( 'ajax_data', $field['js_options'] );
		$this->assertNotEmpty( $this->field( [ 'ajax' => false ] )['options'] );
	}

	public function testHtmlShowsOnlySelectedIcons(): void {
		$field = $this->field();

		$html = RWMB_Icon_Field::html( 'fa-solid fa-circle-user', $field );
		// One placeholder option and one selected icon.
		$this->assertSame( 2, substr_count( $html, '<option' ) );
		$this->assertStringContainsString( "value=\"fa-solid fa-circle-user\"  selected='selected'", $html );

		$this->assertSame( 1, substr_count( RWMB_Icon_Field::html( '', $field ), '<option' ) );
	}

	public function testAjaxDataHasNoServerPath(): void {
		$content = wp_normalize_path( WP_CONTENT_DIR );
		$root    = wp_normalize_path( ABSPATH );
		file_put_contents( "$content/icons.json", '{}' );
		$field = $this->field( [
			'icon_file' => "$content/icons.json",
			'icon_dir'  => "{$root}wp-icons",
		] );
		unlink( "$content/icons.json" );

		$data = json_decode( $field['js_options']['ajax_data']['field'], true );
		$this->assertSame( 'content:icons.json', $data['icon_file'] );
		$this->assertStringNotContainsString( $root, $data['icon_dir'] );
	}

	public function testHtmlKeepsZeroValue(): void {
		$dir = get_temp_dir() . 'rwmb-icons-' . wp_generate_password( 6, false );
		mkdir( $dir );
		file_put_contents( "$dir/0.svg", '<svg id="zero"></svg>' );
		file_put_contents( "$dir/1.svg", '<svg id="one"></svg>' );

		$html = RWMB_Icon_Field::html( '0', $this->field( [ 'icon_dir' => $dir ] ) );

		array_map( 'unlink', glob( "$dir/*.svg" ) );
		rmdir( $dir );

		$this->assertStringContainsString( "value=\"0\"  selected='selected'", $html );
		$this->assertStringContainsString( 'id=&quot;zero&quot;', $html );
		$this->assertStringNotContainsString( 'value="1"', $html );
	}

	public function testEachCloneHasOnlyItsIcon(): void {
		$field = $this->field( [ 'clone' => true ] );

		$html = RWMB_Clone::html( [ 'fa-solid fa-house', 'fa-solid fa-star' ], $field );

		// Each select has the placeholder and its own icon only.
		preg_match_all( '#<select.*?</select>#s', $html, $selects );
		$this->assertCount( 2, $selects[0] );
		foreach ( $selects[0] as $i => $select ) {
			$this->assertSame( 2, substr_count( $select, '<option' ) );
			$this->assertStringContainsString( [ 'fa-solid fa-house', 'fa-solid fa-star' ][ $i ], $select );
		}
	}

	public function testMultipleShowsAllSelectedIcons(): void {
		$field = $this->field( [ 'multiple' => true ] );

		$html = RWMB_Icon_Field::html( [ 'fa-solid fa-house', 'fa-solid fa-star' ], $field );

		$this->assertSame( 2, substr_count( $html, "selected='selected'" ) );
		$this->assertStringNotContainsString( 'fa-solid fa-user"', $html );
	}

	public function testAjaxSearchZero(): void {
		$items = $this->ajax( $this->ajax_post( $this->field(), [ 'term' => '0' ] ) );

		$this->assertNotEmpty( $items );
		foreach ( $items as $item ) {
			$this->assertStringContainsString( '0', $item['value'] . wp_strip_all_tags( $item['label'] ) );
		}
	}

	public function testAjaxSearchAndPagination(): void {
		$field = $this->field();

		$items = $this->ajax( $this->ajax_post( $field, [ 'term' => 'circle-user' ] ) );
		$this->assertContains( 'fa-solid fa-circle-user', array_column( $items, 'value' ) );
		$this->assertStringContainsString( '<svg', $items[0]['label'] );

		$page1 = $this->ajax( $this->ajax_post( $field ) );
		$page2 = $this->ajax( $this->ajax_post( $field, [ 'page' => 2 ] ) );
		$this->assertCount( RWMB_Icon_Field::PER_PAGE, $page1 );
		$this->assertNotSame( $page1[0]['value'], $page2[0]['value'] );
	}

	public function testAjaxRejectsOtherFieldPayload(): void {
		$field = $this->field();

		// A valid payload and nonce of another Ajax field type.
		$payload              = wp_json_encode( [ 'id' => 'p', 'type' => 'post', 'ajax_action' => 'rwmb_get_posts' ] );
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'rwmb-query-' . $payload );
		$this->assertSame( 403, $this->ajax( [ 'field' => wp_slash( $payload ), 'action' => 'rwmb_get_icons' ] ) );

		// Changed icon path: the nonce does not match.
		$post          = $this->ajax_post( $field );
		$data          = json_decode( wp_unslash( $post['field'] ), true );
		$data['icon_file'] = '/etc/passwd';
		$post['field'] = wp_slash( wp_json_encode( $data ) );
		$this->assertSame( 403, $this->ajax( $post ) );
	}

	public function testCompiledIconsPhpMatchesIconsJson(): void {
		$php_file = RWMB_DIR . 'css/fontawesome/icons.php';
		$this->assertFileExists( $php_file );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$json = json_decode( (string) file_get_contents( RWMB_DIR . 'css/fontawesome/icons.json' ), true );
		$php  = require $php_file;

		$this->assertSame( array_keys( $json ), array_keys( $php ) );
		foreach ( $json as $key => $icon ) {
			$this->assertSame( $icon['styles'], $php[ $key ]['styles'] );
			$this->assertSame( $icon['label'], $php[ $key ]['label'] );
			foreach ( $icon['styles'] as $style ) {
				$this->assertSame( $icon['svg'][ $style ]['raw'], $php[ $key ]['svg'][ $style ]['raw'] );
			}
		}
	}

	private function save_form( array $fields, array $values ): int {
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'author' ] ) );

		// Create the post before the meta box, because RW_Meta_Box saves only once per instance.
		$post_id = self::factory()->post->create();
		$box     = new RW_Meta_Box( [
			'id'     => 'icon_sanitize_test',
			'fields' => $fields,
		] );
		$box->register_fields();

		$post                             = wp_slash( $values );
		$post['nonce_icon_sanitize_test'] = wp_create_nonce( 'rwmb-save-icon_sanitize_test' );

		rwmb_request()->set_post_data( $post );
		try {
			$box->save_post( $post_id );
		} finally {
			rwmb_request()->set_post_data( array_fill_keys( array_keys( $post ), '' ) );
			wp_set_current_user( 0 );
		}

		return $post_id;
	}

	public function testSanitizeStripsHtmlAcrossFieldModes(): void {
		$bad  = '<script>alert(1)</script>';
		$good = 'fa-solid fa-star';

		$post_id = $this->save_form(
			[
				[ 'id' => 'ic_single', 'type' => 'icon' ],
				[ 'id' => 'ic_noajax', 'type' => 'icon', 'ajax' => false ],
				[ 'id' => 'ic_clone', 'type' => 'icon', 'clone' => true ],
				[ 'id' => 'ic_multi', 'type' => 'icon', 'multiple' => true ],
				[ 'id' => 'ic_clone_multi', 'type' => 'icon', 'clone' => true, 'multiple' => true ],
			],
			[
				'ic_single'      => $bad,
				'ic_noajax'      => $bad,
				'ic_clone'       => [ $bad, $good ],
				'ic_multi'       => [ $bad, $good ],
				'ic_clone_multi' => [ [ $bad, $good ] ],
			]
		);

		$this->assertSame( [], get_post_meta( $post_id, 'ic_single' ) );
		$this->assertSame( [], get_post_meta( $post_id, 'ic_noajax' ) );
		$this->assertSame( [ $good ], get_post_meta( $post_id, 'ic_clone', true ) );

		$multi = get_post_meta( $post_id, 'ic_multi' );
		$this->assertContains( $good, $multi );
		foreach ( $multi as $item ) {
			$this->assertStringNotContainsString( '<script', (string) $item );
		}

		$clone_multi = get_post_meta( $post_id, 'ic_clone_multi', true );
		$this->assertIsArray( $clone_multi );
		$this->assertContains( $good, $clone_multi[0] );
		foreach ( $clone_multi[0] as $item ) {
			$this->assertStringNotContainsString( '<script', (string) $item );
		}
	}

	public function testSanitizeSingleFieldWithArrayAndNestedArrayInput(): void {
		$post_id = $this->save_form(
			[
				[ 'id' => 'ic_single', 'type' => 'icon' ],
				[ 'id' => 'ic_nested', 'type' => 'icon' ],
			],
			[
				'ic_single' => [ '<script>alert(1)</script>' ],
				'ic_nested' => [ [ '<script>alert(1)</script>', '<svg onload=alert(1)>' ] ],
			]
		);

		$this->assertStringNotContainsString( '<script', (string) wp_json_encode( get_post_meta( $post_id, 'ic_single', true ) ) );
		$nested = (string) wp_json_encode( get_post_meta( $post_id, 'ic_nested', true ) );
		$this->assertStringNotContainsString( '<script', $nested );
		$this->assertStringNotContainsString( '<svg', $nested );
	}

	public function testSanitizePreservesDeclaredIconDirValues(): void {
		$dir   = get_temp_dir() . 'rwmb-icons-dir-' . wp_generate_password( 6, false );
		$names = [
			'0',
			'007',
			'My Icon_1.2',
			'R&D',
			"it's",
			'say "hi"',
			'back\\slash',
			'arrow%20right',
			'100%de',
			'a  b',
			' lead',
			'trail ',
			'a<b',
		];

		wp_mkdir_p( $dir );

		try {
			$fields = [
				[ 'id' => 'ic_dir_clone', 'type' => 'icon', 'icon_dir' => $dir, 'clone' => true ],
				[ 'id' => 'ic_dir_multi', 'type' => 'icon', 'icon_dir' => $dir, 'multiple' => true ],
				[ 'id' => 'ic_dir_noajax', 'type' => 'icon', 'icon_dir' => $dir, 'ajax' => false ],
			];
			$values = [
				'ic_dir_clone'  => $names,
				'ic_dir_multi'  => $names,
				'ic_dir_noajax' => 'arrow%20right',
			];

			foreach ( $names as $index => $name ) {
				file_put_contents( "$dir/$name.svg", "<svg id=\"dir-$index\"></svg>" );
				$field_id            = "ic_dir_$index";
				$fields[]            = [ 'id' => $field_id, 'type' => 'icon', 'icon_dir' => $dir ];
				$values[ $field_id ] = $name;
			}

			$post_id = $this->save_form( $fields, $values );

			$this->assertSame( $names, get_post_meta( $post_id, 'ic_dir_clone', true ) );
			$this->assertSame( $names, get_post_meta( $post_id, 'ic_dir_multi' ) );
			$this->assertSame( 'arrow%20right', get_post_meta( $post_id, 'ic_dir_noajax', true ) );

			foreach ( $names as $index => $name ) {
				$field_id = "ic_dir_$index";
				$stored   = get_post_meta( $post_id, $field_id, true );
				$field    = $this->field( [ 'id' => $field_id, 'icon_dir' => $dir ] );
				$html     = RWMB_Icon_Field::html( $stored, $field );

				$this->assertSame( $name, $stored, $name );
				$this->assertSame( "<svg id=\"dir-$index\"></svg>", rwmb_the_value( $field_id, [], $post_id, false ), $name );
				$this->assertStringContainsString( 'value="' . esc_attr( $name ) . "\"  selected='selected'", $html, $name );
			}
		} finally {
			array_map( 'unlink', glob( "$dir/*.svg" ) );
			rmdir( $dir );
		}
	}

	public function testSanitizePreservesDeclaredIconFileValues(): void {
		$dir       = get_temp_dir() . 'rwmb-icons-file-' . wp_generate_password( 6, false );
		$json_file = "$dir/icons.json";
		$text_file = "$dir/icons.txt";
		$svg_json  = '<svg viewBox="0 0 10 10"><path d="M0 0"/></svg>';
		$svg_text  = '<svg id="txt"><circle r="1"/></svg>';

		wp_mkdir_p( $dir );

		try {
			file_put_contents( $json_file, wp_json_encode( [ $svg_json, 'arrow%20right', 'a  b' ] ) );
			file_put_contents( $text_file, "$svg_text\n100%de\n" );

			$post_id = $this->save_form(
				[
					[ 'id' => 'ic_json_svg', 'type' => 'icon', 'icon_file' => $json_file ],
					[ 'id' => 'ic_json_pct', 'type' => 'icon', 'icon_file' => $json_file, 'ajax' => false ],
					[ 'id' => 'ic_text_svg', 'type' => 'icon', 'icon_file' => $text_file ],
					[ 'id' => 'ic_text_pct', 'type' => 'icon', 'icon_file' => $text_file ],
				],
				[
					'ic_json_svg' => $svg_json,
					'ic_json_pct' => 'arrow%20right',
					'ic_text_svg' => $svg_text,
					'ic_text_pct' => '100%de',
				]
			);

			$cases = [
				'ic_json_svg' => [ $json_file, $svg_json, true ],
				'ic_json_pct' => [ $json_file, 'arrow%20right', false ],
				'ic_text_svg' => [ $text_file, $svg_text, true ],
				'ic_text_pct' => [ $text_file, '100%de', true ],
			];

			foreach ( $cases as $field_id => $case ) {
				[ $file, $expected, $ajax ] = $case;
				$stored                     = get_post_meta( $post_id, $field_id, true );
				$field                      = $this->field( [ 'id' => $field_id, 'icon_file' => $file, 'ajax' => $ajax ] );
				$html                       = RWMB_Icon_Field::html( $stored, $field );

				$this->assertSame( $expected, $stored, $field_id );
				$this->assertSame( sprintf( '<span class="%s"></span>', esc_attr( $expected ) ), rwmb_the_value( $field_id, [], $post_id, false ), $field_id );
				$this->assertStringContainsString( 'value="' . esc_attr( $expected ) . "\"  selected='selected'", $html, $field_id );
			}
		} finally {
			array_map( 'unlink', glob( "$dir/*" ) );
			rmdir( $dir );
		}
	}

	public function testSanitizePreservesMultilineSvgSubmittedByBrowser(): void {
		$file  = get_temp_dir() . 'rwmb-icons-' . wp_generate_password( 6, false ) . '.json';
		$icons = [
			"<svg id=\"lf\">\n\t<path d='M0 0'/>\n</svg>",
			"<svg id=\"crlf\">\r\n\t<path d='M0 0'/>\r\n</svg>",
		];
		// Browsers change each line break in a form value to "\r\n".
		$submitted = preg_replace( '/\r?\n/', "\r\n", $icons );
		$tampered  = str_replace( '<svg', '<svg onload="alert(1)"', $submitted[0] );

		file_put_contents( $file, wp_json_encode( $icons ) );

		try {
			$post_id = $this->save_form(
				[
					[ 'id' => 'ic_single', 'type' => 'icon', 'icon_file' => $file ],
					[ 'id' => 'ic_clone', 'type' => 'icon', 'icon_file' => $file, 'clone' => true ],
					[ 'id' => 'ic_multi', 'type' => 'icon', 'icon_file' => $file, 'multiple' => true ],
					[ 'id' => 'ic_tampered', 'type' => 'icon', 'icon_file' => $file ],
				],
				[
					'ic_single'   => $submitted[0],
					'ic_clone'    => $submitted,
					'ic_multi'    => $submitted,
					'ic_tampered' => $tampered,
				]
			);

			$stored = get_post_meta( $post_id, 'ic_single', true );
			$html   = RWMB_Icon_Field::html( $stored, $this->field( [ 'icon_file' => $file ] ) );

			$this->assertSame( $icons[0], $stored );
			$this->assertStringContainsString( "selected='selected'", $html );
			$this->assertSame( $icons, get_post_meta( $post_id, 'ic_clone', true ) );
			$this->assertSame( $icons, get_post_meta( $post_id, 'ic_multi' ) );
			$this->assertSame( [], get_post_meta( $post_id, 'ic_tampered' ) );
		} finally {
			unlink( $file );
		}
	}

	public function testSanitizeStripsMaliciousValuesNearDeclaredIcons(): void {
		$dir       = get_temp_dir() . 'rwmb-icons-near-' . wp_generate_password( 6, false );
		$json_file = "$dir/icons.json";
		$svg       = '<svg viewBox="0 0 10 10"><path d="M0 0"/></svg>';

		wp_mkdir_p( $dir );

		try {
			file_put_contents( $json_file, wp_json_encode( [ $svg ] ) );
			file_put_contents( "$dir/007.svg", '<svg id="bond"></svg>' );

			$post_id = $this->save_form(
				[
					[ 'id' => 'ic_svg_tampered', 'type' => 'icon', 'icon_file' => $json_file ],
					[ 'id' => 'ic_svg_xss', 'type' => 'icon' ],
					[ 'id' => 'ic_img_xss', 'type' => 'icon' ],
					[ 'id' => 'ic_strict_num', 'type' => 'icon', 'icon_dir' => $dir ],
					[ 'id' => 'ic_custom_clean', 'type' => 'icon', 'icon_css' => static function () {} ],
				],
				[
					'ic_svg_tampered' => '<svg viewBox="0 0 10 10" onload="alert(1)"><path d="M0 0"/></svg>',
					'ic_svg_xss'      => '<svg onload=alert(1)>',
					'ic_img_xss'      => 'fa-solid fa-star<img src=x onerror=alert(1)>',
					'ic_strict_num'   => '7<script>alert(1)</script>',
					'ic_custom_clean' => 'custom-icon-not-in-list',
				]
			);

			$this->assertSame( [], get_post_meta( $post_id, 'ic_svg_tampered' ) );
			$this->assertSame( [], get_post_meta( $post_id, 'ic_svg_xss' ) );
			$this->assertSame( 'fa-solid fa-star', get_post_meta( $post_id, 'ic_img_xss', true ) );
			$this->assertSame( '7', get_post_meta( $post_id, 'ic_strict_num', true ) );
			$this->assertSame( 'custom-icon-not-in-list', get_post_meta( $post_id, 'ic_custom_clean', true ) );
		} finally {
			array_map( 'unlink', glob( "$dir/*" ) );
			rmdir( $dir );
		}
	}

	/**
	 * Themes often print icons in a class attribute, so quotes must not close it.
	 */
	public function testSanitizeEncodesQuotesInUndeclaredValues(): void {
		$post_id = $this->save_form(
			[
				[ 'id' => 'ic_double', 'type' => 'icon' ],
				[ 'id' => 'ic_single_quote', 'type' => 'icon' ],
				[ 'id' => 'ic_clone', 'type' => 'icon', 'clone' => true ],
			],
			[
				'ic_double'       => 'fa-solid" onmouseover="alert(1)',
				'ic_single_quote' => "fa-solid' onmouseover='alert(1)",
				'ic_clone'        => [ 'fa-solid fa-star', 'x" onclick="alert(1)' ],
			]
		);

		$this->assertSame( 'fa-solid&quot; onmouseover=&quot;alert(1)', get_post_meta( $post_id, 'ic_double', true ) );
		$this->assertSame( 'fa-solid&#039; onmouseover=&#039;alert(1)', get_post_meta( $post_id, 'ic_single_quote', true ) );
		$this->assertSame( [ 'fa-solid fa-star', 'x&quot; onclick=&quot;alert(1)' ], get_post_meta( $post_id, 'ic_clone', true ) );
	}

	public function testSanitizeDoesNotLeaveBackslashesBeforeEncodedQuotes(): void {
		$field = $this->field();
		$value = ( new RWMB_Sanitizer )->sanitize( wp_slash( 'a"b\'c' ), $field );

		$this->assertSame( 'a&quot;b&#039;c', $value );
	}

	public function testSanitizeDoesNotMatchNumericStringLoosely(): void {
		$sanitizer = new RWMB_Sanitizer;
		$dir       = get_temp_dir() . 'rwmb-icons-num-' . wp_generate_password( 6, false );

		wp_mkdir_p( $dir );

		try {
			file_put_contents( "$dir/007.svg", '<svg></svg>' );
			$field = $this->field( [ 'icon_dir' => $dir ] );

			$this->assertSame( '007', $sanitizer->sanitize( '007', $field ) );
			$this->assertSame( '7', $sanitizer->sanitize( ' 7 ', $field ) );
		} finally {
			array_map( 'unlink', glob( "$dir/*.svg" ) );
			rmdir( $dir );
		}
	}

	public function testSanitizePreservesAllDefaultFontAwesomeIcons(): void {
		$sanitizer = new RWMB_Sanitizer;
		$field     = $this->field( [ 'ajax' => false ] );
		$icons     = array_column( $field['options'], 'value' );

		$this->assertNotEmpty( $icons );
		foreach ( $icons as $icon ) {
			$sanitized = $sanitizer->sanitize( wp_slash( $icon ), $field );
			$this->assertSame( $icon, wp_unslash( $sanitized ), $icon );
		}
	}

	public function testSanitizeRespectsNoneAndCustomCallback(): void {
		$bad  = '<script>alert(1)</script>';
		$good = 'fa-solid fa-star';

		$post_id = $this->save_form(
			[
				[ 'id' => 'ic_none', 'type' => 'icon', 'sanitize_callback' => 'none' ],
				[
					'id'                => 'ic_custom_cb',
					'type'              => 'icon',
					'sanitize_callback' => static fn( string $value ): string => strtoupper( $value ),
				],
			],
			[
				'ic_none'      => $bad,
				'ic_custom_cb' => $good,
			]
		);

		$this->assertSame( $bad, get_post_meta( $post_id, 'ic_none', true ) );
		$this->assertSame( strtoupper( $good ), get_post_meta( $post_id, 'ic_custom_cb', true ) );
	}
}
