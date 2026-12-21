<?php
/**
 * Enqueues the ultra-lightweight cookieless frontend tracking script
 * and hooks server-side AI / Search crawler observation.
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
		add_action( 'template_redirect', array( $this, 'maybe_notify_bot_visit' ), 99 );
	}

	/**
	 * Notify listeners (e.g., Pro AI Crawler & Bot Monitor) when a crawler visits a frontend page
	 * (since most bots don't execute JS beacons).
	 */
	public function maybe_notify_bot_visit(): void {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$ua       = $this->privacy->get_user_agent();
		$bot_info = $this->privacy->detect_bot_details( $ua );
		if ( null === $bot_info ) {
			return;
		}
		$req_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$path    = $this->privacy->normalize_path( $req_uri );
		do_action( 'kmbk_metric_engine_bot_detected', $bot_info, array( 'path' => $path ), $ua );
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
			'searchResults'    => ( ! empty( $settings['track_search'] ) && is_search() && isset( $GLOBALS['wp_query']->found_posts ) ) ? (int) $GLOBALS['wp_query']->found_posts : null,
			'trackOutbound'    => ! empty( $settings['track_outbound'] ),
			'trackDownloads'   => ! empty( $settings['track_downloads'] ),
			'trackEngagement'  => ! empty( $settings['track_scroll_engagement'] ),
			'trackContacts'    => ! empty( $settings['track_contacts'] ),
			'trackForms'       => ! empty( $settings['track_forms'] ),
			'trackSpa'         => ! empty( $settings['track_spa'] ),
		);

		$config = (array) apply_filters( 'kmbk_metric_engine_tracker_config', $config );

		wp_add_inline_script(
			'kmbk-metric-engine-tracker',
			'window.kmbkMetricEngineConfig = ' . wp_json_encode( $config ) . ';',
			'before'
		);
	}
}
