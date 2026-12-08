<?php
/**
 * Compact 7-day analytics widget for the main WordPress Admin Dashboard.
 *
 * @package KMBKMetricEngine\Admin
 */

declare(strict_types=1);

namespace KMBKMetricEngine\Admin;

use KMBKMetricEngine\Api\StatsController;
use KMBKMetricEngine\Database\AnalyticsRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DashboardWidget {

	private AnalyticsRepository $analytics;

	public function __construct( AnalyticsRepository $analytics ) {
		$this->analytics = $analytics;
	}

	public function register_hooks(): void {
		add_action( 'wp_dashboard_setup', array( $this, 'register_widget' ) );
	}

	public function register_widget(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'kmbk_metric_engine_overview_widget',
			__( 'KMBK Metric Engine — Last 7 Days', 'kmbk-metric-engine' ),
			array( $this, 'render' )
		);
	}

	public function render(): void {
		$bounds  = StatsController::resolve_range( '7d' );
		$summary = $this->analytics->get_summary( $bounds['start'], $bounds['end'] );
		$pages   = $this->analytics->get_top_pages( $bounds['start'], $bounds['end'], 5 );
		?>
		<div style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:14px;">
			<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:10px 12px;">
				<div style="font-size:11px;color:#64748b;text-transform:uppercase;"><?php esc_html_e( 'Visitors', 'kmbk-metric-engine' ); ?></div>
				<div style="font-size:20px;font-weight:700;color:#0f172a;"><?php echo esc_html( number_format_i18n( (int) $summary['visitors'] ) ); ?></div>
			</div>
			<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:10px 12px;">
				<div style="font-size:11px;color:#64748b;text-transform:uppercase;"><?php esc_html_e( 'Pageviews', 'kmbk-metric-engine' ); ?></div>
				<div style="font-size:20px;font-weight:700;color:#0f172a;"><?php echo esc_html( number_format_i18n( (int) $summary['pageviews'] ) ); ?></div>
			</div>
			<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:10px 12px;">
				<div style="font-size:11px;color:#64748b;text-transform:uppercase;"><?php esc_html_e( 'Avg. Time', 'kmbk-metric-engine' ); ?></div>
				<div style="font-size:20px;font-weight:700;color:#0f172a;"><?php echo esc_html( (int) round( (float) $summary['avg_engagement'] ) . 's' ); ?></div>
			</div>
		</div>

		<?php if ( ! empty( $pages ) ) : ?>
			<table class="widefat striped" style="margin-bottom:12px;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Top Page', 'kmbk-metric-engine' ); ?></th>
						<th style="text-align:right;"><?php esc_html_e( 'Views', 'kmbk-metric-engine' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $pages as $p ) : ?>
						<tr>
							<td><code><?php echo esc_html( $p['url_path'] ); ?></code></td>
							<td style="text-align:right;font-weight:600;"><?php echo esc_html( number_format_i18n( (int) $p['pageviews'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'No pageviews recorded in the last 7 days yet.', 'kmbk-metric-engine' ); ?></p>
		<?php endif; ?>

		<p style="margin:0;">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-metric-engine' ) ); ?>" class="button button-primary button-small">
				<?php esc_html_e( 'Open Full Analytics →', 'kmbk-metric-engine' ); ?>
			</a>
		</p>
		<?php
	}
}
