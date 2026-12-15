<?php
/**
 * Removes the plugin's own tables, options and role from THIS site only.
 * Films, events and menu items are ordinary posts and are left in place.
 * Define EMPIRE_KEEP_DATA as true to keep everything.
 *
 * @package Empire
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( defined( 'EMPIRE_KEEP_DATA' ) && EMPIRE_KEEP_DATA ) {
	return;
}

global $wpdb;
foreach ( array( 'showtimes', 'audit', 'subscribers', 'customers', 'orders', 'order_items', 'push_subs', 'booking_requests' ) as $t ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'empire_' . $t ); // phpcs:ignore
}
foreach ( array( 'empire_settings', 'empire_db_version', 'empire_version', 'empire_flush_rewrites', 'empire_vapid', 'empire_menu_seeded', 'empire_cree_labels' ) as $o ) {
	delete_option( $o );
}
foreach ( array( 'empire_hourly', 'empire_every_minute' ) as $hook ) {
	wp_clear_scheduled_hook( $hook );
}
remove_role( 'empire_manager' );
foreach ( array( 'administrator' ) as $role_name ) {
	$role = get_role( $role_name );
	if ( $role ) {
		foreach ( array( 'empire_manage', 'empire_manage_orders', 'empire_manage_settings' ) as $cap ) {
			$role->remove_cap( $cap );
		}
	}
}
