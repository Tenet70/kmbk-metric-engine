<?php
/**
 * Public Cookieless Beacon Collection REST Endpoint.
 *
 * Route: POST /wp-json/kmbk-metric-engine/v1/collect
 *
 * @package KMBKMetricEngine\Api
 */

declare(strict_types=1);

namespace KMBKMetricEngine\Api;

use KMBKMetricEngine\Database\AnalyticsRepository;
use KMBKMetricEngine\Database\EventRepository;
use KMBKMetricEngine\Tracking\PrivacyEngine;
use KMBKMetricEngine\Tracking\UserAgentParser;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CollectController {

	private AnalyticsRepository $analytics;
	private EventRepository $events;
	private PrivacyEngine $privacy;

	public function __construct(
		AnalyticsRepository $analytics,
		EventRepository $events,
		PrivacyEngine $privacy
	) {
		$this->analytics = $analytics;
		$this->events    = $events;
		$this->privacy   = $privacy;
	}

	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			'kmbk-metric-engine/v1',
			'/collect',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_collect' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Handle pageview, engagement ping, and event beacons.
	 *
	 * @return \WP_REST_Response
	 */
	public function handle_collect( \WP_REST_Request $request ): \WP_REST_Response {
		nocache_headers();
		$settings = kmbk_metric_engine()->get_settings();
		if ( empty( $settings['tracking_enabled'] ) ) {
			return new \WP_REST_Response( array( 'ok' => false, 'reason' => 'disabled' ), 202 );
		}

		// Reject cross-origin beacon spam from unrelated domains.
		if ( ! $this->privacy->is_same_site_origin() ) {
			return new \WP_REST_Response( array( 'ok' => false, 'reason' => 'forbidden_origin' ), 403 );
		}

		if ( ! empty( $settings['respect_dnt'] ) && $this->privacy->has_opt_out_header() ) {
			return new \WP_REST_Response( array( 'ok' => false, 'reason' => 'dnt' ), 202 );
		}

		$body = $request->get_json_params();
		if ( ! is_array( $body ) || empty( $body ) ) {
			$decoded = json_decode( (string) $request->get_body(), true );
			$body    = is_array( $decoded ) ? $decoded : array();
		}

		$ua       = $this->privacy->get_user_agent();
		$bot_info = $this->privacy->detect_bot_details( $ua );
		if ( null !== $bot_info ) {
			do_action( 'kmbk_metric_engine_bot_detected', $bot_info, $body, $ua );
			return new \WP_REST_Response( array( 'ok' => false, 'reason' => 'bot' ), 202 );
		}

		$ip = $this->privacy->get_request_ip();
		if ( $this->privacy->is_ip_excluded( $ip ) ) {
			return new \WP_REST_Response( array( 'ok' => false, 'reason' => 'excluded_ip' ), 202 );
		}

		$visitor_hash = $this->privacy->generate_visitor_hash( $ip, $ua );
		$session_hash = $this->privacy->generate_session_hash( $visitor_hash );
		$cohort_hash  = $this->privacy->generate_cohort_hash( $ip, $ua );

		// Lightweight burst rate limit per visitor hash (max 120 beacons/min).
		$rl_key   = 'kmbkmt_rl_' . $visitor_hash;
		$rl_count = (int) get_transient( $rl_key );
		if ( $rl_count >= 120 ) {
			return new \WP_REST_Response( array( 'ok' => false, 'reason' => 'rate_limited' ), 429 );
		}
		set_transient( $rl_key, $rl_count + 1, MINUTE_IN_SECONDS );

		$type = sanitize_key( (string) ( $body['type'] ?? 'pageview' ) );

		if ( 'ping' === $type ) {
			$hit_id = absint( $body['hit_id'] ?? 0 );
			$sec    = absint( $body['engagement_sec'] ?? 0 );
			$scroll = absint( $body['scroll_depth'] ?? 0 );
			$this->analytics->update_engagement( $hit_id, $visitor_hash, $sec, $scroll );
			return new \WP_REST_Response( array( 'ok' => true ), 200 );
		}

		if ( 'event' === $type ) {
			$event_data = array(
				'visitor_hash'   => $visitor_hash,
				'session_hash'   => $session_hash,
				'event_name'     => sanitize_key( (string) ( $body['event_name'] ?? 'custom' ) ),
				'event_category' => sanitize_key( (string) ( $body['event_category'] ?? 'custom' ) ),
				'url_path'       => $this->privacy->normalize_path( (string) ( $body['path'] ?? '/' ) ),
				'target_url'     => esc_url_raw( (string) ( $body['target_url'] ?? '' ) ),
				'event_label'    => sanitize_text_field( (string) ( $body['event_label'] ?? '' ) ),
				'event_value'    => (float) ( $body['event_value'] ?? 0 ),
				'result_count'   => array_key_exists( 'result_count', $body ) && is_numeric( $body['result_count'] ) ? (int) $body['result_count'] : null,
				'meta'           => is_array( $body['meta'] ?? null ) ? $this->sanitize_meta( $body['meta'] ) : array(),
			);

			$event_id = $this->events->record( $event_data );
			$this->record_health_heartbeat();
			do_action( 'kmbk_metric_engine_event_recorded', $event_id, $event_data );

			return new \WP_REST_Response(
				array(
					'ok'       => true,
					'event_id' => $event_id,
				),
				200
			);
		}

		// Default: pageview beacon.
		$referrer_url    = esc_url_raw( (string) ( $body['referrer'] ?? '' ) );
		$referrer_domain = $this->privacy->extract_referrer_domain( $referrer_url );
		$utm_source      = substr( sanitize_text_field( (string) ( $body['utm_source'] ?? '' ) ), 0, 120 );
		$utm_medium      = substr( sanitize_text_field( (string) ( $body['utm_medium'] ?? '' ) ), 0, 120 );
		$utm_campaign    = substr( sanitize_text_field( (string) ( $body['utm_campaign'] ?? '' ) ), 0, 150 );
		$utm_term        = substr( sanitize_text_field( (string) ( $body['utm_term'] ?? '' ) ), 0, 150 );
		$utm_content     = substr( sanitize_text_field( (string) ( $body['utm_content'] ?? '' ) ), 0, 150 );
		$parsed_ua       = UserAgentParser::parse( $ua );

		$pv_data = array(
			'visitor_hash'    => $visitor_hash,
			'session_hash'    => $session_hash,
			'url_path'        => $this->privacy->normalize_path( (string) ( $body['path'] ?? '/' ) ),
			'page_title'      => sanitize_text_field( (string) ( $body['title'] ?? '' ) ),
			'post_id'         => absint( $body['post_id'] ?? 0 ),
			'post_type'       => sanitize_key( (string) ( $body['post_type'] ?? '' ) ),
			'referrer_domain' => $referrer_domain,
			'referrer_url'    => '' !== $referrer_domain ? $referrer_url : '',
			'channel'         => $this->privacy->classify_channel( $referrer_domain, $utm_medium, $utm_source ),
			'utm_source'      => $utm_source,
			'utm_medium'      => $utm_medium,
			'utm_campaign'    => $utm_campaign,
			'utm_term'        => $utm_term,
			'utm_content'     => $utm_content,
			'device_type'     => $parsed_ua['device_type'],
			'browser'         => $parsed_ua['browser'],
			'os'              => $parsed_ua['os'],
			'screen_bucket'   => sanitize_text_field( (string) ( $body['screen_bucket'] ?? '' ) ),
			'country_code'    => $this->privacy->detect_country_code( $ip ),
			'cohort_hash'     => $cohort_hash,
			'is_404'          => ! empty( $body['is_404'] ),
		);

		$pv_data = (array) apply_filters( 'kmbk_metric_engine_collect_payload', $pv_data, $body );
		$hit_id  = $this->analytics->record_pageview( $pv_data );
		$this->record_health_heartbeat();

		do_action( 'kmbk_metric_engine_pageview_recorded', $hit_id, $pv_data );

		return new \WP_REST_Response(
			array(
				'ok'     => true,
				'hit_id' => $hit_id,
			),
			200
		);
	}

	/**
	 * Record a lightweight last-hit timestamp (throttled to 1 write/min) for the Tracker Health badge.
	 */
	private function record_health_heartbeat(): void {
		if ( get_transient( 'kmbkmt_hb_lock' ) ) {
			return;
		}
		set_transient( 'kmbkmt_hb_lock', 1, MINUTE_IN_SECONDS );
		update_option( 'kmbk_metric_engine_last_hit_at', gmdate( 'Y-m-d H:i:s' ), false );
	}

	/**
	 * Recursively sanitize flat event metadata.
	 *
	 * @param array<string, mixed> $meta Raw meta map.
	 * @return array<string, string|int|float|bool>
	 */
	private function sanitize_meta( array $meta ): array {
		$clean = array();
		$count = 0;
		foreach ( $meta as $k => $v ) {
			if ( $count >= 20 ) {
				break;
			}
			$key = sanitize_key( (string) $k );
			if ( '' === $key ) {
				continue;
			}
			if ( is_bool( $v ) || is_int( $v ) || is_float( $v ) ) {
				$clean[ $key ] = $v;
			} elseif ( is_scalar( $v ) ) {
				$clean[ $key ] = substr( sanitize_text_field( (string) $v ), 0, 200 );
			}
			++$count;
		}
		return $clean;
	}
}
