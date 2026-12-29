<?php
/**
 * Optional clean uninstall for KMBK Metric Engine.
 *
 * @package KMBKMetricEngine
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$kmbk_metric_engine_settings = get_option( 'kmbk_metric_engine_settings', array() );
if ( empty( $kmbk_metric_engine_settings['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;

$kmbk_metric_engine_tables = array(
	$wpdb->prefix . 'kmbkmt_bot_hits',
	$wpdb->prefix . 'kmbkmt_annotations',
	$wpdb->prefix . 'kmbkmt_goals',
	$wpdb->prefix . 'kmbkmt_events',
	$wpdb->prefix . 'kmbkmt_daily_stats',
	$wpdb->prefix . 'kmbkmt_pageviews',
);

foreach ( $kmbk_metric_engine_tables as $kmbk_metric_engine_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing custom plugin tables during uninstall.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $kmbk_metric_engine_table ) );
}

delete_option( 'kmbk_metric_engine_settings' );
delete_option( 'kmbk_metric_engine_daily_salt' );
delete_option( 'kmbk_metric_engine_db_version' );
delete_option( 'kmbk_metric_engine_version' );
delete_option( 'kmbk_metric_engine_geoip_meta' );
