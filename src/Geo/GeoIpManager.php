<?php
/**
 * Local GeoIP (.mmdb) Storage, Reader & Monthly DB-IP Lite Auto-Updater.
 *
 * Zero external requests during visitor tracking. Optionally downloads the
 * DB-IP Country Lite .mmdb database monthly via WP-Cron when opted in by an admin.
 *
 * @package KMBKMetricEngine\Geo
 */

declare(strict_types=1);

namespace KMBKMetricEngine\Geo;

use MaxMind\Db\Reader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GeoIpManager {

	public const CRON_HOOK   = 'kmbk_metric_engine_geoip_monthly_update';
	public const META_OPTION = 'kmbk_metric_engine_geoip_meta';
	public const DB_FILENAME = 'country.mmdb';

	private static ?Reader $reader     = null;
	private static string $reader_path = '';

	/**
	 * Register WP-Cron schedule and update hook.
	 */
	public static function register_hooks(): void {
		add_filter( 'cron_schedules', array( self::class, 'add_monthly_schedule' ) );
		add_action( self::CRON_HOOK, array( self::class, 'run_scheduled_update' ) );
	}

	/**
	 * Ensure a 'monthly' cron schedule exists.
	 *
	 * @param array<string, array<string, mixed>> $schedules Existing cron schedules.
	 * @return array<string, array<string, mixed>>
	 */
	public static function add_monthly_schedule( array $schedules ): array {
		if ( ! isset( $schedules['monthly'] ) ) {
			$schedules['monthly'] = array(
				'interval' => 30 * DAY_IN_SECONDS,
				'display'  => __( 'Once Monthly', 'kmbk-metric-engine' ),
			);
		}
		return $schedules;
	}

	/**
	 * Schedule or unschedule the monthly DB-IP auto-update cron event.
	 */
	public static function sync_cron_schedule( bool $enabled ): void {
		if ( $enabled ) {
			if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
				wp_schedule_event( time() + DAY_IN_SECONDS, 'monthly', self::CRON_HOOK );
			}
		} else {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}

	/**
	 * WP-Cron callback: only runs if the opt-in setting is enabled.
	 */
	public static function run_scheduled_update(): void {
		if ( empty( kmbk_metric_engine()->get_setting( 'geoip_auto_update', 0 ) ) ) {
			return;
		}
		self::download_dbip_lite();
	}

	/**
	 * Return the protected uploads directory for KMBK Metric Engine GeoIP files.
	 */
	public static function get_storage_dir(): string {
		$uploads = wp_upload_dir();
		$basedir = isset( $uploads['basedir'] ) ? (string) $uploads['basedir'] : WP_CONTENT_DIR . '/uploads';
		return trailingslashit( $basedir ) . 'kmbk-metric-engine';
	}

	/**
	 * Return the full filesystem path to country.mmdb.
	 */
	public static function get_db_path(): string {
		return trailingslashit( self::get_storage_dir() ) . self::DB_FILENAME;
	}

	/**
	 * Whether country.mmdb is present and readable on disk.
	 */
	public static function is_db_installed(): bool {
		$path = self::get_db_path();
		return is_file( $path ) && is_readable( $path ) && filesize( $path ) > 0;
	}

	/**
	 * Create storage directory if needed and write index.php + .htaccess guards.
	 *
	 * @return string|\WP_Error Directory path on success or WP_Error on failure.
	 */
	public static function ensure_storage_dir() {
		$dir = self::get_storage_dir();
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return new \WP_Error(
				'kmbkmt_geoip_mkdir_failed',
				__( 'Could not create the GeoIP storage directory in wp-content/uploads/.', 'kmbk-metric-engine' )
			);
		}

		$index_file = trailingslashit( $dir ) . 'index.php';
		if ( ! file_exists( $index_file ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing static directory guard.
			@file_put_contents( $index_file, "<?php // Silence is golden.\n" );
		}

		$htaccess_file = trailingslashit( $dir ) . '.htaccess';
		if ( ! file_exists( $htaccess_file ) ) {
			$rules = "# Block direct HTTP downloads of GeoIP databases.\n"
				. "<IfModule mod_authz_core.c>\n"
				. "Require all denied\n"
				. "</IfModule>\n"
				. "<IfModule !mod_authz_core.c>\n"
				. "Deny from all\n"
				. "</IfModule>\n";
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing Apache access guard.
			@file_put_contents( $htaccess_file, $rules );
		}

		return $dir;
	}

	/**
	 * Look up the 2-letter ISO country code for a validated public IP address.
	 * Reuses a static Reader handle within the same PHP request.
	 */
	public static function lookup_country( string $ip ): string {
		if ( '' === $ip ) {
			return '';
		}

		$path = self::get_db_path();
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return '';
		}

		try {
			if ( null === self::$reader || self::$reader_path !== $path ) {
				self::reset_reader();
				self::$reader      = new Reader( $path );
				self::$reader_path = $path;
			}

			$record = self::$reader->get( $ip );
			if ( ! is_array( $record ) ) {
				return '';
			}

			$code = '';
			if ( isset( $record['country']['iso_code'] ) ) {
				$code = strtoupper( (string) $record['country']['iso_code'] );
			} elseif ( isset( $record['registered_country']['iso_code'] ) ) {
				$code = strtoupper( (string) $record['registered_country']['iso_code'] );
			}

			if ( 1 === preg_match( '/^[A-Z]{2}$/', $code ) && ! in_array( $code, array( 'XX', 'T1' ), true ) ) {
				return $code;
			}
		} catch ( \Throwable $e ) {
			self::reset_reader();
			return '';
		}

		return '';
	}

	/**
	 * Close and clear the static Reader handle.
	 */
	public static function reset_reader(): void {
		if ( null !== self::$reader ) {
			try {
				self::$reader->close();
			} catch ( \Throwable $e ) {
				// Ignore close errors.
			}
			self::$reader = null;
		}
		self::$reader_path = '';
	}

	/**
	 * Return stored GeoIP metadata merged with live file status.
	 *
	 * @return array{installed: bool, file_size: int, last_updated: string, source: string, last_error: string}
	 */
	public static function get_status(): array {
		$meta      = get_option( self::META_OPTION, array() );
		$meta      = is_array( $meta ) ? $meta : array();
		$installed = self::is_db_installed();
		$size      = $installed ? (int) filesize( self::get_db_path() ) : 0;

		return array(
			'installed'    => $installed,
			'file_size'    => $size > 0 ? $size : absint( $meta['file_size'] ?? 0 ),
			'last_updated' => sanitize_text_field( (string) ( $meta['last_updated'] ?? '' ) ),
			'source'       => sanitize_key( (string) ( $meta['source'] ?? '' ) ),
			'last_error'   => sanitize_text_field( (string) ( $meta['last_error'] ?? '' ) ),
		);
	}

	/**
	 * Download, decompress, validate, and atomically install DB-IP Country Lite.
	 *
	 * @return true|\WP_Error
	 */
	public static function download_dbip_lite() {
		$dir = self::ensure_storage_dir();
		if ( is_wp_error( $dir ) ) {
			self::save_error( $dir->get_error_message() );
			return $dir;
		}

		if ( ! function_exists( 'gzopen' ) || ! function_exists( 'gzread' ) ) {
			$err = new \WP_Error(
				'kmbkmt_geoip_no_zlib',
				__( 'PHP zlib extension (gzopen/gzread) is required to decompress DB-IP databases.', 'kmbk-metric-engine' )
			);
			self::save_error( $err->get_error_message() );
			return $err;
		}

		$months = array(
			gmdate( 'Y-m' ),
			gmdate( 'Y-m', strtotime( 'first day of last month' ) ),
		);

		$gz_tmp   = trailingslashit( $dir ) . 'country.mmdb.gz.tmp';
		$mmdb_tmp = trailingslashit( $dir ) . 'country.mmdb.tmp';
		$dest     = self::get_db_path();

		$downloaded = false;
		$last_error = __( 'Failed to download DB-IP Country Lite database.', 'kmbk-metric-engine' );

		foreach ( $months as $index => $ym ) {
			$url = sprintf( 'https://download.db-ip.com/free/dbip-country-lite-%s.mmdb.gz', $ym );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Removing stale temp archive.
			@unlink( $gz_tmp );

			$response = wp_remote_get(
				$url,
				array(
					'timeout'  => 120,
					'stream'   => true,
					'filename' => $gz_tmp,
				)
			);

			if ( is_wp_error( $response ) ) {
				$last_error = $response->get_error_message();
				continue;
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( 200 === $code && is_file( $gz_tmp ) && filesize( $gz_tmp ) > 0 ) {
				$downloaded = true;
				break;
			}

			$last_error = sprintf(
				/* translators: %d: HTTP status code */
				__( 'DB-IP download returned HTTP %d.', 'kmbk-metric-engine' ),
				$code
			);

			// Only fall back to previous month if the current month returned 404.
			if ( 0 === $index && 404 !== $code ) {
				break;
			}
		}

		if ( ! $downloaded ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Cleaning up failed download temp file.
			@unlink( $gz_tmp );
			self::save_error( $last_error );
			return new \WP_Error( 'kmbkmt_geoip_download_failed', $last_error );
		}

		$decompressed = self::decompress_gz_to_file( $gz_tmp, $mmdb_tmp );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Removing compressed archive after extraction.
		@unlink( $gz_tmp );

		if ( is_wp_error( $decompressed ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Cleaning up partial output.
			@unlink( $mmdb_tmp );
			self::save_error( $decompressed->get_error_message() );
			return $decompressed;
		}

		$valid = self::validate_mmdb_file( $mmdb_tmp );
		if ( is_wp_error( $valid ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Removing invalid database temp file.
			@unlink( $mmdb_tmp );
			self::save_error( $valid->get_error_message() );
			return $valid;
		}

		self::reset_reader();
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic replacement of live .mmdb file.
		if ( ! @rename( $mmdb_tmp, $dest ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Cleaning up temp file on rename failure.
			@unlink( $mmdb_tmp );
			$msg = __( 'Could not move verified database into place.', 'kmbk-metric-engine' );
			self::save_error( $msg );
			return new \WP_Error( 'kmbkmt_geoip_rename_failed', $msg );
		}

		@chmod( $dest, 0644 );

		update_option(
			self::META_OPTION,
			array(
				'last_updated' => gmdate( 'Y-m-d H:i:s' ),
				'file_size'    => (int) filesize( $dest ),
				'source'       => 'db-ip-lite',
				'last_error'   => '',
			),
			false
		);

		return true;
	}

	/**
	 * Validate and atomically install a manually uploaded .mmdb file.
	 *
	 * @param array<string, mixed> $file Entry from $_FILES.
	 * @return true|\WP_Error
	 */
	public static function install_uploaded_mmdb( array $file ) {
		$error_code = (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE );
		if ( UPLOAD_ERR_OK !== $error_code ) {
			return new \WP_Error(
				'kmbkmt_geoip_upload_error',
				__( 'File upload failed. Please try again.', 'kmbk-metric-engine' )
			);
		}

		$orig_name = sanitize_file_name( (string) ( $file['name'] ?? '' ) );
		$ext       = strtolower( (string) pathinfo( $orig_name, PATHINFO_EXTENSION ) );
		if ( 'mmdb' !== $ext ) {
			return new \WP_Error(
				'kmbkmt_geoip_bad_ext',
				__( 'Invalid file type. Only .mmdb database files are allowed.', 'kmbk-metric-engine' )
			);
		}

		$tmp_upload = (string) ( $file['tmp_name'] ?? '' );
		if ( '' === $tmp_upload || ! is_uploaded_file( $tmp_upload ) ) {
			return new \WP_Error(
				'kmbkmt_geoip_invalid_upload',
				__( 'Invalid uploaded file.', 'kmbk-metric-engine' )
			);
		}

		$dir = self::ensure_storage_dir();
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}

		$mmdb_tmp = trailingslashit( $dir ) . 'country.mmdb.tmp';
		$dest     = self::get_db_path();

		if ( ! @copy( $tmp_upload, $mmdb_tmp ) ) {
			return new \WP_Error(
				'kmbkmt_geoip_copy_failed',
				__( 'Could not stage uploaded .mmdb file.', 'kmbk-metric-engine' )
			);
		}

		$valid = self::validate_mmdb_file( $mmdb_tmp );
		if ( is_wp_error( $valid ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Removing invalid uploaded database.
			@unlink( $mmdb_tmp );
			return $valid;
		}

		self::reset_reader();
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic replacement of live .mmdb file.
		if ( ! @rename( $mmdb_tmp, $dest ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Cleaning up temp file on rename failure.
			@unlink( $mmdb_tmp );
			return new \WP_Error(
				'kmbkmt_geoip_rename_failed',
				__( 'Could not move uploaded database into place.', 'kmbk-metric-engine' )
			);
		}

		@chmod( $dest, 0644 );

		update_option(
			self::META_OPTION,
			array(
				'last_updated' => gmdate( 'Y-m-d H:i:s' ),
				'file_size'    => (int) filesize( $dest ),
				'source'       => 'manual',
				'last_error'   => '',
			),
			false
		);

		return true;
	}

	/**
	 * Delete the local country.mmdb file if present.
	 */
	public static function delete_database(): void {
		self::reset_reader();
		$dest = self::get_db_path();
		if ( file_exists( $dest ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Removing local GeoIP database on admin request.
			@unlink( $dest );
		}

		update_option(
			self::META_OPTION,
			array(
				'last_updated' => '',
				'file_size'    => 0,
				'source'       => '',
				'last_error'   => '',
			),
			false
		);
	}

	/**
	 * Stream-decompress a .mmdb.gz file in 64KB chunks to stay memory-safe on shared hosting.
	 *
	 * @return true|\WP_Error
	 */
	private static function decompress_gz_to_file( string $gz_path, string $out_path ) {
		$gz = @gzopen( $gz_path, 'rb' );
		if ( false === $gz ) {
			return new \WP_Error(
				'kmbkmt_geoip_gzopen_failed',
				__( 'Could not open downloaded .mmdb.gz archive.', 'kmbk-metric-engine' )
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming chunked decompression.
		$out = @fopen( $out_path, 'wb' );
		if ( false === $out ) {
			gzclose( $gz );
			return new \WP_Error(
				'kmbkmt_geoip_fopen_failed',
				__( 'Could not open temporary .mmdb file for writing.', 'kmbk-metric-engine' )
			);
		}

		$ok = true;
		while ( ! gzeof( $gz ) ) {
			$chunk = gzread( $gz, 65536 );
			if ( false === $chunk ) {
				$ok = false;
				break;
			}
			if ( '' !== $chunk ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Streaming chunked decompression.
				if ( false === fwrite( $out, $chunk ) ) {
					$ok = false;
					break;
				}
			}
		}

		gzclose( $gz );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing output stream.
		fclose( $out );

		if ( ! $ok || ! is_file( $out_path ) || 0 === (int) filesize( $out_path ) ) {
			return new \WP_Error(
				'kmbkmt_geoip_decompress_failed',
				__( 'Failed to decompress the GeoIP database archive.', 'kmbk-metric-engine' )
			);
		}

		return true;
	}

	/**
	 * Verify that a file is a valid, readable MMDB database.
	 *
	 * @return true|\WP_Error
	 */
	private static function validate_mmdb_file( string $path ) {
		try {
			$reader = new Reader( $path );
			$reader->metadata();
			$reader->close();
			return true;
		} catch ( \Throwable $e ) {
			return new \WP_Error(
				'kmbkmt_geoip_invalid_mmdb',
				sprintf(
					/* translators: %s: reader error message */
					__( 'The file is not a valid MMDB database: %s', 'kmbk-metric-engine' ),
					$e->getMessage()
				)
			);
		}
	}

	/**
	 * Record last_error in metadata option without overwriting existing file info.
	 */
	private static function save_error( string $message ): void {
		$meta               = get_option( self::META_OPTION, array() );
		$meta               = is_array( $meta ) ? $meta : array();
		$meta['last_error'] = sanitize_text_field( $message );
		update_option( self::META_OPTION, $meta, false );
	}
}
