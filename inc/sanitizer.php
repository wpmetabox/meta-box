<?php
/**
 * Sanitize field value before saving.
 */
class RWMB_Sanitizer {
	public function init() {
		add_filter( 'rwmb_sanitize', [ $this, 'sanitize' ], 10, 4 );
		add_action( 'rwmb_field_registered', [ $this, 'protect_html_fields' ], 10, 3 );
	}

	/**
	 * Sanitize a field value.
	 *
	 * @param mixed $value     The submitted new value.
	 * @param array $field     The field settings.
	 * @param mixed $old_value The old field value in the database.
	 * @param int   $object_id The object ID.
	 */
	public function sanitize( $value, $field, $old_value = null, $object_id = null ) {
		// Allow developers to bypass the sanitization.
		if ( 'none' === $field['sanitize_callback'] ) {
			return $value;
		}

		$callback = $this->get_callback( $field );

		return is_callable( $callback ) ? call_user_func( $callback, $value, $field, $old_value, $object_id ) : $value;
	}

	/**
	 * Get sanitize callback for a field.
	 *
	 * @param  array $field Field settings.
	 * @return callable
	 */
	private function get_callback( $field ) {
		// User-defined callback.
		if ( is_callable( $field['sanitize_callback'] ) ) {
			return $field['sanitize_callback'];
		}

		$callbacks = [
			'autocomplete'      => [ $this, 'sanitize_choice' ],
			'background'        => [ $this, 'sanitize_background' ],
			'block_editor'      => [ $this, 'sanitize_html' ],
			'button_group'      => [ $this, 'sanitize_choice' ],
			'checkbox'          => [ $this, 'sanitize_checkbox' ],
			'checkbox_list'     => [ $this, 'sanitize_choice' ],
			'color'             => [ $this, 'sanitize_color' ],
			'date'              => [ $this, 'sanitize_datetime' ],
			'datetime'          => [ $this, 'sanitize_datetime' ],
			'email'             => 'sanitize_email',
			'fieldset_text'     => [ $this, 'sanitize_text' ],
			'file'              => [ $this, 'sanitize_file' ],
			'file_advanced'     => [ $this, 'sanitize_object' ],
			'file_input'        => [ $this, 'sanitize_url' ],
			'file_upload'       => [ $this, 'sanitize_object' ],
			'hidden'            => 'sanitize_text_field',
			'image'             => [ $this, 'sanitize_file' ],
			'image_advanced'    => [ $this, 'sanitize_object' ],
			'image_select'      => [ $this, 'sanitize_choice' ],
			'image_upload'      => [ $this, 'sanitize_object' ],
			'key_value'         => [ $this, 'sanitize_text' ],
			'map'               => [ $this, 'sanitize_map' ],
			'number'            => [ $this, 'sanitize_number' ],
			'oembed'            => [ $this, 'sanitize_url' ],
			'osm'               => [ $this, 'sanitize_map' ],
			'password'          => 'sanitize_text_field',
			'post'              => [ $this, 'sanitize_object' ],
			'radio'             => [ $this, 'sanitize_choice' ],
			'range'             => [ $this, 'sanitize_number' ],
			'select'            => [ $this, 'sanitize_choice' ],
			'select_advanced'   => [ $this, 'sanitize_choice' ],
			'sidebar'           => [ $this, 'sanitize_text' ],
			'single_image'      => 'absint',
			'slider'            => [ $this, 'sanitize_slider' ],
			'switch'            => [ $this, 'sanitize_checkbox' ],
			'taxonomy'          => [ $this, 'sanitize_object' ],
			'taxonomy_advanced' => [ $this, 'sanitize_taxonomy_advanced' ],
			'text'              => 'sanitize_text_field',
			'text_list'         => [ $this, 'sanitize_text' ],
			'textarea'          => [ $this, 'sanitize_html' ],
			'time'              => 'sanitize_text_field',
			'url'               => [ $this, 'sanitize_url' ],
			'user'              => [ $this, 'sanitize_object' ],
			'video'             => [ $this, 'sanitize_object' ],
			'wysiwyg'           => [ $this, 'sanitize_html' ],
		];

		$type = $field['type'];

		return $callbacks[ $type ] ?? null;
	}

	/**
	 * Set the value of checkbox to 1 or 0 instead of 'checked' and empty string.
	 * This prevents using default value once the checkbox has been unchecked.
	 *
	 * @link https://github.com/rilwis/meta-box/issues/6
	 * @param string $value Checkbox value.
	 */
	private function sanitize_checkbox( $value ): int {
		return (int) ! empty( $value );
	}

	/**
	 * Sanitize numeric value.
	 *
	 * @param  string $value The number value.
	 * @return string
	 */
	private function sanitize_number( $value ) {
		return is_numeric( $value ) ? $value : '';
	}

