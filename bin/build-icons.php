<?php
$root = dirname( __DIR__ );
$json = $root . '/css/fontawesome/icons.json';
$php  = $root . '/css/fontawesome/icons.php';

$data = json_decode( (string) file_get_contents( $json ), true );
if ( ! is_array( $data ) ) {
	fwrite( STDERR, "Failed to decode $json\n" );
	exit( 1 );
}

$export = static function ( $value ) use ( &$export ): string {
	if ( ! is_array( $value ) ) {
		return var_export( $value, true );
	}
	$parts   = [];
	$is_list = array_is_list( $value );
	foreach ( $value as $k => $v ) {
		$parts[] = $is_list ? $export( $v ) : var_export( $k, true ) . '=>' . $export( $v );
	}
	return '[' . implode( ',', $parts ) . ']';
};

$slim = [];
foreach ( $data as $key => $icon ) {
	$svg = [];
	foreach ( $icon['styles'] ?? [] as $style ) {
		if ( isset( $icon['svg'][ $style ]['raw'] ) ) {
			$svg[ $style ] = [ 'raw' => $icon['svg'][ $style ]['raw'] ];
		}
	}
	$slim[ $key ] = [
		'styles' => $icon['styles'] ?? [],
		'label'  => $icon['label'] ?? '',
		'svg'    => $svg,
	];
}

file_put_contents( $php, "<?php\nreturn " . $export( $slim ) . ";\n" );
