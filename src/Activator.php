<?php
/**
 * Activation and deactivation lifecycle hooks for KMBK Metric Engine.
 *
 * @package KMBKMetricEngine
 */

declare(strict_types=1);

namespace KMBKMetricEngine;

use KMBKMetricEngine\Database\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Activator {

	public static function activate(): void {
		Schema::create_tables();
		update_option( 'kmbk_metric_engine_db_version', KMBK_METRIC_ENGINE_DB_VERSION );
		update_option( 'kmbk_metric_engine_version', KMBK_METRIC_ENGINE_VERSION );

		if ( false === get_option( 'kmbk_metric_engine_settings' ) ) {
			add_option(
				'kmbk_metric_engine_settings',
				array(
					'tracking_enabled'         => 1,
					'respect_dnt'              => 1,
					'track_outbound'           => 1,
					'track_downloads'          => 1,
					'track_404'                => 1,
					'track_search'             => 1,
					'track_scroll_engagement'  => 1,
					'excluded_roles'           => array( 'administrator' ),
					'excluded_paths'           => '',
					'retention_days'           => 365,
					'show_posts_column'        => 1,
					'show_dashboard_widget'    => 1,
					'delete_data_on_uninstall' => 0,
				)
			);
		}

		// Initialize daily privacy salt.
		if ( false === get_option( 'kmbk_metric_engine_daily_salt' ) ) {
			update_option(
				'kmbk_metric_engine_daily_salt',
				array(
					'date' => gmdate( 'Y-m-d' ),
					'salt' => wp_generate_password( 64, true, true ),
				),
				false
			);
		}

		if ( ! wp_next_scheduled( 'kmbk_metric_engine_daily_maintenance' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'kmbk_metric_engine_daily_maintenance' );
		}
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'kmbk_metric_engine_daily_maintenance' );
		wp_clear_scheduled_hook( \KMBKMetricEngine\Geo\GeoIpManager::CRON_HOOK );
	}
}
