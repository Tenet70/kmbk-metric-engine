<?php
/**
 * KMBK Metric Engine Tabbed Settings & Storage Diagnostics Page.
 *
 * @package KMBKMetricEngine\Admin
 */

declare(strict_types=1);

namespace KMBKMetricEngine\Admin;

use KMBKMetricEngine\Geo\GeoIpManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SettingsPage {

	public function handle_actions(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Manual Maintenance Rollup action.
		if ( ! empty( $_POST['kmbkmt_maint_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kmbkmt_maint_nonce'] ) ), 'kmbkmt_run_maint' ) ) {
			kmbk_metric_engine()->run_daily_maintenance();
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'       => 'kmbk-metric-engine-settings',
						'tab'        => 'general',
						'kmbkmt_msg' => 'maint_done',
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		// Local GeoIP Database actions (Download / Update, Delete, Auto-Update Toggle, Manual Upload).
		if ( ! empty( $_POST['kmbkmt_geoip_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kmbkmt_geoip_nonce'] ) ), 'kmbkmt_geoip_action' ) ) {
			$action   = isset( $_POST['kmbkmt_geoip_op'] ) ? sanitize_key( wp_unslash( $_POST['kmbkmt_geoip_op'] ) ) : '';
			$msg_code = 'geoip_saved';

			if ( 'save_auto_update' === $action ) {
				$existing                      = kmbk_metric_engine()->get_settings();
				$enabled                       = ! empty( $_POST['geoip_auto_update'] ) ? 1 : 0;
				$existing['geoip_auto_update'] = $enabled;
				update_option( 'kmbk_metric_engine_settings', $existing );
				GeoIpManager::sync_cron_schedule( (bool) $enabled );
				$msg_code = 'geoip_saved';
			} elseif ( 'download_now' === $action ) {
				$res = GeoIpManager::download_dbip_lite();
				if ( is_wp_error( $res ) ) {
					set_transient( 'kmbkmt_geoip_flash_err_' . get_current_user_id(), $res->get_error_message(), 60 );
					$msg_code = 'geoip_error';
				} else {
					$msg_code = 'geoip_downloaded';
				}
			} elseif ( 'delete_db' === $action ) {
				GeoIpManager::delete_database();
				$msg_code = 'geoip_deleted';
			} elseif ( 'upload_mmdb' === $action ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated inside GeoIpManager::install_uploaded_mmdb().
				$file = isset( $_FILES['kmbkmt_mmdb_file'] ) && is_array( $_FILES['kmbkmt_mmdb_file'] ) ? $_FILES['kmbkmt_mmdb_file'] : array();
				$res  = GeoIpManager::install_uploaded_mmdb( $file );
				if ( is_wp_error( $res ) ) {
					set_transient( 'kmbkmt_geoip_flash_err_' . get_current_user_id(), $res->get_error_message(), 60 );
					$msg_code = 'geoip_error';
				} else {
					$msg_code = 'geoip_uploaded';
				}
			}

			wp_safe_redirect(
				add_query_arg(
					array(
						'page'       => 'kmbk-metric-engine-settings',
						'tab'        => 'general',
						'kmbkmt_msg' => $msg_code,
					),
					admin_url( 'admin.php' )
				) . '#kmbkmt-local-geoip'
			);
			exit;
		}

		if ( empty( $_POST['kmbkmt_settings_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kmbkmt_settings_nonce'] ) ), 'kmbkmt_save_settings' ) ) {
			return;
		}

		$existing = kmbk_metric_engine()->get_settings();

		$raw_roles      = isset( $_POST['excluded_roles'] ) && is_array( $_POST['excluded_roles'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['excluded_roles'] ) ) : array();
		$viewer_roles   = isset( $_POST['viewer_roles'] ) && is_array( $_POST['viewer_roles'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['viewer_roles'] ) ) : array();
		$excluded_paths = isset( $_POST['excluded_paths'] ) ? sanitize_textarea_field( wp_unslash( $_POST['excluded_paths'] ) ) : '';
		$excluded_ips   = isset( $_POST['excluded_ips'] ) ? sanitize_textarea_field( wp_unslash( $_POST['excluded_ips'] ) ) : '';
		$retention_days = isset( $_POST['retention_days'] ) ? absint( $_POST['retention_days'] ) : 365;

		$updated = array_merge(
			$existing,
			array(
				'tracking_enabled'         => ! empty( $_POST['tracking_enabled'] ) ? 1 : 0,
				'respect_dnt'              => ! empty( $_POST['respect_dnt'] ) ? 1 : 0,
				'track_outbound'           => ! empty( $_POST['track_outbound'] ) ? 1 : 0,
				'track_downloads'          => ! empty( $_POST['track_downloads'] ) ? 1 : 0,
				'track_contacts'           => ! empty( $_POST['track_contacts'] ) ? 1 : 0,
				'track_forms'              => ! empty( $_POST['track_forms'] ) ? 1 : 0,
				'track_spa'                => ! empty( $_POST['track_spa'] ) ? 1 : 0,
				'track_404'                => ! empty( $_POST['track_404'] ) ? 1 : 0,
				'track_search'             => ! empty( $_POST['track_search'] ) ? 1 : 0,
				'track_scroll_engagement'  => ! empty( $_POST['track_scroll_engagement'] ) ? 1 : 0,
				'excluded_roles'           => array_values( array_filter( $raw_roles ) ),
				'viewer_roles'             => array_values( array_filter( $viewer_roles ) ),
				'excluded_paths'           => $excluded_paths,
				'excluded_ips'             => $excluded_ips,
				'retention_days'           => $retention_days,
				'show_posts_column'        => ! empty( $_POST['show_posts_column'] ) ? 1 : 0,
				'show_dashboard_widget'    => ! empty( $_POST['show_dashboard_widget'] ) ? 1 : 0,
				'delete_data_on_uninstall' => ! empty( $_POST['delete_data_on_uninstall'] ) ? 1 : 0,
			)
		);

		update_option( 'kmbk_metric_engine_settings', $updated );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'       => 'kmbk-metric-engine-settings',
					'tab'        => 'general',
					'kmbkmt_msg' => 'saved',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public function render(): void {
		$s    = kmbk_metric_engine()->get_settings();
		$tabs = array(
			'general' => __( 'Privacy & Tracking', 'kmbk-metric-engine' ),
		);

		/**
		 * Allow KMBK Metric Engine Pro to register additional settings tabs (Reports, Alerts, License).
		 *
		 * @param array<string, string> $tabs Tab slug => label.
		 */
		$tabs = (array) apply_filters( 'kmbk_metric_engine_settings_tabs', $tabs );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only settings tab switcher.
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
		if ( ! array_key_exists( $active_tab, $tabs ) ) {
			$active_tab = 'general';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flash notice.
		$msg = isset( $_GET['kmbkmt_msg'] ) ? sanitize_key( wp_unslash( $_GET['kmbkmt_msg'] ) ) : '';
		?>
		<div class="wrap kmbkmt-wrap">
			<?php
			AdminMenu::render_header(
				__( 'KMBK Metric Engine Settings', 'kmbk-metric-engine' ),
				__( 'Configure cookieless privacy rules, automatic behavioral tracking, permissions, and storage diagnostics.', 'kmbk-metric-engine' )
			);
			?>

			<?php if ( 'saved' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'kmbk-metric-engine' ); ?></p></div>
			<?php elseif ( 'maint_done' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Daily summary rollup & retention cleanup completed.', 'kmbk-metric-engine' ); ?></p></div>
			<?php elseif ( 'geoip_saved' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Local GeoIP auto-update preference saved.', 'kmbk-metric-engine' ); ?></p></div>
			<?php elseif ( 'geoip_downloaded' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'DB-IP Country Lite database downloaded and verified.', 'kmbk-metric-engine' ); ?></p></div>
			<?php elseif ( 'geoip_deleted' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Local GeoIP database deleted.', 'kmbk-metric-engine' ); ?></p></div>
			<?php elseif ( 'geoip_uploaded' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Custom .mmdb database uploaded and verified.', 'kmbk-metric-engine' ); ?></p></div>
			<?php elseif ( 'geoip_error' === $msg ) : ?>
				<?php
				$geoip_err = (string) get_transient( 'kmbkmt_geoip_flash_err_' . get_current_user_id() );
				delete_transient( 'kmbkmt_geoip_flash_err_' . get_current_user_id() );
				?>
				<div class="notice notice-error is-dismissible"><p><?php echo esc_html( '' !== $geoip_err ? $geoip_err : __( 'Local GeoIP operation failed.', 'kmbk-metric-engine' ) ); ?></p></div>
			<?php endif; ?>

			<?php if ( count( $tabs ) > 1 ) : ?>
				<nav class="kmbkmt-tabs">
					<?php foreach ( $tabs as $slug => $label ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=kmbk-metric-engine-settings&tab=' . $slug ) ); ?>" class="kmbkmt-tab <?php echo $active_tab === $slug ? 'is-active' : ''; ?>">
							<?php echo esc_html( $label ); ?>
						</a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>

			<?php if ( 'general' === $active_tab ) : ?>
				<?php $this->render_general_tab( $s ); ?>
			<?php else : ?>
				<div class="kmbkmt-card">
					<?php
					/**
					 * Render custom settings tab content registered by KMBK Metric Engine Pro or extensions.
					 *
					 * @param array<string, mixed> $s Current settings.
					 */
					do_action( 'kmbk_metric_engine_render_settings_tab_' . $active_tab, $s );
					?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * @param array<string, mixed> $s Settings array.
	 */
	private function render_general_tab( array $s ): void {
		$wp_roles       = wp_roles()->get_names();
		$excluded_roles = is_array( $s['excluded_roles'] ?? null ) ? $s['excluded_roles'] : array();
		$viewer_roles   = is_array( $s['viewer_roles'] ?? null ) ? $s['viewer_roles'] : array();
		$storage        = kmbk_metric_engine()->analytics->get_storage_stats();
		$detected_ip    = kmbk_metric_engine()->privacy->get_request_ip();
		?>
		<form method="post" class="kmbkmt-card">
			<?php wp_nonce_field( 'kmbkmt_save_settings', 'kmbkmt_settings_nonce' ); ?>

			<h2><?php esc_html_e( 'Cookieless Privacy & Tracking', 'kmbk-metric-engine' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'KMBK Metric Engine never sets tracking cookies and never stores raw IP addresses. Unique visitors are counted via a daily-rotating cryptographic salt that automatically resets at UTC midnight.', 'kmbk-metric-engine' ); ?>
			</p>

			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Enable Tracking', 'kmbk-metric-engine' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="tracking_enabled" value="1" <?php checked( ! empty( $s['tracking_enabled'] ) ); ?> />
							<?php esc_html_e( 'Collect cookieless analytics on frontend pages', 'kmbk-metric-engine' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Respect Browser Opt-Out', 'kmbk-metric-engine' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="respect_dnt" value="1" <?php checked( ! empty( $s['respect_dnt'] ) ); ?> />
							<?php esc_html_e( 'Honor Do Not Track (DNT) and Global Privacy Control (Sec-GPC) headers', 'kmbk-metric-engine' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Automatic Behavioral Signals', 'kmbk-metric-engine' ); ?></th>
					<td>
						<fieldset>
							<label style="display:block;margin-bottom:6px;">
								<input type="checkbox" name="track_scroll_engagement" value="1" <?php checked( ! empty( $s['track_scroll_engagement'] ) ); ?> />
								<?php esc_html_e( 'Active visible engagement time & max scroll depth %', 'kmbk-metric-engine' ); ?>
							</label>
							<label style="display:block;margin-bottom:6px;">
								<input type="checkbox" name="track_outbound" value="1" <?php checked( ! empty( $s['track_outbound'] ) ); ?> />
								<?php esc_html_e( 'Outbound external link clicks', 'kmbk-metric-engine' ); ?>
							</label>
							<label style="display:block;margin-bottom:6px;">
								<input type="checkbox" name="track_downloads" value="1" <?php checked( ! empty( $s['track_downloads'] ) ); ?> />
								<?php esc_html_e( 'File download clicks (.pdf, .zip, .csv, .docx, .mp4, etc.)', 'kmbk-metric-engine' ); ?>
							</label>
							<label style="display:block;margin-bottom:6px;">
								<input type="checkbox" name="track_contacts" value="1" <?php checked( ! empty( $s['track_contacts'] ) ); ?> />
								<?php esc_html_e( 'Email (mailto:) & Phone (tel:) contact link clicks', 'kmbk-metric-engine' ); ?>
							</label>
							<label style="display:block;margin-bottom:6px;">
								<input type="checkbox" name="track_forms" value="1" <?php checked( ! empty( $s['track_forms'] ) ); ?> />
								<?php esc_html_e( 'Zero-code form submissions (native HTML, CF7, WPForms, Gravity, Fluent, KMBK Page Engine)', 'kmbk-metric-engine' ); ?>
							</label>
							<label style="display:block;margin-bottom:6px;">
								<input type="checkbox" name="track_spa" value="1" <?php checked( ! empty( $s['track_spa'] ) ); ?> />
								<?php esc_html_e( 'SPA / AJAX History API navigation (pushState / popstate)', 'kmbk-metric-engine' ); ?>
							</label>
							<label style="display:block;margin-bottom:6px;">
								<input type="checkbox" name="track_404" value="1" <?php checked( ! empty( $s['track_404'] ) ); ?> />
								<?php esc_html_e( '404 Not Found error pages', 'kmbk-metric-engine' ); ?>
							</label>
							<label style="display:block;">
								<input type="checkbox" name="track_search" value="1" <?php checked( ! empty( $s['track_search'] ) ); ?> />
								<?php esc_html_e( 'Internal site search queries', 'kmbk-metric-engine' ); ?>
							</label>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Exclude Logged-In Roles', 'kmbk-metric-engine' ); ?></th>
					<td>
						<div class="kmbkmt-role-grid">
							<?php foreach ( $wp_roles as $role_key => $role_label ) : ?>
								<label>
									<input type="checkbox" name="excluded_roles[]" value="<?php echo esc_attr( $role_key ); ?>" <?php checked( in_array( $role_key, $excluded_roles, true ) ); ?> />
									<?php echo esc_html( translate_user_role( $role_label ) ); ?>
								</label>
							<?php endforeach; ?>
						</div>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Dashboard Viewer Roles', 'kmbk-metric-engine' ); ?></th>
					<td>
						<div class="kmbkmt-role-grid">
							<?php foreach ( $wp_roles as $role_key => $role_label ) : ?>
								<?php if ( 'administrator' === $role_key ) : ?>
									<?php continue; ?>
								<?php endif; ?>
								<label>
									<input type="checkbox" name="viewer_roles[]" value="<?php echo esc_attr( $role_key ); ?>" <?php checked( in_array( $role_key, $viewer_roles, true ) ); ?> />
									<?php echo esc_html( translate_user_role( $role_label ) ); ?>
								</label>
							<?php endforeach; ?>
						</div>
						<p class="description"><?php esc_html_e( 'Administrators always have full access. Grant additional roles read-only access to the Analytics Dashboard.', 'kmbk-metric-engine' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="kmbkmt_excluded_paths"><?php esc_html_e( 'Excluded URL Prefixes', 'kmbk-metric-engine' ); ?></label></th>
					<td>
						<textarea id="kmbkmt_excluded_paths" name="excluded_paths" rows="3" class="large-text code" placeholder="/checkout&#10;/my-account"><?php echo esc_textarea( (string) ( $s['excluded_paths'] ?? '' ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One path prefix per line (e.g. /staging or /private-preview).', 'kmbk-metric-engine' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="kmbkmt_excluded_ips"><?php esc_html_e( 'Excluded IP Addresses / CIDR', 'kmbk-metric-engine' ); ?></label></th>
					<td>
						<textarea id="kmbkmt_excluded_ips" name="excluded_ips" rows="3" class="large-text code" placeholder="203.0.113.10&#10;192.168.1.0/24"><?php echo esc_textarea( (string) ( $s['excluded_ips'] ?? '' ) ); ?></textarea>
						<p class="description">
							<?php
							printf(
								/* translators: %s: current detected IP */
								esc_html__( 'One IPv4/IPv6 address or IPv4 CIDR block per line (evaluated in memory only — never stored with analytics hits). Your current IP: %s', 'kmbk-metric-engine' ),
								'<code>' . esc_html( $detected_ip ?: 'unknown' ) . '</code>'
							);
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th><label for="kmbkmt_retention"><?php esc_html_e( 'Raw Hit Retention (Days)', 'kmbk-metric-engine' ); ?></label></th>
					<td>
						<input type="number" id="kmbkmt_retention" name="retention_days" min="0" max="3650" value="<?php echo esc_attr( (string) ( $s['retention_days'] ?? 365 ) ); ?>" class="small-text" />
						<p class="description"><?php esc_html_e( 'Automatically prune raw hit rows older than this many days (0 = keep forever). Compact daily summaries are preserved.', 'kmbk-metric-engine' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Admin Integrations', 'kmbk-metric-engine' ); ?></th>
					<td>
						<label style="display:block;margin-bottom:6px;">
							<input type="checkbox" name="show_dashboard_widget" value="1" <?php checked( ! empty( $s['show_dashboard_widget'] ) ); ?> />
							<?php esc_html_e( 'Show 7-day summary widget on the WordPress Admin Dashboard', 'kmbk-metric-engine' ); ?>
						</label>
						<label style="display:block;">
							<input type="checkbox" name="show_posts_column" value="1" <?php checked( ! empty( $s['show_posts_column'] ) ); ?> />
							<?php esc_html_e( 'Show 30-day Views column in Posts & Pages list tables', 'kmbk-metric-engine' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Uninstall Cleanup', 'kmbk-metric-engine' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="delete_data_on_uninstall" value="1" <?php checked( ! empty( $s['delete_data_on_uninstall'] ) ); ?> />
							<?php esc_html_e( 'Delete all KMBK Metric Engine tables and settings when uninstalled', 'kmbk-metric-engine' ); ?>
						</label>
					</td>
				</tr>
			</table>

			<?php submit_button( __( 'Save Settings', 'kmbk-metric-engine' ) ); ?>
		</form>

		<div class="kmbkmt-grid-2" style="margin-top:16px;">
			<div class="kmbkmt-card">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Database Storage & Diagnostics', 'kmbk-metric-engine' ); ?></h3>
				<table class="widefat striped kmbkmt-table" style="margin-bottom:12px;">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Table', 'kmbk-metric-engine' ); ?></th>
							<th class="kmbkmt-num"><?php esc_html_e( 'Rows', 'kmbk-metric-engine' ); ?></th>
							<th class="kmbkmt-num"><?php esc_html_e( 'Size (MB)', 'kmbk-metric-engine' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $storage as $tbl_key => $info ) : ?>
							<tr>
								<td><code>kmbkmt_<?php echo esc_html( $tbl_key ); ?></code></td>
								<td class="kmbkmt-num"><?php echo esc_html( number_format_i18n( (int) $info['rows'] ) ); ?></td>
								<td class="kmbkmt-num"><?php echo esc_html( number_format( (float) $info['size_mb'], 2 ) . ' MB' ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description" style="margin-bottom:10px;">
					<?php
					printf(
						/* translators: %s: timezone string */
						esc_html__( 'Site Timezone: %s · Tracking Endpoint: ', 'kmbk-metric-engine' ),
						'<strong>' . esc_html( wp_timezone_string() ) . '</strong>'
					);
					?>
					<code><?php echo esc_html( rest_url( 'kmbk-metric-engine/v1/collect' ) ); ?></code>
				</p>
				<form method="post">
					<?php wp_nonce_field( 'kmbkmt_run_maint', 'kmbkmt_maint_nonce' ); ?>
					<button type="submit" class="button button-secondary"><?php esc_html_e( 'Run Rollup & Retention Cleanup Now', 'kmbk-metric-engine' ); ?></button>
				</form>
			</div>

			<div class="kmbkmt-card">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Frontend Shortcodes & Click Tracking', 'kmbk-metric-engine' ); ?></h3>
				<ul style="list-style:disc;margin-left:18px;font-size:13px;">
					<li style="margin-bottom:8px;">
						<code>[kmbk_metric_engine_views days="0" suffix=" views"]</code><br />
						<span class="kmbkmt-muted"><?php esc_html_e( 'Displays the current post or page view count (set days="30" for 30-day views).', 'kmbk-metric-engine' ); ?></span>
					</li>
					<li style="margin-bottom:8px;">
						<code>[kmbk_metric_engine_popular_posts days="30" limit="5" post_type="post"]</code><br />
						<span class="kmbkmt-muted"><?php esc_html_e( 'Lists your most-viewed posts over the selected timeframe.', 'kmbk-metric-engine' ); ?></span>
					</li>
					<li style="margin-bottom:0;">
						<code>data-kmbk-track="cta_click" data-kmbk-label="Hero Button"</code><br />
						<span class="kmbkmt-muted"><?php esc_html_e( 'Add to any HTML button or link for zero-code custom click tracking.', 'kmbk-metric-engine' ); ?></span>
					</li>
				</ul>
			</div>
		</div>

		<?php $this->render_local_geoip_card( $s ); ?>
		<?php
	}

	/**
	 * Render the Local GeoIP Database (.mmdb) settings & management card.
	 *
	 * @param array<string, mixed> $s Settings array.
	 */
	private function render_local_geoip_card( array $s ): void {
		$geoip       = GeoIpManager::get_status();
		$edge_header = kmbk_metric_engine()->privacy->detect_edge_country_header();
		$auto_on     = ! empty( $s['geoip_auto_update'] );
		$next_cron   = wp_next_scheduled( GeoIpManager::CRON_HOOK );
		?>
		<div id="kmbkmt-local-geoip" class="kmbkmt-card" style="margin-top:16px;">
			<h3 style="margin-top:0;"><?php esc_html_e( 'Local GeoIP Database (.mmdb)', 'kmbk-metric-engine' ); ?></h3>
			<p class="description">
				<?php esc_html_e( 'Resolves visitor countries locally with zero external API calls on tracking hits. Edge headers (Cloudflare / CloudFront / server GeoIP) are always checked first; the local database acts as an automatic fallback.', 'kmbk-metric-engine' ); ?>
			</p>

			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Status', 'kmbk-metric-engine' ); ?></th>
					<td>
						<p style="margin-top:0;">
							<strong><?php esc_html_e( 'Edge Headers:', 'kmbk-metric-engine' ); ?></strong>
							<?php if ( '' !== $edge_header ) : ?>
								<span style="color:#065f46;font-weight:600;">
									<?php
									printf(
										/* translators: %s: HTTP header name */
										esc_html__( 'Detected (%s)', 'kmbk-metric-engine' ),
										esc_html( $edge_header )
									);
									?>
								</span>
							<?php else : ?>
								<span class="kmbkmt-muted"><?php esc_html_e( 'Not detected on this request', 'kmbk-metric-engine' ); ?></span>
							<?php endif; ?>
						</p>
						<p>
							<strong><?php esc_html_e( 'Local Database:', 'kmbk-metric-engine' ); ?></strong>
							<?php if ( $geoip['installed'] ) : ?>
								<span style="color:#065f46;font-weight:600;"><?php esc_html_e( 'Installed', 'kmbk-metric-engine' ); ?></span>
								&middot;
								<code><?php echo esc_html( size_format( (int) $geoip['file_size'] ) ); ?></code>
								<?php if ( '' !== $geoip['last_updated'] ) : ?>
									&middot;
									<?php
									printf(
										/* translators: %s: UTC timestamp */
										esc_html__( 'Updated %s UTC', 'kmbk-metric-engine' ),
										esc_html( $geoip['last_updated'] )
									);
									?>
								<?php endif; ?>
								<?php if ( 'manual' === $geoip['source'] ) : ?>
									&middot; <span class="kmbkmt-muted"><?php esc_html_e( 'Manual Upload', 'kmbk-metric-engine' ); ?></span>
								<?php elseif ( 'db-ip-lite' === $geoip['source'] ) : ?>
									&middot; <span class="kmbkmt-muted"><?php esc_html_e( 'DB-IP Country Lite', 'kmbk-metric-engine' ); ?></span>
								<?php endif; ?>
							<?php else : ?>
								<span style="color:#991b1b;font-weight:600;"><?php esc_html_e( 'Not installed', 'kmbk-metric-engine' ); ?></span>
							<?php endif; ?>
						</p>
						<?php if ( '' !== $geoip['last_error'] ) : ?>
							<p style="color:#991b1b;margin-bottom:0;">
								<strong><?php esc_html_e( 'Last Error:', 'kmbk-metric-engine' ); ?></strong>
								<?php echo esc_html( $geoip['last_error'] ); ?>
							</p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Monthly Auto-Update', 'kmbk-metric-engine' ); ?></th>
					<td>
						<form method="post" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
							<?php wp_nonce_field( 'kmbkmt_geoip_action', 'kmbkmt_geoip_nonce' ); ?>
							<input type="hidden" name="kmbkmt_geoip_op" value="save_auto_update" />
							<label>
								<input type="checkbox" name="geoip_auto_update" value="1" <?php checked( $auto_on ); ?> />
								<?php esc_html_e( 'Enable automatic monthly DB-IP Country Lite updates via WP-Cron (opt-in)', 'kmbk-metric-engine' ); ?>
							</label>
							<button type="submit" class="button button-secondary"><?php esc_html_e( 'Save Preference', 'kmbk-metric-engine' ); ?></button>
						</form>
						<?php if ( $auto_on && $next_cron ) : ?>
							<p class="description">
								<?php
								printf(
									/* translators: %s: next scheduled run time */
									esc_html__( 'Next scheduled check: %s UTC', 'kmbk-metric-engine' ),
									esc_html( gmdate( 'Y-m-d H:i', (int) $next_cron ) )
								);
								?>
							</p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Database Actions', 'kmbk-metric-engine' ); ?></th>
					<td>
						<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
							<form method="post">
								<?php wp_nonce_field( 'kmbkmt_geoip_action', 'kmbkmt_geoip_nonce' ); ?>
								<input type="hidden" name="kmbkmt_geoip_op" value="download_now" />
								<button type="submit" class="button button-primary">
									<?php echo $geoip['installed'] ? esc_html__( 'Update DB-IP Lite Now', 'kmbk-metric-engine' ) : esc_html__( 'Download DB-IP Lite Now', 'kmbk-metric-engine' ); ?>
								</button>
							</form>
							<?php if ( $geoip['installed'] ) : ?>
								<form method="post" onsubmit="return confirm('<?php echo esc_js( __( 'Delete the local country.mmdb database?', 'kmbk-metric-engine' ) ); ?>');">
									<?php wp_nonce_field( 'kmbkmt_geoip_action', 'kmbkmt_geoip_nonce' ); ?>
									<input type="hidden" name="kmbkmt_geoip_op" value="delete_db" />
									<button type="submit" class="button button-secondary"><?php esc_html_e( 'Delete Database', 'kmbk-metric-engine' ); ?></button>
								</form>
							<?php endif; ?>
						</div>
					</td>
				</tr>
				<tr>
					<th><label for="kmbkmt_mmdb_file"><?php esc_html_e( 'Manual .mmdb Upload', 'kmbk-metric-engine' ); ?></label></th>
					<td>
						<form method="post" enctype="multipart/form-data" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
							<?php wp_nonce_field( 'kmbkmt_geoip_action', 'kmbkmt_geoip_nonce' ); ?>
							<input type="hidden" name="kmbkmt_geoip_op" value="upload_mmdb" />
							<input type="file" id="kmbkmt_mmdb_file" name="kmbkmt_mmdb_file" accept=".mmdb" />
							<button type="submit" class="button button-secondary"><?php esc_html_e( 'Upload .mmdb File', 'kmbk-metric-engine' ); ?></button>
						</form>
						<p class="description"><?php esc_html_e( 'Optionally upload your own MaxMind GeoLite2-Country.mmdb or DB-IP .mmdb file. Stored outside the plugin folder with direct HTTP access blocked.', 'kmbk-metric-engine' ); ?></p>
					</td>
				</tr>
			</table>

			<?php if ( $geoip['installed'] && 'db-ip-lite' === $geoip['source'] ) : ?>
				<p class="description" style="margin-top:8px;">
					<a href="https://db-ip.com" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'IP Geolocation by DB-IP', 'kmbk-metric-engine' ); ?></a>
					(<?php esc_html_e( 'CC BY 4.0', 'kmbk-metric-engine' ); ?>)
				</p>
			<?php endif; ?>
		</div>
		<?php
	}
}
