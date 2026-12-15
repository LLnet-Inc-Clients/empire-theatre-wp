<?php
/**
 * Film blocks: this week's feature, poster grids, film page, showtimes and
 * the "tell me when it opens" sign-up.
 *
 * @package Empire
 */

namespace Empire\Blocks;

use Empire\Films\Films;
use Empire\Films\FilmType;
use Empire\Films\Showtimes;
use Empire\SiteInfo;
use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class FilmBlocks {

	/* --------------------------------------------------------------- helpers */

	public static function runtime( ?int $min ): string {
		if ( ! $min ) {
			return '';
		}
		$h = intdiv( $min, 60 );
		$m = $min % 60;
		if ( 'fr' === View::lang() ) {
			return $h ? $h . ' h' . ( $m ? ' ' . str_pad( (string) $m, 2, '0', STR_PAD_LEFT ) : '' ) : $m . ' min';
		}
		return $h ? $h . ' h' . ( $m ? ' ' . $m . ' min' : '' ) : $m . ' min';
	}

	public static function meta_line( array $f, bool $prices = false ): string {
		$bits = array();
		if ( $f['rating'] ) {
			$bits[] = $f['rating'] . ( $f['advisory'] ? ' (' . $f['advisory'] . ')' : '' );
		}
		if ( $f['runtime'] ) {
			$bits[] = self::runtime( $f['runtime'] );
		}
		if ( $f['genres'] ) {
			$bits[] = implode( ', ', array_map( static fn( $g ) => Films::genre_name( (string) $g, View::lang() ), $f['genres'] ) );
		}
		$language = Films::language_label( $f, View::lang() );
		if ( $language ) {
			$bits[] = $language;
		}
		if ( $prices ) {
			$g = SiteInfo::ticket_groups();
			if ( isset( $g['general'], $g['child'] ) ) {
				$bits[] = sprintf( View::t( 'Tickets %1$s, kids & seniors %2$s' ), View::money_short( $g['general']['total_cents'] ), View::money_short( $g['child']['total_cents'] ) );
			}
		}
		return implode( ' · ', $bits );
	}

	/** The title of the version being shown, the same on every page language. */
	public static function title( array $f ): string {
		return $f['title'];
	}

	/** lang="…" for a title in another language than the page, for screen readers. */
	public static function title_lang( array $f ): string {
		$l = $f['language'] ?? 'en';
		return in_array( $l, array( 'en', 'fr', 'crm' ), true ) && $l !== View::lang() ? ' lang="' . esc_attr( $l ) . '"' : '';
	}

	public static function synopsis( array $f ): string {
		return 'fr' === View::lang() && $f['synopsis_fr'] ? $f['synopsis_fr'] : $f['synopsis'];
	}

	/** Opening date (Y-m-d) or ''. */
	public static function opens( int $id ): string {
		return (string) Films::meta( $id, 'start_date' ) ?: (string) ( Showtimes::span( $id )['first'] ?? '' );
	}

	public static function status_label( array $f ): string {
		switch ( $f['lifecycle'] ) {
			case 'now_playing':
				return View::t( 'Now playing' );
			case 'coming_soon':
				$o = self::opens( $f['id'] );
				$d = $o ? Time::parse( $o . ' 12:00' ) : null;
				return $d ? sprintf( View::t( 'Opens %s' ), View::date_short( $d ) ) : View::t( 'Coming soon' );
			case 'ended':
				return View::t( 'No longer playing' );
		}
		return '';
	}

	/**
	 * A poster. Pass sizes and max_width (see View::image) so phones and
	 * high-density screens don't fetch the full-size original for a 280 px slot.
	 */
	private static function poster( array $f, string $class, string $size = 'large', array $attrs = array() ): string {
		if ( ! $f['poster_id'] ) {
			return '<div class="' . esc_attr( $class ) . ' empire-poster-blank" aria-hidden="true"><span>' . esc_html( self::title( $f ) ) . '</span></div>';
		}
		// On /fr/ pages a poster with no French alt text keeps its English text, marked lang="en" (see ImageAlt).
		$alt = ( 'fr' === View::lang() ? ( $f['poster_alt_fr'] ?? '' ) : '' ) ?: ( $f['poster_alt'] ?: sprintf( View::t( '%s poster' ), self::title( $f ) ) );
		return View::image( (int) $f['poster_id'], $size, $class, array_merge( array( 'alt' => $alt ), $attrs ) );
	}

	/** A showtime as a chip. */
	public static function chip( array $s ): string {
		$dt    = Time::parse( $s['starts_at'] );
		$flags = array();
		if ( 'matinee' === $s['price_group'] ) {
			$flags[] = View::t( 'Matinee' );
		}
		if ( $s['label'] ) {
			$flags[] = $s['label'];
		}
		$class = 'empire-chip';
		if ( 'cancelled' === $s['status'] ) {
			$class  .= ' is-cancelled';
			$flags[] = View::t( 'Cancelled' );
		} elseif ( 'sold_out' === $s['status'] ) {
			$class  .= ' is-soldout';
			$flags[] = View::t( 'Sold out' );
		}
		$time = '<time datetime="' . esc_attr( $s['iso'] ) . '">' . esc_html( View::time( $dt ) ) . '</time>';
		return '<span class="' . $class . '">' . $time . ( $flags ? ' <small>' . esc_html( implode( ' · ', $flags ) ) . '</small>' : '' ) . '</span>';
	}

	/** Showtimes grouped by date: [Y-m-d => rows]. */
	private static function by_day( array $rows ): array {
		$out = array();
		foreach ( $rows as $r ) {
			$out[ substr( $r['starts_at'], 0, 10 ) ][] = $r;
		}
		return $out;
	}

	public static function ics_url( string $key ): string {
		return add_query_arg( 'empire_ics', $key, home_url( '/' ) );
	}

	public static function google_url( string $title, \DateTimeImmutable $start, \DateTimeImmutable $end, string $details ): string {
		$utc = new \DateTimeZone( 'UTC' );
		$b   = (array) \Empire\Settings::get( 'business' );
		return 'https://calendar.google.com/calendar/render?' . http_build_query(
			array(
				'action'   => 'TEMPLATE',
				'text'     => $title . ' · ' . $b['name'],
				'dates'    => $start->setTimezone( $utc )->format( 'Ymd\THis\Z' ) . '/' . $end->setTimezone( $utc )->format( 'Ymd\THis\Z' ),
				'location' => $b['name'] . ', ' . $b['address']['street'] . ', ' . $b['address']['city'] . ', ' . $b['address']['region'],
				'details'  => $details,
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}

	/** "Add to calendar" for one dated thing. */
	public static function calendar_links( string $key, string $title, \DateTimeImmutable $start, \DateTimeImmutable $end, string $url ): string {
		return '<details class="empire-cal" id="calendar"><summary class="empire-pill is-outline is-small">' . View::icon( 'calendar' ) . '<span>' . View::e( 'Add to calendar' ) . '</span></summary><ul>'
			. '<li><a href="' . esc_url( self::ics_url( $key ) ) . '" download>' . View::e( 'Apple, Outlook or phone (.ics)' ) . '</a></li>'
			. '<li><a href="' . esc_url( self::google_url( $title, $start, $end, $url ) ) . '" rel="noopener" target="_blank">Google Calendar</a></li>'
			. '</ul></details>';
	}

	/** Share buttons: the phone's share sheet, Facebook, email, copy link. */
	public static function share( string $url, string $title ): string {
		$fb   = 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( $url );
		$mail = 'mailto:?subject=' . rawurlencode( $title ) . '&body=' . rawurlencode( $title . "\n" . $url );
		return '<div class="empire-share" data-url="' . esc_url( $url ) . '" data-title="' . esc_attr( $title ) . '"><span class="empire-share__label">' . View::e( 'Share' ) . '</span>'
			. '<button type="button" class="empire-iconbtn empire-share__native" hidden>' . View::icon( 'share' ) . '<span class="screen-reader-text">' . View::e( 'Share' ) . '</span></button>'
			. '<a class="empire-iconbtn" href="' . esc_url( $fb ) . '" target="_blank" rel="noopener">' . View::icon( 'facebook' ) . '<span class="screen-reader-text">Facebook</span></a>'
			. '<a class="empire-iconbtn" href="' . esc_url( $mail ) . '">' . View::icon( 'mail' ) . '<span class="screen-reader-text">' . View::e( 'Email' ) . '</span></a>'
			. '<button type="button" class="empire-iconbtn empire-share__copy">' . View::icon( 'link' ) . '<span class="screen-reader-text">' . View::e( 'Copy link' ) . '</span></button>'
			. '</div>';
	}

	private static function trailer( array $f ): string {
		if ( ! $f['trailer_url'] ) {
			return '';
		}
		$yt = View::youtube_id( $f['trailer_url'] );
		if ( ! $yt ) {
			return '<p id="trailer">' . View::pill( $f['trailer_url'], View::t( 'Watch the trailer' ), 'dark', array( 'rel' => 'noopener' ) ) . '</p>';
		}
		return '<div class="empire-trailer" id="trailer"><button type="button" class="empire-trailer__btn" data-yt="' . esc_attr( $yt ) . '" data-title="' . esc_attr( sprintf( View::t( '%s trailer' ), self::title( $f ) ) ) . '">'
			// The poster as the cover: nothing loads from YouTube until the visitor clicks.
			. ( $f['poster_id'] ? View::image( (int) $f['poster_id'], 'medium_large', 'empire-trailer__cover', array( 'alt' => '' ) ) : '' )
			. '<span class="empire-trailer__play">' . View::icon( 'play' ) . '<span>' . esc_html( View::t( 'Play the trailer' ) ) . '</span></span></button>'
			. '<p class="empire-small empire-muted">' . View::e( 'Plays from YouTube.' ) . '</p></div>';
	}

	/* ---------------------------------------------------------------- blocks */

	public static function feature( array $a ): string {
		$id      = Films::list( 'now_playing', 1 )[0] ?? 0;
		$eyebrow = View::t( 'At the movies this week' );
		if ( ! $id ) {
			$id      = Films::list( 'coming_soon', 1 )[0] ?? 0;
			$eyebrow = View::t( 'Coming soon' );
		}
		if ( ! $id ) {
			return '<section ' . Blocks::wrap( 'empire-feature', $a ) . '><div class="empire-wrap"><p class="empire-eyebrow is-red">' . View::e( 'At the movies' ) . '</p><p class="empire-lead">' . View::e( 'New films are posted here every week.' ) . '</p></div></section>';
		}
		$f     = Films::get( $id );
		$shows = self::by_day( $f['showtimes'] );
		$strip = '';
		for ( $i = 0; $i < 7; $i++ ) {
			$day   = Time::now()->modify( "+$i days" );
			$key   = $day->format( 'Y-m-d' );
			$rows  = $shows[ $key ] ?? array();
			$times = array_map( static fn( $r ) => 'cancelled' === $r['status'] ? '' : View::time( Time::parse( $r['starts_at'] ) ), $rows );
			$times = array_filter( $times );
			$cls   = 0 === $i ? 'is-today' : ( $times ? '' : 'is-off' );
			$strip .= '<li class="empire-day ' . $cls . '"><span class="empire-day__name">' . esc_html( 0 === $i ? View::t( 'Today' ) : View::day_short( $day ) ) . '</span><span class="empire-day__n empire-hd">' . esc_html( $day->format( 'j' ) ) . '</span>'
				. '<span class="empire-day__t">' . ( $times ? implode( '<br>', array_map( 'esc_html', $times ) ) : '<span class="screen-reader-text">' . View::e( 'No shows' ) . '</span>–' ) . '</span></li>';
		}
		$soon = '';
		foreach ( Films::list( 'coming_soon', 4 ) as $sid ) {
			if ( $sid === $id ) {
				continue;
			}
			$sf    = Films::get( $sid, false );
			$soon .= '<a href="' . esc_url( $sf['url'] ) . '" title="' . esc_attr( self::title( $sf ) ) . '">' . self::poster( $sf, 'empire-thumb', 'thumbnail', array( 'alt' => self::title( $sf ) ) ) . '</a>';
		}
		$buttons = '';
		if ( $f['trailer_url'] ) {
			$buttons .= View::pill( $f['url'] . '#trailer', View::t( 'Watch the trailer' ), 'dark is-small' );
		}
		$buttons .= View::pill( $f['url'] . '#showtimes', View::t( 'Showtimes & calendar' ), 'outline is-small' );
		return '<section ' . Blocks::wrap( 'empire-feature', $a ) . '><div class="empire-wrap empire-feature__in">'
			. '<a href="' . esc_url( $f['url'] ) . '" class="empire-feature__poster" tabindex="-1" aria-hidden="true">' . self::poster( $f, 'empire-poster', 'large', array( 'sizes' => '(max-width: 640px) 180px, 280px', 'max_width' => 768 ) ) . '</a>'
			. '<div class="empire-stack">'
			. '<p class="empire-eyebrow is-red">' . esc_html( $eyebrow ) . '</p>'
			. '<h2 class="empire-hd empire-h1"' . self::title_lang( $f ) . '><a href="' . esc_url( $f['url'] ) . '">' . esc_html( self::title( $f ) ) . '</a></h2>'
			. '<p class="empire-muted">' . esc_html( self::meta_line( $f, true ) ) . '</p>'
			. '<ol class="empire-week" aria-label="' . esc_attr( View::t( 'Showtimes this week' ) ) . '">' . $strip . '</ol>'
			. '<div class="empire-row">' . $buttons
			. ( $soon ? '<span class="empire-feature__soon"><a href="' . esc_url( View::page_url( 'movies' ) . '#coming-soon' ) . '">' . View::e( 'Coming soon' ) . '</a>' . $soon . '</span>' : '' )
			. '</div></div></div></section>';
	}

	public static function grid( array $a ): string {
		$show  = 'coming_soon' === ( $a['show'] ?? '' ) ? 'coming_soon' : 'now_playing';
		$ids   = Films::list( $show, max( 1, (int) ( $a['limit'] ?? 12 ) ) );
		$out   = '<div ' . Blocks::wrap( 'empire-films', $a, array( 'id' => 'coming_soon' === $show ? 'coming-soon' : 'now-playing' ) ) . '>';
		if ( ! $ids ) {
			return $out . '<p class="empire-empty">' . ( 'coming_soon' === $show ? View::e( 'More films are announced every week.' ) : View::e( 'New showtimes are posted here every week.' ) ) . '</p></div>';
		}
		foreach ( $ids as $id ) {
			$f     = Films::get( $id );
			$next  = array_slice( array_filter( $f['showtimes'], static fn( $s ) => 'cancelled' !== $s['status'] ), 0, 3 );
			$times = array_map(
				static function ( $s ) {
					$dt = Time::parse( $s['starts_at'] );
					return View::relative_day( $dt->format( 'Y-m-d' ) ) . ' ' . View::time( $dt );
				},
				$next
			);
			$out .= '<article class="empire-film-card">'
				. '<a href="' . esc_url( $f['url'] ) . '" tabindex="-1" aria-hidden="true">' . self::poster( $f, 'empire-poster', 'medium_large', array( 'sizes' => '(max-width: 520px) 90vw, 280px', 'max_width' => 768 ) ) . '</a>'
				. '<h3 class="empire-film-card__title"' . self::title_lang( $f ) . '><a href="' . esc_url( $f['url'] ) . '">' . esc_html( self::title( $f ) ) . '</a></h3>'
				. '<p class="empire-small empire-muted">' . esc_html( self::meta_line( $f ) ) . '</p>'
				. ( 'coming_soon' === $show ? '<p class="empire-small"><b>' . esc_html( self::status_label( $f ) ) . '</b></p>' : '' )
				. ( $times ? '<p class="empire-small">' . esc_html( implode( ' · ', $times ) ) . '</p>' : '' )
				. '</article>';
		}
		return $out . '</div>';
	}

	public static function details( array $a ): string {
		$id = (int) ( $a['filmId'] ?? 0 ) ?: (int) get_the_ID();
		$f  = $id ? Films::get( $id ) : null;
		if ( ! $f ) {
			return '';
		}
		$title = self::title( $f );
		$syn   = self::synopsis( $f );
		$days  = self::by_day( $f['showtimes'] );

		$schedule = '';
		foreach ( $days as $date => $rows ) {
			$schedule .= '<li><span class="empire-schedule__day">' . esc_html( View::relative_day( $date ) ) . '</span><span class="empire-schedule__times">' . implode( '', array_map( array( self::class, 'chip' ), $rows ) ) . '</span></li>';
		}

		$cal = '';
		if ( $f['showtimes'] ) {
			$len   = max( 60, (int) $f['runtime'] ?: 120 ) + 15;
			$items = '';
			foreach ( $f['showtimes'] as $s ) {
				if ( 'cancelled' === $s['status'] ) {
					continue;
				}
				$dt     = Time::parse( $s['starts_at'] );
				$items .= '<li><span>' . esc_html( View::date_short( $dt ) . ' · ' . View::time( $dt ) ) . '</span> <a href="' . esc_url( self::ics_url( 'showtime-' . $s['id'] ) ) . '" download>.ics</a> · <a href="' . esc_url( self::google_url( $title, $dt, $dt->modify( "+$len minutes" ), $f['url'] ) ) . '" target="_blank" rel="noopener">Google</a></li>';
			}
			$cal = '<details class="empire-cal" id="calendar"><summary class="empire-pill is-outline is-small">' . View::icon( 'calendar' ) . '<span>' . View::e( 'Add to calendar' ) . '</span></summary>'
				. '<p class="empire-small">' . View::e( 'Pick a show. Apple, Outlook and most phones use the .ics file.' ) . '</p><ul>' . $items . '</ul></details>';
		}

		$people = array();
		if ( $f['director'] ) {
			$people[] = '<b>' . View::e( 'Director' ) . ':</b> ' . esc_html( $f['director'] );
		}
		if ( $f['cast'] ) {
			$people[] = '<b>' . View::e( 'Starring' ) . ':</b> ' . esc_html( $f['cast'] );
		}

		$notify = ( 'coming_soon' === $f['lifecycle'] || 'unscheduled' === $f['lifecycle'] ) ? self::notify( array( 'filmId' => $id ) ) : '';

		return '<article ' . Blocks::wrap( 'empire-detail empire-film', $a ) . '>'
			. '<div class="empire-wrap empire-detail__top">'
			. self::poster( $f, 'empire-poster empire-detail__img', 'large', array( 'loading' => 'eager', 'fetchpriority' => 'high', 'sizes' => '(max-width: 760px) 220px, 320px', 'max_width' => 768 ) )
			. '<div class="empire-stack">'
			. '<p class="empire-eyebrow is-red">' . esc_html( self::status_label( $f ) ) . '</p>'
			. '<h1 class="empire-hd"' . self::title_lang( $f ) . '>' . esc_html( $title ) . '</h1>'
			. ( 'en' !== $f['language'] && $f['title_en'] && $f['title_en'] !== $f['title'] ? '<p class="empire-muted" lang="en">' . esc_html( $f['title_en'] ) . '</p>' : '' )
			. '<p class="empire-muted">' . esc_html( self::meta_line( $f, true ) ) . '</p>'
			. ( $f['tagline'] && 'fr' !== View::lang() ? '<p class="empire-lead"><em>' . esc_html( $f['tagline'] ) . '</em></p>' : '' )
			. ( $syn ? wpautop( esc_html( $syn ) ) : '' )
			. ( $people ? '<p class="empire-small">' . implode( '<br>', $people ) . '</p>' : '' )
			. '<div class="empire-row">' . $cal . '</div>'
			. self::share( $f['url'], $title )
			. '</div></div>'
			. ( $f['showtimes'] ? '<section class="empire-wrap empire-schedule" id="showtimes" aria-labelledby="empire-st-h"><h2 class="empire-hd empire-h2" id="empire-st-h">' . View::e( 'Showtimes' ) . '</h2><ul class="empire-schedule__list">' . $schedule . '</ul>'
				. '<p class="empire-small empire-muted">' . sprintf( esc_html( View::t( 'Tickets at the box office. %s' ) ), '<a href="' . esc_url( View::page_url( 'visit' ) ) . '#tickets">' . View::e( 'Ticket prices' ) . '</a>' ) . '</p></section>' : '' )
			. ( $f['trailer_url'] ? '<section class="empire-wrap" aria-label="' . esc_attr( View::t( 'Trailer' ) ) . '">' . self::trailer( $f ) . '</section>' : '' )
			. ( $notify ? '<div class="empire-wrap">' . $notify . '</div>' : '' )
			. '</article>';
	}

	public static function showtimes( array $a ): string {
		$days = max( 1, min( 21, (int) ( $a['days'] ?? 7 ) ) );
		$rows = Showtimes::upcoming( $days, true );
		$out  = '<div ' . Blocks::wrap( 'empire-showtimes', $a, array( 'id' => 'showtimes' ) ) . '>';
		if ( ! $rows ) {
			return $out . '<p class="empire-empty">' . View::e( 'New showtimes are posted here every week.' ) . '</p></div>';
		}
		$films = array();
		foreach ( self::by_day( $rows ) as $date => $list ) {
			$by_film = array();
			foreach ( $list as $r ) {
				$by_film[ $r['film_id'] ][] = $r;
			}
			$out .= '<section class="empire-showday"><h3 class="empire-showday__h">' . esc_html( View::relative_day( $date ) ) . '</h3><ul>';
			foreach ( $by_film as $fid => $shows ) {
				$films[ $fid ] = $films[ $fid ] ?? Films::get( $fid, false );
				$f             = $films[ $fid ];
				$out          .= '<li><a href="' . esc_url( $f['url'] ) . '">' . esc_html( self::title( $f ) ) . '</a>' . ( $f['rating'] ? ' <span class="empire-rating">' . esc_html( $f['rating'] ) . '</span>' : '' ) . '<span class="empire-schedule__times">' . implode( '', array_map( array( self::class, 'chip' ), $shows ) ) . '</span></li>';
			}
			$out .= '</ul></section>';
		}
		return $out . '</div>';
	}

	public static function notify( array $a ): string {
		$id = (int) ( $a['filmId'] ?? 0 ) ?: (int) get_the_ID();
		if ( ! $id || FilmType::POST_TYPE !== get_post_type( $id ) ) {
			return '';
		}
		$msg   = '';
		$state = isset( $_GET['empire_notify'] ) ? sanitize_key( $_GET['empire_notify'] ) : ''; // phpcs:ignore
		if ( 'confirmed' === $state ) {
			$msg = View::t( 'You’re on the list. We’ll email you once, on opening day.' );
		} elseif ( 'unsubscribed' === $state ) {
			$msg = View::t( 'You’re unsubscribed.' );
		}
		$uid = 'empire-notify-' . $id;
		return '<form ' . Blocks::wrap( 'empire-notify', $a, array( 'data-film' => (string) $id, 'aria-labelledby' => $uid . '-h' ) ) . ' novalidate>'
			. '<h2 class="empire-hd empire-h3" id="' . $uid . '-h">' . View::icon( 'bell' ) . ' ' . View::e( 'Tell me when it opens' ) . '</h2>'
			. '<p>' . View::e( 'Get one email on opening day. That’s all.' ) . '</p>'
			. '<div class="empire-notify__row"><label for="' . $uid . '-e" class="screen-reader-text">' . View::e( 'Email' ) . '</label>'
			. '<input id="' . $uid . '-e" type="email" name="email" required autocomplete="email" placeholder="' . esc_attr( View::t( 'Your email' ) ) . '">'
			. '<button type="submit" class="empire-pill is-red">' . View::e( 'Notify me' ) . '</button></div>'
			. '<label class="empire-check"><input type="checkbox" name="consent" required> ' . esc_html( sprintf( View::t( 'Yes, email me about this film. I can unsubscribe anytime. (%s)' ), \Empire\Settings::get( 'business.name' ) ) ) . '</label>'
			. '<p class="empire-hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>'
			. '<p class="empire-notify__msg" role="status" aria-live="polite">' . esc_html( $msg ) . '</p>'
			. '</form>';
	}
}
