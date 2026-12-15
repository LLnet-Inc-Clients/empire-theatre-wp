<?php
/**
 * Languages: English (default), French (/fr/) and Moose Cree (/crm/).
 *
 * One page serves every language. A language prefix in the URL sets the
 * current language and is removed before WordPress parses the request.
 * Plugin blocks render their French fields; a page's French text lives in the
 * `_empire_content_fr` meta and replaces the content on /fr/ URLs.
 *
 * Moose Cree is limited to short labels that a speaker has marked verified.
 * Nothing unverified is ever shown, and /crm/ only exists once at least one
 * verified label does.
 *
 * @package Empire
 */

namespace Empire;

defined( 'ABSPATH' ) || exit;

final class I18n {

	public const LANGS = array(
		'en'  => array( 'name' => 'English', 'html' => 'en-CA', 'og' => 'en_CA' ),
		'fr'  => array( 'name' => 'Français', 'html' => 'fr-CA', 'og' => 'fr_CA' ),
		'crm' => array( 'name' => 'Ililîmowin', 'html' => 'crm', 'og' => 'crm' ),
	);

	public const CREE_OPTION = 'empire_cree_labels';

	private static string $lang = 'en';
	private static ?array $fr   = null;

	public static function register(): void {
		add_filter( 'do_parse_request', array( self::class, 'detect' ), 1 );
		add_filter( 'language_attributes', array( self::class, 'html_lang' ) );
		add_filter( 'the_content', array( self::class, 'swap_content' ), 1 );
		add_filter( 'the_title', array( self::class, 'swap_title' ), 10, 2 );
		foreach ( array( 'post_link', 'page_link', 'post_type_link', 'term_link' ) as $hook ) {
			add_filter( $hook, array( self::class, 'prefix_url' ), 20 );
		}
		add_filter( 'render_block_core/navigation-link', array( self::class, 'prefix_nav' ), 10, 2 );
		add_filter( 'render_block_core/home-link', array( self::class, 'prefix_nav' ), 10, 2 );
		add_filter( 'render_block_core/site-title', array( self::class, 'prefix_nav' ), 10, 2 );
		add_action( 'wp_head', array( self::class, 'hreflang' ), 2 );
		// WordPress compares the canonical (prefixed) link with the stripped request and would redirect in a loop.
		add_filter( 'redirect_canonical', static fn( $url ) => 'en' === self::$lang ? $url : false );
		add_action( 'init', array( self::class, 'register_meta' ) );
	}

