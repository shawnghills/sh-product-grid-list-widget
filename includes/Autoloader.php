<?php
namespace SHPGL\Product\Categories;
/**
 * PSR-4 Autoloader implementation
 * Compliant with PSR-4 standard for class autoloading
 * Optimized for the SH Product Categories plugin
 *
 * @package SHPGL\Product\Categories
 * @since 1.0.0
 */



class Autoloader
{
    /**
     * Namespace prefix to directory mapping (single, precise mapping)
     * Only map plugin's core namespace to includes/ directory
     *
     * @var array
     */
    private static array $prefixes = [
        "SHPGL\\Product\\Categories\\" => __DIR__ . DIRECTORY_SEPARATOR,
    ];

    /**
     * Initialize autoloader (register with spl_autoload)
     *
     * @return void
     */
    public static function init(): void
    {
        // Register autoloader with error handling (don't break other autoloaders)
        spl_autoload_register([__CLASS__, "load_class"], true, true);
    }

    /**
     * Load class file based on PSR-4 namespace (plugin-only)
     *
     * @param string $class Fully qualified class name
     * @return void
     */
    private static function load_class( string $class ): void {

	$core_prefix = 'SHPGL\\Product\\Categories\\';
	$core_len    = strlen( $core_prefix );

	
	if ( strncmp( $class, $core_prefix, $core_len ) !== 0 ) {
		return;
	}

	
	$relative_class = substr( $class, $core_len );
	$relative_path  = str_replace( '\\', DIRECTORY_SEPARATOR, $relative_class );

	
	$file_path = self::$prefixes[ $core_prefix ] . $relative_path . '.php';

	
	if ( is_file( $file_path ) && is_readable( $file_path ) ) {
		require_once $file_path;
	}
}
}