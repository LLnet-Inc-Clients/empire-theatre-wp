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
		Menu\MenuVersion::register();
		Menu\MenuPdf::register();
		Events::register();
		Uploads::register();
		Orders\Rest::register();
		Orders\Desk::register();
		Abilities\Registry::register();
		Blocks\Blocks::register();
		Seo\Head::register();
		Seo\Feeds::register();
		Redirects::register();

		// Photos are the heaviest part of a page. The sizes WordPress generates
		// from a JPEG are WebP (about 30% smaller), at quality 70 (not 82), to
		// keep the home page under 500 KB on phones. The original upload stays
		// JPEG; sharing previews use it (see Seo\Head). Where the server can't
		// write WebP, WordPress keeps making JPEGs.
		add_filter(
			'image_editor_output_format',
			static function ( $formats ) {
				$formats['image/jpeg'] = 'image/webp';
				return $formats;
			}
		);
		add_filter( 'wp_editor_set_quality', static fn( $q, $mime = '' ) => in_array( $mime, array( 'image/jpeg', 'image/webp' ), true ) ? 70 : $q, 10, 2 );
		I18n::register();
		ImageAlt::register();
		Admin\Admin::register();
	}
}
