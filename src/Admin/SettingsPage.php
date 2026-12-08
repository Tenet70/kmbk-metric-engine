<?php
/**
 * MetricCraft Tabbed Settings Page.
 *
 * @package MetricCraft\Admin
 */

declare(strict_types=1);

namespace MetricCraft\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SettingsPage {

	public function handle_actions(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( empty( $_POST['mcft_settings_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mcft_settings_nonce'] ) ), 'mcft_save_settings' ) ) {
			return;
		}

		$existing = metriccraft()->get_settings();

		$raw_roles      = isset( $_POST['excluded_roles'] ) && is_array( $_POST['excluded_roles'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['excluded_roles'] ) ) : array();
		$excluded_paths = isset( $_POST['excluded_paths'] ) ? sanitize_textarea_field( wp_unslash( $_POST['excluded_paths'] ) ) : '';
		$retention_days = isset( $_POST['retention_days'] ) ? absint( $_POST['retention_days'] ) : 365;

		$updated = array_merge(
			$existing,
			array(
				'tracking_enabled'         => ! empty( $_POST['tracking_enabled'] ) ? 1 : 0,
				'respect_dnt'              => ! empty( $_POST['respect_dnt'] ) ? 1 : 0,
				'track_outbound'           => ! empty( $_POST['track_outbound'] ) ? 1 : 0,
				'track_downloads'          => ! empty( $_POST['track_downloads'] ) ? 1 : 0,
				'track_404'                => ! empty( $_POST['track_404'] ) ? 1 : 0,
				'track_search'             => ! empty( $_POST['track_search'] ) ? 1 : 0,
				'track_scroll_engagement'  => ! empty( $_POST['track_scroll_engagement'] ) ? 1 : 0,
				'excluded_roles'           => array_values( array_filter( $raw_roles ) ),
				'excluded_paths'           => $excluded_paths,
				'retention_days'           => $retention_days,
				'show_posts_column'        => ! empty( $_POST['show_posts_column'] ) ? 1 : 0,
				'show_dashboard_widget'    => ! empty( $_POST['show_dashboard_widget'] ) ? 1 : 0,
				'delete_data_on_uninstall' => ! empty( $_POST['delete_data_on_uninstall'] ) ? 1 : 0,
			)
		);

		update_option( 'metriccraft_settings', $updated );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'     => 'metriccraft-settings',
					'tab'      => 'general',
					'mcft_msg' => 'saved',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public function render(): void {
		$s    = metriccraft()->get_settings();
		$tabs = array(
			'general' => __( 'Privacy & Tracking', 'metriccraft' ),
		);

		/**
		 * Allow MetricCraft Pro to register additional settings tabs (Reports, Sharing, License).
		 *
		 * @param array<string, string> $tabs Tab slug => label.
		 */
		$tabs = (array) apply_filters( 'metriccraft_settings_tabs', $tabs );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only settings tab switcher.
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
		if ( ! array_key_exists( $active_tab, $tabs ) ) {
			$active_tab = 'general';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flash notice.
		$msg = isset( $_GET['mcft_msg'] ) ? sanitize_key( wp_unslash( $_GET['mcft_msg'] ) ) : '';
		?>
		<div class="wrap mcft-wrap">
			<?php
			AdminMenu::render_header(
				__( 'MetricCraft Settings', 'metriccraft' ),
				__( 'Configure cookieless privacy rules, automatic event tracking, and data retention.', 'metriccraft' )
			);
			?>

			<?php if ( 'saved' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'metriccraft' ); ?></p></div>
			<?php endif; ?>

			<?php if ( count( $tabs ) > 1 ) : ?>
				<nav class="mcft-tabs">
					<?php foreach ( $tabs as $slug => $label ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=metriccraft-settings&tab=' . $slug ) ); ?>" class="mcft-tab <?php echo $active_tab === $slug ? 'is-active' : ''; ?>">
							<?php echo esc_html( $label ); ?>
						</a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>

			<?php if ( 'general' === $active_tab ) : ?>
				<?php $this->render_general_tab( $s ); ?>
			<?php else : ?>
				<div class="mcft-card">
					<?php
					/**
					 * Render custom settings tab content registered by MetricCraft Pro or extensions.
					 *
					 * @param array<string, mixed> $s Current settings.
					 */
					do_action( 'metriccraft_render_settings_tab_' . $active_tab, $s );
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
		?>
		<form method="post" class="mcft-card">
			<?php wp_nonce_field( 'mcft_save_settings', 'mcft_settings_nonce' ); ?>

			<h2><?php esc_html_e( 'Cookieless Privacy & Tracking', 'metriccraft' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'MetricCraft never sets tracking cookies and never stores raw IP addresses. Unique visitors are counted via a daily-rotating cryptographic salt that automatically resets at UTC midnight.', 'metriccraft' ); ?>
			</p>

			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Enable Tracking', 'metriccraft' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="tracking_enabled" value="1" <?php checked( ! empty( $s['tracking_enabled'] ) ); ?> />
							<?php esc_html_e( 'Collect cookieless analytics on frontend pages', 'metriccraft' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Respect Browser Opt-Out', 'metriccraft' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="respect_dnt" value="1" <?php checked( ! empty( $s['respect_dnt'] ) ); ?> />
							<?php esc_html_e( 'Honor Do Not Track (DNT) and Global Privacy Control (Sec-GPC) headers', 'metriccraft' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Automatic Behavioral Signals', 'metriccraft' ); ?></th>
					<td>
						<fieldset>
							<label style="display:block;margin-bottom:6px;">
								<input type="checkbox" name="track_scroll_engagement" value="1" <?php checked( ! empty( $s['track_scroll_engagement'] ) ); ?> />
								<?php esc_html_e( 'Active visible engagement time & max scroll depth %', 'metriccraft' ); ?>
							</label>
							<label style="display:block;margin-bottom:6px;">
								<input type="checkbox" name="track_outbound" value="1" <?php checked( ! empty( $s['track_outbound'] ) ); ?> />
								<?php esc_html_e( 'Outbound external link clicks', 'metriccraft' ); ?>
							</label>
							<label style="display:block;margin-bottom:6px;">
								<input type="checkbox" name="track_downloads" value="1" <?php checked( ! empty( $s['track_downloads'] ) ); ?> />
								<?php esc_html_e( 'File download clicks (.pdf, .zip, .csv, .docx, .mp4, etc.)', 'metriccraft' ); ?>
							</label>
							<label style="display:block;margin-bottom:6px;">
								<input type="checkbox" name="track_404" value="1" <?php checked( ! empty( $s['track_404'] ) ); ?> />
								<?php esc_html_e( '404 Not Found error pages', 'metriccraft' ); ?>
							</label>
							<label style="display:block;">
								<input type="checkbox" name="track_search" value="1" <?php checked( ! empty( $s['track_search'] ) ); ?> />
								<?php esc_html_e( 'Internal site search queries', 'metriccraft' ); ?>
							</label>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Exclude Logged-In Roles', 'metriccraft' ); ?></th>
					<td>
						<div class="mcft-role-grid">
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
					<th><label for="mcft_excluded_paths"><?php esc_html_e( 'Excluded URL Prefixes', 'metriccraft' ); ?></label></th>
					<td>
						<textarea id="mcft_excluded_paths" name="excluded_paths" rows="4" class="large-text code" placeholder="/checkout&#10;/my-account"><?php echo esc_textarea( (string) ( $s['excluded_paths'] ?? '' ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One path prefix per line (e.g. /staging or /private-preview).', 'metriccraft' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><label for="mcft_retention"><?php esc_html_e( 'Raw Hit Retention (Days)', 'metriccraft' ); ?></label></th>
					<td>
						<input type="number" id="mcft_retention" name="retention_days" min="0" max="3650" value="<?php echo esc_attr( (string) ( $s['retention_days'] ?? 365 ) ); ?>" class="small-text" />
						<p class="description"><?php esc_html_e( 'Automatically prune raw hit rows older than this many days (0 = keep forever). Compact daily summaries are preserved.', 'metriccraft' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Admin Integrations', 'metriccraft' ); ?></th>
					<td>
						<label style="display:block;margin-bottom:6px;">
							<input type="checkbox" name="show_dashboard_widget" value="1" <?php checked( ! empty( $s['show_dashboard_widget'] ) ); ?> />
							<?php esc_html_e( 'Show 7-day summary widget on the WordPress Admin Dashboard', 'metriccraft' ); ?>
						</label>
						<label style="display:block;">
							<input type="checkbox" name="show_posts_column" value="1" <?php checked( ! empty( $s['show_posts_column'] ) ); ?> />
							<?php esc_html_e( 'Show 30-day Views column in Posts & Pages list tables', 'metriccraft' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Uninstall Cleanup', 'metriccraft' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="delete_data_on_uninstall" value="1" <?php checked( ! empty( $s['delete_data_on_uninstall'] ) ); ?> />
							<?php esc_html_e( 'Delete all MetricCraft tables and settings when uninstalled', 'metriccraft' ); ?>
						</label>
					</td>
				</tr>
			</table>

			<?php submit_button( __( 'Save Settings', 'metriccraft' ) ); ?>
		</form>
		<?php
	}
}
