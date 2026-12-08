<?php
/**
 * Optional clean uninstall for MetricCraft.
 *
 * @package MetricCraft
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$metriccraft_settings = get_option( 'metriccraft_settings', array() );
if ( empty( $metriccraft_settings['delete_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;

$metriccraft_tables = array(
	$wpdb->prefix . 'mcft_goals',
	$wpdb->prefix . 'mcft_events',
	$wpdb->prefix . 'mcft_daily_stats',
	$wpdb->prefix . 'mcft_pageviews',
);

foreach ( $metriccraft_tables as $metriccraft_table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing custom plugin tables during uninstall.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $metriccraft_table ) );
}

delete_option( 'metriccraft_settings' );
delete_option( 'metriccraft_daily_salt' );
delete_option( 'metriccraft_db_version' );
delete_option( 'metriccraft_version' );
