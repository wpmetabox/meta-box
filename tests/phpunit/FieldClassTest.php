<?php
class FieldClassTest extends WP_UnitTestCase {
	public function test_resolves_standard_and_mapped_field_classes(): void {
		$this->assertSame( 'RWMB_Input_Field', RWMB_Helpers_Field::get_class( [ 'type' => 'text' ] ) );
		$this->assertSame( 'RWMB_Select_Field', RWMB_Helpers_Field::get_class( [ 'type' => 'select' ] ) );
		$this->assertSame( 'RWMB_Input_Field', RWMB_Helpers_Field::get_class( [ 'type' => 'url' ] ) );
		$this->assertSame( 'RWMB_Media_Field', RWMB_Helpers_Field::get_class( [ 'type' => 'file_advanced' ] ) );
		$this->assertSame( 'RWMB_Image_Upload_Field', RWMB_Helpers_Field::get_class( [ 'type' => 'plupload_image' ] ) );
	}

	public function test_late_rwmb_field_class_filter_still_applies(): void {
		$this->assertSame( 'RWMB_Input_Field', RWMB_Helpers_Field::get_class( [ 'type' => 'text' ] ) );

		$filter = static function ( string $class, string $type ): string {
			return 'text' === $type ? 'RWMB_Select_Field' : $class;
		};
		add_filter( 'rwmb_field_class', $filter, 10, 2 );

		try {
			$this->assertSame( 'RWMB_Select_Field', RWMB_Helpers_Field::get_class( [ 'type' => 'text' ] ) );
		} finally {
			remove_filter( 'rwmb_field_class', $filter, 10 );
		}
	}

	public function test_class_defined_after_first_lookup_is_recognized(): void {
		$this->assertSame( 'RWMB_Input_Field', RWMB_Helpers_Field::get_class( [ 'type' => 'late_custom_type' ] ) );

		class_alias( RWMB_Input_Field::class, 'RWMB_Late_Custom_Type_Field' );

		$this->assertSame( 'RWMB_Late_Custom_Type_Field', RWMB_Helpers_Field::get_class( [ 'type' => 'late_custom_type' ] ) );
	}
}
