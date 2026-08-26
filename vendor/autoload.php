<?php
/**
 * Simple PSR-4 autoloader.
 *
 * This file is a placeholder until Composer is available.
 * Run `composer dump-autoload` to replace with Composer's autoloader.
 *
 * @package BlazeAiDiscovery
 */

spl_autoload_register( static function ( string $class ) {
	$prefix   = 'BlazeAiDiscovery\\';
	$base_dir = __DIR__ . '/../src/';

	$len = strlen( $prefix );
	if ( 0 !== strncmp( $prefix, $class, $len ) ) {
		return;
	}

	$relative_class = substr( $class, $len );
	$file           = $base_dir . str_replace( '\\', '/', $relative_class ) . '.php';

	if ( file_exists( $file ) ) {
		require $file;
	}
} );
