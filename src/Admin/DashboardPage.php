<?php
/**
 * Interactive KMBK Metric Engine Analytics Dashboard Page.
 *
 * Single-row grouped navigation with contextual sub-tabs and clean Free/Pro separation.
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
			'content'     => __( 'Pages & Authors', 'kmbk-metric-engine' ),
			'search'      => __( 'On-Site Search', 'kmbk-metric-engine' ),
			'errors'      => __( '404 & Errors', 'kmbk-metric-engine' ),
			'acquisition' => __( 'Sources & UTM', 'kmbk-metric-engine' ),
			'events'      => __( 'Events & Behavior', 'kmbk-metric-engine' ),
		);

		/**
		 * Allow KMBK Metric Engine Pro to inject additional analytics tabs
		 * (realtime, entry_exit, geo, goals, vitals, ecommerce, bots).
		 *
		 * @param array<string, string> $tabs Tab slug => label.
		 */
		$tabs = (array) apply_filters( 'kmbk_metric_engine_admin_tabs', $tabs );

		// Single-row grouped top navigation structure.
		$groups = array(
			'live'        => array(
				'label'   => __( 'Live', 'kmbk-metric-engine' ),
				'default' => 'realtime',
				'items'   => array( 'realtime' ),
				'dot'     => true,
			),
			'overview'    => array(
				'label'   => __( 'Overview', 'kmbk-metric-engine' ),
				'default' => 'overview',
				'items'   => array( 'overview' ),
			),
			'content'     => array(
				'label'   => __( 'Content', 'kmbk-metric-engine' ),
				'default' => 'content',
				'items'   => array( 'content', 'entry_exit', 'search', 'errors' ),
			),
			'acquisition' => array(
				'label'   => __( 'Acquisition', 'kmbk-metric-engine' ),
				'default' => 'acquisition',
				'items'   => array( 'acquisition', 'geo' ),
			),
			'behavior'    => array(
				'label'   => __( 'Behavior', 'kmbk-metric-engine' ),
				'default' => 'events',
				'items'   => array( 'events', 'goals', 'vitals' ),
			),
			'revenue'     => array(
				'label'   => __( 'Revenue', 'kmbk-metric-engine' ),
				'default' => 'ecommerce',
				'items'   => array( 'ecommerce' ),
			),
			'bots'        => array(
				'label'   => __( 'AI & Bots', 'kmbk-metric-engine' ),
				'default' => 'bots',
				'items'   => array( 'bots' ),
			),
		);

		// Nice short sub-tab labels.
		$sub_labels = array(
			'content'     => __( 'Pages & Authors', 'kmbk-metric-engine' ),
			'entry_exit'  => __( 'Entry & Exit', 'kmbk-metric-engine' ),
			'search'      => __( 'On-Site Search', 'kmbk-metric-engine' ),
			'errors'      => __( '404 & Errors', 'kmbk-metric-engine' ),
			'acquisition' => __( 'Sources & UTM', 'kmbk-metric-engine' ),
			'geo'         => __( 'World Map & Geo', 'kmbk-metric-engine' ),
			'events'      => __( 'Events & Behavior', 'kmbk-metric-engine' ),
			'goals'       => __( 'Goals & Funnels', 'kmbk-metric-engine' ),
			'vitals'      => __( 'Core Web Vitals', 'kmbk-metric-engine' ),
		);

		// Filter each group's items to only tabs that are currently registered.
		$visible_groups = array();
		foreach ( $groups as $g_slug => $g_meta ) {
			$present = array_values( array_filter( $g_meta['items'], static fn ( string $t ): bool => array_key_exists( $t, $tabs ) ) );
			if ( empty( $present ) ) {
				continue;
			}
			$g_meta['items']   = $present;
			$g_meta['default'] = in_array( $g_meta['default'], $present, true ) ? $g_meta['default'] : $present[0];
			$visible_groups[ $g_slug ] = $g_meta;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view tab switcher.
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
		if ( ! array_key_exists( $active_tab, $tabs ) ) {
			$active_tab = 'overview';
		}

		$active_group = 'overview';
		foreach ( $visible_groups as $g_slug => $g_meta ) {
			if ( in_array( $active_tab, $g_meta['items'], true ) ) {
				$active_group = $g_slug;
				break;
			}
		}

		$sub_items = $visible_groups[ $active_group ]['items'] ?? array();
		$core_tabs = array( 'overview', 'content', 'acquisition', 'events' );
		$free_sub  = array( 'search', 'errors' );
		?>
		<div class="wrap kmbkmt-wrap">
			<?php
			AdminMenu::render_header(
				__( 'KMBK Metric Engine Analytics', 'kmbk-metric-engine' ),
				__( 'Cookieless, privacy-first site intelligence — zero external tracking scripts.', 'kmbk-metric-engine' )
			);
			?>

			<nav class="kmbkmt-tabs" aria-label="<?php esc_attr_e( 'Analytics Views', 'kmbk-metric-engine' ); ?>">
				<?php foreach ( $visible_groups as $g_slug => $g_meta ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-metric-engine&tab=' . $g_meta['default'] ) ); ?>"
					   class="kmbkmt-tab <?php echo $active_group === $g_slug ? 'is-active' : ''; ?>"
					   data-kmbkmt-group="<?php echo esc_attr( $g_slug ); ?>">
						<?php if ( ! empty( $g_meta['dot'] ) ) : ?>
							<span class="kmbkmt-live-dot" aria-hidden="true"></span>
						<?php endif; ?>
						<?php echo esc_html( $g_meta['label'] ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php if ( count( $sub_items ) > 1 ) : ?>
				<nav class="kmbkmt-subtabs" aria-label="<?php esc_attr_e( 'Section Views', 'kmbk-metric-engine' ); ?>">
					<?php foreach ( $sub_items as $slug ) : ?>
						<?php $label = $sub_labels[ $slug ] ?? (string) $tabs[ $slug ]; ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-metric-engine&tab=' . $slug ) ); ?>"
						   class="kmbkmt-subtab <?php echo $active_tab === $slug ? 'is-active' : ''; ?>">
							<?php echo esc_html( $label ); ?>
						</a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>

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

					<?php if ( 'overview' === $active_tab ) : ?>
						<?php do_action( 'kmbk_metric_engine_overview_after', $this->analytics, $this->events ); ?>
					<?php endif; ?>

					<?php if ( ! kmbk_metric_engine()->is_pro() && ! defined( 'KMBK_METRIC_ENGINE_PRO_VERSION' ) ) : ?>
						<div class="kmbkmt-card kmbkmt-pro-banner">
							<div>
								<h3><?php esc_html_e( 'Supercharge with KMBK Metric Engine Pro', 'kmbk-metric-engine' ); ?></h3>
								<p><?php esc_html_e( 'Add the optional KMBK Metric Engine Pro extension for Real-Time Live Visitors, Cohort Retention (D1/D7/D30), Entry & Exit Drop-Off, Zero-Result Search & 404 Referrer Insights, Goals & Funnels, Core Web Vitals, WooCommerce Revenue Attribution, Local GeoLite2 World Map, AI & Bot Monitor, Weekly/Monthly Email Digests, and Shareable Client Reports.', 'kmbk-metric-engine' ); ?></p>
							</div>
						</div>
					<?php endif; ?>
				</div>
			<?php elseif ( in_array( $active_tab, $free_sub, true ) && ! has_action( 'kmbk_metric_engine_render_tab_' . $active_tab ) ) : ?>
				<?php $this->render_basic_content_subtab( $active_tab ); ?>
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

	/**
	 * Built-in Free Core views for On-Site Search and 404 Log (Pro overrides these with advanced versions).
	 */
	private function render_basic_content_subtab( string $subtab ): void {
		global $wpdb;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only range selector.
		$range = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : '30d';
		$days  = '7d' === $range ? 7 : ( '90d' === $range ? 90 : ( '365d' === $range ? 365 : 30 ) );
		$since = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		?>
		<div class="kmbkmt-toolbar">
			<div class="kmbkmt-toolbar-left">
				<div class="kmbkmt-range-group" role="group" aria-label="<?php esc_attr_e( 'Date Range', 'kmbk-metric-engine' ); ?>">
					<?php foreach ( array( '7d' => '7D', '30d' => '30D', '90d' => '90D', '365d' => '12M' ) as $r_key => $r_label ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-metric-engine&tab=' . $subtab . '&range=' . $r_key ) ); ?>"
						   class="kmbkmt-range-btn <?php echo $range === $r_key ? 'is-active' : ''; ?>"
						   style="text-decoration:none;">
							<?php echo esc_html( $r_label ); ?>
						</a>
					<?php endforeach; ?>
				</div>
			</div>
		</div>

		<?php if ( 'search' === $subtab ) : ?>
			<?php
			$ev = $this->events->table();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT event_label AS query_term, COUNT(*) AS searches, COUNT(DISTINCT visitor_hash) AS visitors
					FROM %i
					WHERE event_name = 'site_search' AND created_at >= %s AND event_label != ''
					GROUP BY event_label
					ORDER BY searches DESC
					LIMIT 50",
					$ev,
					$since
				)
			);
			?>
			<div class="kmbkmt-card">
				<div class="kmbkmt-card-head">
					<h2><?php esc_html_e( 'On-Site Search Queries', 'kmbk-metric-engine' ); ?></h2>
					<span class="kmbkmt-muted"><?php esc_html_e( 'Upgrade to Pro for zero-result search highlighting & CSV/JSON export.', 'kmbk-metric-engine' ); ?></span>
				</div>
				<div class="kmbkmt-table-wrap">
					<table class="kmbkmt-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Search Query', 'kmbk-metric-engine' ); ?></th>
								<th class="num"><?php esc_html_e( 'Searches', 'kmbk-metric-engine' ); ?></th>
								<th class="num"><?php esc_html_e( 'Visitors', 'kmbk-metric-engine' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $rows ) ) : ?>
								<tr><td colspan="3" class="kmbkmt-muted"><?php esc_html_e( 'No on-site searches recorded in this period.', 'kmbk-metric-engine' ); ?></td></tr>
							<?php else : ?>
								<?php foreach ( $rows as $r ) : ?>
									<tr>
										<td><?php echo esc_html( (string) $r->query_term ); ?></td>
										<td class="num"><?php echo esc_html( number_format_i18n( (int) $r->searches ) ); ?></td>
										<td class="num"><?php echo esc_html( number_format_i18n( (int) $r->visitors ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>
		<?php else : ?>
			<?php
			$pv = $this->analytics->pageviews_table();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom plugin table.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT url_path, COUNT(*) AS hits, COUNT(DISTINCT visitor_hash) AS visitors, MAX(created_at) AS last_seen
					FROM %i
					WHERE is_404 = 1 AND created_at >= %s
					GROUP BY url_path
					ORDER BY hits DESC
					LIMIT 50',
					$pv,
					$since
				)
			);
			?>
			<div class="kmbkmt-card">
				<div class="kmbkmt-card-head">
					<h2><?php esc_html_e( '404 Not Found Log', 'kmbk-metric-engine' ); ?></h2>
					<span class="kmbkmt-muted"><?php esc_html_e( 'Upgrade to Pro for internal vs. external referrer tracking & CSV/JSON export.', 'kmbk-metric-engine' ); ?></span>
				</div>
				<div class="kmbkmt-table-wrap">
					<table class="kmbkmt-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Missing Path', 'kmbk-metric-engine' ); ?></th>
								<th class="num"><?php esc_html_e( 'Hits', 'kmbk-metric-engine' ); ?></th>
								<th class="num"><?php esc_html_e( 'Visitors', 'kmbk-metric-engine' ); ?></th>
								<th><?php esc_html_e( 'Last Seen (UTC)', 'kmbk-metric-engine' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $rows ) ) : ?>
								<tr><td colspan="4" class="kmbkmt-muted"><?php esc_html_e( 'No 404 hits recorded in this period.', 'kmbk-metric-engine' ); ?></td></tr>
							<?php else : ?>
								<?php foreach ( $rows as $r ) : ?>
									<tr>
										<td><code><?php echo esc_html( (string) $r->url_path ); ?></code></td>
										<td class="num"><?php echo esc_html( number_format_i18n( (int) $r->hits ) ); ?></td>
										<td class="num"><?php echo esc_html( number_format_i18n( (int) $r->visitors ) ); ?></td>
										<td><?php echo esc_html( (string) $r->last_seen ); ?></td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>
		<?php endif;
	}
}
