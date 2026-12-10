<?php
/**
 * Authenticated Admin Analytics Query & Annotations REST Controller.
 *
 * Routes:
 *  - GET    /wp-json/kmbk-metric-engine/v1/stats
 *  - POST   /wp-json/kmbk-metric-engine/v1/annotations
 *  - DELETE /wp-json/kmbk-metric-engine/v1/annotations/{id}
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
					return kmbk_metric_engine()->privacy->can_view_dashboard();
				},
			)
		);

		register_rest_route(
			'kmbk-metric-engine/v1',
			'/annotations',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create_annotation' ),
				'permission_callback' => static function (): bool {
					return current_user_can( 'manage_options' );
				},
			)
		);

		register_rest_route(
			'kmbk-metric-engine/v1',
			'/annotations/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'delete_annotation' ),
				'permission_callback' => static function (): bool {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}

	/**
	 * Convert local YYYY-MM-DD start/end dates in WordPress site timezone to UTC SQL bounds.
	 *
	 * @return array{start: string, end: string}
	 */
	private static function local_dates_to_utc_bounds( string $local_start_ymd, string $local_end_ymd ): array {
		$tz     = wp_timezone();
		$utc_tz = new \DateTimeZone( 'UTC' );

		$s_dt = ( new \DateTimeImmutable( $local_start_ymd . ' 00:00:00', $tz ) )->setTimezone( $utc_tz );
		$e_dt = ( new \DateTimeImmutable( $local_end_ymd . ' 23:59:59', $tz ) )->setTimezone( $utc_tz );

		return array(
			'start' => $s_dt->format( 'Y-m-d H:i:s' ),
			'end'   => $e_dt->format( 'Y-m-d H:i:s' ),
		);
	}

	/**
	 * Resolve a named or custom date range using the WordPress site timezone into current + previous UTC bounds.
	 *
	 * @return array{start: string, end: string, prev_start: string, prev_end: string, local_start: string, local_end: string, granularity: string, label: string}
	 */
	public static function resolve_range( string $range, string $custom_start = '', string $custom_end = '' ): array {
		$tz    = wp_timezone();
		$today = new \DateTimeImmutable( 'today', $tz );

		switch ( $range ) {
			case 'today':
				$cur_s       = $today;
				$cur_e       = $today;
				$prev_s      = $today->modify( '-1 day' );
				$prev_e      = $today->modify( '-1 day' );
				$granularity = 'hour';
				$label       = __( 'Today', 'kmbk-metric-engine' );
				break;

			case 'yesterday':
				$cur_s       = $today->modify( '-1 day' );
				$cur_e       = $today->modify( '-1 day' );
				$prev_s      = $today->modify( '-2 days' );
				$prev_e      = $today->modify( '-2 days' );
				$granularity = 'hour';
				$label       = __( 'Yesterday', 'kmbk-metric-engine' );
				break;

			case '7d':
				$cur_s       = $today->modify( '-6 days' );
				$cur_e       = $today;
				$prev_s      = $today->modify( '-13 days' );
				$prev_e      = $today->modify( '-7 days' );
				$granularity = 'day';
				$label       = __( 'Last 7 Days', 'kmbk-metric-engine' );
				break;

			case '90d':
				$cur_s       = $today->modify( '-89 days' );
				$cur_e       = $today;
				$prev_s      = $today->modify( '-179 days' );
				$prev_e      = $today->modify( '-90 days' );
				$granularity = 'day';
				$label       = __( 'Last 90 Days', 'kmbk-metric-engine' );
				break;

			case '365d':
				$cur_s       = $today->modify( '-364 days' );
				$cur_e       = $today;
				$prev_s      = $today->modify( '-729 days' );
				$prev_e      = $today->modify( '-365 days' );
				$granularity = 'day';
				$label       = __( 'Last 12 Months', 'kmbk-metric-engine' );
				break;

			case 'custom':
				if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $custom_start ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $custom_end ) ) {
					$cs = new \DateTimeImmutable( $custom_start, $tz );
					$ce = new \DateTimeImmutable( $custom_end, $tz );
					if ( $ce >= $cs ) {
						$days        = (int) $cs->diff( $ce )->days + 1;
						$cur_s       = $cs;
						$cur_e       = $ce;
						$prev_s      = $cs->modify( '-' . $days . ' days' );
						$prev_e      = $cs->modify( '-1 day' );
						$granularity = $days <= 2 ? 'hour' : 'day';
						$label       = $cs->format( 'M j' ) . ' – ' . $ce->format( 'M j, Y' );
						break;
					}
				}
				// Fall through to 30d if invalid custom dates.

			case '30d':
			default:
				$cur_s       = $today->modify( '-29 days' );
				$cur_e       = $today;
				$prev_s      = $today->modify( '-59 days' );
				$prev_e      = $today->modify( '-30 days' );
				$granularity = 'day';
				$label       = __( 'Last 30 Days', 'kmbk-metric-engine' );
				break;
		}

		$cur_utc  = self::local_dates_to_utc_bounds( $cur_s->format( 'Y-m-d' ), $cur_e->format( 'Y-m-d' ) );
		$prev_utc = self::local_dates_to_utc_bounds( $prev_s->format( 'Y-m-d' ), $prev_e->format( 'Y-m-d' ) );

		return array(
			'start'       => $cur_utc['start'],
			'end'         => $cur_utc['end'],
			'prev_start'  => $prev_utc['start'],
			'prev_end'    => $prev_utc['end'],
			'local_start' => $cur_s->format( 'Y-m-d' ),
			'local_end'   => $cur_e->format( 'Y-m-d' ),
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
			'country'      => strtoupper( sanitize_key( (string) ( $request->get_param( 'country' ) ?: '' ) ) ),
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
			'annotations' => $this->analytics->get_annotations( $bounds['local_start'], $bounds['local_end'] ),
			'pages'       => $this->analytics->get_top_pages( $bounds['start'], $bounds['end'], 25, $filters ),
			'entries'     => $this->analytics->get_entry_pages( $bounds['start'], $bounds['end'], 15 ),
			'exits'       => $this->analytics->get_exit_pages( $bounds['start'], $bounds['end'], 15 ),
			'categories'  => $this->analytics->get_top_categories( $bounds['start'], $bounds['end'], 15 ),
			'not_found'   => $this->analytics->get_404_pages( $bounds['start'], $bounds['end'], 15 ),
			'authors'     => $this->analytics->get_top_authors( $bounds['start'], $bounds['end'], 15 ),
			'referrers'   => $this->analytics->get_top_referrers( $bounds['start'], $bounds['end'], 25, $filters ),
			'channels'    => $this->analytics->get_breakdown( 'channel', $bounds['start'], $bounds['end'], 10, $filters ),
			'devices'     => $this->analytics->get_breakdown( 'device_type', $bounds['start'], $bounds['end'], 10, $filters ),
			'browsers'    => $this->analytics->get_breakdown( 'browser', $bounds['start'], $bounds['end'], 10, $filters ),
			'os'          => $this->analytics->get_breakdown( 'os', $bounds['start'], $bounds['end'], 10, $filters ),
			'screens'     => $this->analytics->get_breakdown( 'screen_bucket', $bounds['start'], $bounds['end'], 10, $filters ),
			'countries'   => $this->analytics->get_breakdown( 'country_code', $bounds['start'], $bounds['end'], 30, $filters ),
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
				'contacts'  => $this->events->get_contact_clicks( $bounds['start'], $bounds['end'], 20 ),
				'forms'     => $this->events->get_form_submissions( $bounds['start'], $bounds['end'], 20 ),
				'custom'    => $this->events->get_top_events( $bounds['start'], $bounds['end'], 'custom', 25 ),
			),
		);

		$payload = (array) apply_filters( 'kmbk_metric_engine_stats_response', $payload, $bounds, $filters );

		return new \WP_REST_Response( $payload, 200 );
	}

	/**
	 * Create a chart annotation / timeline note.
	 */
	public function create_annotation( \WP_REST_Request $request ): \WP_REST_Response {
		$body  = $request->get_json_params();
		$body  = is_array( $body ) ? $body : array();
		$date  = sanitize_text_field( (string) ( $body['note_date'] ?? wp_date( 'Y-m-d' ) ) );
		$title = sanitize_text_field( (string) ( $body['title'] ?? '' ) );
		$desc  = sanitize_textarea_field( (string) ( $body['description'] ?? '' ) );

		if ( '' === $title ) {
			return new \WP_REST_Response( array( 'ok' => false, 'message' => 'Annotation title is required.' ), 400 );
		}

		$id = $this->analytics->create_annotation( $date, $title, $desc );
		return new \WP_REST_Response( array( 'ok' => true, 'id' => $id ), 201 );
	}

	/**
	 * Delete a chart annotation.
	 */
	public function delete_annotation( \WP_REST_Request $request ): \WP_REST_Response {
		$id = absint( $request->get_param( 'id' ) );
		$ok = $this->analytics->delete_annotation( $id );
		return new \WP_REST_Response( array( 'ok' => $ok ), $ok ? 200 : 404 );
	}
}
