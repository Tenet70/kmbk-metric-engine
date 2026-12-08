<?php
/**
 * Enqueues the ultra-lightweight cookieless frontend tracking script.
 *
 * @package KMBKMetricEngine\Tracking
 */

declare(strict_types=1);

namespace KMBKMetricEngine\Tracking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TrackerAssets {

	private PrivacyEngine $privacy;

	public function __construct( PrivacyEngine $privacy ) {
		$this->privacy = $privacy;
	}

	public function register_hooks(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_tracker' ), 20 );
	}

	public function enqueue_tracker(): void {
		if ( ! $this->privacy->should_track_current_request() ) {
			return;
		}

		$settings  = kmbk_metric_engine()->get_settings();
		$post_id   = is_singular() ? get_queried_object_id() : 0;
		$post_type = $post_id > 0 ? (string) get_post_type( $post_id ) : '';
		$is_404    = is_404();
		$search_q  = is_search() ? get_search_query( false ) : '';

		wp_enqueue_script(
			'kmbk-metric-engine-tracker',
			KMBK_METRIC_ENGINE_URL . 'assets/js/tracker.js',
			array(),
			KMBK_METRIC_ENGINE_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$config = array(
			'endpoint'         => esc_url_raw( rest_url( 'kmbk-metric-engine/v1/collect' ) ),
			'siteHost'         => strtolower( (string) preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ),
			'postId'           => (int) $post_id,
			'postType'         => sanitize_key( $post_type ),
			'is404'            => $is_404 && ! empty( $settings['track_404'] ),
			'searchQuery'      => ( ! empty( $settings['track_search'] ) && '' !== $search_q ) ? sanitize_text_field( (string) $search_q ) : '',
			'trackOutbound'    => ! empty( $settings['track_outbound'] ),
			'trackDownloads'   => ! empty( $settings['track_downloads'] ),
			'trackEngagement'  => ! empty( $settings['track_scroll_engagement'] ),
		);

		$config = (array) apply_filters( 'kmbk_metric_engine_tracker_config', $config );

		wp_add_inline_script(
			'kmbk-metric-engine-tracker',
			'window.kmbkMetricEngineConfig = ' . wp_json_encode( $config ) . ';',
			'before'
		);
	}
}
