<?php
/**
 * WordPress Admin Menu & Asset Loader for MetricCraft.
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
		add_menu_page(
			__( 'MetricCraft Analytics', 'metriccraft' ),
			__( 'MetricCraft', 'metriccraft' ),
			'manage_options',
			'metriccraft',
			array( $this->dashboard, 'render' ),
			'dashicons-chart-area',
			3
		);

		add_submenu_page(
			'metriccraft',
			__( 'Analytics Dashboard', 'metriccraft' ),
			__( 'Dashboard', 'metriccraft' ),
			'manage_options',
			'metriccraft',
			array( $this->dashboard, 'render' )
		);

		do_action( 'metriccraft_register_submenus' );

		add_submenu_page(
			'metriccraft',
			__( 'MetricCraft Settings', 'metriccraft' ),
			__( 'Settings', 'metriccraft' ),
			'manage_options',
			'metriccraft-settings',
			array( $this->settings, 'render' )
		);
	}

	public function enqueue_assets( string $hook_suffix ): void {
		if ( false === strpos( $hook_suffix, 'metriccraft' ) ) {
			return;
		}

		wp_enqueue_style(
			'metriccraft-admin',
			METRICCRAFT_URL . 'assets/css/admin.css',
			array(),
			METRICCRAFT_VERSION
		);

		if ( 'toplevel_page_metriccraft' === $hook_suffix ) {
			wp_enqueue_script(
				'metriccraft-dashboard',
				METRICCRAFT_URL . 'assets/js/dashboard.js',
				array(),
				METRICCRAFT_VERSION,
				true
			);

			wp_add_inline_script(
				'metriccraft-dashboard',
				'window.metriccraftAdmin = ' . wp_json_encode(
					array(
						'statsUrl' => esc_url_raw( rest_url( 'metriccraft/v1/stats' ) ),
						'nonce'    => wp_create_nonce( 'wp_rest' ),
						'siteName' => get_bloginfo( 'name' ),
						'isPro'    => metriccraft()->is_pro(),
					)
				) . ';',
				'before'
			);
		}
	}

	/**
	 * Shared branded header bar for all MetricCraft admin screens.
	 */
	public static function render_header( string $title, string $subtitle = '' ): void {
		$is_pro = metriccraft()->is_pro();
		?>
		<div class="mcft-header">
			<div class="mcft-header-brand">
				<span class="mcft-logo-dot" aria-hidden="true"></span>
				<div>
					<h1>
						<?php echo esc_html( $title ); ?>
						<?php if ( $is_pro ) : ?>
							<span class="mcft-pill mcft-pill--pro"><?php esc_html_e( 'PRO', 'metriccraft' ); ?></span>
						<?php else : ?>
							<span class="mcft-pill mcft-pill--free"><?php esc_html_e( 'CORE', 'metriccraft' ); ?></span>
						<?php endif; ?>
					</h1>
					<?php if ( '' !== $subtitle ) : ?>
						<p class="mcft-subtitle"><?php echo esc_html( $subtitle ); ?></p>
					<?php endif; ?>
				</div>
			</div>
			<div class="mcft-header-actions">
				<?php do_action( 'metriccraft_header_actions' ); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=metriccraft-settings' ) ); ?>" class="button">
					<?php esc_html_e( 'Settings', 'metriccraft' ); ?>
				</a>
			</div>
		</div>
		<?php
	}
}