	private function sanitize_color( string $value ): string {
		if ( str_contains( $value, 'hsl' ) ) {
			return wp_unslash( $value );
		}

		if ( ! str_contains( $value, 'rgb' ) ) {
			return (string) sanitize_hex_color( $value );
		}

		// rgba value.
		$red   = '';
		$green = '';
		$blue  = '';
		$alpha = 1;

		if ( str_contains( $value, 'rgba' ) ) {
			sscanf( $value, 'rgba(%d,%d,%d,%f)', $red, $green, $blue, $alpha );
		} else {
			sscanf( $value, 'rgb(%d,%d,%d)', $red, $green, $blue );
		}

		return 'rgba(' . $red . ',' . $green . ',' . $blue . ',' . $alpha . ')';
	}

	/**
	 * Sanitize value for a choice field.
	 *
	 * @param  string|array $value The submitted value.
	 * @param  array        $field The field settings.
	 * @return string|array
	 */
	private function sanitize_choice( $value, $field ) {
		$options = in_array( $field['type'], [ 'select', 'select_advanced' ], true )
			? RWMB_Select_Field::flatten_options( $field['options'] )
			: RWMB_Choice_Field::transform_options( $field['options'] );
		$options = wp_list_pluck( $options, 'value' );
		$value   = wp_unslash( $value );
		// phpcs:ignore WordPress.PHP.StrictInArray.MissingTrueStrict
		return is_array( $value ) ? array_intersect( $value, $options ) : ( in_array( $value, $options ) ? $value : '' );
	}

	/**
	 * Sanitize object & media field.
	 *
	 * @param  int|array $value The submitted value.
	 * @return int|array
	 */
	private function sanitize_object( $value ) {
		return is_array( $value ) ? array_filter( array_map( 'absint', $value ) ) : ( $value ? absint( $value ) : '' );
	}

	/**
	 * Sanitize background field.
	 *
	 * Keep only color, image, repeat, attachment, position, and size. Drop every other key.
	 *
	 * @param mixed $value Submitted value.
	 * @return array
	 */
	private function sanitize_background( $value ): array {
		$value = wp_parse_args( is_array( $value ) ? $value : [], [
			'color'      => '',
			'image'      => '',
			'repeat'     => '',
			'attachment' => '',
			'position'   => '',
			'size'       => '',
		] );

		$color = is_string( $value['color'] ) ? $value['color'] : '';
		$image = is_string( $value['image'] ) ? $value['image'] : '';

		return [
			'color'      => $this->sanitize_color( $color ),
			'image'      => esc_url_raw( $image ),
			'repeat'     => is_string( $value['repeat'] ) && in_array( $value['repeat'], [ 'no-repeat', 'repeat', 'repeat-x', 'repeat-y', 'inherit' ], true ) ? $value['repeat'] : '',
			'position'   => is_string( $value['position'] ) && in_array( $value['position'], [ 'top left', 'top center', 'top right', 'center left', 'center center', 'center right', 'bottom left', 'bottom center', 'bottom right' ], true ) ? $value['position'] : '',
			'attachment' => is_string( $value['attachment'] ) && in_array( $value['attachment'], [ 'fixed', 'scroll', 'inherit' ], true ) ? $value['attachment'] : '',
			'size'       => is_string( $value['size'] ) && in_array( $value['size'], [ 'inherit', 'cover', 'contain' ], true ) ? $value['size'] : '',
		];
	}

	/**
	 * Submitted values are still slashed here (update_metadata() unslashes them later),
	 * but wp_kses() needs unslashed HTML, otherwise it breaks escaped quotes in attributes.
	 * wp_filter_post_kses() unslashes, runs kses and slashes again, like core does for post_content.
	 * Users with unfiltered_html skip kses, like core, so text like `x<y` is kept.
	 *
	 * @param mixed $value Submitted value, still slashed.
	 */
	private function sanitize_html( $value ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$value = (string) $value;

		return current_user_can( 'unfiltered_html' ) ? $value : wp_filter_post_kses( $value );
	}

	/**
	 * Sanitize text field.
	 *
	 * @param  string|array $value The submitted value.
	 * @return string|array
	 */
	private function sanitize_text( $value ) {
		return is_array( $value ) ? array_map( __METHOD__, $value ) : sanitize_text_field( $value );
	}

	/**
	 * Sanitize file, image field.
	 *
	 * @param  array $value The submitted value.
	 * @param  array $field The field settings.
	 * @return array
	 */
	private function sanitize_file( $value, $field ) {
		if ( ! $field['upload_dir'] ) {
			return $this->sanitize_object( $value );
		}

		// Security: sanitize URLs and reject path traversal sequences.
		return array_filter( array_map( function ( $url ) {
			return str_contains( $url, '..' ) ? '' : esc_url_raw( $url );
		}, $value ) );
	}

