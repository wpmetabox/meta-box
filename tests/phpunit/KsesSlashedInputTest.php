<?php
/**
 * HTML fields (textarea, wysiwyg, block_editor) get slashed input from $_POST and must store
 * exactly what core stores for post_content: wp_kses_post() of the unslashed value.
 */
class KsesSlashedInputTest extends WP_UnitTestCase {
	private RWMB_Sanitizer $sanitizer;
	private int $post_id;

	public function set_up(): void {
		parent::set_up();
		$this->sanitizer = new RWMB_Sanitizer();
		$this->post_id   = self::factory()->post->create();

		// Kses runs only for users without unfiltered_html.
		$this->login( 'author' );
	}

	public function tear_down(): void {
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	public function htmlCases(): array {
		return [
			'double-quoted attributes' => [ '<p><a href="https://example.com" class="btn" target="_blank" rel="noopener">link</a></p>' ],
			'single-quoted attributes' => [ "<a href='https://example.com' class='btn'>link</a>" ],
			'style attribute'          => [ '<span style="color: red; font-weight: bold">red</span>' ],
			'style with url()'         => [ "<div style=\"background-image: url('https://example.com/a.webp')\">bg</div>" ],
			'block comment JSON'       => [ "<!-- wp:paragraph {\"align\":\"center\"} -->\n<p class=\"has-text-align-center\">x</p>\n<!-- /wp:paragraph -->" ],
			'escaped quote in JSON'    => [ '<!-- wp:paragraph {"content":"say \"hi\""} --><p>x</p><!-- /wp:paragraph -->' ],
			'quotes and backslashes'   => [ 'C:\\path\\to\\file "quoted" it\'s \\\\server' ],
			'stray less-than'          => [ "if x<y then z\nline 3" ],
			'entities and unicode'     => [ '&amp; &lt;b&gt; © Tiếng Việt 😀' ],
			'unsafe markup'            => [ '<p onclick="x()">ok</p><script>alert(1)</script><a href="javascript:alert(1)">js</a>' ],
			'plain multiline'          => [ "line 1\n\nline 2\r\nline 3" ],
		];
	}

	/**
	 * Full save flow: slashed $_POST -> RW_Meta_Box::save_post() -> post meta.
	 *
	 * @dataProvider htmlCases
	 */
	public function testSavesLikeCorePostContent( string $html ): void {
		$this->save( [
			'kses_textarea' => $html,
			'kses_wysiwyg'  => $html,
			'kses_block'    => $html,
		] );

		$expected = wp_kses_post( $html );
		foreach ( [ 'kses_textarea', 'kses_wysiwyg', 'kses_block' ] as $key ) {
			$this->assertSame( $expected, get_post_meta( $this->post_id, $key, true ), $key );
		}
	}

	/**
	 * @dataProvider htmlCases
	 */
	public function testSavesEachClone( string $html ): void {
		$this->save( [
			'kses_clone'          => [ $html, "2: $html" ],
			'kses_clone_multiple' => [ $html, "2: $html" ],
		] );

		$expected = [ wp_kses_post( $html ), wp_kses_post( "2: $html" ) ];
		$this->assertSame( $expected, get_post_meta( $this->post_id, 'kses_clone', true ) );
		$this->assertSame( $expected, get_post_meta( $this->post_id, 'kses_clone_multiple' ) );
	}

	/**
	 * Values that broke before the fix, checked directly instead of against core.
	 */
	public function testKeepsAttributesAndBlockJson(): void {
		$html = '<a href="https://example.com" class="btn">a</a>'
			. "<a href='https://example.org' class='x'>b</a>"
			. '<span style="color: red">c</span>'
			. '<!-- wp:paragraph {"align":"center"} --><p>d</p><!-- /wp:paragraph -->';

		$keys = [ 'kses_textarea', 'kses_wysiwyg', 'kses_wysiwyg_autop', 'kses_block' ];
		$this->save( array_fill_keys( $keys, $html ) );

		foreach ( $keys as $key ) {
			$stored = get_post_meta( $this->post_id, $key, true );

			$this->assertStringNotContainsString( '&quot;', $stored, $key );
			$this->assertStringNotContainsString( '&apos;', $stored, $key );
			$this->assertStringContainsString( 'href="https://example.com"', $stored, $key );
			$this->assertStringContainsString( 'class="btn"', $stored, $key );
			$this->assertMatchesRegularExpression( '/href=["\']https:\/\/example\.org["\']/', $stored, $key );
			$this->assertStringContainsString( 'style="color: red"', $stored, $key );
			$this->assertStringContainsString( '<!-- wp:paragraph {"align":"center"} -->', $stored, $key );
		}
	}

	public function testKeepsBackslashesAndQuotes(): void {
		$text = 'C:\\path\\to "quoted" it\'s';
		$this->save( [ 'kses_textarea' => $text ] );

		$this->assertSame( $text, get_post_meta( $this->post_id, 'kses_textarea', true ) );
	}

	public function testStripsUnsafeMarkup(): void {
		$this->save( [ 'kses_textarea' => '<p onclick="x()">ok</p><script>alert(1)</script>' ] );
		$stored = get_post_meta( $this->post_id, 'kses_textarea', true );

		$this->assertStringNotContainsString( '<script', $stored );
		$this->assertStringNotContainsString( 'onclick', $stored );
		$this->assertStringContainsString( '<p>ok</p>', $stored );
	}

	public function testKeepsRawHtmlForUnfilteredHtmlUser(): void {
		$this->login_as_unfiltered_html_user();

		$html = "if x<y then z\n<!-- wp:html --><script>a(\"x\\y\")</script><a href='x' onclick=\"y()\">z</a><!-- /wp:html -->";

		$keys                 = [ 'kses_textarea', 'kses_wysiwyg', 'kses_block' ];
		$values               = array_fill_keys( $keys, $html );
		$values['kses_clone'] = [ $html, "2: $html" ];
		$this->save( $values );

		foreach ( $keys as $key ) {
			$this->assertSame( $html, get_post_meta( $this->post_id, $key, true ), $key );
		}

		$this->assertSame( [ $html, "2: $html" ], get_post_meta( $this->post_id, 'kses_clone', true ) );
	}

	/**
	 * rwmb_set_meta() gets unslashed values; HTML without backslashes must store the same as from $_POST.
	 */
	public function testRwmbSetMetaWithUnslashedHtml(): void {
		$html = "<a href=\"https://example.com\" class='btn' style=\"color: red\">a</a><!-- wp:paragraph {\"align\":\"center\"} -->";
		$this->meta_box();
		rwmb_set_meta( $this->post_id, 'kses_textarea', $html );

		$this->assertSame( wp_kses_post( $html ), get_post_meta( $this->post_id, 'kses_textarea', true ) );
	}

	public function testRwmbSetMetaKeepsRawHtmlForUnfilteredHtmlUser(): void {
		$this->login_as_unfiltered_html_user();

		$html = "if x<y then z\n<script>a('x')</script><a href='x' onclick=\"y()\">z</a>";
		$this->meta_box();
		rwmb_set_meta( $this->post_id, 'kses_textarea', $html );

		$this->assertSame( $html, get_post_meta( $this->post_id, 'kses_textarea', true ) );
	}

	/**
	 * The sanitizer must return a slashed value: update_metadata() unslashes it later.
	 *
	 * @dataProvider htmlCases
	 */
	public function testSanitizerReturnsSlashedValue( string $html ): void {
		foreach ( [ 'textarea', 'wysiwyg', 'block_editor' ] as $type ) {
			$this->assertSame( wp_slash( wp_kses_post( $html ) ), $this->sanitizer->sanitize( wp_slash( $html ), $this->field( $type ) ), $type );
		}
	}

	public function testDropsNonScalarValue(): void {
		foreach ( [ 'textarea', 'wysiwyg', 'block_editor' ] as $type ) {
			$this->assertSame( '', $this->sanitizer->sanitize( [ '<b>x</b>' ], $this->field( $type ) ), $type );
		}
	}

	private function save( array $values ): void {
		$meta_box = $this->meta_box();
		$values   = wp_slash( $values ); // $_POST is always slashed.

		$values['nonce_kses_test'] = wp_create_nonce( 'rwmb-save-kses_test' );
		rwmb_request()->set_post_data( $values );
		$meta_box->save_post( $this->post_id );
	}

	private function meta_box(): RW_Meta_Box {
		$meta_box = new RW_Meta_Box( [
			'id'     => 'kses_test',
			'fields' => [
				[ 'id' => 'kses_textarea', 'type' => 'textarea' ],
				[ 'id' => 'kses_wysiwyg', 'type' => 'wysiwyg', 'raw' => true ], // No wpautop(), to compare with core.
				[ 'id' => 'kses_wysiwyg_autop', 'type' => 'wysiwyg' ],
				[ 'id' => 'kses_block', 'type' => 'block_editor' ],
				[ 'id' => 'kses_clone', 'type' => 'textarea', 'clone' => true ],
				[ 'id' => 'kses_clone_multiple', 'type' => 'textarea', 'clone' => true, 'clone_as_multiple' => true ],
			],
		] );
		$meta_box->register_fields(); // For rwmb_set_meta().

		return $meta_box;
	}

	private function field( string $type ): array {
		return RWMB_Field::call( 'normalize', [
			'id'   => 'kses_slashed',
			'type' => $type,
		] );
	}

	private function login( string $role ): void {
		wp_set_current_user( self::factory()->user->create( [ 'role' => $role ] ) );
	}

	private function login_as_unfiltered_html_user(): void {
		$this->login( 'administrator' );
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			$this->markTestSkipped( 'Admin lacks unfiltered_html (multisite or DISALLOW_UNFILTERED_HTML)' );
		}
	}
}
