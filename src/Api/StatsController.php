<?php
/**
 * Authenticated Admin Analytics Query REST Controller.
 *
 * Route: GET /wp-json/kmbk-metric-engine/v1/stats
 *
 * @package KMBKMetricEngine\Api
 */

declare(strict_types=1);

namespace KMBKMetricEngine\Api;

use KMBKMetricEngine\Database\AnalyticsRepository;
use KMBKMetricEngine\Database\EventRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class StatsController {

	private AnalyticsRepository $analytics;
	private EventRepository $events;

	public function __construct( AnalyticsRepository $analytics, EventRepository $events ) {
		$this->analytics = $analytics;
		$this->events    = $events;
	}

	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			'kmbk-metric-engine/v1',
			'/stats',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_stats' ),
				'permission_callback' => static function (): bool {
					return (bool) apply_filters( 'kmbk_metric_engine_can_view_stats', current_user_can( 'manage_options' ) );
				},
			)
		);
	}

	/**
	 * Resolve a named or custom date range into current + previous UTC bounds.
	 *
	 * @return array{start: string, end: string, prev_start: string, prev_end: string, granularity: string, label: string}
	 */
	public static function resolve_range( string $range, string $custom_start = '', string $custom_end = '' ): array {
		$now_ts = time();
		$today  = gmdate( 'Y-m-d', $now_ts );

		switch ( $range ) {
			case 'today':
				$start       = $today . ' 00:00:00';
				$end         = $today . ' 23:59:59';
				$prev_day    = gmdate( 'Y-m-d', $now_ts - DAY_IN_SECONDS );
				$prev_start  = $prev_day . ' 00:00:00';
				$prev_end    = $prev_day . ' 23:59:59';
				$granularity = 'hour';
				$label       = __( 'Today', 'kmbk-metric-engine' );
				break;

			case 'yesterday':
				$yest        = gmdate( 'Y-m-d', $now_ts - DAY_IN_SECONDS );
				$prev        = gmdate( 'Y-m-d', $now_ts - ( 2 * DAY_IN_SECONDS ) );
				$start       = $yest . ' 00:00:00';
				$end         = $yest . ' 23:59:59';
				$prev_start  = $prev . ' 00:00:00';
				$prev_end    = $prev . ' 23:59:59';
				$granularity = 'hour';
				$label       = __( 'Yesterday', 'kmbk-metric-engine' );
				break;

			case '7d':
				$start       = gmdate( 'Y-m-d', $now_ts - ( 6 * DAY_IN_SECONDS ) ) . ' 00:00:00';
				$end         = $today . ' 23:59:59';
				$prev_start  = gmdate( 'Y-m-d', $now_ts - ( 13 * DAY_IN_SECONDS ) ) . ' 00:00:00';
				$prev_end    = gmdate( 'Y-m-d', $now_ts - ( 7 * DAY_IN_SECONDS ) ) . ' 23:59:59';
				$granularity = 'day';
				$label       = __( 'Last 7 Days', 'kmbk-metric-engine' );
				break;

			case '90d':
				$start       = gmdate( 'Y-m-d', $now_ts - ( 89 * DAY_IN_SECONDS ) ) . ' 00:00:00';
				$end         = $today . ' 23:59:59';
				$prev_start  = gmdate( 'Y-m-d', $now_ts - ( 179 * DAY_IN_SECONDS ) ) . ' 00:00:00';
				$prev_end    = gmdate( 'Y-m-d', $now_ts - ( 90 * DAY_IN_SECONDS ) ) . ' 23:59:59';
				$granularity = 'day';
				$label       = __( 'Last 90 Days', 'kmbk-metric-engine' );
				break;

			case '365d':
				$start       = gmdate( 'Y-m-d', $now_ts - ( 364 * DAY_IN_SECONDS ) ) . ' 00:00:00';
				$end         = $today . ' 23:59:59';
				$prev_start  = gmdate( 'Y-m-d', $now_ts - ( 729 * DAY_IN_SECONDS ) ) . ' 00:00:00';
				$prev_end    = gmdate( 'Y-m-d', $now_ts - ( 365 * DAY_IN_SECONDS ) ) . ' 23:59:59';
				$granularity = 'day';
				$label       = __( 'Last 12 Months', 'kmbk-metric-engine' );
				break;

			case 'custom':
				$s_ts = strtotime( $custom_start );
				$e_ts = strtotime( $custom_end );
				if ( false !== $s_ts && false !== $e_ts && $e_ts >= $s_ts ) {
					$span        = max( DAY_IN_SECONDS, ( $e_ts - $s_ts ) + DAY_IN_SECONDS );
					$start       = gmdate( 'Y-m-d', $s_ts ) . ' 00:00:00';
					$end         = gmdate( 'Y-m-d', $e_ts ) . ' 23:59:59';
					$prev_start  = gmdate( 'Y-m-d', $s_ts - $span ) . ' 00:00:00';
					$prev_end    = gmdate( 'Y-m-d', $s_ts - DAY_IN_SECONDS ) . ' 23:59:59';
					$granularity = $span <= ( 2 * DAY_IN_SECONDS ) ? 'hour' : 'day';
					$label       = gmdate( 'M j', $s_ts ) . ' – ' . gmdate( 'M j, Y', $e_ts );
					break;
				}
				// Fall through to 30d if invalid custom dates.

			case '30d':
			default:
				$start       = gmdate( 'Y-m-d', $now_ts - ( 29 * DAY_IN_SECONDS ) ) . ' 00:00:00';
				$end         = $today . ' 23:59:59';
				$prev_start  = gmdate( 'Y-m-d', $now_ts - ( 59 * DAY_IN_SECONDS ) ) . ' 00:00:00';
				$prev_end    = gmdate( 'Y-m-d', $now_ts - ( 30 * DAY_IN_SECONDS ) ) . ' 23:59:59';
				$granularity = 'day';
				$label       = __( 'Last 30 Days', 'kmbk-metric-engine' );
				break;
		}

		return array(
			'start'       => $start,
			'end'         => $end,
			'prev_start'  => $prev_start,
			'prev_end'    => $prev_end,
			'granularity' => $granularity,
			'label'       => $label,
		);
	}

	/**
	 * Build full analytics payload for the interactive dashboard.
	 */
	public function get_stats( \WP_REST_Request $request ): \WP_REST_Response {
		$range_key    = sanitize_key( (string) ( $request->get_param( 'range' ) ?: '30d' ) );
		$custom_start = sanitize_text_field( (string) ( $request->get_param( 'start' ) ?: '' ) );
		$custom_end   = sanitize_text_field( (string) ( $request->get_param( 'end' ) ?: '' ) );
		$bounds       = self::resolve_range( $range_key, $custom_start, $custom_end );

		$filters = array(
			'page'         => sanitize_text_field( (string) ( $request->get_param( 'page' ) ?: '' ) ),
			'referrer'     => sanitize_text_field( (string) ( $request->get_param( 'referrer' ) ?: '' ) ),
			'device'       => sanitize_key( (string) ( $request->get_param( 'device' ) ?: '' ) ),
			'channel'      => sanitize_key( (string) ( $request->get_param( 'channel' ) ?: '' ) ),
			'utm_campaign' => sanitize_text_field( (string) ( $request->get_param( 'utm_campaign' ) ?: '' ) ),
		);

		$current  = $this->analytics->get_summary( $bounds['start'], $bounds['end'], $filters );
		$previous = $this->analytics->get_summary( $bounds['prev_start'], $bounds['prev_end'], $filters );

		$deltas = array();
		foreach ( array( 'visitors', 'pageviews', 'sessions', 'views_per_session', 'bounce_rate', 'avg_engagement', 'avg_scroll' ) as $metric ) {
			$c = (float) ( $current[ $metric ] ?? 0 );
			$p = (float) ( $previous[ $metric ] ?? 0 );
			if ( 0.0 === $p ) {
				$deltas[ $metric ] = $c > 0 ? 100.0 : 0.0;
			} else {
				$deltas[ $metric ] = round( ( ( $c - $p ) / $p ) * 100, 1 );
			}
		}

		$payload = array(
			'range'       => $bounds,
			'filters'     => array_filter( $filters ),
			'summary'     => $current,
			'previous'    => $previous,
			'deltas'      => $deltas,
			'timeseries'  => $this->analytics->get_timeseries( $bounds['start'], $bounds['end'], $bounds['granularity'], $filters ),
			'prev_series' => $this->analytics->get_timeseries( $bounds['prev_start'], $bounds['prev_end'], $bounds['granularity'], $filters ),
			'pages'       => $this->analytics->get_top_pages( $bounds['start'], $bounds['end'], 25, $filters ),
			'entries'     => $this->analytics->get_entry_pages( $bounds['start'], $bounds['end'], 15 ),
			'not_found'   => $this->analytics->get_404_pages( $bounds['start'], $bounds['end'], 15 ),
			'authors'     => $this->analytics->get_top_authors( $bounds['start'], $bounds['end'], 15 ),
			'referrers'   => $this->analytics->get_top_referrers( $bounds['start'], $bounds['end'], 25, $filters ),
			'channels'    => $this->analytics->get_breakdown( 'channel', $bounds['start'], $bounds['end'], 10, $filters ),
			'devices'     => $this->analytics->get_breakdown( 'device_type', $bounds['start'], $bounds['end'], 10, $filters ),
			'browsers'    => $this->analytics->get_breakdown( 'browser', $bounds['start'], $bounds['end'], 10, $filters ),
			'os'          => $this->analytics->get_breakdown( 'os', $bounds['start'], $bounds['end'], 10, $filters ),
			'screens'     => $this->analytics->get_breakdown( 'screen_bucket', $bounds['start'], $bounds['end'], 10, $filters ),
			'countries'   => $this->analytics->get_breakdown( 'country_code', $bounds['start'], $bounds['end'], 20, $filters ),
			'post_types'  => $this->analytics->get_breakdown( 'post_type', $bounds['start'], $bounds['end'], 10, $filters ),
			'utm'         => array(
				'source'   => $this->analytics->get_breakdown( 'utm_source', $bounds['start'], $bounds['end'], 15, $filters ),
				'medium'   => $this->analytics->get_breakdown( 'utm_medium', $bounds['start'], $bounds['end'], 15, $filters ),
				'campaign' => $this->analytics->get_breakdown( 'utm_campaign', $bounds['start'], $bounds['end'], 15, $filters ),
				'term'     => $this->analytics->get_breakdown( 'utm_term', $bounds['start'], $bounds['end'], 15, $filters ),
				'content'  => $this->analytics->get_breakdown( 'utm_content', $bounds['start'], $bounds['end'], 15, $filters ),
			),
			'events'      => array(
				'outbound'  => $this->events->get_outbound_clicks( $bounds['start'], $bounds['end'], 20 ),
				'downloads' => $this->events->get_downloads( $bounds['start'], $bounds['end'], 20 ),
				'searches'  => $this->events->get_search_terms( $bounds['start'], $bounds['end'], 20 ),
				'custom'    => $this->events->get_top_events( $bounds['start'], $bounds['end'], 'custom', 25 ),
			),
		);

		$payload = (array) apply_filters( 'kmbk_metric_engine_stats_response', $payload, $bounds, $filters );

		return new \WP_REST_Response( $payload, 200 );
	}
}
