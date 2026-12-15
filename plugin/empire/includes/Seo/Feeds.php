<?php
/**
 * Machine-readable feeds:
 *   /showtimes.json   showtimes, films and prices for the next 14 days
 *   /showtimes.ics    every showtime as a calendar
 *   ?empire_ics=showtime-ID | film-ID | event-ID   one calendar file
 *   /llms.txt         a plain summary for AI assistants
 * WordPress's own sitemap (wp-sitemap.xml) already lists films, events and pages.
 *
 * @package Empire
 */

namespace Empire\Seo;

use Empire\Blocks\FilmBlocks;
use Empire\Blocks\View;
use Empire\Events;
use Empire\Films\Films;
use Empire\Films\FilmType;
use Empire\Films\Showtimes;
use Empire\Menu\MenuType;
use Empire\Orders\Orders;
use Empire\Settings;
use Empire\SiteInfo;
use Empire\Util\Money;
use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class Feeds {

	public static function register(): void {
		add_action( 'init', array( self::class, 'rewrites' ) );
		add_filter( 'query_vars', static fn( $v ) => array_merge( $v, array( 'empire_feed', 'empire_ics' ) ) );
		add_action( 'template_redirect', array( self::class, 'serve' ), 0 );
		add_filter( 'robots_txt', array( self::class, 'robots' ), 10, 2 );
		add_filter( 'wp_sitemaps_post_types', static function ( $types ) {
			unset( $types[ MenuType::POST_TYPE ] );
			return $types;
		} );
		add_filter( 'redirect_canonical', static fn( $r ) => get_query_var( 'empire_feed' ) ? false : $r );
	}

	public static function rewrites(): void {
		add_rewrite_rule( '^showtimes\.json$', 'index.php?empire_feed=json', 'top' );
		add_rewrite_rule( '^showtimes\.ics$', 'index.php?empire_feed=ics', 'top' );
		add_rewrite_rule( '^llms\.txt$', 'index.php?empire_feed=llms', 'top' );
	}

	public static function url( string $what ): string {
		return home_url( array( 'json' => '/showtimes.json', 'ics' => '/showtimes.ics', 'llms' => '/llms.txt' )[ $what ] );
	}

	public static function robots( string $out, $public ): string {
		if ( ! $public ) {
			return $out;
		}
		$path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		return $out . "Disallow: {$path}order-desk/\n";
	}

	public static function serve(): void {
		$feed = (string) get_query_var( 'empire_feed' );
		$ics  = (string) get_query_var( 'empire_ics' );
		if ( '' === $feed && '' === $ics ) {
			return;
		}
		if ( $ics ) {
			self::one_ics( $ics );
		} elseif ( 'json' === $feed ) {
			self::send( 'application/json', wp_json_encode( self::json(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), array( 'Access-Control-Allow-Origin: *' ) );
		} elseif ( 'ics' === $feed ) {
			self::send( 'text/calendar', self::calendar( self::showtime_events( Showtimes::upcoming( 30 ) ), 'Empire Theatre showtimes' ) );
		} elseif ( 'llms' === $feed ) {
			self::send( 'text/plain', self::llms() );
		}
	}

	private static function send( string $type, string $body, array $headers = array(), string $filename = '' ): void {
		status_header( 200 );
		header( 'Content-Type: ' . $type . '; charset=utf-8' );
		header( 'Cache-Control: public, max-age=300' );
		header( 'X-Robots-Tag: noindex' );
		if ( $filename ) {
			header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		}
		foreach ( $headers as $h ) {
			header( $h );
		}
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput
		exit;
	}

	/* ----------------------------------------------------------------- JSON */

	public static function json(): array {
		$b     = (array) Settings::get( 'business' );
		$films = array();
		foreach ( Showtimes::upcoming( 14, true ) as $s ) {
			$fid = $s['film_id'];
			if ( ! isset( $films[ $fid ] ) ) {
				$f             = Films::get( $fid, false );
				$films[ $fid ] = array(
					'id'          => $fid,
					'title'       => $f['title'],
					'title_en'    => 'en' !== $f['language'] && $f['title_en'] ? $f['title_en'] : null,
					'url'         => $f['url'],
					'rating'      => $f['rating'] ?: null,
					'runtime_min' => $f['runtime'],
					'genres'      => $f['genres'],
					'language'    => $f['language'],
					'language_note' => Films::language_label( $f, 'en' ) ?: null,
					'poster'      => $f['poster'],
					'trailer'     => $f['trailer_url'] ?: null,
					'synopsis'    => $f['synopsis'] ?: null,
					'showtimes'   => array(),
				);
			}
			$films[ $fid ]['showtimes'][] = array(
				'start'       => $s['iso'],
				'status'      => $s['status'],
				'label'       => $s['label'] ?: null,
				'price_group' => $s['price_group'] ?: 'general',
				'calendar'    => FilmBlocks::ics_url( 'showtime-' . $s['id'] ),
			);
		}
		$coming = array();
		foreach ( Films::list( 'coming_soon', 10 ) as $id ) {
			$f        = Films::get( $id, false );
			$coming[] = array( 'title' => $f['title'], 'url' => $f['url'], 'opens' => FilmBlocks::opens( $id ) ?: null, 'poster' => $f['poster'] );
		}
		$prices = array();
		foreach ( SiteInfo::ticket_groups() as $g ) {
			$prices[] = array( 'group' => $g['key'], 'label' => $g['label'], 'before_tax' => $g['price_cents'] / 100, 'with_tax' => $g['total_cents'] / 100 );
		}
		return array(
			'theatre'   => array(
				'name'      => $b['name'],
				'url'       => home_url( '/' ),
				'phone'     => $b['phone'],
				'address'   => $b['address'],
				'timezone'  => wp_timezone_string(),
				'screens'   => 1,
			),
			'generated' => Time::iso( Time::now() ),
			'currency'  => 'CAD',
			'tickets'   => array(
				'prices'         => $prices,
				'matinee_before' => Settings::get( 'tickets.matinee_confirmed' ) ? Settings::get( 'tickets.matinee_before' ) : null,
				'payment'        => 'At the box office: cash, debit, Visa, Mastercard, tap.',
			),
			'films'     => array_values( $films ),
			'coming'    => $coming,
		);
	}

	/* ------------------------------------------------------------------ ICS */

	private static function esc( string $s ): string {
		return str_replace( array( '\\', ';', ',', "\r\n", "\n" ), array( '\\\\', '\\;', '\\,', '\\n', '\\n' ), $s );
	}

	/** Fold lines at 75 octets as RFC 5545 asks. */
	private static function fold( string $line ): string {
		$out = '';
		while ( strlen( $line ) > 75 ) {
			$cut = 75;
			while ( $cut > 0 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) {
				--$cut; // Never split a UTF-8 character.
			}
			$out .= substr( $line, 0, $cut ) . "\r\n ";
			$line = substr( $line, $cut );
		}
		return $out . $line;
	}

	private static function utc( \DateTimeImmutable $dt ): string {
		return $dt->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Ymd\THis\Z' );
	}

	/** @param array $events [{uid, start, end, title, description, url, cancelled}] */
	private static function calendar( array $events, string $name ): string {
		$b     = (array) Settings::get( 'business' );
		$loc   = $b['name'] . ', ' . $b['address']['street'] . ', ' . $b['address']['city'] . ', ' . $b['address']['region'] . ' ' . $b['address']['postal'];
		$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$lines = array( 'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Empire Theatre Cochrane//Empire plugin//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:' . self::esc( $name ), 'X-WR-TIMEZONE:' . wp_timezone_string() );
		foreach ( $events as $e ) {
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:' . $e['uid'] . '@' . $host;
			$lines[] = 'DTSTAMP:' . self::utc( Time::now() );
			$lines[] = 'DTSTART:' . self::utc( $e['start'] );
			$lines[] = 'DTEND:' . self::utc( $e['end'] );
			$lines[] = 'SUMMARY:' . self::esc( $e['title'] );
			$lines[] = 'LOCATION:' . self::esc( $loc );
			$lines[] = 'URL:' . $e['url'];
			if ( $e['description'] ) {
				$lines[] = 'DESCRIPTION:' . self::esc( $e['description'] );
			}
			$lines[] = 'STATUS:' . ( $e['cancelled'] ? 'CANCELLED' : 'CONFIRMED' );
			$lines[] = 'END:VEVENT';
		}
		$lines[] = 'END:VCALENDAR';
		return implode( "\r\n", array_map( array( self::class, 'fold' ), $lines ) ) . "\r\n";
	}

	private static function showtime_events( array $rows ): array {
		$out   = array();
		$films = array();
		foreach ( $rows as $s ) {
			$fid           = $s['film_id'];
			$films[ $fid ] = $films[ $fid ] ?? Films::get( $fid, false );
			$f             = $films[ $fid ];
			$start         = Time::parse( $s['starts_at'] );
			$out[]         = array(
				'uid'         => 'showtime-' . $s['id'],
				'start'       => $start,
				'end'         => $start->modify( '+' . ( max( 60, (int) $f['runtime'] ?: 120 ) + 15 ) . ' minutes' ),
				'title'       => $f['title'] . ( $f['rating'] ? ' (' . $f['rating'] . ')' : '' ) . ' · Empire Theatre',
				'description' => trim( ( Films::language_label( $f, 'en' ) ? Films::language_label( $f, 'en' ) . "\n" : '' ) . ( $s['label'] ? $s['label'] . "\n" : '' ) . $f['url'] ),
				'url'         => $f['url'],
				'cancelled'   => 'cancelled' === $s['status'],
			);
		}
		return $out;
	}

	private static function one_ics( string $key ): void {
		if ( ! preg_match( '/^(showtime|film|event)-(\d+)$/', $key, $m ) ) {
			status_header( 404 );
			exit;
		}
		$id     = (int) $m[2];
		$events = array();
		$name   = 'Empire Theatre';
		if ( 'showtime' === $m[1] ) {
			$s = Showtimes::get( $id );
			if ( $s && 'publish' === get_post_status( $s['film_id'] ) ) {
				$events = self::showtime_events( array( $s ) );
				$name   = Films::title( (int) $s['film_id'] );
			}
		} elseif ( 'film' === $m[1] && FilmType::POST_TYPE === get_post_type( $id ) && 'publish' === get_post_status( $id ) ) {
			$events = self::showtime_events( Showtimes::for_film( $id, false, false ) );
			$name   = Films::title( $id );
		} elseif ( 'event' === $m[1] ) {
			$e = Events::get( $id );
			if ( $e && 'publish' === $e['status'] && ( $start = Time::parse( $e['starts'] ) ) ) {
				$events = array(
					array(
						'uid'         => 'event-' . $id,
						'start'       => $start,
						'end'         => $e['ends'] ? ( Time::parse( $e['ends'] ) ?: $start->modify( '+2 hours' ) ) : $start->modify( '+2 hours' ),
						'title'       => $e['title'] . ' · Empire Theatre',
						'description' => trim( $e['summary'] . "\n" . $e['url'] ),
						'url'         => $e['url'],
						'cancelled'   => 'cancelled' === $e['event_status'],
					),
				);
				$name = $e['title'];
			}
		}
		if ( ! $events ) {
			status_header( 404 );
			exit;
		}
		self::send( 'text/calendar', self::calendar( $events, $name ), array(), sanitize_title( $name ) . '.ics' );
	}

	/* ------------------------------------------------------------- llms.txt */

	public static function llms(): string {
		$b    = (array) Settings::get( 'business' );
		$a    = $b['address'];
		$out  = array();
		$out[] = '# ' . $b['name'];
		$out[] = '';
		$out[] = '> One-screen movie theatre with its own kitchen, ice cream window and arcade in ' . $a['city'] . ', Ontario, Canada. Also live shows, PlayStation parties, private screenings and birthdays. Service in English and French.';
		$out[] = '';
		$out[] = '## Key facts';
		$out[] = '';
		$out[] = '- Address: ' . $a['street'] . ', ' . $a['city'] . ', ' . $a['region'] . ' ' . $a['postal'];
		$out[] = '- Phone: ' . $b['phone'];
		if ( $b['email'] ) {
			$out[] = '- Email: ' . $b['email'];
		}
		$prices = array();
		foreach ( SiteInfo::ticket_groups() as $g ) {
			$prices[] = $g['label'] . ' ' . Money::format( $g['total_cents'] ) . ' (' . Money::format( $g['price_cents'] ) . ' + HST)';
		}
		$out[] = '- Movie tickets, tax included: ' . implode( '; ', $prices ) . '. Pay at the box office: cash, debit, Visa, Mastercard or tap.';
		$out[] = '- Food: eat in (limited seating) or take out. ' . ( Orders::state()['enabled'] ? 'Online pickup ordering: ' . View::page_url( 'order', 'en' ) . ' (pay at pickup).' : 'Phone orders for pickup.' );
		if ( Settings::get( 'hours.confirmed' ) ) {
			$out[] = '- Hours change weekly; see ' . View::page_url( 'visit', 'en' );
		} else {
			$out[] = '- Hours: call ' . $b['phone'] . ' or check showtimes; the website lists each show.';
		}
		$out[] = '';
		$out[] = '## Now playing';
		$out[] = '';
		$now = Films::list( 'now_playing', 10 );
		if ( ! $now ) {
			$out[] = '- (No films scheduled right now.)';
		}
		foreach ( $now as $id ) {
			$f     = Films::get( $id );
			$out[] = '- [' . $f['title'] . '](' . $f['url'] . ')' . ( $f['rating'] ? ' (' . $f['rating'] . ')' : '' ) . ( Films::language_label( $f, 'en' ) ? ', ' . Films::language_label( $f, 'en' ) : '' ) . ': ' . str_replace( "\n", '; ', Showtimes::describe( array_filter( $f['showtimes'], static fn( $s ) => 'cancelled' !== $s['status'] ) ) );
		}
		$soon = Films::list( 'coming_soon', 10 );
		if ( $soon ) {
			$out[] = '';
			$out[] = '## Coming soon';
			$out[] = '';
			foreach ( $soon as $id ) {
				$o     = FilmBlocks::opens( $id );
				$out[] = '- [' . Films::title( $id ) . '](' . get_permalink( $id ) . ')' . ( $o ? ', opens ' . $o : '' );
			}
		}
		$events = Events::upcoming( 10 );
		if ( $events ) {
			$out[] = '';
			$out[] = '## Live events';
			$out[] = '';
			foreach ( $events as $e ) {
				$out[] = '- [' . $e['title'] . '](' . $e['url'] . '), ' . $e['starts'];
			}
		}
		$out[] = '';
		$out[] = '## Pages';
		$out[] = '';
		foreach ( array( 'movies' => 'Movies and showtimes', 'menu' => 'Kitchen and ice cream menu with prices', 'events' => 'Live events', 'parties' => 'Parties and private bookings', 'visit' => 'Address, hours and ticket prices' ) as $k => $label ) {
			$out[] = '- [' . $label . '](' . View::page_url( $k, 'en' ) . ')';
		}
		$out[] = '- French: add /fr/ after the domain on any page, e.g. ' . home_url( '/fr/' );
		$out[] = '';
		$out[] = '## Machine-readable';
		$out[] = '';
		$out[] = '- [Showtimes JSON, next 14 days](' . self::url( 'json' ) . ')';
		$out[] = '- [Showtimes calendar (.ics)](' . self::url( 'ics' ) . ')';
		$out[] = '- [Printable menu, PDF (English)](' . \Empire\Menu\MenuPdf::url( 'en' ) . '), [French](' . \Empire\Menu\MenuPdf::url( 'fr' ) . ')';
		$out[] = '- [Sitemap](' . home_url( '/wp-sitemap.xml' ) . ')';
		return implode( "\n", $out ) . "\n";
	}
}
