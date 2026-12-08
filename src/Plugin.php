<?php
/**
 * Main Service Container & Plugin Bootstrapper for KMBK Metric Engine.
 *
 * @package KMBKMetricEngine
 */

declare(strict_types=1);

namespace KMBKMetricEngine;

use KMBKMetricEngine\Admin\AdminMenu;
use KMBKMetricEngine\Admin\DashboardWidget;
use KMBKMetricEngine\Admin\PostsColumn;
use KMBKMetricEngine\Api\CollectController;
use KMBKMetricEngine\Api\StatsController;
use KMBKMetricEngine\Database\AnalyticsRepository;
use KMBKMetricEngine\Database\EventRepository;
use KMBKMetricEngine\Database\Schema;
use KMBKMetricEngine\Tracking\PrivacyEngine;
use KMBKMetricEngine\Tracking\TrackerAssets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	private static ?Plugin $instance = null;
	private bool $booted             = false;

	public AnalyticsRepository $analytics;
	public EventRepository $events;
	public PrivacyEngine $privacy;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		if ( get_option( 'kmbk_metric_engine_db_version' ) !== KMBK_METRIC_ENGINE_DB_VERSION ) {
			Schema::create_tables();
			update_option( 'kmbk_metric_engine_db_version', KMBK_METRIC_ENGINE_DB_VERSION );
		}

		$this->analytics = new AnalyticsRepository();
		$this->events    = new EventRepository();
		$this->privacy   = new PrivacyEngine();

		// Daily maintenance: rotate salt, aggregate daily rollups, prune expired raw records.
		add_action( 'kmbk_metric_engine_daily_maintenance', array( $this, 'run_daily_maintenance' ) );

		// REST API endpoints (/collect, /stats).
		( new CollectController( $this->analytics, $this->events, $this->privacy ) )->register_hooks();
		( new StatsController( $this->analytics, $this->events ) )->register_hooks();

		// Lightweight frontend tracker.
		( new TrackerAssets( $this->privacy ) )->register_hooks();

		// Admin interface, dashboard widget, and Posts/Pages Views column.
		if ( is_admin() ) {
			( new AdminMenu( $this->analytics, $this->events ) )->register_hooks();

			if ( ! empty( $this->get_setting( 'show_dashboard_widget', 1 ) ) ) {
				( new DashboardWidget( $this->analytics ) )->register_hooks();
			}

			if ( ! empty( $this->get_setting( 'show_posts_column', 1 ) ) ) {
				( new PostsColumn( $this->analytics ) )->register_hooks();
			}
		}

		do_action( 'kmbk_metric_engine_loaded', $this );
	}

	/**
	 * Whether KMBK Metric Engine Pro add-on is installed and holding an active license.
	 */
	public function is_pro(): bool {
		return (bool) apply_filters( 'kmbk_metric_engine_is_pro_active', false );
	}

	/**
	 * Check whether a specific Pro feature module is unlocked.
	 */
	public function has_feature( string $feature ): bool {
		return (bool) apply_filters( 'kmbk_metric_engine_has_feature', false, sanitize_key( $feature ) );
	}

	/**
	 * Retrieve a setting value with default fallback.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public function get_setting( string $key, $default = '' ) {
		$settings = get_option( 'kmbk_metric_engine_settings', array() );
		return ( is_array( $settings ) && array_key_exists( $key, $settings ) ) ? $settings[ $key ] : $default;
	}

	/**
	 * Retrieve all settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public function get_settings(): array {
		$defaults = array(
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
		);
		$saved = get_option( 'kmbk_metric_engine_settings', array() );
		return array_merge( $defaults, is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Daily cron maintenance: rotate privacy salt, roll up yesterday's stats, and prune old raw data.
	 */
	public function run_daily_maintenance(): void {
		$this->privacy->rotate_salt_if_needed();
		$yesterday = gmdate( 'Y-m-d', time() - DAY_IN_SECONDS );
		$this->analytics->rollup_date( $yesterday );

		$retention_days = absint( $this->get_setting( 'retention_days', 365 ) );
		if ( $retention_days > 0 ) {
			$this->analytics->prune_older_than( $retention_days );
			$this->events->prune_older_than( $retention_days );
		}

		do_action( 'kmbk_metric_engine_after_daily_maintenance' );
	}
}
