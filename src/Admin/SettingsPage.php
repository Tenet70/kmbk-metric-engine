<?php
/**
 * KMBK Metric Engine Tabbed Settings & Storage Diagnostics Page.
 *
 * @package KMBKMetricEngine\Admin
 */

declare(strict_types=1);

namespace KMBKMetricEngine\Admin;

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
		<?php
	}
}
