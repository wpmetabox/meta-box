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
	 * Flatten grouped choices for this field only. Other choice fields keep skipping nested arrays.
	 */
	public static function flatten_options( $options ): array {
		$options = (array) $options;
		if ( ! self::has_option_groups( $options ) ) {
			return self::transform_options( $options );
		}
		$flat = [];
		foreach ( $options as $value => $label ) {
			$flat += self::transform_options( self::is_option_group( $label ) ? $label : [ $value => $label ] );
		}
		return $flat;
	}

	public static function format_single_value( $field, $value, $args, $post_id ) {
		$options = self::flatten_options( $field['options'] );
		return isset( $options[ $value ] ) ? $options[ $value ]->label : '';
	}

	private static function has_option_groups( array $options ): bool {
		return (bool) array_filter( $options, [ self::class, 'is_option_group' ] );
	}

	private static function render_options( array $options, RWMB_Walker_Select $walker, int $depth ): string {
		$output  = '';
		$plain   = [];
		$choices = 0 === $depth && self::has_option_groups( $options ) ? self::flatten_options( $options ) : [];
		foreach ( $options as $value => $label ) {
			if ( self::is_option_group( $label ) ) {
				$output       .= self::walk_plain_options( $plain, $walker, $depth, $choices );
				$plain         = [];
				$group_options = self::transform_options( $label );
				if ( $group_options ) {
					$output .= sprintf( '<optgroup label="%s">%s</optgroup>', esc_attr( $value ), $walker->walk( $group_options, $depth ) );
				}
				continue;
			}
			$plain[ $value ] = $label;
		}
		return $output . self::walk_plain_options( $plain, $walker, $depth, $choices );
	}

	private static function walk_plain_options( array $options, RWMB_Walker_Select $walker, int $depth, array $choices ): string {
		if ( ! $options ) {
			return '';
		}
		$options = self::transform_options( $options );
		return $choices ? self::render_indented_options( $options, $walker, $choices ) : $walker->walk( $options, $depth );
	}

	private static function render_indented_options( array $options, RWMB_Walker_Select $walker, array $choices ): string {
		$output = '';
		foreach ( $options as $option ) {
			$walker->start_el( $output, $option, self::choice_depth( $option, $choices ) );
		}
		return $output;
	}

	private static function choice_depth( object $option, array $choices ): int {
		$depth  = 0;
		$parent = $option->parent ?? '';
		$seen   = [];
		while ( '' !== (string) $parent && isset( $choices[ $parent ] ) && ! isset( $seen[ $parent ] ) ) {
			$seen[ $parent ] = true;
			++$depth;
			$parent = $choices[ $parent ]->parent ?? '';
		}
		return $depth;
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
