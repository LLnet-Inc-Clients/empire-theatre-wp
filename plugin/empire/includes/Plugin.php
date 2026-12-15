<?php
/**
 * Wires the plugin together.
 *
 * @package Empire
 */

namespace Empire;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	public static function boot(): void {
		load_plugin_textdomain( 'empire', false, dirname( plugin_basename( EMPIRE_FILE ) ) . '/languages' );

		Install::maybe_upgrade();
		Cron::register();

		Films\FilmType::register();
		Films\Notify::register();
		Menu\MenuType::register();
		Events::register();
		Uploads::register();
		Orders\Rest::register();
		Orders\Desk::register();
		Abilities\Registry::register();
		Blocks\Blocks::register();
		Seo\Head::register();
		Seo\Feeds::register();
		Redirects::register();

		// Photos are the heaviest part of a page. Sizes WordPress generates for
		// JPEGs at quality 70 (not 82) keep the home page under 500 KB on phones.
		add_filter( 'wp_editor_set_quality', static fn( $q, $mime = '' ) => 'image/jpeg' === $mime ? 70 : $q, 10, 2 );
		I18n::register();
		Admin\Admin::register();
	}
}
