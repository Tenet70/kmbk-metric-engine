<?php
/**
 * Batched 30-day Views column for WordPress Posts & Pages list tables.
 *
 * @package MetricCraft\Admin
 */

declare(strict_types=1);

namespace MetricCraft\Admin;

use MetricCraft\Database\AnalyticsRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PostsColumn {

	private AnalyticsRepository $analytics;

	/** @var array<int, int>|null */
	private ?array $cached_counts = null;

	public function __construct( AnalyticsRepository $analytics ) {
		$this->analytics = $analytics;
	}

	public function register_hooks(): void {
		foreach ( array( 'posts', 'pages' ) as $type ) {
			add_filter( "manage_{$type}_columns", array( $this, 'add_column' ) );
			add_action( "manage_{$type}_custom_column", array( $this, 'render_column' ), 10, 2 );
		}
	}

	/**
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string>
	 */
	public function add_column( array $columns ): array {
		$columns['metriccraft_views'] = __( 'Views (30d)', 'metriccraft' );
		return $columns;
	}

	public function render_column( string $column, int $post_id ): void {
		if ( 'metriccraft_views' !== $column ) {
			return;
		}

		if ( null === $this->cached_counts ) {
			global $wp_query;
			$ids = array();
			if ( $wp_query && ! empty( $wp_query->posts ) ) {
				foreach ( $wp_query->posts as $p ) {
					if ( isset( $p->ID ) ) {
						$ids[] = (int) $p->ID;
					}
				}
			}
			$this->cached_counts = $this->analytics->get_posts_views_batch( $ids, 30 );
		}

		$views = (int) ( $this->cached_counts[ $post_id ] ?? 0 );
		echo '<strong>' . esc_html( number_format_i18n( $views ) ) . '</strong>';
	}
}
