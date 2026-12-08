<?php
/**
 * Plugin Name:       MetricCraft
 * Plugin URI:        https://github.com/Tenet70/metriccraft
 * Description:       Privacy-first, cookieless self-hosted analytics with interactive charts, active engagement time, scroll depth, UTM campaigns, outbound/download tracking, and extensible Pro modules.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            MetricCraft
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       metriccraft
 *
 * @package MetricCraft
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'METRICCRAFT_VERSION', '1.0.0' );
define( 'METRICCRAFT_DB_VERSION', '1.0.0' );
define( 'METRICCRAFT_FILE', __FILE__ );
define( 'METRICCRAFT_PATH', plugin_dir_path( __FILE__ ) );
define( 'METRICCRAFT_URL', plugin_dir_url( __FILE__ ) );
define( 'METRICCRAFT_BASENAME', plugin_basename( __FILE__ ) );

require_once METRICCRAFT_PATH . 'src/Autoloader.php';

\MetricCraft\Autoloader::register();

register_activation_hook( __FILE__, array( \MetricCraft\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \MetricCraft\Activator::class, 'deactivate' ) );

/**
 * Return the singleton MetricCraft instance.
 */
function metriccraft(): \MetricCraft\Plugin {
	return \MetricCraft\Plugin::instance();
}

add_action(
	'plugins_loaded',
	static function (): void {
		metriccraft()->boot();
	}
);
