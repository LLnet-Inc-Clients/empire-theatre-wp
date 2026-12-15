<?php
/**
 * Activation, upgrades, tables and roles.
 *
 * @package Empire
 */

namespace Empire;

defined( 'ABSPATH' ) || exit;

final class Install {

	/** Capabilities the plugin adds. */
	public const CAPS = array(
		'empire_manage',          // Films, showtimes, menu, notices, events.
		'empire_manage_orders',   // See and answer orders.
		'empire_manage_settings', // Hours, prices, business info, ordering on/off.
	);

	public const ROLE = 'empire_manager';

	public static function activate(): void {
		self::install();
		update_option( 'empire_flush_rewrites', 1 );
	}

	public static function deactivate(): void {
		Cron::unschedule_all();
		flush_rewrite_rules( false );
	}

	/** Runs on every load; installs or upgrades when the stored schema is older. */
	public static function maybe_upgrade(): void {
		if ( (int) get_option( 'empire_db_version', 0 ) < EMPIRE_DB_VERSION ) {
			self::install();
		}
		if ( get_option( 'empire_version' ) !== EMPIRE_VERSION ) {
			update_option( 'empire_version', EMPIRE_VERSION, false );
			update_option( 'empire_flush_rewrites', 1 );
		}
		if ( get_option( 'empire_flush_rewrites' ) ) {
			delete_option( 'empire_flush_rewrites' );
			add_action( 'init', static fn() => flush_rewrite_rules( false ), 99 );
		}
	}

	public static function install(): void {
		self::create_tables();
		self::add_roles();
		Settings::ensure_defaults();
		update_option( 'empire_db_version', EMPIRE_DB_VERSION, false );
		update_option( 'empire_flush_rewrites', 1 );
	}

	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'empire_' . $name;
	}

	private static function create_tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();

		$sql = array();

		$sql[] = 'CREATE TABLE ' . self::table( 'showtimes' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  film_id bigint(20) unsigned NOT NULL,
  starts_at datetime NOT NULL,
  starts_at_gmt datetime NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'scheduled',
  label varchar(100) NOT NULL DEFAULT '',
  price_group varchar(30) NOT NULL DEFAULT '',
  capacity int(11) DEFAULT NULL,
  seats_sold int(11) NOT NULL DEFAULT 0,
  external_ref varchar(100) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY film_id (film_id),
  KEY starts_at (starts_at)
) $c;";

		$sql[] = 'CREATE TABLE ' . self::table( 'audit' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  source varchar(20) NOT NULL DEFAULT '',
  action varchar(60) NOT NULL DEFAULT '',
  object_type varchar(30) NOT NULL DEFAULT '',
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  summary varchar(255) NOT NULL DEFAULT '',
  data longtext,
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY object (object_type,object_id)
) $c;";

		$sql[] = 'CREATE TABLE ' . self::table( 'subscribers' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  email varchar(190) NOT NULL,
  topic varchar(30) NOT NULL DEFAULT 'film_opening',
  film_id bigint(20) unsigned NOT NULL DEFAULT 0,
  lang varchar(10) NOT NULL DEFAULT 'en',
  token char(32) NOT NULL,
  created_at datetime NOT NULL,
  confirmed_at datetime DEFAULT NULL,
  sent_at datetime DEFAULT NULL,
  unsubscribed_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY token (token),
  KEY email (email),
  KEY film (film_id,topic)
) $c;";

		$sql[] = 'CREATE TABLE ' . self::table( 'customers' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  phone varchar(20) NOT NULL,
  email varchar(190) NOT NULL DEFAULT '',
  name varchar(100) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  verified_at datetime DEFAULT NULL,
  completed_orders int(11) NOT NULL DEFAULT 0,
  no_shows int(11) NOT NULL DEFAULT 0,
  blocked tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY phone (phone)
) $c;";

		$sql[] = 'CREATE TABLE ' . self::table( 'orders' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  public_id char(12) NOT NULL,
  status varchar(30) NOT NULL DEFAULT 'new',
  customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(100) NOT NULL DEFAULT '',
  phone varchar(20) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  lang varchar(10) NOT NULL DEFAULT 'en',
  pickup_at datetime NOT NULL,
  asap tinyint(1) NOT NULL DEFAULT 1,
  dining varchar(10) NOT NULL DEFAULT 'takeout',
  subtotal_cents int(11) NOT NULL DEFAULT 0,
  tax_cents int(11) NOT NULL DEFAULT 0,
  total_cents int(11) NOT NULL DEFAULT 0,
  tax_note varchar(100) NOT NULL DEFAULT '',
  notes text,
  first_time tinyint(1) NOT NULL DEFAULT 0,
  email_token char(32) NOT NULL DEFAULT '',
  email_verified_at datetime DEFAULT NULL,
  phone_confirmed_at datetime DEFAULT NULL,
  ready_at datetime DEFAULT NULL,
  decline_reason varchar(255) NOT NULL DEFAULT '',
  new_at datetime DEFAULT NULL,
  alerts_sent int(11) NOT NULL DEFAULT 0,
  last_alert_at datetime DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  accepted_at datetime DEFAULT NULL,
  closed_at datetime DEFAULT NULL,
  ip_hash char(64) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  UNIQUE KEY public_id (public_id),
  KEY status (status),
  KEY created_at (created_at),
  KEY customer_id (customer_id)
) $c;";

		$sql[] = 'CREATE TABLE ' . self::table( 'order_items' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  order_id bigint(20) unsigned NOT NULL,
  item_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(190) NOT NULL DEFAULT '',
  size varchar(60) NOT NULL DEFAULT '',
  options longtext,
  qty int(11) NOT NULL DEFAULT 1,
  unit_cents int(11) NOT NULL DEFAULT 0,
  line_cents int(11) NOT NULL DEFAULT 0,
  tax_class varchar(20) NOT NULL DEFAULT 'food',
  PRIMARY KEY  (id),
  KEY order_id (order_id)
) $c;";

		$sql[] = 'CREATE TABLE ' . self::table( 'push_subs' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  endpoint text NOT NULL,
  endpoint_hash char(64) NOT NULL,
  label varchar(100) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  last_ok_at datetime DEFAULT NULL,
  failures int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY endpoint_hash (endpoint_hash)
) $c;";

		$sql[] = 'CREATE TABLE ' . self::table( 'booking_requests' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  kind varchar(30) NOT NULL DEFAULT 'party',
  request_date date NOT NULL,
  start_time varchar(5) NOT NULL DEFAULT '',
  guests int(11) NOT NULL DEFAULT 0,
  name varchar(100) NOT NULL DEFAULT '',
  email varchar(190) NOT NULL DEFAULT '',
  phone varchar(20) NOT NULL DEFAULT '',
  notes text,
  status varchar(20) NOT NULL DEFAULT 'new',
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY request_date (request_date),
  KEY status (status)
) $c;";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}
	}

	private static function add_roles(): void {
		if ( ! get_role( self::ROLE ) ) {
			add_role(
				self::ROLE,
				__( 'Empire Manager', 'empire' ),
				array(
					'read'         => true,
					'upload_files' => true,
				)
			);
		}
		foreach ( array( self::ROLE, 'administrator' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( $role ) {
				foreach ( self::CAPS as $cap ) {
					$role->add_cap( $cap );
				}
			}
		}
	}
}
