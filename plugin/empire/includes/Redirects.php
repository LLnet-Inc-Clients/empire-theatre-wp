<?php
/**
 * Permanent redirects from the old site's URLs, for when empirecochrane.ca
 * moves to this site. They act only when WordPress has found nothing (a 404),
 * so a real page with the same slug always wins.
 *
 * @package Empire
 */

namespace Empire;

use Empire\Blocks\View;

defined( 'ABSPATH' ) || exit;

final class Redirects {

	/** Old path (no slashes) => [page key from settings.pages, anchor on that page]. */
	public const MAP = array(
		'now-playing'   => array( 'movies', '' ),
		'our-theater'   => array( 'movies', 'coming-soon' ),
		'frozen-treats' => array( 'menu', 'icecream' ),
		'contact'       => array( 'visit', '' ),
	);

	public static function register(): void {
		// Before redirect_canonical (10), which would otherwise guess a page for the 404.
		add_action( 'template_redirect', array( self::class, 'maybe_redirect' ), 1 );
	}

	/**
	 * Where an old path goes, or null. The path is relative to the site's home,
	 * with any /fr/ prefix already removed by I18n::detect.
	 */
	public static function target( string $path, ?string $lang = null ): ?string {
		$key = strtolower( trim( $path, '/' ) );
		if ( ! isset( self::MAP[ $key ] ) ) {
			return null;
		}
		[ $page, $anchor ] = self::MAP[ $key ];
		return View::page_url( $page, $lang ) . ( $anchor ? '#' . $anchor : '' );
	}

	public static function maybe_redirect(): void {
		if ( ! is_404() ) {
			return;
		}
		$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$base = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( $base && str_starts_with( $path, $base ) ) {
			$path = substr( $path, strlen( $base ) );
		}
		$url = self::target( $path );
		if ( $url && wp_safe_redirect( $url, 301, 'Empire' ) ) {
			exit;
		}
	}
}
