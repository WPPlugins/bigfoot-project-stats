<?php
/**
 * Plugin Name: Bigfoot Project Stats
 * Description: Display public WordPress.org plugin and theme statistics as cards, tiles or inline text.
 * Version: 0.7.0
 * Author: Horst Thieme
 * Author URI: https://e-thieme.de/en/coding-en/
 * Plugin URI: https://gitlab.com/bigfoot-open-source/project-stats
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: bigfoot-project-stats
 *
 * @package BigfootProjectStats
 */
namespace Bigfoot\ProjectStats;

defined( 'ABSPATH' ) || exit;

define( 'IBFBPS_VERSION', '0.7.0' );
define( 'IBFBPS_DIR', plugin_dir_path( __FILE__ ) );
define( 'IBFBPS_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class ) {
		$prefix = __NAMESPACE__ . '\\';
		if ( strpos( $class, $prefix ) !== 0 ) {
			return;
		}
		$name = substr( $class, strlen( $prefix ) );
		if ( in_array( $name, array( 'Provider', 'Cache', 'Renderer', 'Plugin', 'Settings' ), true ) ) {
			require_once IBFBPS_DIR . 'src/' . $name . '.php';
		}
	}
);
add_action( 'init', array( Plugin::class, 'register' ) );
Settings::boot();
register_deactivation_hook( __FILE__, array( Cache::class, 'cleanup' ) );
