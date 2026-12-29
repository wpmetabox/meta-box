<?php

/**
 * Regression tests for map info_window entity-encoding XSS.
 */
class MapInfoWindowXssTest extends WP_UnitTestCase {
	public function set_up(): void {
		parent::set_up();

		if ( ! defined( 'RWMB_VER' ) ) {
			$this->markTestSkipped( 'Meta Box is not active.' );
		}
	}

	/**
	 * Parse the JSON payload from a rendered map container's data attribute,
	 * simulating the browser HTML parser + jQuery .data() JSON decoding.
	 */
	private function parse_map_options( string $html, string $attr ): array {
		$dom = new DOMDocument;
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );

		$div = $dom->getElementsByTagName( 'div' )->item( 0 );
		$this->assertNotNull( $div, 'Expected rendered map <div> element.' );

		$raw = $div->getAttribute( $attr );
		$this->assertNotSame( '', $raw, "Expected non-empty {$attr} attribute." );

		$decoded = json_decode( $raw, true );
		$this->assertIsArray( $decoded, "Expected valid JSON in {$attr} attribute." );

		return $decoded;
	}

	/**
	 * Simulates Leaflet's marker.bindPopup( content ) or Google Maps InfoWindow( { content } ),
	 * which assigns content directly to innerHTML of a popup container.
	 * Checks if ANY dangerous elements or event handler attributes are created in the DOM.
	 */
	private function assertNoDangerousDomExecution( string $popup_content ): void {
		$dom = new DOMDocument;
		// Suppress warnings for fragments
		@$dom->loadHTML( '<?xml encoding="utf-8" ?><div>' . $popup_content . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );

		$xpath = new DOMXPath( $dom );

		// Check for forbidden tags
		$forbidden_tags = [ 'script', 'iframe', 'object', 'embed' ];
		foreach ( $forbidden_tags as $tag ) {
			$elements = $xpath->query( "//{$tag}" );
			$this->assertSame( 0, $elements->length, "Dangerous element <{$tag}> found in DOM from popup content!" );
		}

		// Check all elements for on* event handlers (onerror, onload, onclick, ontoggle, etc.)
		$all_elements = $xpath->query( '//*' );
		foreach ( $all_elements as $elem ) {
			if ( ! ( $elem instanceof DOMElement ) ) {
				continue;
			}
			foreach ( $elem->attributes as $attr ) {
				$name = strtolower( $attr->name );
				$this->assertFalse(
					str_starts_with( $name, 'on' ),
					"Dangerous event handler attribute '{$name}' found on element <{$elem->nodeName}>!"
				);
			}
		}
	}

	/**
	 * @dataProvider entityPayloads
	 */
	public function testEntityEncodedHtmlInInfoWindowIsNotDecoded( string $field_class, string $attr, string $payload ): void {
		$options = $this->parse_map_options( $field_class::render_map( '21.0285,105.8542,14', [ 'info_window' => $payload ] ), $attr );

		$this->assertStringNotContainsString( '<', $options['info_window'] );
		$this->assertStringNotContainsString( '>', $options['info_window'] );
		$this->assertNoDangerousDomExecution( $options['info_window'] );
	}

	public function entityPayloads(): array {
		$payloads = [
			'&lt;img src=x onerror=alert(1)&gt;',
			'&LT;IMG SRC=X ONERROR=ALERT(1)&GT;',
			'&#60;svg onload=alert(1)&#62;',
			'&#060;svg onload=alert(1)&#062;',
			'&#0000060;svg onload=alert(1)&#0000062;',
			'&#x3c;script&#x3e;alert(1)&#x3c;/script&#x3e;',
			'&#x3C;SCRIPT&#x3E;alert(1)&#x3C;/SCRIPT&#x3E;',
			'&lt;iframe src=javascript:alert(1)&gt;',
			'&lt;details open ontoggle=alert(1)&gt;',
			'&lt;body onload=alert(1)&gt;',
			'&lt;a href="javascript:alert(1)"&gt;click&lt;/a&gt;',
		];

		$cases = [];
		foreach ( $payloads as $payload ) {
			$cases[] = [ RWMB_OSM_Field::class, 'data-osm_options', $payload ];
			$cases[] = [ RWMB_Map_Field::class, 'data-map_options', $payload ];
		}
		return $cases;
	}

	public function testAttributeBreakoutAttempts(): void {
		$breakouts = [
			'"><script>alert(1)</script><div data-x="',
			'"><img src=x onerror=alert(1)><div data-x="',
			'\'><script>alert(1)</script><div data-x=\'',
			'&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;',
			'\\"><script>alert(1)</script>',
		];

		foreach ( $breakouts as $payload ) {
			$osm_html = RWMB_OSM_Field::render_map( '21.0285,105.8542,14', [
				'info_window' => $payload,
			] );
			$osm_opts = $this->parse_map_options( $osm_html, 'data-osm_options' );
			$this->assertNoDangerousDomExecution( $osm_opts['info_window'] );

			$map_html = RWMB_Map_Field::render_map( '21.0285,105.8542,14', [
				'info_window' => $payload,
			] );
			$map_opts = $this->parse_map_options( $map_html, 'data-map_options' );
			$this->assertNoDangerousDomExecution( $map_opts['info_window'] );
		}
	}

	public function testDoubleEncodedEntitiesStayEncoded(): void {
		$payload = '&amp;lt;img src=x onerror=alert(1)&amp;gt;';

		$osm_html = RWMB_OSM_Field::render_map( '21.0285,105.8542,14', [
			'info_window' => $payload,
		] );
		$osm_opts = $this->parse_map_options( $osm_html, 'data-osm_options' );
		$this->assertStringNotContainsString( '<', $osm_opts['info_window'] );
		$this->assertSame( $payload, $osm_opts['info_window'] );
		$this->assertNoDangerousDomExecution( $osm_opts['info_window'] );

		$map_html = RWMB_Map_Field::render_map( '21.0285,105.8542,14', [
			'info_window' => $payload,
		] );
		$map_opts = $this->parse_map_options( $map_html, 'data-map_options' );
		$this->assertStringNotContainsString( '<', $map_opts['info_window'] );
		$this->assertSame( $payload, $map_opts['info_window'] );
		$this->assertNoDangerousDomExecution( $map_opts['info_window'] );
	}

	public function testLegitimateHtmlInInfoWindowIsPreserved(): void {
		$safe_html = '<strong>Office</strong> &amp; <a href="https://example.com?a=1&amp;b=2" target="_blank" title="Our Office">Directions</a>';

		$osm_html = RWMB_OSM_Field::render_map( '21.0285,105.8542,14', [
			'info_window' => $safe_html,
		] );
		$osm_opts = $this->parse_map_options( $osm_html, 'data-osm_options' );
		$this->assertSame( $safe_html, $osm_opts['info_window'] );

		$map_html = RWMB_Map_Field::render_map( '21.0285,105.8542,14', [
			'info_window' => $safe_html,
		] );
		$map_opts = $this->parse_map_options( $map_html, 'data-map_options' );
		$this->assertSame( $safe_html, $map_opts['info_window'] );
	}

	public function testRawDisallowedHtmlIsStripped(): void {
		$raw = '<script>alert(1)</script><img src="https://example.com/a.png" onerror="alert(1)"><b>OK</b>';

		$osm_html = RWMB_OSM_Field::render_map( '21.0285,105.8542,14', [
			'info_window' => $raw,
		] );
		$osm_opts = $this->parse_map_options( $osm_html, 'data-osm_options' );
		$this->assertStringNotContainsString( '<script', $osm_opts['info_window'] );
		$this->assertStringNotContainsString( 'onerror', $osm_opts['info_window'] );
		$this->assertStringContainsString( '<b>OK</b>', $osm_opts['info_window'] );
		$this->assertNoDangerousDomExecution( $osm_opts['info_window'] );

		$map_html = RWMB_Map_Field::render_map( '21.0285,105.8542,14', [
			'info_window' => $raw,
		] );
		$map_opts = $this->parse_map_options( $map_html, 'data-map_options' );
		$this->assertStringNotContainsString( '<script', $map_opts['info_window'] );
		$this->assertStringNotContainsString( 'onerror', $map_opts['info_window'] );
		$this->assertStringContainsString( '<b>OK</b>', $map_opts['info_window'] );
		$this->assertNoDangerousDomExecution( $map_opts['info_window'] );
	}

	public function testMarkerIconPreservesValidValuesAndPreventsAttributeBreakout(): void {
		$valid_urls = [
			'https://example.com/pin.png',
			'/wp-content/uploads/pin.png',
			'images/pin.png',
			'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
		];

		foreach ( $valid_urls as $url ) {
			$osm_opts = $this->parse_map_options(
				RWMB_OSM_Field::render_map( '21.0285,105.8542,14', [
					'marker_icon' => $url,
				] ),
				'data-osm_options'
			);
			$this->assertSame( $url, $osm_opts['marker_icon'] );

			$map_opts = $this->parse_map_options(
				RWMB_Map_Field::render_map( '21.0285,105.8542,14', [
					'marker_icon' => $url,
				] ),
				'data-map_options'
			);
			$this->assertSame( $url, $map_opts['marker_icon'] );

			$map_icon_obj = $this->parse_map_options(
				RWMB_Map_Field::render_map( '21.0285,105.8542,14', [
					'marker_icon' => [
						'url' => $url,
					],
				] ),
				'data-map_options'
			);
			$this->assertSame( $url, $map_icon_obj['marker_icon']['url'] );
		}

		$symbol          = [
			'path'      => 0,
			'scale'     => 8,
			'fillColor' => '#f00',
		];
		$map_icon_symbol = $this->parse_map_options(
			RWMB_Map_Field::render_map( '21.0285,105.8542,14', [
				'marker_icon' => $symbol,
			] ),
			'data-map_options'
		);
		$this->assertSame( $symbol, $map_icon_symbol['marker_icon'] );

		$breakout = '"><script>alert(1)</script><div data-x="';
		$osm_html = RWMB_OSM_Field::render_map( '21.0285,105.8542,14', [
			'marker_icon' => $breakout,
		] );
		$this->assertNoDangerousDomExecution( $osm_html );
		$this->assertSame( $breakout, $this->parse_map_options( $osm_html, 'data-osm_options' )['marker_icon'] );

		$map_html = RWMB_Map_Field::render_map( '21.0285,105.8542,14', [
			'marker_icon' => $breakout,
		] );
		$this->assertNoDangerousDomExecution( $map_html );
		$this->assertSame( $breakout, $this->parse_map_options( $map_html, 'data-map_options' )['marker_icon'] );
	}

	public function testShortcodePipelineDoesNotDecodeEntityEncodedInfoWindow(): void {
		$post_id = wp_insert_post( [
			'post_title'   => 'OSM Shortcode XSS Test',
			'post_status'  => 'publish',
			'post_type'    => 'post',
			'post_content' => '',
		] );

		if ( ! $post_id || is_wp_error( $post_id ) ) {
			$this->markTestSkipped( 'Failed to create test post.' );
		}

		update_post_meta( $post_id, 'test_osm_xss', '21.0285,105.8542,14' );
		rwmb_get_registry( 'field' )->add( RWMB_OSM_Field::normalize( [
			'id'   => 'test_osm_xss',
			'type' => 'osm',
		] ), 'post', 'post' );

		$shortcode = new RWMB_Shortcode;
		$payloads  = [
			'&lt;img src=x onerror=alert(1)&gt;',
			'&LT;SCRIPT&GT;alert(1)&LT;/SCRIPT&GT;',
			'&#60;svg onload=alert(1)&#62;',
			'"><script>alert(1)</script>',
		];

		foreach ( $payloads as $payload ) {
			// Test with render_shortcodes = false
			$html1 = $shortcode->register_shortcode( [
				'id'                => 'test_osm_xss',
				'object_id'         => $post_id,
				'info_window'       => $payload,
				'render_shortcodes' => 'false',
			] );

			$options1 = $this->parse_map_options( $html1, 'data-osm_options' );
			$this->assertNoDangerousDomExecution( $options1['info_window'] );

			// Test with render_shortcodes = true
			$html2 = $shortcode->register_shortcode( [
				'id'                => 'test_osm_xss',
				'object_id'         => $post_id,
				'info_window'       => $payload,
				'render_shortcodes' => 'true',
			] );

			$options2 = $this->parse_map_options( $html2, 'data-osm_options' );
			$this->assertNoDangerousDomExecution( $options2['info_window'] );
		}

		wp_delete_post( $post_id, true );
	}

	/**
	 * Create a test post with registered osm, map, text, and textarea fields,
	 * and set it as the global post for `[rwmb_meta]` without explicit object_id.
	 */
	private function create_nested_shortcode_fixture(): int {
		$post_id = wp_insert_post( [
			'post_title'   => 'Nested Shortcode Map Test',
			'post_status'  => 'publish',
			'post_type'    => 'post',
			'post_content' => '',
		] );

		$this->assertIsInt( $post_id );
		$this->assertGreaterThan( 0, $post_id );

		$registry = rwmb_get_registry( 'field' );
		$fields   = [
			'place_osm'   => 'osm',
			'place_map'   => 'map',
			'place_name'  => 'text',
			'place_break' => 'text',
			'place_ref'   => 'text',
			'place_bio'   => 'textarea',
		];

		foreach ( $fields as $id => $type ) {
			$registry->add( RWMB_Field::call( 'normalize', [
				'id'   => $id,
				'type' => $type,
			] ), 'post', 'post' );
		}

		update_post_meta( $post_id, 'place_osm', '10,20,5' );
		update_post_meta( $post_id, 'place_map', '10,20,5' );

		$GLOBALS['post'] = get_post( $post_id );
		setup_postdata( $GLOBALS['post'] );

		return $post_id;
	}

	public function mapFieldProvider(): array {
		return [
			'osm' => [ 'place_osm', 'data-osm_options', RWMB_OSM_Field::class ],
			'map' => [ 'place_map', 'data-map_options', RWMB_Map_Field::class ],
		];
	}

	/**
	 * Requirement 1 (Path 1): nested shortcode in info_window returning entity-encoded XSS.
	 *
	 * @dataProvider mapFieldProvider
	 */
	public function testNestedShortcodeInInfoWindowPreventsXss( string $field_id, string $attr ): void {
		$post_id   = $this->create_nested_shortcode_fixture();
		$shortcode = sprintf( '[rwmb_meta id="%s" info_window="\x5brwmb_meta id=place_name\x5d"]', $field_id );
		update_post_meta( $post_id, 'place_name', '&lt;img src=x onerror=alert(1)&gt;' );

		try {
			$options = $this->parse_map_options( do_shortcode( $shortcode ), $attr );
			$this->assertNoDangerousDomExecution( $options['info_window'] );

			// Must remain safe when rwmb_meta_shortcode_secure returns false.
			add_filter( 'rwmb_meta_shortcode_secure', '__return_false' );
			$options_insecure = $this->parse_map_options( do_shortcode( $shortcode ), $attr );
			$this->assertNoDangerousDomExecution( $options_insecure['info_window'] );
		} finally {
			remove_filter( 'rwmb_meta_shortcode_secure', '__return_false' );
			wp_reset_postdata();
			wp_delete_post( $post_id, true );
		}
	}

	/**
	 * Requirement 2 (Path 2): nested shortcode in arbitrary attribute cannot inject JSON keys.
	 *
	 * @dataProvider mapFieldProvider
	 */
	public function testNestedShortcodeInOtherAttributeCannotInjectJsonKeys( string $field_id, string $attr ): void {
		$post_id   = $this->create_nested_shortcode_fixture();
		$shortcode = sprintf( '[rwmb_meta id="%s" foo="\x5brwmb_meta id=place_break\x5d"]', $field_id );
		update_post_meta( $post_id, 'place_break', '&quot;,&quot;info_window&quot;:&quot;&lt;img src=x onerror=alert(2)&gt;' );

		try {
			$options = $this->parse_map_options( do_shortcode( $shortcode ), $attr );
			$this->assertSame( '', $options['info_window'] );
			$this->assertNoDangerousDomExecution( $options['info_window'] );

			// Must remain safe when rwmb_meta_shortcode_secure returns false.
			add_filter( 'rwmb_meta_shortcode_secure', '__return_false' );
			$options_insecure = $this->parse_map_options( do_shortcode( $shortcode ), $attr );
			$this->assertSame( '', $options_insecure['info_window'] );
			$this->assertNoDangerousDomExecution( $options_insecure['info_window'] );
		} finally {
			remove_filter( 'rwmb_meta_shortcode_secure', '__return_false' );
			wp_reset_postdata();
			wp_delete_post( $post_id, true );
		}
	}

	/**
	 * Requirement 3: multi-level nested shortcodes remain safe.
	 *
	 * @dataProvider mapFieldProvider
	 */
	public function testMultiLevelNestedShortcodePreventsXss( string $field_id, string $attr ): void {
		$post_id   = $this->create_nested_shortcode_fixture();
		$shortcode = sprintf( '[rwmb_meta id="%s" info_window="\x5brwmb_meta id=place_ref\x5d"]', $field_id );
		update_post_meta( $post_id, 'place_name', '&lt;img src=x onerror=alert(1)&gt;' );
		update_post_meta( $post_id, 'place_ref', '[rwmb_meta id=place_name]' );

		try {
			$options = $this->parse_map_options( do_shortcode( $shortcode ), $attr );
			$this->assertNoDangerousDomExecution( $options['info_window'] );

			// Inner shortcode with render_shortcodes=false must not be re-executed by outer do_shortcode().
			$options_inner_disabled = $this->parse_map_options(
				do_shortcode( sprintf( '[rwmb_meta id="%s" info_window="\x5brwmb_meta id=place_ref render_shortcodes=false\x5d"]', $field_id ) ),
				$attr
			);
			$this->assertSame( '[rwmb_meta id=place_name]', $options_inner_disabled['info_window'] );
			$this->assertNoDangerousDomExecution( $options_inner_disabled['info_window'] );

			// Must remain safe when rwmb_meta_shortcode_secure returns false.
			add_filter( 'rwmb_meta_shortcode_secure', '__return_false' );
			$options_insecure = $this->parse_map_options( do_shortcode( $shortcode ), $attr );
			$this->assertNoDangerousDomExecution( $options_insecure['info_window'] );
		} finally {
			remove_filter( 'rwmb_meta_shortcode_secure', '__return_false' );
			wp_reset_postdata();
			wp_delete_post( $post_id, true );
		}
	}

	/**
	 * Themes and plugins can run do_shortcode() and wp_kses_post() again on the rendered content.
	 *
	 * @dataProvider unrenderedShortcodeProvider
	 */
	public function testLaterShortcodePassesDoNotRunNestedShortcodes( string $field_id, string $attr, string $atts, bool $secure ): void {
		$post_id = $this->create_nested_shortcode_fixture();
		update_post_meta( $post_id, 'place_name', '&lt;img src=x onerror=alert(1)&gt;' );
		update_post_meta( $post_id, 'place_ref', '[rwmb_meta id=place_name]' );

		if ( ! $secure ) {
			add_filter( 'rwmb_meta_shortcode_secure', '__return_false' );
		}

		try {
			$html = do_shortcode( sprintf( '[rwmb_meta id="%s" %s]', $field_id, $atts ) );

			for ( $pass = 1; $pass <= 3; $pass++ ) {
				$options = $this->parse_map_options( $html, $attr );
				$this->assertSame( '[rwmb_meta id=place_name]', $options['info_window'], "Pass {$pass}" );
				$this->assertNoDangerousDomExecution( $options['info_window'] );

				$html = do_shortcode( wp_kses_post( do_shortcode( $html ) ) );
			}
		} finally {
			remove_filter( 'rwmb_meta_shortcode_secure', '__return_false' );
			wp_reset_postdata();
			wp_delete_post( $post_id, true );
		}
	}

	public function unrenderedShortcodeProvider(): array {
		$atts  = [
			'inner shortcode off' => 'info_window="\x5brwmb_meta id=place_ref render_shortcodes=false\x5d"',
			'map shortcode off'   => 'render_shortcodes="false" info_window="\x5brwmb_meta id=place_name\x5d"',
		];
		$cases = [];

		foreach ( $this->mapFieldProvider() as $type => [ $field_id, $attr ] ) {
			foreach ( $atts as $name => $value ) {
				$cases[ "$type, $name" ]             = [ $field_id, $attr, $value, true ];
				$cases[ "$type, $name, not secure" ] = [ $field_id, $attr, $value, false ];
			}
		}

		return $cases;
	}

	/**
	 * Requirement 4: JSON remains valid when nested shortcode returns HTML with double quotes.
	 *
	 * @dataProvider mapFieldProvider
	 */
	public function testNestedShortcodeWithQuotedHtmlProducesValidJson( string $field_id, string $attr ): void {
		$post_id   = $this->create_nested_shortcode_fixture();
		$link      = '<a href="https://example.com/">Map</a>';
		$shortcode = sprintf( '[rwmb_meta id="%s" info_window="\x5brwmb_meta id=place_bio\x5d"]', $field_id );
		update_post_meta( $post_id, 'place_bio', $link );

		try {
			$options = $this->parse_map_options( do_shortcode( $shortcode ), $attr );
			$this->assertSame( $link, $options['info_window'] );

			// Must remain valid when rwmb_meta_shortcode_secure returns false.
			add_filter( 'rwmb_meta_shortcode_secure', '__return_false' );
			$options_insecure = $this->parse_map_options( do_shortcode( $shortcode ), $attr );
			$this->assertSame( $link, $options_insecure['info_window'] );
		} finally {
			remove_filter( 'rwmb_meta_shortcode_secure', '__return_false' );
			wp_reset_postdata();
			wp_delete_post( $post_id, true );
		}
	}

	/**
	 * Preserved behaviors for valid nested shortcodes and literal values on map and osm fields.
	 *
	 * @dataProvider mapFieldProvider
	 */
	public function testLegitimateMapShortcodeBehaviorsArePreserved( string $field_id, string $attr ): void {
		$post_id = $this->create_nested_shortcode_fixture();
		add_shortcode( 'poc_year', function (): string {
			return '2026';
		} );

		try {
			// 1. info_window calling text field with plain text.
			update_post_meta( $post_id, 'place_name', 'Hanoi office' );
			$options = $this->parse_map_options(
				do_shortcode( sprintf( '[rwmb_meta id="%s" info_window="\x5brwmb_meta id=place_name\x5d"]', $field_id ) ),
				$attr
			);
			$this->assertSame( 'Hanoi office', $options['info_window'] );

			// 2. info_window calling textarea field with safe HTML.
			update_post_meta( $post_id, 'place_bio', '<b>Hanoi</b> office' );
			$options = $this->parse_map_options(
				do_shortcode( sprintf( '[rwmb_meta id="%s" info_window="\x5brwmb_meta id=place_bio\x5d"]', $field_id ) ),
				$attr
			);
			$this->assertSame( '<b>Hanoi</b> office', $options['info_window'] );

			// 3. info_window calling text field with R&amp;D.
			update_post_meta( $post_id, 'place_name', 'R&amp;D' );
			$options = $this->parse_map_options(
				do_shortcode( sprintf( '[rwmb_meta id="%s" info_window="\x5brwmb_meta id=place_name\x5d"]', $field_id ) ),
				$attr
			);
			$this->assertContains( $options['info_window'], [ 'R&D', 'R&amp;D' ] );

			// 4. info_window calling third-party shortcode [poc_year].
			$options = $this->parse_map_options(
				do_shortcode( sprintf( '[rwmb_meta id="%s" info_window="\x5bpoc_year\x5d"]', $field_id ) ),
				$attr
			);
			$this->assertSame( '2026', $options['info_window'] );

			// 5. marker_title calling text field.
			update_post_meta( $post_id, 'place_name', 'Hanoi office' );
			$options = $this->parse_map_options(
				do_shortcode( sprintf( '[rwmb_meta id="%s" marker_title="\x5brwmb_meta id=place_name\x5d"]', $field_id ) ),
				$attr
			);
			$this->assertSame( 'Hanoi office', $options['marker_title'] );

			// 6. info_window with direct safe HTML and no shortcode.
			$options = $this->parse_map_options(
				do_shortcode( sprintf( '[rwmb_meta id="%s" info_window="<b>Hi</b>"]', $field_id ) ),
				$attr
			);
			$this->assertSame( '<b>Hi</b>', $options['info_window'] );

			// 7. info_window with literal square brackets.
			$options = $this->parse_map_options(
				do_shortcode( sprintf( '[rwmb_meta id="%s" info_window="Room \x5b12\x5d"]', $field_id ) ),
				$attr
			);
			$this->assertSame( 'Room [12]', $options['info_window'] );

			// 8. render_shortcodes="false" does not execute nested shortcode in info_window.
			$options = $this->parse_map_options(
				do_shortcode( sprintf( '[rwmb_meta id="%s" render_shortcodes="false" info_window="\x5brwmb_meta id=place_name\x5d"]', $field_id ) ),
				$attr
			);
			$this->assertSame( '[rwmb_meta id=place_name]', $options['info_window'] );
		} finally {
			remove_shortcode( 'poc_year' );
			wp_reset_postdata();
			wp_delete_post( $post_id, true );
		}
	}

	/**
	 * Preserved behaviors for text fields with shortcodes and render_shortcodes flag.
	 */
	public function testTextFieldShortcodeRenderingPreserved(): void {
		$post_id = $this->create_nested_shortcode_fixture();
		add_shortcode( 'poc_year', function (): string {
			return '2026';
		} );

		try {
			update_post_meta( $post_id, 'place_name', 'Year: [poc_year]' );

			$this->assertSame( 'Year: 2026', do_shortcode( '[rwmb_meta id="place_name"]' ) );
			$this->assertSame( 'Year: [poc_year]', do_shortcode( '[rwmb_meta id="place_name" render_shortcodes="false"]' ) );
		} finally {
			remove_shortcode( 'poc_year' );
			wp_reset_postdata();
			wp_delete_post( $post_id, true );
		}
	}

	/**
	 * Direct PHP API calls must not execute shortcodes in info_window,
	 * and array js_options must be preserved.
	 *
	 * @dataProvider mapFieldProvider
	 */
	public function testDirectPhpCallsDoNotExecuteShortcodesAndPreserveJsOptionsArray( string $field_id, string $attr, string $field_class ): void {
		$post_id = $this->create_nested_shortcode_fixture();
		add_shortcode( 'poc_year', function (): string {
			return '2026';
		} );

		try {
			$args = [
				'info_window' => '[poc_year]',
				'js_options'  => [
					'scrollWheelZoom' => false,
					'customList'      => [ 1, 'a[b]' ],
				],
			];

			$opts_render = $this->parse_map_options( $field_class::render_map( '10,20,5', $args ), $attr );
			$this->assertSame( '[poc_year]', $opts_render['info_window'] );
			$this->assertFalse( $opts_render['js_options']['scrollWheelZoom'] );
			$this->assertSame( [ 1, 'a[b]' ], $opts_render['js_options']['customList'] );

			$opts_meta = $this->parse_map_options( rwmb_meta( $field_id, $args, $post_id ), $attr );
			$this->assertSame( '[poc_year]', $opts_meta['info_window'] );

			$opts_the_value = $this->parse_map_options( rwmb_the_value( $field_id, $args, $post_id, false ), $attr );
			$this->assertSame( '[poc_year]', $opts_the_value['info_window'] );
		} finally {
			remove_shortcode( 'poc_year' );
			wp_reset_postdata();
			wp_delete_post( $post_id, true );
		}
	}

	/**
	 * Nested shortcodes in non-HTML attributes decode HTML entities back to plain text,
	 * while literal values without nested shortcodes remain unchanged.
	 *
	 * @dataProvider mapFieldProvider
	 */
	public function testNestedShortcodeInNonHtmlAttributesDecodesEntities( string $field_id, string $attr ): void {
		$post_id = $this->create_nested_shortcode_fixture();

		try {
			// marker_title with R&D.
			update_post_meta( $post_id, 'place_name', 'R&D' );
			$options = $this->parse_map_options(
				do_shortcode( sprintf( '[rwmb_meta id="%s" marker_title="\x5brwmb_meta id=place_name\x5d"]', $field_id ) ),
				$attr
			);
			$this->assertSame( 'R&D', $options['marker_title'] );

			// marker_title with single quotes, double quotes, and &.
			update_post_meta( $post_id, 'place_name', 'O\'Brien "R&D"' );
			$options = $this->parse_map_options(
				do_shortcode( sprintf( '[rwmb_meta id="%s" marker_title="\x5brwmb_meta id=place_name\x5d"]', $field_id ) ),
				$attr
			);
			$this->assertSame( 'O\'Brien "R&D"', $options['marker_title'] );

			// marker_title with entity-encoded quotes and angle brackets from nested shortcode.
			update_post_meta( $post_id, 'place_name', 'O&#039;Brien &quot;R&amp;D&quot; &lt;HQ&gt;' );
			$options = $this->parse_map_options(
				do_shortcode( sprintf( '[rwmb_meta id="%s" marker_title="\x5brwmb_meta id=place_name\x5d"]', $field_id ) ),
				$attr
			);
			$this->assertSame( 'O\'Brien "R&D" <HQ>', $options['marker_title'] );

			// marker_icon with URL containing &.
			update_post_meta( $post_id, 'place_name', 'https://example.com/pin.png?a=1&b=2' );
			$options = $this->parse_map_options(
				do_shortcode( sprintf( '[rwmb_meta id="%s" marker_icon="\x5brwmb_meta id=place_name\x5d"]', $field_id ) ),
				$attr
			);
			$this->assertSame( 'https://example.com/pin.png?a=1&b=2', $options['marker_icon'] );

			// Literal attribute without nested shortcode stays unchanged.
			$options = $this->parse_map_options(
				do_shortcode( sprintf( '[rwmb_meta id="%s" marker_title="R&amp;D"]', $field_id ) ),
				$attr
			);
			$this->assertSame( 'R&amp;D', $options['marker_title'] );
		} finally {
			wp_reset_postdata();
			wp_delete_post( $post_id, true );
		}
	}
}
