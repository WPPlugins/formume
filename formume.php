<?php
/**
 * Plugin Name:       Formume
 * Plugin URI:        https://formume.com/form-builder-features/
 * Description:       Forms people finish: a visual form builder with Auto-order, smart rules, an entries inbox and insights that show where visitors stop.
 * Version:           1.0.2
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            Formume
 * Author URI:        https://formume.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       formume
 *
 * @package Formume
 */

defined( 'ABSPATH' ) || exit;

define( 'FORMUME_VERSION', '1.0.2' );
define( 'FORMUME_FILE', __FILE__ );
define( 'FORMUME_DIR', plugin_dir_path( __FILE__ ) );
define( 'FORMUME_URL', plugin_dir_url( __FILE__ ) );

require_once FORMUME_DIR . 'includes/autoload.php';

register_activation_hook( __FILE__, array( 'Formume\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Formume\Installer', 'deactivate' ) );
add_action( 'plugins_loaded', array( 'Formume\Plugin', 'boot' ) );
