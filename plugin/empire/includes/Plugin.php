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
		I18n::register();
		Admin\Admin::register();
	}
}
