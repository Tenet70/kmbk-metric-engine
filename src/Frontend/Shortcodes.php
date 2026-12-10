<?php
/**
 * Public Frontend Shortcodes for KMBK Metric Engine:
 *  - [kmbk_metric_engine_views post_id="" days="0" suffix=" views"]
 *  - [kmbk_metric_engine_popular_posts days="30" limit="5" post_type="post" show_views="1"]
 *
 * @package KMBKMetricEngine\Frontend
 */

declare(strict_types=1);

namespace KMBKMetricEngine\Frontend;

use KMBKMetricEngine\Database\AnalyticsRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Shortcodes {

	private AnalyticsRepository $analytics;

	public function __construct( AnalyticsRepository $analytics ) {
		$this->analytics = $analytics;
	}

	public function register_hooks(): void {
		add_shortcode( 'kmbk_metric_engine_views', array( $this, 'render_views' ) );
		add_shortcode( 'kmbk_metric_engine_popular_posts', array( $this, 'render_popular_posts' ) );
	}

	/**
	 * Display view counter for the current or specified post.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public function render_views( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'post_id' => 0,
				'days'    => 0,
				'prefix'  => '',
				'suffix'  => ' ' . __( 'views', 'kmbk-metric-engine' ),
			),
			is_array( $atts ) ? $atts : array(),
			'kmbk_metric_engine_views'
		);

		$post_id = absint( $atts['post_id'] ) ?: get_the_ID();
		if ( ! $post_id ) {
			return '';
		}

		$views = $this->analytics->get_post_views( (int) $post_id, absint( $atts['days'] ) );
		return sprintf(
			'<span class="kmbkmt-views-badge">%s%s%s</span>',
			esc_html( (string) $atts['prefix'] ),
			esc_html( number_format_i18n( $views ) ),
			esc_html( (string) $atts['suffix'] )
		);
	}

	/**
	 * Display a clean list of the site's most popular posts.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public function render_popular_posts( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'days'       => 30,
				'limit'      => 5,
				'post_type'  => 'post',
				'show_views' => '1',
			),
			is_array( $atts ) ? $atts : array(),
			'kmbk_metric_engine_popular_posts'
		);

		$items = $this->analytics->get_popular_posts(
			max( 1, absint( $atts['days'] ) ),
			max( 1, min( 25, absint( $atts['limit'] ) ) ),
			sanitize_key( (string) $atts['post_type'] )
		);

		if ( empty( $items ) ) {
			return '<p class="kmbkmt-popular-empty">' . esc_html__( 'No popular posts recorded yet.', 'kmbk-metric-engine' ) . '</p>';
		}

		$show_views = '0' !== (string) $atts['show_views'] && 'false' !== strtolower( (string) $atts['show_views'] );
		$html       = '<ul class="kmbkmt-popular-posts">';
		foreach ( $items as $item ) {
			$html .= '<li class="kmbkmt-popular-post">';
			$html .= '<a href="' . esc_url( $item['permalink'] ) . '">' . esc_html( $item['title'] ) . '</a>';
			if ( $show_views ) {
				$html .= ' <span class="kmbkmt-popular-views">(' . esc_html( number_format_i18n( (int) $item['views'] ) ) . ')</span>';
			}
			$html .= '</li>';
		}
		$html .= '</ul>';

		return $html;
	}
}
