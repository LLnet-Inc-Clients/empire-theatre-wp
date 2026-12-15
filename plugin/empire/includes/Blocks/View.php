<?php
/**
 * Small rendering helpers shared by the blocks, emails and feeds.
 *
 * @package Empire
 */

namespace Empire\Blocks;

use Empire\I18n;
use Empire\Settings;
use Empire\Util\Money;
use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class View {

	private const DAYS = array(
		'en' => array( 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat' ),
		'fr' => array( 'dim.', 'lun.', 'mar.', 'mer.', 'jeu.', 'ven.', 'sam.' ),
	);
	private const DAYS_LONG = array(
		'en' => array( 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' ),
		'fr' => array( 'dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi' ),
	);
	private const MONTHS = array(
		'en' => array( 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec' ),
		'fr' => array( 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.' ),
	);
	private const MONTHS_LONG = array(
		'en' => array( 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December' ),
		'fr' => array( 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre' ),
	);

	/** Language for text: French or English (Cree falls back to English text plus verified labels). */
	public static function lang(): string {
		return 'fr' === I18n::lang() ? 'fr' : 'en';
	}

	public static function t( string $en ): string {
		return I18n::t( $en );
	}

	public static function e( string $en ): string {
		return esc_html( I18n::t( $en ) );
	}

	private static function l( ?string $lang ): string {
		$lang = $lang ?? self::lang();
		return 'fr' === $lang ? 'fr' : 'en';
	}

	public static function day_short( \DateTimeImmutable $dt, ?string $lang = null ): string {
		return self::DAYS[ self::l( $lang ) ][ (int) $dt->format( 'w' ) ];
	}

	public static function day_long( \DateTimeImmutable $dt, ?string $lang = null ): string {
		return self::DAYS_LONG[ self::l( $lang ) ][ (int) $dt->format( 'w' ) ];
	}

	/** "Fri, Dec 18" / "ven. 18 déc." */
	public static function date_short( \DateTimeImmutable $dt, ?string $lang = null ): string {
		$l = self::l( $lang );
		$m = self::MONTHS[ $l ][ (int) $dt->format( 'n' ) - 1 ];
		return 'fr' === $l ? self::day_short( $dt, $l ) . ' ' . $dt->format( 'j' ) . ' ' . $m : self::day_short( $dt, $l ) . ', ' . $m . ' ' . $dt->format( 'j' );
	}

	/** "Friday, December 18" / "vendredi 18 décembre" */
	public static function date_long( \DateTimeImmutable $dt, ?string $lang = null ): string {
		$l = self::l( $lang );
		$m = self::MONTHS_LONG[ $l ][ (int) $dt->format( 'n' ) - 1 ];
		return 'fr' === $l ? self::day_long( $dt, $l ) . ' ' . $dt->format( 'j' ) . ' ' . $m : self::day_long( $dt, $l ) . ', ' . $m . ' ' . $dt->format( 'j' );
	}

	/** "December 18" / "18 décembre" */
	public static function month_day( \DateTimeImmutable $dt, ?string $lang = null ): string {
		$l = self::l( $lang );
		$m = self::MONTHS_LONG[ $l ][ (int) $dt->format( 'n' ) - 1 ];
		return 'fr' === $l ? $dt->format( 'j' ) . ' ' . $m : $m . ' ' . $dt->format( 'j' );
	}

	public static function month_name( int $n, ?string $lang = null ): string {
		return self::MONTHS_LONG[ self::l( $lang ) ][ $n - 1 ];
	}

	public static function time( \DateTimeImmutable $dt, ?string $lang = null ): string {
		return Time::hm_label( $dt->format( 'H:i' ), self::l( $lang ) );
	}

	/** "Friday, December 18 at 7 pm" / "vendredi 18 décembre à 19 h" */
	public static function when( \DateTimeImmutable $dt, ?string $lang = null ): string {
		$l = self::l( $lang );
		return self::date_long( $dt, $l ) . ( 'fr' === $l ? ' à ' : ' at ' ) . self::time( $dt, $l );
	}

	/** Today, Tomorrow or a short date. */
	public static function relative_day( string $ymd, ?string $lang = null ): string {
		$l = self::l( $lang );
		if ( Time::today() === $ymd ) {
			return I18n::t( 'Today', $l );
		}
		if ( Time::now()->modify( '+1 day' )->format( 'Y-m-d' ) === $ymd ) {
			return I18n::t( 'Tomorrow', $l );
		}
		$dt = Time::parse( $ymd . ' 12:00' );
		return $dt ? self::date_short( $dt, $l ) : $ymd;
	}

	public static function money( ?int $cents ): string {
		return Money::format( $cents, self::lang() );
	}

	/** Whole-dollar totals show without cents: "$14" rather than "$14.00". */
	public static function money_short( int $cents ): string {
		if ( 0 === $cents % 100 ) {
			return 'fr' === self::lang() ? ( $cents / 100 ) . ' $' : '$' . ( $cents / 100 );
		}
		return self::money( $cents );
	}

	/** URL of one of the site's main pages, in the current language. */
	public static function page_url( string $key, ?string $lang = null ): string {
		$slug = (string) Settings::get( 'pages.' . $key, $key );
		$url  = home_url( '/' . trim( $slug, '/' ) . '/' );
		return I18n::url( $url, $lang ?? I18n::lang() );
	}

	public static function home_url(): string {
		return I18n::url( home_url( '/' ) );
	}

	public static function phone(): string {
		return (string) Settings::get( 'business.phone', '' );
	}

	public static function tel(): string {
		return 'tel:+1' . preg_replace( '/\D/', '', self::phone() );
	}

	/** Are opening hours confirmed, or is a manager looking? */
	public static function hours_public(): bool {
		return (bool) Settings::get( 'hours.confirmed' ) || current_user_can( 'empire_manage' );
	}

	public static function is_manager(): bool {
		return current_user_can( 'empire_manage' );
	}

	/** A pill button. */
	public static function pill( string $url, string $label, string $variant = 'red', array $attrs = array() ): string {
		$extra = '';
		foreach ( $attrs as $k => $v ) {
			$extra .= ' ' . esc_attr( $k ) . '="' . esc_attr( $v ) . '"';
		}
		return '<a class="empire-pill is-' . esc_attr( $variant ) . '" href="' . esc_url( $url ) . '"' . $extra . '>' . esc_html( $label ) . '</a>';
	}

	/** A small "draft data" badge only managers see. */
	public static function placeholder_badge( string $what ): string {
		if ( '' === $what || ! self::is_manager() ) {
			return '';
		}
		return '<span class="empire-placeholder" title="' . esc_attr__( 'Only managers see this badge.', 'empire' ) . '">' . esc_html( $what ) . '</span>';
	}

	/** YouTube video id from a URL, or ''. */
	public static function youtube_id( string $url ): string {
		if ( preg_match( '~(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $m ) ) {
			return $m[1];
		}
		return '';
	}

	/** Attributes for a responsive attachment image. */
	/**
	 * An attachment image. `max_width` in $attrs leaves larger files out of the
	 * srcset, so a high-density screen can't pull a 2048 px original into a
	 * small slot; pair it with a $size no wider than the cap (WordPress always
	 * keeps the src file) and a `sizes` that matches the layout.
	 */
	public static function image( int $id, string $size, string $class = '', array $attrs = array() ): string {
		if ( ! $id ) {
			return '';
		}
		$max = (int) ( $attrs['max_width'] ?? 0 );
		unset( $attrs['max_width'] );
		$attrs = array_merge( array( 'class' => $class, 'decoding' => 'async' ), $attrs );
		if ( ! isset( $attrs['loading'] ) ) {
			$attrs['loading'] = 'lazy';
		}
		$cap = static fn() => $max;
		if ( $max ) {
			add_filter( 'max_srcset_image_width', $cap );
		}
		$html = wp_get_attachment_image( $id, $size, false, $attrs );
		if ( $max ) {
			remove_filter( 'max_srcset_image_width', $cap );
		}
		return $html;
	}

	/** The Empire wordmark, drawn from the blade sign. */
	public static function logo( int $height = 52, bool $on_dark = false ): string {
		$w      = round( $height * 712 / 128, 1 );
		$ink    = '#1d1b1a';
		$colors = array( '#f4c430', '#1f5fc4', '#ffffff', '#13a07c', '#a3233d', '#f28a1e' );
		$paths  = array(
			array( 0, 'M89 50A39 39 0 1 0 77.6 77.6M14 50H89' ),
			array( 130, 'M11 100V40a28 28 0 0 1 56 0V100M67 40a28 28 0 0 1 56 0V100' ),
			array( 294, 'M11 100V11H50a28.5 28.5 0 0 1 0 57H11' ),
			array( 414, 'M11 100V48' ),
			array( 466, 'M11 100V11H50a28.5 28.5 0 0 1 0 57H11M50 68L82 100' ),
			array( 589, 'M89 50A39 39 0 1 0 77.6 77.6M14 50H89' ),
		);
		$g = '';
		foreach ( $paths as $i => [ $x, $d ] ) {
			$g .= '<g transform="translate(' . $x . ' 0)"><path d="' . $d . '" stroke="' . $ink . '" stroke-width="32"/><path d="' . $d . '" stroke="' . $colors[ $i ] . '" stroke-width="22"/>';
			if ( 3 === $i ) {
				$g .= '<circle cx="11" cy="14" r="16" fill="' . $ink . '"/><circle cx="11" cy="14" r="11" fill="' . $colors[ $i ] . '"/>';
			}
			$g .= '</g>';
		}
		$cls = $on_dark ? ' empire-logo--dark' : '';
		return '<svg class="empire-logo' . $cls . '" role="img" aria-label="Empire" width="' . $w . '" height="' . $height . '" viewBox="-8 -8 712 128" fill="none" stroke-linecap="round" stroke-linejoin="round">' . $g . '</svg>';
	}

	/** Inline stroke icons (decorative). */
	public static function icon( string $name ): string {
		$p = array(
			'play'     => '<path d="M8 5v14l11-7z" fill="currentColor" stroke="none"/>',
			'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
			'share'    => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 13.5l6.8 4M15.4 6.5l-6.8 4"/>',
			'phone'    => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>',
			'pin'      => '<path d="M12 22s7-6.2 7-12a7 7 0 0 0-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="10" r="2.5"/>',
			'bell'     => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.9 1.9 0 0 0 3.4 0"/>',
			'menu'     => '<path d="M3 6h18M3 12h18M3 18h18"/>',
			'close'    => '<path d="M6 6l12 12M18 6L6 18"/>',
			'link'     => '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
			'mail'     => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
			'facebook' => '<path d="M15 3h-2.5A4.5 4.5 0 0 0 8 7.5V10H5.5v3.5H8V21h3.5v-7.5H14l.5-3.5h-3V8a1 1 0 0 1 1-1H15z" fill="currentColor" stroke="none"/>',
			'cart'     => '<circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/><path d="M2 3h3l2.7 12.4a2 2 0 0 0 2 1.6h8.6a2 2 0 0 0 2-1.5L22 8H6.2"/>',
		);
		return '<svg class="empire-icon" aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . ( $p[ $name ] ?? '' ) . '</svg>';
	}
}
