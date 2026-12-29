<?php
/**
 * WordPress Admin Menu & Asset Loader for KMBK Metric Engine.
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

class AdminMenu {

	private DashboardPage $dashboard;
	private SettingsPage $settings;

	public function __construct( AnalyticsRepository $analytics, EventRepository $events ) {
		$this->dashboard = new DashboardPage( $analytics, $events );
		$this->settings  = new SettingsPage();
	}

	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_action( 'admin_init', array( $this->settings, 'handle_actions' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function register_menus(): void {
		$view_cap = kmbk_metric_engine()->privacy->can_view_dashboard() ? 'read' : 'manage_options';

		add_menu_page(
			__( 'KMBK Metric Engine Analytics', 'kmbk-metric-engine' ),
			__( 'KMBK Metric Engine', 'kmbk-metric-engine' ),
			$view_cap,
			'kmbk-metric-engine',
			array( $this->dashboard, 'render' ),
			'dashicons-chart-area',
			3
		);

		add_submenu_page(
			'kmbk-metric-engine',
			__( 'Analytics Dashboard', 'kmbk-metric-engine' ),
			__( 'Dashboard', 'kmbk-metric-engine' ),
			$view_cap,
			'kmbk-metric-engine',
			array( $this->dashboard, 'render' )
		);

		do_action( 'kmbk_metric_engine_register_submenus' );

		add_submenu_page(
			'kmbk-metric-engine',
			__( 'KMBK Metric Engine Settings', 'kmbk-metric-engine' ),
			__( 'Settings', 'kmbk-metric-engine' ),
			'manage_options',
			'kmbk-metric-engine-settings',
			array( $this->settings, 'render' )
		);
	}

	public function enqueue_assets( string $hook_suffix ): void {
		if ( false === strpos( $hook_suffix, 'kmbk-metric-engine' ) ) {
			return;
		}

		wp_enqueue_style(
			'kmbk-metric-engine-admin',
			KMBK_METRIC_ENGINE_URL . 'assets/css/admin.css',
			array(),
			KMBK_METRIC_ENGINE_VERSION
		);

		if ( 'toplevel_page_kmbk-metric-engine' === $hook_suffix ) {
			wp_enqueue_script(
				'kmbk-metric-engine-dashboard',
				KMBK_METRIC_ENGINE_URL . 'assets/js/dashboard.js',
				array(),
				KMBK_METRIC_ENGINE_VERSION,
				true
			);

			wp_add_inline_script(
				'kmbk-metric-engine-dashboard',
				'window.kmbkMetricEngineAdmin = ' . wp_json_encode(
					array(
						'statsUrl'         => esc_url_raw( rest_url( 'kmbk-metric-engine/v1/stats' ) ),
						'annotationsUrl'   => esc_url_raw( rest_url( 'kmbk-metric-engine/v1/annotations' ) ),
						'geoipSettingsUrl' => esc_url_raw( admin_url( 'admin.php?page=kmbk-metric-engine-settings#kmbkmt-local-geoip' ) ),
						'geoipInstalled'   => \KMBKMetricEngine\Geo\GeoIpManager::is_db_installed(),
						'nonce'            => wp_create_nonce( 'wp_rest' ),
						'siteName'         => get_bloginfo( 'name' ),
						'siteUrl'          => home_url( '/' ),
						'canManage'        => current_user_can( 'manage_options' ),
						'isPro'            => kmbk_metric_engine()->is_pro(),
					)
				) . ';',
				'before'
			);
		}
	}

	/**
	 * Shared branded header bar for all KMBK Metric Engine admin screens.
	 */
	public static function render_header( string $title, string $subtitle = '' ): void {
		$is_pro = kmbk_metric_engine()->is_pro();
		?>
		<div class="kmbkmt-header">
			<div class="kmbkmt-header-brand">
				<span class="kmbkmt-logo-dot" aria-hidden="true"></span>
				<div>
					<h1>
						<?php echo esc_html( $title ); ?>
						<?php if ( $is_pro ) : ?>
							<span class="kmbkmt-pill kmbkmt-pill--pro"><?php esc_html_e( 'PRO', 'kmbk-metric-engine' ); ?></span>
						<?php else : ?>
							<span class="kmbkmt-pill kmbkmt-pill--free"><?php esc_html_e( 'CORE', 'kmbk-metric-engine' ); ?></span>
						<?php endif; ?>
					</h1>
					<?php if ( '' !== $subtitle ) : ?>
						<p class="kmbkmt-subtitle"><?php echo esc_html( $subtitle ); ?></p>
					<?php endif; ?>
				</div>
			</div>
			<div class="kmbkmt-header-actions">
				<?php
				$settings      = kmbk_metric_engine()->get_settings();
				$tracking_on   = ! empty( $settings['tracking_enabled'] );
				$excluded_rol  = is_array( $settings['excluded_roles'] ?? null ) ? $settings['excluded_roles'] : array();
				$admins_excl   = in_array( 'administrator', $excluded_rol, true );
				$last_hit_raw  = (string) get_option( 'kmbk_metric_engine_last_hit_at', '' );
				$last_hit_ts   = '' !== $last_hit_raw ? strtotime( $last_hit_raw . ' UTC' ) : 0;
				$last_hit_text = $last_hit_ts > 0
					? sprintf( /* translators: %s: relative time */ __( 'Last hit %s ago', 'kmbk-metric-engine' ), human_time_diff( $last_hit_ts, time() ) )
					: __( 'No hits yet', 'kmbk-metric-engine' );
				$endpoint_url  = rest_url( 'kmbk-metric-engine/v1/collect' );
				$badge_title   = sprintf(
					/* translators: 1: endpoint URL, 2: last hit status, 3: admin exclusion status */
					__( 'Endpoint: %1$s | %2$s | %3$s', 'kmbk-metric-engine' ),
					$endpoint_url,
					$last_hit_text,
					$admins_excl ? __( 'Admins excluded', 'kmbk-metric-engine' ) : __( 'Admins tracked', 'kmbk-metric-engine' )
				);
				?>
				<span class="kmbkmt-health-badge <?php echo $tracking_on ? 'is-ok' : 'is-off'; ?>" title="<?php echo esc_attr( $badge_title ); ?>">
					<span class="kmbkmt-health-dot" aria-hidden="true"></span>
					<span class="kmbkmt-health-text">
						<?php echo $tracking_on ? esc_html__( 'Tracker Active', 'kmbk-metric-engine' ) : esc_html__( 'Tracker Paused', 'kmbk-metric-engine' ); ?>
						<span class="kmbkmt-health-sep">&middot;</span>
						<?php echo esc_html( $last_hit_text ); ?>
						<span class="kmbkmt-health-sep">&middot;</span>
						<?php echo $admins_excl ? esc_html__( 'Admins Excl.', 'kmbk-metric-engine' ) : esc_html__( 'Admins Incl.', 'kmbk-metric-engine' ); ?>
					</span>
				</span>
				<?php do_action( 'kmbk_metric_engine_header_actions' ); ?>
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-metric-engine-settings' ) ); ?>" class="button">
						<?php esc_html_e( 'Settings', 'kmbk-metric-engine' ); ?>
					</a>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
