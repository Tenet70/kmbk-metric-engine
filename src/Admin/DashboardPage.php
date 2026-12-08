<?php
/**
 * Interactive MetricCraft Analytics Dashboard Page.
 *
 * @package MetricCraft\Admin
 */

declare(strict_types=1);

namespace MetricCraft\Admin;

use MetricCraft\Database\AnalyticsRepository;
use MetricCraft\Database\EventRepository;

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
			'overview'    => __( 'Overview', 'metriccraft' ),
			'content'     => __( 'Content & Authors', 'metriccraft' ),
			'acquisition' => __( 'Acquisition & UTM', 'metriccraft' ),
			'events'      => __( 'Events & Behavior', 'metriccraft' ),
		);

		/**
		 * Allow MetricCraft Pro to inject additional analytics tabs (Real-Time, Goals & Funnels, Web Vitals, Revenue, Reports).
		 *
		 * @param array<string, string> $tabs Tab slug => label.
		 */
		$tabs = (array) apply_filters( 'metriccraft_admin_tabs', $tabs );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view tab switcher.
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
		if ( ! array_key_exists( $active_tab, $tabs ) ) {
			$active_tab = 'overview';
		}

		$core_tabs = array( 'overview', 'content', 'acquisition', 'events' );
		?>
		<div class="wrap mcft-wrap">
			<?php
			AdminMenu::render_header(
				__( 'MetricCraft Analytics', 'metriccraft' ),
				__( 'Cookieless, privacy-first site intelligence — zero external tracking scripts.', 'metriccraft' )
			);
			?>

			<nav class="mcft-tabs" aria-label="<?php esc_attr_e( 'Analytics Views', 'metriccraft' ); ?>">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=metriccraft&tab=' . $slug ) ); ?>"
					   class="mcft-tab <?php echo $active_tab === $slug ? 'is-active' : ''; ?>"
					   data-mcft-tab="<?php echo esc_attr( $slug ); ?>">
						<?php if ( 'realtime' === $slug ) : ?>
							<span class="mcft-live-dot" aria-hidden="true"></span>
						<?php endif; ?>
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php if ( in_array( $active_tab, $core_tabs, true ) ) : ?>
				<div id="mcft-app" data-active-tab="<?php echo esc_attr( $active_tab ); ?>">
					<div class="mcft-toolbar">
						<div class="mcft-toolbar-left">
							<div class="mcft-range-group" role="group" aria-label="<?php esc_attr_e( 'Date Range', 'metriccraft' ); ?>">
								<button type="button" class="mcft-range-btn" data-range="today"><?php esc_html_e( 'Today', 'metriccraft' ); ?></button>
								<button type="button" class="mcft-range-btn" data-range="yesterday"><?php esc_html_e( 'Yesterday', 'metriccraft' ); ?></button>
								<button type="button" class="mcft-range-btn" data-range="7d"><?php esc_html_e( '7D', 'metriccraft' ); ?></button>
								<button type="button" class="mcft-range-btn is-active" data-range="30d"><?php esc_html_e( '30D', 'metriccraft' ); ?></button>
								<button type="button" class="mcft-range-btn" data-range="90d"><?php esc_html_e( '90D', 'metriccraft' ); ?></button>
								<button type="button" class="mcft-range-btn" data-range="365d"><?php esc_html_e( '12M', 'metriccraft' ); ?></button>
							</div>
							<div class="mcft-custom-dates">
								<input type="date" id="mcft-start-date" aria-label="<?php esc_attr_e( 'Start date', 'metriccraft' ); ?>" />
								<span>–</span>
								<input type="date" id="mcft-end-date" aria-label="<?php esc_attr_e( 'End date', 'metriccraft' ); ?>" />
								<button type="button" id="mcft-apply-dates" class="button button-small"><?php esc_html_e( 'Apply', 'metriccraft' ); ?></button>
							</div>
						</div>
						<div class="mcft-toolbar-right">
							<label class="mcft-compare-toggle">
								<input type="checkbox" id="mcft-compare-prev" checked />
								<?php esc_html_e( 'Compare previous period', 'metriccraft' ); ?>
							</label>
							<?php do_action( 'metriccraft_dashboard_toolbar_actions' ); ?>
						</div>
					</div>

					<div id="mcft-active-filters" class="mcft-filter-bar" hidden></div>

					<!-- KPI Strip -->
					<div class="mcft-kpi-grid" id="mcft-kpi-grid">
						<div class="mcft-kpi-card" data-metric="visitors">
							<span class="mcft-kpi-label"><?php esc_html_e( 'Unique Visitors', 'metriccraft' ); ?></span>
							<div class="mcft-kpi-row">
								<strong class="mcft-kpi-val" data-kpi="visitors">—</strong>
								<span class="mcft-delta" data-delta="visitors"></span>
							</div>
						</div>
						<div class="mcft-kpi-card" data-metric="pageviews">
							<span class="mcft-kpi-label"><?php esc_html_e( 'Pageviews', 'metriccraft' ); ?></span>
							<div class="mcft-kpi-row">
								<strong class="mcft-kpi-val" data-kpi="pageviews">—</strong>
								<span class="mcft-delta" data-delta="pageviews"></span>
							</div>
						</div>
						<div class="mcft-kpi-card" data-metric="views_per_session">
							<span class="mcft-kpi-label"><?php esc_html_e( 'Views / Session', 'metriccraft' ); ?></span>
							<div class="mcft-kpi-row">
								<strong class="mcft-kpi-val" data-kpi="views_per_session">—</strong>
								<span class="mcft-delta" data-delta="views_per_session"></span>
							</div>
						</div>
						<div class="mcft-kpi-card" data-metric="bounce_rate">
							<span class="mcft-kpi-label"><?php esc_html_e( 'Bounce Rate', 'metriccraft' ); ?></span>
							<div class="mcft-kpi-row">
								<strong class="mcft-kpi-val" data-kpi="bounce_rate">—</strong>
								<span class="mcft-delta" data-delta="bounce_rate" data-invert="1"></span>
							</div>
						</div>
						<div class="mcft-kpi-card" data-metric="avg_engagement">
							<span class="mcft-kpi-label"><?php esc_html_e( 'Avg. Active Time', 'metriccraft' ); ?></span>
							<div class="mcft-kpi-row">
								<strong class="mcft-kpi-val" data-kpi="avg_engagement">—</strong>
								<span class="mcft-delta" data-delta="avg_engagement"></span>
							</div>
						</div>
						<div class="mcft-kpi-card" data-metric="avg_scroll">
							<span class="mcft-kpi-label"><?php esc_html_e( 'Avg. Scroll Depth', 'metriccraft' ); ?></span>
							<div class="mcft-kpi-row">
								<strong class="mcft-kpi-val" data-kpi="avg_scroll">—</strong>
								<span class="mcft-delta" data-delta="avg_scroll"></span>
							</div>
						</div>
					</div>

					<!-- Main Time-Series Chart -->
					<div class="mcft-card mcft-chart-card">
						<div class="mcft-card-head">
							<div>
								<h2 id="mcft-chart-title"><?php esc_html_e( 'Traffic Trend', 'metriccraft' ); ?></h2>
								<span class="mcft-muted" id="mcft-range-label"><?php esc_html_e( 'Loading...', 'metriccraft' ); ?></span>
							</div>
							<div class="mcft-metric-switcher">
								<button type="button" class="mcft-chip is-active" data-chart-metric="visitors"><?php esc_html_e( 'Visitors', 'metriccraft' ); ?></button>
								<button type="button" class="mcft-chip" data-chart-metric="pageviews"><?php esc_html_e( 'Pageviews', 'metriccraft' ); ?></button>
								<button type="button" class="mcft-chip" data-chart-metric="sessions"><?php esc_html_e( 'Sessions', 'metriccraft' ); ?></button>
								<button type="button" class="mcft-chip" data-chart-metric="avg_engagement"><?php esc_html_e( 'Active Time (s)', 'metriccraft' ); ?></button>
							</div>
						</div>
						<div class="mcft-chart-stage" id="mcft-main-chart">
							<div class="mcft-loading"><?php esc_html_e( 'Loading analytics data...', 'metriccraft' ); ?></div>
						</div>
					</div>

					<!-- Tab-specific Panels -->
					<div id="mcft-tab-panels"></div>

					<?php if ( ! metriccraft()->is_pro() && ! defined( 'METRICCRAFT_PRO_VERSION' ) ) : ?>
						<div class="mcft-card mcft-pro-banner">
							<div>
								<h3><?php esc_html_e( 'Supercharge with MetricCraft Pro', 'metriccraft' ); ?></h3>
								<p><?php esc_html_e( 'Add the optional MetricCraft Pro extension for Real-Time Live Visitors & Active Pages Stream, Conversion Goals & Multi-Step Funnels, Real-User Core Web Vitals (LCP / INP / CLS), WooCommerce & MemberCraft Revenue Attribution, Scheduled Email Digests, CSV Exports, and Shareable Client Dashboard Links.', 'metriccraft' ); ?></p>
							</div>
						</div>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<div class="mcft-pro-tab-wrap">
					<?php
					/**
					 * Render custom analytics tab registered by MetricCraft Pro or third-party add-ons.
					 *
					 * @param AnalyticsRepository $analytics Analytics repository instance.
					 * @param EventRepository     $events    Event repository instance.
					 */
					do_action( 'metriccraft_render_tab_' . $active_tab, $this->analytics, $this->events );
					?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
