<?php
defined( 'ABSPATH' ) || die;

/**
 * The select field.
 */
class RWMB_Select_Field extends RWMB_Choice_Field {
	public static function admin_enqueue_scripts() {
		wp_enqueue_style( 'rwmb-select', RWMB_CSS_URL . 'select.css', [], RWMB_VER );
		wp_style_add_data( 'rwmb-select', 'path', RWMB_CSS_DIR . 'select.css' );
		wp_enqueue_script( 'rwmb-select', RWMB_JS_URL . 'select.js', [ 'jquery' ], RWMB_VER, true );
	}

	/**
	 * Get field HTML.
	 *
	 * @param mixed $meta  Meta value.
	 * @param array $field Field parameters.
	 * @return string
	 */
	public static function html( $meta, $field ) {
		$options                     = (array) $field['options'];
		$attributes                  = self::call( 'get_attributes', $field, $meta );
		$attributes['data-selected'] = $meta;
		$walker                      = new RWMB_Walker_Select( $field, $meta );
		$output                      = sprintf(
			'<select %s>',
			self::render_attributes( $attributes )
		);
		if ( ! $field['multiple'] && $field['placeholder'] ) {
			$output .= '<option value="">' . esc_html( $field['placeholder'] ) . '</option>';
		}
		$output .= self::render_options( $options, $walker, $field['flatten'] ? -1 : 0 );
		$output .= '</select>';
		$output .= self::get_select_all_html( $field );
		return $output;
	}

	/**
	 * A group is a nested array of choices. An array with both a label and a value is one option.
	 */
	public static function is_option_group( $option ): bool {
		if ( ! is_array( $option ) || ( array_key_exists( 'label', $option ) && array_key_exists( 'value', $option ) ) ) {
			return false;
		}

		// A null label or value alone does not make a group.
		return array_diff_key( $option, [
			'label' => 0,
			'value' => 0,
		] ) || isset( $option['label'] ) || isset( $option['value'] );
	}

	/**
	 * Put grouped choices into one list. Only select fields support groups.
	 */
	public static function flatten_options( $options ): array {
		$choices = [];
		foreach ( (array) $options as $value => $label ) {
			$group = self::is_option_group( $label ) ? $label : [ $value => $label ];
			foreach ( self::transform_options( $group ) as $key => $option ) {
				$choices[ $key ] = $option;
			}
		}
		return $choices;
	}

	public static function format_single_value( $field, $value, $args, $post_id ) {
		$options = self::flatten_options( $field['options'] );
		return isset( $options[ $value ] ) ? $options[ $value ]->label : '';
	}

	private static function render_options( array $options, RWMB_Walker_Select $walker, int $depth ): string {
		$output = '';
		$plain  = [];
		foreach ( $options as $value => $label ) {
			if ( ! self::is_option_group( $label ) ) {
				$plain[ $value ] = $label;
				continue;
			}
			$output .= self::walk_options( $plain, $walker, $depth );
			$plain   = [];
			$group   = self::walk_options( $label, $walker, $depth );
			$output .= $group ? sprintf( '<optgroup label="%s">%s</optgroup>', esc_attr( $value ), $group ) : '';
		}
		return $output . self::walk_options( $plain, $walker, $depth );
	}

	private static function walk_options( array $options, RWMB_Walker_Select $walker, int $depth ): string {
		return $walker->walk( array_values( self::transform_options( $options ) ), $depth );
	}

	/**
	 * Normalize parameters for field.
	 *
	 * @param array $field Field parameters.
	 * @return array
	 */
	public static function normalize( $field ) {
		$field = parent::normalize( $field );
		$field = $field['multiple'] ? RWMB_Multiple_Values_Field::normalize( $field ) : $field;
		$field = wp_parse_args( $field, [
			'select_all_none' => false,
		] );

		return $field;
	}

	/**
	 * Get the attributes for a field.
	 *
	 * @param array $field Field parameters.
	 * @param mixed $value Meta value.
	 *
	 * @return array
	 */
	public static function get_attributes( $field, $value = null ) {
		$attributes = parent::get_attributes( $field, $value );
		$attributes = wp_parse_args( $attributes, [
			'multiple' => $field['multiple'],
		] );

		return $attributes;
	}

	/**
	 * Get html for select all|none for multiple select.
	 *
	 * @param array $field Field parameters.
	 * @return string
	 */
	public static function get_select_all_html( $field ) {
		if ( $field['multiple'] && $field['select_all_none'] ) {
			return '<div class="rwmb-select-all-none">' . __( 'Select', 'meta-box' ) . ': <a data-type="all" href="#">' . __( 'All', 'meta-box' ) . '</a> | <a data-type="none" href="#">' . __( 'None', 'meta-box' ) . '</a></div>';
		}
		return '';
	}
}
