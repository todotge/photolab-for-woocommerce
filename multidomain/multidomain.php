<?php
/**
 * Plugin Name:       Photolab Multidomain
 * Description:       Pannello di comando remoto per gestire uno o più siti satellite Photolab da un unico master, via REST + Application Password.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Photolab Team
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       photolab-multidomain
 *
 * @package PhotolabMultidomain
 */

namespace PhotolabMultidomain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants.
define( 'PHOTOLAB_MULTIDOMAIN_VERSION', '1.0.0' );
define( 'PHOTOLAB_MULTIDOMAIN_PLUGIN_FILE', __FILE__ );
define( 'PHOTOLAB_MULTIDOMAIN_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PHOTOLAB_MULTIDOMAIN_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'PHOTOLAB_MULTIDOMAIN_MIN_PHP', '8.1' );
define( 'PHOTOLAB_MULTIDOMAIN_MIN_WP', '6.5' );

// Autoload classes.
require_once PHOTOLAB_MULTIDOMAIN_PLUGIN_DIR . 'includes/class-activator.php';
require_once PHOTOLAB_MULTIDOMAIN_PLUGIN_DIR . 'includes/class-admin.php';
require_once PHOTOLAB_MULTIDOMAIN_PLUGIN_DIR . 'includes/class-satellite-repository.php';
require_once PHOTOLAB_MULTIDOMAIN_PLUGIN_DIR . 'includes/class-satellite-client.php';
require_once PHOTOLAB_MULTIDOMAIN_PLUGIN_DIR . 'includes/rest/class-command-controller.php';

// Activation hook — no deactivation cleanup needed (single WP option, no cron, no DB schema).
register_activation_hook( __FILE__, array( 'PhotolabMultidomain\Activator', 'activate' ) );

/**
 * Bootstrap the plugin after all plugins are loaded.
 *
 * @since 1.0.0
 * @return void
 */
function photolab_multidomain_plugins_loaded(): void {
	$admin = new Admin();
	$admin->init();

	add_action( 'rest_api_init', __NAMESPACE__ . '\\photolab_multidomain_register_rest_routes' );
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\\photolab_multidomain_plugins_loaded' );

/**
 * Register REST routes.
 *
 * @since 1.0.0
 * @return void
 */
function photolab_multidomain_register_rest_routes(): void {
	$command_controller = new Command_Controller();
	$command_controller->register_routes();
}
