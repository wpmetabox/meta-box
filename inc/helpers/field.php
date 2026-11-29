<?php
/**
 * Field helper functions.
 */
class RWMB_Helpers_Field {
	private const TYPE_MAP = [
		'file_advanced'  => 'media',
		'plupload_image' => 'image_upload',
		'url'            => 'text',
	];

	/**
	 * Localize a script only once.
	 * @link https://github.com/rilwis/meta-box/issues/850
	 */
	public static function localize_script_once( string $handle, string $name, array $data ) {
		if ( ! wp_scripts()->get_data( $handle, 'data' ) ) {
			wp_localize_script( $handle, $name, $data );
		}
	}

	public static function add_inline_script_once( string $handle, string $text ) {
		if ( ! wp_scripts()->get_data( $handle, 'after' ) ) {
			wp_add_inline_script( $handle, $text );
		}
	}

	public static function get_class( $field ): string {
		static $missing = [];

		$type  = $field['type'] ?? 'text';
		$type  = self::TYPE_MAP[ $type ] ?? $type;
		$class = 'RWMB_' . RWMB_Helpers_String::title_case( $type ) . '_Field';
		$class = apply_filters( 'rwmb_field_class', $class, $type );

		// shortcut: autoload runs only on the first lookup of a class, so a class from a later autoloader is not found. Upgrade if an extension needs that.
		if ( class_exists( $class, ! isset( $missing[ $class ] ) ) ) {
			return $class;
		}

		$missing[ $class ] = true;
		return 'RWMB_Input_Field';
	}
}
