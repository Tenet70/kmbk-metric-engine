<?php
/**
 * Repository for Custom, Outbound, Contact, Form, Download, Search & Goal Events.
 *
 * @package KMBKMetricEngine\Database
 */

declare(strict_types=1);

namespace KMBKMetricEngine\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EventRepository {

	public function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'kmbkmt_events';
	}

	/**
	 * Record a tracked event.
	 *
	 * @param array<string, mixed> $data Event fields.
	 */
	public function record( array $data ): int {
		global $wpdb;

		$meta   = $data['meta'] ?? array();
		$insert = array(
			'visitor_hash'   => substr( (string) ( $data['visitor_hash'] ?? '' ), 0, 16 ),
			'session_hash'   => substr( (string) ( $data['session_hash'] ?? '' ), 0, 16 ),
			'event_name'     => substr( sanitize_key( (string) ( $data['event_name'] ?? 'custom' ) ), 0, 80 ),
			'event_category' => substr( sanitize_key( (string) ( $data['event_category'] ?? 'custom' ) ), 0, 40 ),
			'url_path'       => substr( (string) ( $data['url_path'] ?? '/' ), 0, 500 ),
			'target_url'     => substr( (string) ( $data['target_url'] ?? '' ), 0, 500 ),
			'event_label'    => substr( sanitize_text_field( (string) ( $data['event_label'] ?? '' ) ), 0, 255 ),
			'event_value'    => number_format( (float) ( $data['event_value'] ?? 0 ), 2, '.', '' ),
			'result_count'   => array_key_exists( 'result_count', $data ) && null !== $data['result_count'] ? (int) $data['result_count'] : null,
			'meta_json'      => ! empty( $meta ) ? wp_json_encode( $meta ) : null,
			'created_at'     => current_time( 'mysql', true ),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom plugin table.
		$wpdb->insert( $this->table(), $insert );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Grouped event summary for a time period.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_top_events( string $start, string $end, string $category = '', int $limit = 25 ): array {
		global $wpdb;
		$table    = $this->table();
		$category = sanitize_key( $category );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
					event_name,
					event_category,
					event_label,
					MAX(target_url) AS target_url,
					COUNT(*) AS total_count,
					COUNT(DISTINCT visitor_hash) AS unique_visitors,
					SUM(event_value) AS total_value
				FROM %i
				WHERE created_at >= %s AND created_at <= %s
					AND ( %s = '' OR event_category = %s )
				GROUP BY event_name, event_category, event_label
				ORDER BY total_count DESC
				LIMIT %d",
				$table,
				$start,
				$end,
				$category,
				$category,
				max( 1, min( 200, $limit ) )
			)
		);

		$result = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$result[] = array(
					'event_name'      => (string) $r->event_name,
					'event_category'  => (string) $r->event_category,
					'event_label'     => (string) $r->event_label,
					'target_url'      => (string) $r->target_url,
					'total_count'     => (int) $r->total_count,
					'unique_visitors' => (int) $r->unique_visitors,
					'total_value'     => round( (float) $r->total_value, 2 ),
				);
			}
		}
		return $result;
	}

	/** @return array<int, array<string, mixed>> */
	public function get_outbound_clicks( string $start, string $end, int $limit = 20 ): array {
		return $this->get_top_events( $start, $end, 'outbound', $limit );
	}

	/** @return array<int, array<string, mixed>> */
	public function get_downloads( string $start, string $end, int $limit = 20 ): array {
		return $this->get_top_events( $start, $end, 'download', $limit );
	}

	/** @return array<int, array<string, mixed>> */
	public function get_search_terms( string $start, string $end, int $limit = 20 ): array {
		return $this->get_top_events( $start, $end, 'search', $limit );
	}

	/** @return array<int, array<string, mixed>> */
	public function get_contact_clicks( string $start, string $end, int $limit = 20 ): array {
		return $this->get_top_events( $start, $end, 'contact', $limit );
	}

	/** @return array<int, array<string, mixed>> */
	public function get_form_submissions( string $start, string $end, int $limit = 20 ): array {
		return $this->get_top_events( $start, $end, 'form', $limit );
	}

	/**
	 * Prune old events beyond retention window.
	 */
	public function prune_older_than( int $days ): void {
		global $wpdb;
		$table  = $this->table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( max( 7, $days ) * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled retention cleanup.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $table, $cutoff ) );
	}
}
