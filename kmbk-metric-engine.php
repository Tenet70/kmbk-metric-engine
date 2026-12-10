<?php
/**
 * Plugin Name:       KMBK Metric Engine
 * Plugin URI:        https://github.com/Tenet70/kmbk-metric-engine
 * Description:       Privacy-first, cookieless self-hosted WordPress analytics with site-timezone charts, annotations, Exit Pages, AI Search channel, UTM Builder, mailto/tel & zero-code form tracking, SPA support, view/popular-post shortcodes, role permissions, storage diagnostics, and extensible Pro modules.
 * Version:           1.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            KMBK Metric Engine
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kmbk-metric-engine
 *
 * @package KMBKMetricEngine
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KMBK_METRIC_ENGINE_VERSION', '1.1.0' );
define( 'KMBK_METRIC_ENGINE_DB_VERSION', '1.1.0' );
define( 'KMBK_METRIC_ENGINE_FILE', __FILE__ );
define( 'KMBK_METRIC_ENGINE_PATH', plugin_dir_path( __FILE__ ) );
define( 'KMBK_METRIC_ENGINE_URL', plugin_dir_url( __FILE__ ) );
define( 'KMBK_METRIC_ENGINE_BASENAME', plugin_basename( __FILE__ ) );

require_once KMBK_METRIC_ENGINE_PATH . 'src/Autoloader.php';

\KMBKMetricEngine\Autoloader::register();

register_activation_hook( __FILE__, array( \KMBKMetricEngine\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \KMBKMetricEngine\Activator::class, 'deactivate' ) );

/**
 * Return the singleton KMBK Metric Engine instance.
 */
function kmbk_metric_engine(): \KMBKMetricEngine\Plugin {
	return \KMBKMetricEngine\Plugin::instance();
}

add_action(
	'plugins_loaded',
	static function (): void {
		kmbk_metric_engine()->boot();
	}
);