	/**
	 * Sanitize slider field.
	 *
	 * @param  mixed $value The submitted value.
	 * @param  array $field The field settings.
	 * @return string|int|float
	 */
	private function sanitize_slider( $value, $field ) {
		return true === $field['js_options']['range'] ? sanitize_text_field( $value ) : $this->sanitize_number( $value );
	}

	/**
	 * Sanitize datetime field.
	 *
	 * @param  mixed $value The submitted value.
	 * @param  array $field The field settings.
	 * @return float|string
	 */
	private function sanitize_datetime( $value, $field ) {
		return $field['timestamp'] ? (float) $value : sanitize_text_field( $value );
	}

	private function sanitize_map( $value ): string {
		$value                               = sanitize_text_field( $value );
		list( $latitude, $longitude, $zoom ) = explode( ',', $value . ',,' );

		$latitude  = (float) $latitude;
		$longitude = (float) $longitude;
		$zoom      = (int) $zoom;

		return "$latitude,$longitude,$zoom";
	}

	private function sanitize_taxonomy_advanced( $value ): string {
		return implode( ',', wp_parse_id_list( $value ) );
	}

	private function sanitize_url( string $value ): string {
		return esc_url_raw( $value );
	}

	public function protect_html_fields( array $field, string $type, string $object_type ): void {
		$html_types = [ 'block_editor', 'textarea', 'wysiwyg' ];

		if ( 'post' !== $object_type || ! in_array( $field['type'], [ 'group', ...$html_types ], true ) ) {
			return;
		}

		add_filter( "sanitize_post_meta_{$field['id']}", function ( $value ) use ( $field, $html_types ) {
			$field['clone'] = $field['clone'] && ! $field['clone_as_multiple'];

			return current_user_can( 'unfiltered_html' ) ? $value : $this->kses_fields( $value, $field, $html_types, wp_kses_allowed_html( 'post' ) );
		} );

		if ( ! in_array( $field['type'], [ 'block_editor', 'group' ], true ) ) {
			return;
		}

		add_filter( "rwmb_{$field['id']}_raw_meta", function ( $value, $current_field, $object_id, $args ) use ( $field ) {
			$storage = $current_field['storage'] ?? rwmb_get_storage( $args['object_type'] ?? 'post' );
			$post    = $object_id && $storage === $field['storage'] ? get_post( $object_id ) : null;

			if ( ! $post || user_can( (int) $post->post_author, 'unfiltered_html' ) ) {
				return $value;
			}

			$attributes = [ 'src', 'width', 'height', 'title', 'name', 'id', 'class', 'style', 'allow', 'allowfullscreen', 'frameborder', 'loading', 'referrerpolicy', 'sandbox' ];
			$iframe     = array_fill_keys( $attributes, true );

			return $this->kses_fields( $value, $current_field, [ 'block_editor' ], wp_kses_allowed_html( 'post' ) + compact( 'iframe' ) );
		}, 10, 4 );
	}

	private function kses_fields( $value, array $field, array $types, array $allowed_html ) {
		$field += [
			'type'              => '',
			'clone'             => false,
			'fields'            => [],
			'sanitize_callback' => null,
		];

		if ( in_array( $field['type'], $types, true ) ) {
			$has_callback = 'none' === $field['sanitize_callback'] || is_callable( $field['sanitize_callback'] );

			return $has_callback ? $value : map_deep( $value, fn( $html ) => str_contains( (string) $html, '<' ) ? wp_kses( $html, $allowed_html ) : $html );
		}

		if ( 'group' !== $field['type'] ) {
			return $value;
		}

		if ( ! is_array( $value ) ) {
			return $this->kses_fields( $value, [ 'type' => 'textarea' ], $types, $allowed_html );
		}

		if ( $field['clone'] ) {
			$field['clone'] = false;

			return array_map( fn( $item ) => $this->kses_fields( $item, $field, $types, $allowed_html ), $value );
		}

		$unknown = array_diff_key( $value, array_flip( array_filter( array_column( $field['fields'], 'id' ) ) ) );
		$value   = array_replace( $value, $this->kses_fields( $unknown, [ 'type' => 'textarea' ], $types, $allowed_html ) );

		foreach ( $field['fields'] as $sub_field ) {
			$id = $sub_field['id'] ?? '';

			if ( isset( $value[ $id ] ) ) {
				$value[ $id ] = $this->kses_fields( $value[ $id ], $sub_field, $types, $allowed_html );
			}
		}

		return $value;
	}
}
