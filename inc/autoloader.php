<?php
/**
 * Autoload plugin classes.
 */
class RWMB_Autoloader {
	protected $dirs = [];

	/**
	 * Adds a base directory for a class name prefix and/or suffix.
	 *
	 * @param string $dir    A base directory for class files.
	 * @param string $prefix The class name prefix.
	 * @param string $suffix The class name suffix.
	 */
	public function add( string $dir, string $prefix, string $suffix = '' ) {
		$this->dirs[] = [
			'dir'    => trailingslashit( $dir ),
			'prefix' => $prefix,
			'suffix' => $suffix,
		];
	}

	public function register() {
		spl_autoload_register( [ $this, 'autoload' ] );
	}

	public function autoload( string $class_name ) {
		foreach ( $this->dirs as $dir ) {
			if (
				( $dir['prefix'] && ! str_starts_with( $class_name, $dir['prefix'] ) )
				|| ( $dir['suffix'] && ! str_ends_with( $class_name, $dir['suffix'] ) )
			) {
				continue;
			}
			$file = substr( $class_name, strlen( $dir['prefix'] ) );
			if ( $dir['suffix'] && strlen( $file ) > strlen( $dir['suffix'] ) ) {
				$file = substr( $file, 0, - strlen( $dir['suffix'] ) );
			}
			$file = $dir['dir'] . strtolower( str_replace( '_', '-', $file ) ) . '.php';
			if ( file_exists( $file ) ) {
				require_once $file;
				return;
			}
		}
	}
}
