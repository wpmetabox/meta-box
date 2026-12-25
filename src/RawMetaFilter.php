<?php
namespace MetaBox;

class RawMetaFilter {
	private const HTML_TYPES = [ 'block_editor', 'textarea', 'wysiwyg' ];

	public function init(): void {
		add_action( 'rwmb_field_registered', [ $this, 'register' ], 10, 3 );
	}

	public function register( array $field, string $type, string $object_type ): void {
		if ( 'post' !== $object_type || ! in_array( $field['type'], [ 'group', ...self::HTML_TYPES ], true ) ) {
			return;
		}

		add_filter( "sanitize_post_meta_{$field['id']}", fn( $value ) => $this->filter_on_write( $value, $field ) );

		if ( in_array( $field['type'], [ 'block_editor', 'group' ], true ) ) {
			add_filter( "rwmb_{$field['id']}_raw_meta", fn( $value, $current_field, $object_id, $args ) => $this->filter_on_read( $value, $current_field, $object_id, $args, $field['storage'] ), 10, 4 );
		}
	}

	private function filter_on_write( $value, array $field ) {
		return current_user_can( 'unfiltered_html' ) ? $value : $this->kses_fields( $value, $field, self::HTML_TYPES, wp_kses_allowed_html( 'post' ) );
	}

	private function filter_on_read( $value, array $field, $object_id, $args, $registered_storage ) {
		$storage = $field['storage'] ?? rwmb_get_storage( $args['object_type'] ?? 'post' );
		$post    = $object_id && $storage === $registered_storage ? get_post( $object_id ) : null;

		if ( ! $post || user_can( (int) $post->post_author, 'unfiltered_html' ) ) {
			return $value;
		}

		$attributes = [ 'src', 'width', 'height', 'title', 'name', 'id', 'class', 'style', 'allow', 'allowfullscreen', 'frameborder', 'loading', 'referrerpolicy', 'sandbox' ];
		$iframe     = array_fill_keys( $attributes, true );

		return $this->kses_fields( $value, $field, [ 'block_editor' ], wp_kses_allowed_html( 'post' ) + compact( 'iframe' ) );
	}

	private function kses_fields( $value, array $field, array $types, array $allowed_html ) {
		$field += [
			'type'              => '',
			'fields'            => [],
			'sanitize_callback' => null,
		];

		if ( 'group' === $field['type'] ) {
			if ( ! is_array( $value ) ) {
				return $this->kses_fields( $value, [ 'type' => 'textarea' ], $types, $allowed_html );
			}

			$sub_fields = array_column( $field['fields'], null, 'id' );
			unset( $sub_fields[''] );

			foreach ( $value as $key => $item ) {
				$value[ $key ] = $this->kses_fields( $item, $sub_fields[ $key ] ?? $field, $types, $allowed_html );
			}

			return $value;
		}

		$has_callback = 'none' === $field['sanitize_callback'] || is_callable( $field['sanitize_callback'] );

		if ( $has_callback || ! in_array( $field['type'], $types, true ) ) {
			return $value;
		}

		return map_deep( $value, fn( $html ) => str_contains( (string) $html, '<' ) ? wp_kses( $html, $allowed_html ) : $html );
	}
}