	public static function register_meta(): void {
		foreach ( array( 'page', 'post' ) as $type ) {
			register_post_meta( $type, '_empire_content_fr', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true, 'auth_callback' => static fn() => current_user_can( 'empire_manage' ) ) );
			register_post_meta( $type, '_empire_title_fr', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true, 'auth_callback' => static fn() => current_user_can( 'empire_manage' ) ) );
		}
	}

	public static function lang(): string {
		return self::$lang;
	}

	/** Languages visitors can pick. Cree appears only with verified labels. */
	public static function available(): array {
		$out = array( 'en', 'fr' );
		if ( self::cree_labels( true ) ) {
			$out[] = 'crm';
		}
		return $out;
	}

	public static function set_lang( string $lang ): void {
		self::$lang = isset( self::LANGS[ $lang ] ) ? $lang : 'en';
	}

	/** Strip /fr/ or /crm/ from the request so WordPress resolves the same page. */
	public static function detect( $do ) {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $do;
		}
		$uri  = (string) ( $_SERVER['REQUEST_URI'] ?? '/' ); // phpcs:ignore
		$base = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$rest = substr( $uri, strlen( rtrim( $base, '/' ) ) );
		if ( preg_match( '#^/(fr|crm)(/|$|\?)#', $rest, $m ) && in_array( $m[1], self::available(), true ) ) {
			self::$lang             = $m[1];
			$_SERVER['REQUEST_URI'] = rtrim( $base, '/' ) . '/' . ltrim( substr( $rest, strlen( $m[1] ) + 1 ), '/' );
			// Some servers also pass the path as PATH_INFO, which WordPress prefers.
			if ( ! empty( $_SERVER['PATH_INFO'] ) ) {
				$_SERVER['PATH_INFO'] = (string) preg_replace( '#^(' . preg_quote( rtrim( $base, '/' ), '#' ) . ')?/' . $m[1] . '(?=/|$)#', '$1', (string) $_SERVER['PATH_INFO'] ); // phpcs:ignore
			}
		} elseif ( isset( $_GET['lang'] ) && in_array( $_GET['lang'], self::available(), true ) ) { // phpcs:ignore
			self::$lang = sanitize_key( $_GET['lang'] ); // phpcs:ignore
		}
		return $do;
	}

	public static function html_lang( string $attr ): string {
		return preg_replace( '/lang="[^"]*"/', 'lang="' . esc_attr( self::LANGS[ self::$lang ]['html'] ) . '"', $attr );
	}

	/** Add the language prefix to a URL on this site. */
	public static function url( string $url, ?string $lang = null ): string {
		$lang = $lang ?? self::$lang;
		$home = untrailingslashit( home_url() );
		$path = str_starts_with( $url, $home ) ? substr( $url, strlen( $home ) ) : null;
		if ( null === $path ) {
			return $url;
		}
		$path = preg_replace( '#^/(fr|crm)(?=/|$)#', '', $path );
		return 'en' === $lang ? $home . ( $path ?: '/' ) : $home . '/' . $lang . ( $path ?: '/' );
	}

	public static function prefix_url( string $url ): string {
		return ( 'en' === self::$lang || is_admin() ) ? $url : self::url( $url );
	}

	public static function prefix_nav( string $html, array $block ): string {
		if ( 'en' === self::$lang ) {
			return $html;
		}
		$home = preg_quote( untrailingslashit( home_url() ), '#' );
		return preg_replace_callback( '#href="(' . $home . '[^"]*)"#', static fn( $m ) => 'href="' . esc_url( self::url( html_entity_decode( $m[1] ) ) ) . '"', $html );
	}

	public static function swap_content( string $content ): string {
		if ( 'fr' !== self::$lang || ! in_the_loop() ) {
			return $content;
		}
		$fr = (string) get_post_meta( get_the_ID(), '_empire_content_fr', true );
		return $fr ?: $content;
	}

	public static function swap_title( string $title, $post_id = 0 ): string {
		if ( 'fr' !== self::$lang || ! $post_id || is_admin() ) {
			return $title;
		}
		$fr = (string) get_post_meta( (int) $post_id, '_empire_title_fr', true ); // Pages, films and events share the key.
		return $fr ?: $title;
	}

	public static function hreflang(): void {
		$current = ( is_ssl() ? 'https://' : 'http://' ) . ( $_SERVER['HTTP_HOST'] ?? '' ) . ( $_SERVER['REQUEST_URI'] ?? '/' ); // phpcs:ignore
		$current = strtok( $current, '?' );
		foreach ( self::available() as $lang ) {
			if ( 'crm' === $lang ) {
				continue; // Labels only; not a full translation.
			}
			printf( '<link rel="alternate" hreflang="%s" href="%s">' . "\n", esc_attr( self::LANGS[ $lang ]['html'] ), esc_url( self::url( $current, $lang ) ) );
		}
		printf( '<link rel="alternate" hreflang="x-default" href="%s">' . "\n", esc_url( self::url( $current, 'en' ) ) );
	}

	/**
	 * Translate a UI string. English text is the key.
	 * Cree is used only for keys with a verified label; otherwise English.
	 */
	public static function t( string $en, ?string $lang = null ): string {
		$lang = $lang ?? self::$lang;
		if ( 'fr' === $lang ) {
			if ( null === self::$fr ) {
				self::$fr = require EMPIRE_DIR . 'languages/strings-fr.php';
			}
			return self::$fr[ $en ] ?? $en;
		}
		if ( 'crm' === $lang ) {
			foreach ( self::cree_labels( true ) as $label ) {
				if ( $label['en'] === $en ) {
					return $label['roman'] . ( $label['syllabics'] ? ' · ' . $label['syllabics'] : '' );
				}
			}
		}
		return $en;
	}

	/** Cree labels: [{en, roman, syllabics, status: draft|verified, source, verified_by}]. */
	public static function cree_labels( bool $verified_only = false ): array {
		$all = get_option( self::CREE_OPTION, array() );
		$all = is_array( $all ) ? $all : array();
		return $verified_only ? array_values( array_filter( $all, static fn( $l ) => 'verified' === ( $l['status'] ?? '' ) ) ) : $all;
	}
}
