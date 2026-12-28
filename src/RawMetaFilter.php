<?php
namespace MetaBox;

/**
 * Remove unsafe HTML from post meta.
 * The Custom Fields panel and XML-RPC write post meta directly. They do not run the 'rwmb_sanitize' filter.
 */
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

		// The database can contain old unsafe HTML. Do not filter textarea and wysiwyg on read, to keep embed codes from admins.
		if ( in_array( $field['type'], [ 'block_editor', 'group' ], true ) ) {
			add_filter( "rwmb_{$field['id']}_raw_meta", fn( $value, $current_field, $object_id, $args ) => $this->filter_on_read( $value, $current_field, $object_id, $args, $field['storage'] ), 10, 4 );
		}
	}

	private function filter_on_write( $value, array $field ) {
		return current_user_can( 'unfiltered_html' ) ? $value : $this->kses_fields( $value, $field, array_fill_keys( self::HTML_TYPES, wp_kses_allowed_html( 'post' ) ) );
	}

	private function filter_on_read( $value, array $field, $object_id, $args, $registered_storage ) {
		// A field in a different storage can have the same ID, but its object ID is not always a post ID.
		$storage = $field['storage'] ?? rwmb_get_storage( $args['object_type'] ?? 'post' );
		$post    = $object_id && $storage === $registered_storage ? get_post( $object_id ) : null;

		// The current user is the viewer, not the user who wrote the value. The post author is the closest match.
		if ( ! $post || user_can( (int) $post->post_author, 'unfiltered_html' ) ) {
			return $value;
		}

		$attributes = [ 'src', 'width', 'height', 'title', 'name', 'id', 'class', 'style', 'allow', 'allowfullscreen', 'frameborder', 'loading', 'referrerpolicy', 'sandbox' ];
		$iframe     = array_fill_keys( $attributes, true );

		return $this->kses_fields( $value, $field, [ 'block_editor' => wp_kses_allowed_html( 'post' ) + compact( 'iframe' ) ] );
	}

	private function kses_fields( $value, array $field, array $allowed_html ) {
		$type = $field['type'] ?? '';

		if ( 'group' === $type ) {
			return $this->kses_group( $value, $field, $allowed_html );
		}

		$allowed_tags = $allowed_html[ $type ] ?? null;
		$callback     = $field['sanitize_callback'] ?? null;
		$has_callback = 'none' === $callback || is_callable( $callback );

		// Without "<", there is no HTML to remove, but wp_kses() still changes "R&D" to "R&amp;D".
		if ( $allowed_tags && ! $has_callback ) {
			$value = map_deep( $value, fn( $item ) => str_contains( (string) $item, '<' ) ? wp_kses( $item, $allowed_tags ) : $item );
		}

		return $value;
	}

	private function kses_group( $value, array $group, array $allowed_html ) {
		// Unknown data, or a value from a field with the same ID in a different post type. Do not delete it.
		if ( ! is_array( $value ) ) {
			return $this->kses_fields( $value, [ 'type' => 'textarea' ], $allowed_html );
		}

		$sub_fields = array_column( $group['fields'] ?? [], null, 'id' );
		unset( $sub_fields[''] );

		// A key that is not a sub-field ID is a clone index or unknown data.
		foreach ( $value as $key => $item ) {
			$value[ $key ] = $this->kses_fields( $item, $sub_fields[ $key ] ?? $group, $allowed_html );
		}

		return $value;
	}
}
