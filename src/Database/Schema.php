<?php
/**
 * Database schema installer for KMBK Metric Engine custom tables.
 *
 * @package KMBKMetricEngine\Database
 */

declare(strict_types=1);

namespace KMBKMetricEngine\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Schema {

	public static function create_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset     = $wpdb->get_charset_collate();
		$pageviews   = $wpdb->prefix . 'kmbkmt_pageviews';
		$daily_stats = $wpdb->prefix . 'kmbkmt_daily_stats';
		$events      = $wpdb->prefix . 'kmbkmt_events';
		$goals       = $wpdb->prefix . 'kmbkmt_goals';
		$annotations = $wpdb->prefix . 'kmbkmt_annotations';
		$bot_hits    = $wpdb->prefix . 'kmbkmt_bot_hits';

		$sql_pageviews = "CREATE TABLE {$pageviews} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			visitor_hash CHAR(16) NOT NULL,
			session_hash CHAR(16) NOT NULL,
			url_path VARCHAR(500) NOT NULL,
			page_title VARCHAR(255) NOT NULL DEFAULT '',
			post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			post_type VARCHAR(50) NOT NULL DEFAULT '',
			referrer_domain VARCHAR(191) NOT NULL DEFAULT '',
			referrer_url VARCHAR(500) NOT NULL DEFAULT '',
			channel VARCHAR(32) NOT NULL DEFAULT 'direct',
			utm_source VARCHAR(120) NOT NULL DEFAULT '',
			utm_medium VARCHAR(120) NOT NULL DEFAULT '',
			utm_campaign VARCHAR(150) NOT NULL DEFAULT '',
			utm_term VARCHAR(150) NOT NULL DEFAULT '',
			utm_content VARCHAR(150) NOT NULL DEFAULT '',
			device_type VARCHAR(20) NOT NULL DEFAULT 'desktop',
			browser VARCHAR(50) NOT NULL DEFAULT 'Unknown',
			os VARCHAR(50) NOT NULL DEFAULT 'Unknown',
			screen_bucket VARCHAR(20) NOT NULL DEFAULT '',
			country_code VARCHAR(8) NOT NULL DEFAULT '',
			cohort_hash CHAR(16) NOT NULL DEFAULT '',
			is_entry TINYINT(1) NOT NULL DEFAULT 0,
			is_exit TINYINT(1) NOT NULL DEFAULT 0,
			is_404 TINYINT(1) NOT NULL DEFAULT 0,
			engagement_sec SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			scroll_depth TINYINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY idx_created_at (created_at),
			KEY idx_created_visitor (created_at, visitor_hash),
			KEY idx_cohort_created (cohort_hash, created_at),
			KEY idx_session_created (session_hash, created_at),
			KEY idx_created_path (created_at, url_path(120)),
			KEY idx_created_referrer (created_at, referrer_domain(100)),
			KEY idx_post_created (post_id, created_at),
			KEY idx_created_channel (created_at, channel),
			KEY idx_created_country (created_at, country_code)
		) {$charset};";

		$sql_daily = "CREATE TABLE {$daily_stats} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			stat_date DATE NOT NULL,
			metric_type VARCHAR(32) NOT NULL,
			metric_key VARCHAR(191) NOT NULL,
			views INT UNSIGNED NOT NULL DEFAULT 0,
			visitors INT UNSIGNED NOT NULL DEFAULT 0,
			engagement_sum INT UNSIGNED NOT NULL DEFAULT 0,
			scroll_sum INT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY (id),
			UNIQUE KEY uniq_date_metric (stat_date, metric_type, metric_key(120)),
			KEY idx_type_date (metric_type, stat_date)
		) {$charset};";

		$sql_events = "CREATE TABLE {$events} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			visitor_hash CHAR(16) NOT NULL,
			session_hash CHAR(16) NOT NULL,
			event_name VARCHAR(80) NOT NULL,
			event_category VARCHAR(40) NOT NULL DEFAULT 'custom',
			url_path VARCHAR(500) NOT NULL DEFAULT '',
			target_url VARCHAR(500) NOT NULL DEFAULT '',
			event_label VARCHAR(255) NOT NULL DEFAULT '',
			event_value DECIMAL(12,2) NOT NULL DEFAULT 0.00,
			result_count INT NULL DEFAULT NULL,
			meta_json LONGTEXT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY idx_created_event (created_at, event_name),
			KEY idx_created_category (created_at, event_category),
			KEY idx_visitor_created (visitor_hash, created_at)
		) {$charset};";

		$sql_goals = "CREATE TABLE {$goals} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(150) NOT NULL,
			slug VARCHAR(120) NOT NULL,
			goal_type VARCHAR(32) NOT NULL DEFAULT 'pageview',
			match_rule VARCHAR(32) NOT NULL DEFAULT 'contains',
			match_value VARCHAR(255) NOT NULL DEFAULT '',
			default_value DECIMAL(12,2) NOT NULL DEFAULT 0.00,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			created_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY uniq_slug (slug)
		) {$charset};";

		$sql_annotations = "CREATE TABLE {$annotations} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			note_date DATE NOT NULL,
			title VARCHAR(160) NOT NULL,
			description TEXT NULL,
			created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY idx_note_date (note_date)
		) {$charset};";

		$sql_bots = "CREATE TABLE {$bot_hits} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			bot_name VARCHAR(80) NOT NULL,
			bot_category VARCHAR(32) NOT NULL DEFAULT 'crawler',
			url_path VARCHAR(500) NOT NULL DEFAULT '/',
			user_agent VARCHAR(255) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY idx_bot_created (created_at, bot_category),
			KEY idx_bot_name (bot_name, created_at)
		) {$charset};";

		dbDelta( $sql_pageviews );
		dbDelta( $sql_daily );
		dbDelta( $sql_events );
		dbDelta( $sql_goals );
		dbDelta( $sql_annotations );
		dbDelta( $sql_bots );
	}
}
