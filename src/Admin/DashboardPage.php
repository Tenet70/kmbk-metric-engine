<?php
/**
 * Interactive KMBK Metric Engine Analytics Dashboard Page.
 *
 * @package KMBKMetricEngine\Admin
 */

declare(strict_types=1);

namespace KMBKMetricEngine\Admin;

use KMBKMetricEngine\Database\AnalyticsRepository;
use KMBKMetricEngine\Database\EventRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DashboardPage {

	private AnalyticsRepository $analytics;
	private EventRepository $events;

	public function __construct( AnalyticsRepository $analytics, EventRepository $events ) {
		$this->analytics = $analytics;
		$this->events    = $events;
	}

	public function render(): void {
		$tabs = array(
			'overview'    => __( 'Overview', 'kmbk-metric-engine' ),
			'content'     => __( 'Content & Authors', 'kmbk-metric-engine' ),
			'acquisition' => __( 'Acquisition & UTM', 'kmbk-metric-engine' ),
			'events'      => __( 'Events & Behavior', 'kmbk-metric-engine' ),
		);

		/**
		 * Allow KMBK Metric Engine Pro to inject additional analytics tabs (Real-Time, Goals & Funnels, Web Vitals, Revenue, Reports).
		 *
		 * @param array<string, string> $tabs Tab slug => label.
		 */
		$tabs = (array) apply_filters( 'kmbk_metric_engine_admin_tabs', $tabs );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view tab switcher.
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
		if ( ! array_key_exists( $active_tab, $tabs ) ) {
			$active_tab = 'overview';
		}

		$core_tabs = array( 'overview', 'content', 'acquisition', 'events' );
		?>
		<div class="wrap kmbkmt-wrap">
			<?php
			AdminMenu::render_header(
				__( 'KMBK Metric Engine Analytics', 'kmbk-metric-engine' ),
				__( 'Cookieless, privacy-first site intelligence — zero external tracking scripts.', 'kmbk-metric-engine' )
			);
			?>

			<nav class="kmbkmt-tabs" aria-label="<?php esc_attr_e( 'Analytics Views', 'kmbk-metric-engine' ); ?>">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-metric-engine&tab=' . $slug ) ); ?>"
					   class="kmbkmt-tab <?php echo $active_tab === $slug ? 'is-active' : ''; ?>"
					   data-kmbkmt-tab="<?php echo esc_attr( $slug ); ?>">
						<?php if ( 'realtime' === $slug ) : ?>
							<span class="kmbkmt-live-dot" aria-hidden="true"></span>
						<?php endif; ?>
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php if ( in_array( $active_tab, $core_tabs, true ) ) : ?>
				<div id="kmbkmt-app" data-active-tab="<?php echo esc_attr( $active_tab ); ?>">
					<div class="kmbkmt-toolbar">
						<div class="kmbkmt-toolbar-left">
							<div class="kmbkmt-range-group" role="group" aria-label="<?php esc_attr_e( 'Date Range', 'kmbk-metric-engine' ); ?>">
								<button type="button" class="kmbkmt-range-btn" data-range="today"><?php esc_html_e( 'Today', 'kmbk-metric-engine' ); ?></button>
								<button type="button" class="kmbkmt-range-btn" data-range="yesterday"><?php esc_html_e( 'Yesterday', 'kmbk-metric-engine' ); ?></button>
								<button type="button" class="kmbkmt-range-btn" data-range="7d"><?php esc_html_e( '7D', 'kmbk-metric-engine' ); ?></button>
								<button type="button" class="kmbkmt-range-btn is-active" data-range="30d"><?php esc_html_e( '30D', 'kmbk-metric-engine' ); ?></button>
								<button type="button" class="kmbkmt-range-btn" data-range="90d"><?php esc_html_e( '90D', 'kmbk-metric-engine' ); ?></button>
								<button type="button" class="kmbkmt-range-btn" data-range="365d"><?php esc_html_e( '12M', 'kmbk-metric-engine' ); ?></button>
							</div>
							<div class="kmbkmt-custom-dates">
								<input type="date" id="kmbkmt-start-date" aria-label="<?php esc_attr_e( 'Start date', 'kmbk-metric-engine' ); ?>" />
								<span>–</span>
								<input type="date" id="kmbkmt-end-date" aria-label="<?php esc_attr_e( 'End date', 'kmbk-metric-engine' ); ?>" />
								<button type="button" id="kmbkmt-apply-dates" class="button button-small"><?php esc_html_e( 'Apply', 'kmbk-metric-engine' ); ?></button>
							</div>
						</div>
						<div class="kmbkmt-toolbar-right">
							<label class="kmbkmt-compare-toggle">
								<input type="checkbox" id="kmbkmt-compare-prev" checked />
								<?php esc_html_e( 'Compare previous period', 'kmbk-metric-engine' ); ?>
							</label>
							<?php do_action( 'kmbk_metric_engine_dashboard_toolbar_actions' ); ?>
						</div>
					</div>

					<div id="kmbkmt-active-filters" class="kmbkmt-filter-bar" hidden></div>

					<!-- KPI Strip -->
					<div class="kmbkmt-kpi-grid" id="kmbkmt-kpi-grid">
						<div class="kmbkmt-kpi-card" data-metric="visitors">
							<span class="kmbkmt-kpi-label"><?php esc_html_e( 'Unique Visitors', 'kmbk-metric-engine' ); ?></span>
							<div class="kmbkmt-kpi-row">
								<strong class="kmbkmt-kpi-val" data-kpi="visitors">—</strong>
								<span class="kmbkmt-delta" data-delta="visitors"></span>
							</div>
						</div>
						<div class="kmbkmt-kpi-card" data-metric="pageviews">
							<span class="kmbkmt-kpi-label"><?php esc_html_e( 'Pageviews', 'kmbk-metric-engine' ); ?></span>
							<div class="kmbkmt-kpi-row">
								<strong class="kmbkmt-kpi-val" data-kpi="pageviews">—</strong>
								<span class="kmbkmt-delta" data-delta="pageviews"></span>
							</div>
						</div>
						<div class="kmbkmt-kpi-card" data-metric="views_per_session">
							<span class="kmbkmt-kpi-label"><?php esc_html_e( 'Views / Session', 'kmbk-metric-engine' ); ?></span>
							<div class="kmbkmt-kpi-row">
								<strong class="kmbkmt-kpi-val" data-kpi="views_per_session">—</strong>
								<span class="kmbkmt-delta" data-delta="views_per_session"></span>
							</div>
						</div>
						<div class="kmbkmt-kpi-card" data-metric="bounce_rate">
							<span class="kmbkmt-kpi-label"><?php esc_html_e( 'Bounce Rate', 'kmbk-metric-engine' ); ?></span>
							<div class="kmbkmt-kpi-row">
								<strong class="kmbkmt-kpi-val" data-kpi="bounce_rate">—</strong>
								<span class="kmbkmt-delta" data-delta="bounce_rate" data-invert="1"></span>
							</div>
						</div>
						<div class="kmbkmt-kpi-card" data-metric="avg_engagement">
							<span class="kmbkmt-kpi-label"><?php esc_html_e( 'Avg. Active Time', 'kmbk-metric-engine' ); ?></span>
							<div class="kmbkmt-kpi-row">
								<strong class="kmbkmt-kpi-val" data-kpi="avg_engagement">—</strong>
								<span class="kmbkmt-delta" data-delta="avg_engagement"></span>
							</div>
						</div>
						<div class="kmbkmt-kpi-card" data-metric="avg_scroll">
							<span class="kmbkmt-kpi-label"><?php esc_html_e( 'Avg. Scroll Depth', 'kmbk-metric-engine' ); ?></span>
							<div class="kmbkmt-kpi-row">
								<strong class="kmbkmt-kpi-val" data-kpi="avg_scroll">—</strong>
								<span class="kmbkmt-delta" data-delta="avg_scroll"></span>
							</div>
						</div>
					</div>

					<!-- Main Time-Series Chart -->
					<div class="kmbkmt-card kmbkmt-chart-card">
						<div class="kmbkmt-card-head">
							<div>
								<h2 id="kmbkmt-chart-title"><?php esc_html_e( 'Traffic Trend', 'kmbk-metric-engine' ); ?></h2>
								<span class="kmbkmt-muted" id="kmbkmt-range-label"><?php esc_html_e( 'Loading...', 'kmbk-metric-engine' ); ?></span>
							</div>
							<div class="kmbkmt-metric-switcher">
								<button type="button" class="kmbkmt-chip is-active" data-chart-metric="visitors"><?php esc_html_e( 'Visitors', 'kmbk-metric-engine' ); ?></button>
								<button type="button" class="kmbkmt-chip" data-chart-metric="pageviews"><?php esc_html_e( 'Pageviews', 'kmbk-metric-engine' ); ?></button>
								<button type="button" class="kmbkmt-chip" data-chart-metric="sessions"><?php esc_html_e( 'Sessions', 'kmbk-metric-engine' ); ?></button>
								<button type="button" class="kmbkmt-chip" data-chart-metric="avg_engagement"><?php esc_html_e( 'Active Time (s)', 'kmbk-metric-engine' ); ?></button>
							</div>
						</div>
						<div class="kmbkmt-chart-stage" id="kmbkmt-main-chart">
							<div class="kmbkmt-loading"><?php esc_html_e( 'Loading analytics data...', 'kmbk-metric-engine' ); ?></div>
						</div>
					</div>

					<!-- Tab-specific Panels -->
					<div id="kmbkmt-tab-panels"></div>

					<?php if ( ! kmbk_metric_engine()->is_pro() && ! defined( 'KMBK_METRIC_ENGINE_PRO_VERSION' ) ) : ?>
						<div class="kmbkmt-card kmbkmt-pro-banner">
							<div>
								<h3><?php esc_html_e( 'Supercharge with KMBK Metric Engine Pro', 'kmbk-metric-engine' ); ?></h3>
								<p><?php esc_html_e( 'Add the optional KMBK Metric Engine Pro extension for Real-Time Live Visitors & Active Pages Stream, Conversion Goals & Multi-Step Funnels with Form Conversions, Real-User Core Web Vitals (LCP / INP / CLS), Full WooCommerce Shopping Funnel & KMBK Member Engine Revenue Attribution, Interactive SVG World Map, AI Crawler & Bot Monitor, Traffic Alerts & Webhooks, Multi-Dataset CSV/JSON Exports, Weekly/Monthly Digests, and White-Label Printable Client Reports.', 'kmbk-metric-engine' ); ?></p>
							</div>
						</div>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<div class="kmbkmt-pro-tab-wrap">
					<?php
					/**
					 * Render custom analytics tab registered by KMBK Metric Engine Pro or third-party add-ons.
					 *
					 * @param AnalyticsRepository $analytics Analytics repository instance.
					 * @param EventRepository     $events    Event repository instance.
					 */
					do_action( 'kmbk_metric_engine_render_tab_' . $active_tab, $this->analytics, $this->events );
					?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
