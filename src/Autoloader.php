<?php
/**
 * PSR-4 style autoloader for KMBK Metric Engine.
 *
 * @package KMBKMetricEngine
 */

declare(strict_types=1);

namespace KMBKMetricEngine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Autoloader {

	public static function register(): void {
		spl_autoload_register( array( self::class, 'autoload' ) );
	}

	public static function autoload( string $class ): void {
		$prefix = 'KMBKMetricEngine\\';
		if ( 0 === strpos( $class, $prefix ) ) {
			$relative = substr( $class, strlen( $prefix ) );
			$file     = KMBK_METRIC_ENGINE_PATH . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
			if ( file_exists( $file ) ) {
				require_once $file;
			}
			return;
		}

		$mmdb_prefix = 'MaxMind\\Db\\';
		if ( 0 === strpos( $class, $mmdb_prefix ) ) {
			$relative = substr( $class, strlen( $mmdb_prefix ) );
			$file     = KMBK_METRIC_ENGINE_PATH . 'includes/vendor/maxmind-db/' . str_replace( '\\', '/', $relative ) . '.php';
			if ( file_exists( $file ) ) {
				require_once $file;
			}
		}
	}
}
