<?php
/**
 * Plugin Name:       Empire Theatre
 * Plugin URI:        https://github.com/LLnet-Inc-Clients/empire-theatre-wp
 * Description:       Films and showtimes, menu, online ordering, site info and AI abilities for Empire Theatre Cochrane.
 * Version:           0.1.10
 * Requires at least: 7.0
 * Requires PHP:      8.1
 * Author:            LLnet (Lake Land Networks)
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       empire
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'EMPIRE_VERSION', '0.1.10' );
define( 'EMPIRE_DB_VERSION', 1 );
define( 'EMPIRE_FILE', __FILE__ );
define( 'EMPIRE_DIR', plugin_dir_path( __FILE__ ) );
define( 'EMPIRE_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( string $class ): void {
		if ( ! str_starts_with( $class, 'Empire\\' ) ) {
			return;
		}
		$path = EMPIRE_DIR . 'includes/' . str_replace( '\\', '/', substr( $class, 7 ) ) . '.php';
		if ( is_readable( $path ) ) {
			require $path;
		}
	}
);

register_activation_hook( __FILE__, array( 'Empire\\Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Empire\\Install', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Empire\\Plugin', 'boot' ) );
