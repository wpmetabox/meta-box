<?php

/**
 * Regression tests for stored XSS via the media fields' data-attachments attribute
 * and for attaching media to posts without permission.
 */
class MediaAttachmentsXssTest extends WP_UnitTestCase {
	private $payload;

	public function set_up(): void {
		parent::set_up();

		if ( ! defined( 'RWMB_VER' ) ) {
			$this->markTestSkipped( 'Meta Box is not active.' );
		}
	}

	public function tear_down(): void {
		remove_all_filters( 'wp_prepare_attachment_for_js' );
		parent::tear_down();
	}

	/**
	 * Return the data-attachments value as the browser hands it to JavaScript (entities decoded).
	 */
	private function get_decoded_attribute( array $ids ): string {
		$field = RWMB_Field::call( 'normalize', [
			'id'   => 'gallery',
			'type' => 'image_advanced',
		] );
		$html  = '<input' . RWMB_Field::render_attributes( RWMB_Media_Field::get_attributes( $field, $ids ) ) . '>';

		$dom = new DOMDocument;
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );

		$input = $dom->getElementsByTagName( 'input' )->item( 0 );
		$this->assertNotNull( $input, 'Expected rendered <input> element.' );

		return $input->getAttribute( 'data-attachments' );
	}

	private function create_attachment( int $author, int $parent = 0 ): int {
		return self::factory()->attachment->create_object( [
			'file'           => 'image.jpg',
			'post_parent'    => $parent,
			'post_mime_type' => 'image/jpeg',
			'post_author'    => $author,
		] );
	}

	private function get_parent( int $post_id ): int {
		return get_post( $post_id )->post_parent;
	}

	/**
	 * @dataProvider payloads
	 */
	public function testAttachmentDataDoesNotProduceMarkup( string $payload ): void {
		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $admin );

		$attachment    = $this->create_attachment( $admin );
		$this->payload = $payload;
		add_filter( 'wp_prepare_attachment_for_js', function ( $response ) {
			foreach ( [ 'title', 'filename', 'caption', 'description', 'alt', 'authorName', 'uploadedToTitle' ] as $key ) {
				$response[ $key ] = $this->payload;
			}
			return $response;
		} );

		$raw = $this->get_decoded_attribute( [ $attachment ] );

		// No markup must be left after the browser decodes the attribute.
		$this->assertStringNotContainsString( '<', $raw );
		$this->assertStringNotContainsString( '>', $raw );

		$data = json_decode( $raw, true );
		$this->assertIsArray( $data );
		$this->assertSame( $payload, $data[0]['title'] );
		$this->assertSame( $payload, $data[0]['uploadedToTitle'] );
		$this->assertSame( $payload, $data[0]['authorName'] );
	}

	public function payloads(): array {
		return [
			[ '&lt;img src=x onerror=alert(1)&gt;' ],
			[ '&LT;IMG SRC=X ONERROR=ALERT(1)&GT;' ],
			[ '&#60;svg onload=alert(1)&#62;' ],
			[ '&#x3c;script&#x3e;alert(1)&#x3c;/script&#x3e;' ],
			[ '&amp;lt;img src=x onerror=alert(1)&amp;gt;' ],
			[ '</script><img src=x onerror=alert(1)>' ],
			[ '"><img src=x onerror=alert(1)>' ],
			[ '\'"&' ],
			[ 'Tom & Jerry "quote" <b>bold</b>' ],
		];
	}

	public function testParentPostTitleWithEntitiesDoesNotProduceMarkup(): void {
		$editor      = self::factory()->user->create( [ 'role' => 'editor' ] );
		$contributor = self::factory()->user->create( [ 'role' => 'contributor' ] );
		$title       = '&lt;img src=x onerror=alert(1)&gt;Lab';
		$post        = self::factory()->post->create( [
			'post_author' => $contributor,
			'post_status' => 'pending',
			'post_title'  => $title,
		] );
		$attachment  = $this->create_attachment( $editor, $post );

		wp_set_current_user( $editor );
		$raw = $this->get_decoded_attribute( [ $attachment ] );

		$this->assertStringNotContainsString( '<', $raw );
		$this->assertSame( $title, json_decode( $raw, true )[0]['uploadedToTitle'] );
	}

	public function testScriptParsesAttributeAsJson(): void {
		$script = file_get_contents( RWMB_DIR . 'js/media.js' );

		$this->assertStringContainsString( "JSON.parse( this.\$input.attr( 'data-attachments' ) )", $script );
		$this->assertStringNotContainsString( "html( this.\$input.attr( 'data-attachments' ) )", $script );
	}

	public function testContributorCannotAttachOthersMedia(): void {
		$admin       = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$contributor = self::factory()->user->create( [ 'role' => 'contributor' ] );
		$post        = self::factory()->post->create( [
			'post_author' => $contributor,
			'post_status' => 'draft',
		] );
		$admin_media = $this->create_attachment( $admin );
		$own_media   = $this->create_attachment( $contributor );
		$page        = self::factory()->post->create( [ 'post_type' => 'page' ] );

		wp_set_current_user( $contributor );
		$ids = [ $admin_media, $own_media, $page ];
		$new = RWMB_Media_Field::value( implode( ',', $ids ), [], $post, [ 'id' => 'gallery' ] );

		// All submitted IDs are still saved as the field value.
		$this->assertSame( $ids, $new );
		$this->assertSame( 0, $this->get_parent( $admin_media ) );
		$this->assertSame( $post, $this->get_parent( $own_media ) );
		$this->assertSame( 0, $this->get_parent( $page ) );
	}

	public function testEditorCanAttachMediaButNotOtherPostTypes(): void {
		$admin  = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$editor = self::factory()->user->create( [ 'role' => 'editor' ] );
		$post   = self::factory()->post->create( [ 'post_author' => $editor ] );
		$media  = $this->create_attachment( $admin );
		$page   = self::factory()->post->create( [ 'post_type' => 'page' ] );

		wp_set_current_user( $editor );
		RWMB_Media_Field::value( [ $media, $page ], [], $post, [ 'id' => 'gallery' ] );

		$this->assertSame( $post, $this->get_parent( $media ) );
		$this->assertSame( 0, $this->get_parent( $page ) );
	}

	public function testNoUserDoesNotAttachMedia(): void {
		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$post  = self::factory()->post->create();
		$media = $this->create_attachment( $admin );

		wp_set_current_user( 0 );
		$new = RWMB_Media_Field::value( [ $media ], [], $post, [ 'id' => 'gallery' ] );

		$this->assertSame( [ $media ], $new );
		$this->assertSame( 0, $this->get_parent( $media ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function testWpCliAttachesMediaWithoutUser(): void {
		define( 'WP_CLI', true );

		$admin = self::factory()->user->create( [ 'role' => 'administrator' ] );
		$post  = self::factory()->post->create();
		$media = $this->create_attachment( $admin );
		$page  = self::factory()->post->create( [ 'post_type' => 'page' ] );

		wp_set_current_user( 0 );
		RWMB_Media_Field::value( [ $media, $page ], [], $post, [ 'id' => 'gallery' ] );

		$this->assertSame( $post, $this->get_parent( $media ) );
		$this->assertSame( 0, $this->get_parent( $page ) );
	}
}
