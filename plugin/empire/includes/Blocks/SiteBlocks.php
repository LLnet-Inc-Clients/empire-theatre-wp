<?php
/**
 * Site-wide blocks: header, footer, hero, notices, events, tickets, visit, hours.
 *
 * @package Empire
 */

namespace Empire\Blocks;

use Empire\Events;
use Empire\Films\Films;
use Empire\Films\Showtimes;
use Empire\I18n;
use Empire\Orders\Orders;
use Empire\Settings;
use Empire\SiteInfo;
use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class SiteBlocks {

	/* ---------------------------------------------------------------- chrome */

	private static function nav_items(): array {
		return array(
			array( 'movies', View::t( 'Movies' ), View::page_url( 'movies' ) ),
			array( 'events', View::t( 'Live events' ), View::page_url( 'events' ) ),
			array( 'menu', View::t( 'Menu' ), View::page_url( 'menu' ) ),
			array( 'icecream', View::t( 'Ice cream' ), View::page_url( 'menu' ) . '#icecream' ),
			array( 'parties', View::t( 'Parties' ), View::page_url( 'parties' ) ),
			array( 'visit', View::t( 'Visit' ), View::page_url( 'visit' ) ),
		);
	}

	private static function current_path(): string {
		return untrailingslashit( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH ) ); // phpcs:ignore
	}

	private static function nav( string $class ): string {
		$here = self::current_path();
		$out  = '<nav class="' . esc_attr( $class ) . '" aria-label="' . esc_attr( View::t( 'Main' ) ) . '"><ul>';
		foreach ( self::nav_items() as [ $key, $label, $url ] ) {
			$path    = untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) );
			$current = 'icecream' !== $key && '' !== $path && $path === $here;
			$out    .= '<li><a href="' . esc_url( $url ) . '"' . ( $current ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a></li>';
		}
		return $out . '</ul></nav>';
	}

	private static function order_pill( string $size = '' ): string {
		$state = Orders::state();
		if ( $state['enabled'] ) {
			// The header has little room, so French gets the short form.
			return View::pill( View::page_url( 'order' ), 'fr' === View::lang() ? 'Commander' : View::t( 'Order for pickup' ), 'blue' . ( $size ? ' ' . $size : '' ) );
		}
		return '<a class="empire-pill is-blue' . ( $size ? ' ' . esc_attr( $size ) : '' ) . '" href="' . esc_url( View::tel() ) . '">' . View::icon( 'phone' ) . '<span>' . esc_html( View::phone() ) . '</span></a>';
	}

	public static function header( array $a ): string {
		$home = esc_url( View::home_url() );
		return '<div ' . Blocks::wrap( 'empire-header', $a ) . '><div class="empire-header__in">'
			. '<a class="empire-header__logo" href="' . $home . '" aria-label="' . esc_attr( Settings::get( 'business.name' ) . ', ' . View::t( 'home' ) ) . '">' . View::logo( 52 ) . '</a>'
			. self::nav( 'empire-nav empire-nav--wide' )
			. self::languages( array() )
			. self::order_pill( 'is-small' )
			. '<details class="empire-burger"><summary aria-label="' . esc_attr( View::t( 'Menu' ) ) . '">' . View::icon( 'menu' ) . '<span>' . View::e( 'Menu' ) . '</span></summary>'
			. self::nav( 'empire-nav empire-nav--narrow' ) . '</details>'
			. '</div></div>';
	}

	public static function footer( array $a ): string {
		$b       = (array) Settings::get( 'business' );
		$addr    = $b['address'];
		$links   = array();
		foreach ( (array) $b['social'] as $net => $url ) {
			if ( $url ) {
				$links[] = '<a href="' . esc_url( $url ) . '" rel="me noopener">' . esc_html( ucfirst( (string) $net ) ) . '</a>';
			}
		}
		if ( ! empty( $b['donate_url'] ) ) {
			$links[] = '<a href="' . esc_url( $b['donate_url'] ) . '" rel="noopener">' . View::e( 'Help keep movies in northern Ontario: donate' ) . '</a>';
		}
		if ( self::has_story() ) {
			$links[] = '<a href="' . esc_url( View::page_url( 'story' ) ) . '">' . View::e( 'Our story' ) . '</a>';
		}
		$privacy = get_privacy_policy_url();
		if ( $privacy ) {
			$links[] = '<a href="' . esc_url( I18n::url( $privacy ) ) . '">' . View::e( 'Privacy' ) . '</a>';
		}
		return '<div ' . Blocks::wrap( 'empire-footer', $a ) . '>' . self::checker( array() )
			. '<div class="empire-footer__band"><div class="empire-footer__in">'
			. '<a href="' . esc_url( View::home_url() ) . '" aria-label="' . esc_attr( $b['name'] ) . '">' . View::logo( 34 ) . '</a>'
			. '<p class="empire-footer__addr">' . esc_html( $addr['street'] . ', ' . $addr['city'] . ', ' . $addr['region'] . ' ' . $addr['postal'] ) . '<br><a href="' . esc_url( View::tel() ) . '">' . esc_html( $b['phone'] ) . '</a>'
			. ( $b['email'] ? ' · <a href="mailto:' . esc_attr( $b['email'] ) . '">' . esc_html( $b['email'] ) . '</a>' : '' ) . '</p>'
			. ( $b['footer_note'] ? '<p>' . esc_html( $b['footer_note'] ) . '</p>' : '' )
			. ( $links ? '<p class="empire-footer__links">' . implode( ' · ', $links ) . '</p>' : '' )
			. '<p class="empire-footer__copy">© ' . esc_html( Time::now()->format( 'Y' ) . ' ' . $b['name'] ) . '</p>'
			. '</div></div></div>';
	}

	public static function logo( array $a ): string {
		return '<a ' . Blocks::wrap( 'empire-logo-link', $a ) . ' href="' . esc_url( View::home_url() ) . '" aria-label="' . esc_attr( Settings::get( 'business.name' ) ) . '">' . View::logo( max( 16, (int) ( $a['height'] ?? 52 ) ) ) . '</a>';
	}

	public static function languages( array $a ): string {
		$current = ( is_ssl() ? 'https://' : 'http://' ) . sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ?? '' ) ) . (string) strtok( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), '?' ); // phpcs:ignore
		$short   = array( 'en' => 'EN', 'fr' => 'FR', 'crm' => 'Cree' );
		$out     = '<ul ' . Blocks::wrap( 'empire-lang', $a, array( 'aria-label' => View::t( 'Language' ) ) ) . '>';
		foreach ( I18n::available() as $lang ) {
			$is   = I18n::lang() === $lang;
			$out .= '<li><a href="' . esc_url( I18n::url( $current, $lang ) ) . '" hreflang="' . esc_attr( I18n::LANGS[ $lang ]['html'] ) . '" lang="' . esc_attr( I18n::LANGS[ $lang ]['html'] ) . '" title="' . esc_attr( I18n::LANGS[ $lang ]['name'] ) . '"' . ( $is ? ' aria-current="true"' : '' ) . '>' . esc_html( $short[ $lang ] ) . '</a></li>';
		}
		return $out . '</ul>';
	}

	public static function checker( array $a ): string {
		return '<div ' . Blocks::wrap( 'empire-checker', $a, array( 'aria-hidden' => 'true' ) ) . '></div>';
	}

	public static function notices( array $a ): string {
		$n = SiteInfo::active_notices();
		if ( ! $n ) {
			return '';
		}
		$fr  = 'fr' === View::lang();
		$out = '<div ' . Blocks::wrap( 'empire-notices', $a ) . '>';
		foreach ( $n as $notice ) {
			$text = $fr && ! empty( $notice['text_fr'] ) ? $notice['text_fr'] : $notice['text'];
			$out .= '<p class="empire-notice is-' . esc_attr( $notice['level'] ) . '" role="status">' . esc_html( $text )
				. ( ! empty( $notice['link'] ) ? ' <a href="' . esc_url( $notice['link'] ) . '">' . View::e( 'More' ) . '</a>' : '' ) . '</p>';
		}
		return $out . '</div>';
	}

	/* ------------------------------------------------------------------ hero */

	/** "Tonight: Film at 7 pm & 10 pm." from the next day with shows. */
	public static function next_shows_line(): string {
		$rows = array_values( array_filter( Showtimes::upcoming( 8 ), static fn( $r ) => 'scheduled' === $r['status'] || 'sold_out' === $r['status'] ) );
		if ( ! $rows ) {
			return '';
		}
		$day   = substr( $rows[0]['starts_at'], 0, 10 );
		$films = array();
		foreach ( $rows as $r ) {
			if ( substr( $r['starts_at'], 0, 10 ) !== $day ) {
				break;
			}
			$dt                          = Time::parse( $r['starts_at'] );
			$films[ $r['film_id'] ][]    = View::time( $dt );
		}
		$parts = array();
		foreach ( array_slice( $films, 0, 2, true ) as $film_id => $times ) {
			$and     = 'fr' === View::lang() ? ' et ' : ' & ';
			$last    = array_pop( $times );
			$list    = $times ? implode( ', ', $times ) . $and . $last : $last;
			$parts[] = '<a href="' . esc_url( get_permalink( $film_id ) ) . '">' . esc_html( Films::title( $film_id, View::lang() ) ) . '</a> ' . esc_html( ( 'fr' === View::lang() ? 'à ' : 'at ' ) . $list );
		}
		$first = Time::parse( $rows[0]['starts_at'] );
		if ( Time::today() === $day ) {
			$label = (int) $first->format( 'H' ) >= 17 ? View::t( 'Tonight' ) : View::t( 'Today' );
		} else {
			$label = View::relative_day( $day );
		}
		return '<b>' . esc_html( $label ) . ':</b> ' . implode( '; ', $parts ) . '.';
	}

	/** "Kitchen open until 9 pm." when hours are confirmed and it is open today. */
	public static function kitchen_line(): string {
		if ( ! View::hours_public() ) {
			return '';
		}
		$today = SiteInfo::hours_on( Time::today(), 'kitchen' );
		if ( $today['closed'] ) {
			return View::e( 'Kitchen closed today.' );
		}
		$close = end( $today['ranges'] )[1];
		$now   = Time::now()->format( 'H:i' );
		if ( $close > $today['ranges'][0][0] && $now >= $close ) {
			return '';
		}
		return esc_html( sprintf( View::t( 'Kitchen open until %s.' ), Time::hm_label( $close, View::lang() ) ) ) . View::placeholder_badge( Settings::get( 'hours.confirmed' ) ? '' : 'hours not confirmed' );
	}

	public static function hero( array $a ): string {
		$fr      = 'fr' === View::lang();
		$heading = $fr && ! empty( $a['headingFr'] ) ? $a['headingFr'] : ( $a['heading'] ?? '' );
		$img     = (int) ( $a['imageId'] ?? 0 );
		$line    = trim( self::next_shows_line() . ' ' . self::kitchen_line() );
		$order   = Orders::state()['enabled']
			? View::pill( View::page_url( 'order' ), View::t( 'Order food for pickup' ), 'blue' )
			: View::pill( View::page_url( 'menu' ), View::t( 'See the menu' ), 'blue' );
		return '<section ' . Blocks::wrap( 'empire-hero' . ( $img ? '' : ' is-plain' ), $a ) . '>'
			. ( $img ? View::image( $img, '1536x1536', 'empire-hero__img', array( 'loading' => 'eager', 'fetchpriority' => 'high', 'sizes' => '100vw', 'max_width' => 1536 ) ) : '' )
			. '<div class="empire-hero__in"><div class="empire-hero__card">'
			. '<h1 class="empire-hd">' . esc_html( $heading ) . '</h1>'
			. ( $line ? '<p class="empire-hero__line">' . $line . '</p>' : '' )
			. '<div class="empire-row">' . View::pill( View::page_url( 'movies' ), View::t( 'See showtimes' ), 'red' ) . $order . '</div>'
			. '</div></div></section>';
	}

	/* ---------------------------------------------------------------- events */

	private static function event_when( array $e ): string {
		$start = Time::parse( $e['starts'] );
		if ( ! $start ) {
			return '';
		}
		$out = View::date_long( $start ) . ' · ' . View::time( $start );
		$end = $e['ends'] ? Time::parse( $e['ends'] ) : null;
		if ( $end && $end->format( 'Y-m-d' ) !== $start->format( 'Y-m-d' ) ) {
			$out .= ' – ' . View::date_long( $end );
		}
		return $out;
	}

	private static function event_text( array $e, string $field ): string {
		return 'fr' === View::lang() && ! empty( $e[ $field . '_fr' ] ) ? $e[ $field . '_fr' ] : $e[ $field ];
	}

	private static function event_price( array $e ): string {
		if ( null === $e['price_cents'] ) {
			return '';
		}
		if ( 0 === $e['price_cents'] ) {
			return View::t( 'Free' );
		}
		return \Empire\Util\Money::format( \Empire\Util\Money::with_hst( $e['price_cents'] ), View::lang() );
	}

	private static function event_buttons( array $e, bool $more = true ): string {
		$price = self::event_price( $e );
		$out   = '';
		if ( 'cancelled' === $e['event_status'] ) {
			return '<p class="empire-badge is-red">' . View::e( 'Cancelled' ) . '</p>';
		}
		if ( $e['ticket_url'] ) {
			$out .= View::pill( $e['ticket_url'], View::t( 'Get tickets' ) . ( $price ? ' · ' . $price : '' ), 'gold' );
		} elseif ( $price ) {
			$out .= '<span class="empire-badge is-gold">' . esc_html( View::t( 'Tickets' ) . ' ' . $price . ' · ' . View::t( 'at the box office' ) ) . '</span>';
		}
		if ( $more ) {
			$out .= View::pill( $e['url'], View::t( 'Details' ), 'ghost-light' );
		}
		return $out;
	}

	public static function event_banner( array $a ): string {
		$e = Events::upcoming( 1 )[0] ?? null;
		if ( ! $e ) {
			return '';
		}
		$img = get_post_thumbnail_id( $e['id'] );
		return '<section ' . Blocks::wrap( 'empire-event-banner', $a, array( 'aria-label' => View::t( 'Live event' ) ) ) . '><div class="empire-wrap empire-event-banner__in">'
			. ( $img ? View::image( $img, 'large', 'empire-event-banner__img' ) : '' )
			. '<div class="empire-stack">'
			. '<p class="empire-eyebrow is-gold">' . View::e( 'Live at the Empire' ) . '</p>'
			. '<h2 class="empire-hd"><a href="' . esc_url( $e['url'] ) . '">' . esc_html( self::event_text( $e, 'title' ) ) . '</a></h2>'
			. '<p class="empire-event-banner__when">' . esc_html( self::event_when( $e ) ) . '</p>'
			. ( self::event_text( $e, 'summary' ) ? '<p class="empire-muted-light">' . esc_html( self::event_text( $e, 'summary' ) ) . '</p>' : '' )
			. '<div class="empire-row">' . self::event_buttons( $e ) . View::pill( View::page_url( 'events' ), View::t( 'All live events' ), 'ghost-light' ) . '</div>'
			. '</div></div></section>';
	}

	public static function events( array $a ): string {
		$list = Events::upcoming( 30 );
		$out  = '<div ' . Blocks::wrap( 'empire-events', $a ) . '>';
		if ( ! $list ) {
			return $out . '<p class="empire-empty">' . View::e( 'No live shows are booked right now. Check back soon!' ) . '</p></div>';
		}
		foreach ( $list as $e ) {
			$img  = get_post_thumbnail_id( $e['id'] );
			$out .= '<article class="empire-card empire-event-card">'
				. ( $img ? '<a href="' . esc_url( $e['url'] ) . '" tabindex="-1" aria-hidden="true">' . View::image( $img, 'medium_large', 'empire-card__img' ) . '</a>' : '' )
				. '<div class="empire-card__body"><p class="empire-eyebrow is-red">' . esc_html( self::event_when( $e ) ) . '</p>'
				. '<h2 class="empire-card__title"><a href="' . esc_url( $e['url'] ) . '">' . esc_html( self::event_text( $e, 'title' ) ) . '</a></h2>'
				. ( self::event_text( $e, 'summary' ) ? '<p>' . esc_html( self::event_text( $e, 'summary' ) ) . '</p>' : '' )
				. ( 'cancelled' === $e['event_status'] ? '<p class="empire-badge is-red">' . View::e( 'Cancelled' ) . '</p>' : ( self::event_price( $e ) ? '<p class="empire-muted">' . esc_html( View::t( 'Tickets' ) . ' ' . self::event_price( $e ) ) . '</p>' : '' ) )
				. '</div></article>';
		}
		return $out . '</div>';
	}

	public static function event_details( array $a ): string {
		$id = (int) ( $a['eventId'] ?? 0 ) ?: (int) get_the_ID();
		$e  = Events::get( $id );
		if ( ! $e ) {
			return '';
		}
		$img   = get_post_thumbnail_id( $id );
		$start = Time::parse( $e['starts'] );
		$cal   = $start ? FilmBlocks::calendar_links( 'event-' . $id, self::event_text( $e, 'title' ), $start, $e['ends'] ? Time::parse( $e['ends'] ) : $start->modify( '+2 hours' ), $e['url'] ) : '';
		return '<article ' . Blocks::wrap( 'empire-detail empire-event', $a ) . '><div class="empire-wrap empire-detail__top">'
			. ( $img ? View::image( $img, 'large', 'empire-detail__img', array( 'loading' => 'eager' ) ) : '' )
			. '<div class="empire-stack">'
			. '<p class="empire-eyebrow is-red">' . View::e( 'Live at the Empire' ) . '</p>'
			. '<h1 class="empire-hd">' . esc_html( self::event_text( $e, 'title' ) ) . '</h1>'
			. '<p class="empire-lead">' . esc_html( self::event_when( $e ) ) . '</p>'
			. ( $e['performer'] ? '<p>' . esc_html( $e['performer'] ) . '</p>' : '' )
			. ( self::event_text( $e, 'summary' ) ? '<p class="empire-lead">' . esc_html( self::event_text( $e, 'summary' ) ) . '</p>' : '' )
			. ( $e['description'] && 'fr' !== View::lang() ? wpautop( esc_html( $e['description'] ) ) : '' )
			. '<div class="empire-row">' . self::event_buttons( $e, false ) . '</div>'
			. $cal . FilmBlocks::share( $e['url'], self::event_text( $e, 'title' ) )
			. '</div></div></article>';
	}

	/* --------------------------------------------------------- tickets/visit */

	public static function tickets( array $a ): string {
		$groups = SiteInfo::ticket_groups( View::lang() );
		$rows   = '';
		foreach ( $groups as $g ) {
			$rows .= '<tr><th scope="row">' . esc_html( $g['label'] ) . '</th><td class="empire-muted">' . esc_html( sprintf( View::t( '%s + HST' ), View::money( $g['price_cents'] ) ) ) . '</td><td class="empire-price">' . esc_html( View::money_short( $g['total_cents'] ) ) . '</td></tr>';
		}
		$notes = array();
		if ( Settings::get( 'tickets.matinee_confirmed' ) ) {
			$notes[] = sprintf( View::t( 'Matinee prices for shows before %s.' ), Time::hm_label( (string) Settings::get( 'tickets.matinee_before' ), View::lang() ) );
		}
		if ( Settings::get( 'tickets.tuesday_all_day' ) ) {
			$notes[] = View::t( 'Tuesday prices for every show on Tuesdays.' );
		}
		$notes[] = View::t( 'Pay at the box office: cash, debit, Visa, Mastercard or tap.' );
		return '<div ' . Blocks::wrap( 'empire-tickets', $a, array( 'id' => 'tickets' ) ) . '>'
			. ( ( $a['heading'] ?? true ) ? '<h2 class="empire-hd empire-h2">' . View::e( 'Movie tickets' ) . '</h2>' : '' )
			. '<table class="empire-table"><caption class="screen-reader-text">' . View::e( 'Ticket prices before tax and with tax' ) . '</caption>'
			. '<thead class="screen-reader-text"><tr><th scope="col">' . View::e( 'Ticket' ) . '</th><th scope="col">' . View::e( 'Before tax' ) . '</th><th scope="col">' . View::e( 'With tax' ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table>'
			. '<p class="empire-small empire-muted">' . esc_html( implode( ' ', $notes ) ) . ( Settings::get( 'tickets.matinee_confirmed' ) ? '' : View::placeholder_badge( 'matinee rule not confirmed' ) ) . '</p></div>';
	}

	private static function range_text( array $ranges ): string {
		$parts = array();
		foreach ( $ranges as [ $o, $c ] ) {
			$parts[] = Time::hm_label( $o, View::lang() ) . '–' . Time::hm_label( $c, View::lang() );
		}
		return implode( ', ', $parts );
	}

	public static function visit( array $a ): string {
		$b     = (array) Settings::get( 'business' );
		$addr  = $b['address'];
		$q     = rawurlencode( $b['name'] . ', ' . $addr['street'] . ', ' . $addr['city'] . ', ' . $addr['region'] . ' ' . $addr['postal'] );
		$today = '';
		if ( View::hours_public() ) {
			$bits = array();
			foreach ( array( 'theatre' => 'Box office', 'kitchen' => 'Kitchen', 'icecream' => 'Ice cream' ) as $area => $label ) {
				$h      = SiteInfo::hours_on( Time::today(), $area );
				$bits[] = View::t( $label ) . ' ' . ( $h['closed'] ? View::t( 'closed' ) : self::range_text( $h['ranges'] ) );
			}
			$today = '<p>' . esc_html( View::t( 'Today' ) . ': ' . implode( ' · ', $bits ) ) . View::placeholder_badge( Settings::get( 'hours.confirmed' ) ? '' : 'hours not confirmed' ) . '</p>';
		} else {
			$today = '<p>' . esc_html( sprintf( View::t( 'Call %s for today’s hours.' ), $b['phone'] ) ) . '</p>';
		}
		$img = (int) ( $a['imageId'] ?? 0 );
		return '<div ' . Blocks::wrap( 'empire-visit empire-stack', $a ) . '>'
			. ( $img ? View::image( $img, 'large', 'empire-visit__img', array( 'sizes' => '(max-width: 800px) 100vw, 760px', 'max_width' => 1024 ) ) : '' )
			. ( ( $a['heading'] ?? true ) ? '<h2 class="empire-hd empire-h2">' . View::e( 'Visit' ) . '</h2>' : '' )
			. '<p class="empire-lead">' . esc_html( $addr['street'] . ', ' . $addr['city'] . ', Ontario ' . $addr['postal'] ) . '</p>'
			. '<p class="empire-lead"><a href="' . esc_url( View::tel() ) . '">' . esc_html( $b['phone'] ) . '</a></p>'
			. $today
			. '<p class="empire-muted">' . View::e( 'Eat in (limited seating) or take out.' ) . '<br>' . View::e( 'Cash, debit, Visa, Mastercard and tap.' ) . '</p>'
			. '<div class="empire-row">' . View::pill( 'https://www.google.com/maps/search/?api=1&query=' . $q, View::t( 'Get directions' ), 'red', array( 'rel' => 'noopener' ) ) . '</div>'
			. ( $img && self::has_story() ? '<p><a href="' . esc_url( View::page_url( 'story' ) ) . '"><b>' . View::e( 'Here since 1954: read our story' ) . '</b></a></p>' : '' )
			. '</div>';
	}

	/* ----------------------------------------------------------------- story */

	private static function has_story(): bool {
		return '' !== trim( (string) Settings::get( 'story.body', '' ) );
	}

	/** Paragraphs separated by blank lines, single line breaks kept. */
	private static function paragraphs( string $text ): string {
		$out = '';
		foreach ( preg_split( '/\R\s*\R/u', trim( $text ) ) as $p ) {
			if ( '' !== trim( $p ) ) {
				$out .= '<p>' . nl2br( esc_html( trim( $p ) ), false ) . '</p>';
			}
		}
		return $out;
	}

	public static function story( array $a ): string {
		$s    = (array) Settings::get( 'story', array() );
		$fr   = 'fr' === View::lang();
		$pick = static fn( string $k ): string => (string) ( $fr && ! empty( $s[ $k . '_fr' ] ) ? $s[ $k . '_fr' ] : ( $s[ $k ] ?? '' ) );
		$body = $pick( 'body' );
		if ( '' === trim( $body ) ) {
			return '';
		}
		$img   = (int) ( $s['image_id'] ?? 0 );
		$intro = $pick( 'intro' );
		$title = $pick( 'title' );
		$today = $pick( 'today' );
		$byline = array();
		if ( ! empty( $s['credit'] ) ) {
			$byline[] = esc_html( sprintf( View::t( 'By %s' ), $s['credit'] ) );
		}
		if ( ! $fr && ! empty( $s['body_fr'] ) ) {
			$byline[] = esc_html( View::t( 'Translated from the French.' ) ) . ' <a href="' . esc_url( View::page_url( 'story', 'fr' ) ) . '" hreflang="fr" lang="fr">Lire l’original en français</a>';
		}
		$out = '<div ' . Blocks::wrap( 'empire-story', $a ) . '>'
			. '<div class="empire-story__lead' . ( $img ? '' : ' is-plain' ) . '">'
			. ( $img ? View::image( $img, 'large', 'empire-story__img', array( 'sizes' => '(max-width: 800px) 100vw, 560px', 'max_width' => 1024, 'fetchpriority' => 'high' ) ) : '' )
			. '<div class="empire-stack"><p class="empire-eyebrow is-red">' . View::e( 'Since 1954' ) . '</p>'
			. ( $intro ? '<div class="empire-lead">' . self::paragraphs( $intro ) . '</div>' : '' ) . '</div></div>'
			. '<article class="empire-story__article">'
			. ( $title ? '<h2 class="empire-hd empire-h2">' . esc_html( $title ) . '</h2>' : '' )
			. ( $byline ? '<p class="empire-muted empire-story__byline">' . implode( ' · ', $byline ) . '</p>' : '' )
			. self::paragraphs( $body ) . '</article>';
		if ( $today ) {
			$out .= '<section class="empire-story__today"><h2 class="empire-hd empire-h2">' . View::e( 'The Empire today' ) . '</h2>' . self::paragraphs( $today ) . '</section>';
		}
		$gallery = array_filter( array_map( 'intval', (array) ( $s['gallery'] ?? array() ) ) );
		if ( $gallery ) {
			$out .= '<div class="empire-story__gallery">';
			foreach ( $gallery as $id ) {
				$out .= View::image( $id, 'medium_large', '', array( 'sizes' => '(max-width: 700px) 100vw, 360px', 'max_width' => 768, 'loading' => 'lazy' ) );
			}
			$out .= '</div>';
		}
		$scans = array_filter( array_map( 'intval', (array) ( $s['scans'] ?? array() ) ) );
		if ( $scans ) {
			$out .= '<section class="empire-story__scans"><h2 class="empire-hd empire-h3">' . View::e( 'The original article' ) . '</h2><ul>';
			$n = 0;
			foreach ( $scans as $id ) {
				$url = wp_get_attachment_url( $id );
				if ( ! $url ) {
					continue;
				}
				++$n;
				$out .= '<li><a href="' . esc_url( $url ) . '" lang="fr">' . View::image( $id, 'medium', '', array( 'sizes' => '180px', 'max_width' => 300, 'loading' => 'lazy' ) )
					. '<span>' . esc_html( sprintf( View::t( 'Page %d (French)' ), $n ) ) . '</span></a></li>';
			}
			$out .= '</ul></section>';
		}
		return $out . '</div>';
	}

	public static function hours( array $a ): string {
		$area  = $a['area'] ?? 'all';
		$areas = 'all' === $area ? array( 'theatre', 'kitchen', 'icecream' ) : array( $area );
		$names = array( 'theatre' => 'Box office', 'kitchen' => 'Kitchen', 'icecream' => 'Ice cream' );
		if ( ! View::hours_public() ) {
			return '<p ' . Blocks::wrap( 'empire-hours', $a ) . '>' . esc_html( sprintf( View::t( 'Call %s for today’s hours.' ), View::phone() ) ) . '</p>';
		}
		$head = '<tr><th scope="col"><span class="screen-reader-text">' . View::e( 'Day' ) . '</span></th>';
		foreach ( $areas as $ar ) {
			$head .= '<th scope="col">' . View::e( $names[ $ar ] ) . '</th>';
		}
		$head .= '</tr>';
		$rows  = '';
		$weeks = array();
		foreach ( $areas as $ar ) {
			$weeks[ $ar ] = SiteInfo::week( $ar );
		}
		$notes = array();
		foreach ( array_keys( $weeks[ $areas[0] ] ) as $date ) {
			$dt    = Time::parse( $date . ' 12:00' );
			$rows .= '<tr' . ( Time::today() === $date ? ' class="is-today"' : '' ) . '><th scope="row">' . esc_html( View::relative_day( $date ) ) . '</th>';
			foreach ( $areas as $ar ) {
				$h     = $weeks[ $ar ][ $date ];
				$rows .= '<td>' . esc_html( $h['closed'] ? View::t( 'Closed' ) : self::range_text( $h['ranges'] ) ) . ( $h['exception'] ? ' *' : '' ) . '</td>';
				if ( $h['exception'] && $h['note'] ) {
					$notes[ $date ] = '* ' . View::date_short( $dt ) . ': ' . $h['note'];
				}
			}
			$rows .= '</tr>';
		}
		return '<div ' . Blocks::wrap( 'empire-hours', $a ) . '>'
			. View::placeholder_badge( Settings::get( 'hours.confirmed' ) ? '' : 'placeholder hours: not confirmed' )
			. '<table class="empire-table"><caption class="screen-reader-text">' . View::e( 'Opening hours for the next seven days' ) . '</caption><thead>' . $head . '</thead><tbody>' . $rows . '</tbody></table>'
			. ( $notes ? '<p class="empire-small empire-muted">' . esc_html( implode( ' ', $notes ) ) . '</p>' : '' )
			. '</div>';
	}
	/** Offerings in display order, hidden ones left out, in the current language. */
	public static function offerings(): array {
		$fr  = 'fr' === View::lang();
		$out = array();
		foreach ( (array) Settings::get( 'offerings', array() ) as $key => $o ) {
			if ( empty( $o['show'] ) || ( 'donate' === ( $o['action'] ?? '' ) && ! Settings::get( 'business.donate_url' ) ) ) {
				continue;
			}
			$out[ $key ] = array(
				'title'    => (string) ( $fr && ! empty( $o['title_fr'] ) ? $o['title_fr'] : ( $o['title'] ?? '' ) ),
				'text'     => (string) ( $fr && ! empty( $o['text_fr'] ) ? $o['text_fr'] : ( $o['text'] ?? '' ) ),
				'action'   => (string) ( $o['action'] ?? 'none' ),
				'image_id' => (int) ( $o['image_id'] ?? 0 ),
			);
		}
		return $out;
	}

	private static function offering_action( string $action ): string {
		switch ( $action ) {
			case 'call':
				return View::pill( View::tel(), sprintf( View::t( 'Call to book: %s' ), View::phone() ), 'blue' );
			case 'events':
				return View::pill( View::page_url( 'events' ), View::t( 'See live events' ), 'blue' );
			case 'donate':
				return View::pill( (string) Settings::get( 'business.donate_url' ), View::t( 'Donate on GoFundMe' ), 'blue', array( 'rel' => 'noopener', 'target' => '_blank' ) );
		}
		return '';
	}

	public static function parties( array $a ): string {
		$list = self::offerings();
		if ( 'band' === ( $a['layout'] ?? 'full' ) ) {
			$photos = array_values( array_filter( array_column( $list, 'image_id' ) ) );
			$out    = '<section ' . Blocks::wrap( 'empire-parties-band', $a, array( 'aria-labelledby' => 'empire-parties-hd' ) ) . '><div class="empire-wrap empire-parties-band__in">'
				. '<div class="empire-stack"><p class="empire-eyebrow is-pink">' . View::e( 'Private bookings' ) . '</p>'
				. '<h2 class="empire-hd" id="empire-parties-hd">' . View::e( 'Parties, private shows & PlayStation nights' ) . '</h2>'
				. '<ul class="empire-parties-band__list">';
			foreach ( array_slice( $list, 0, 4 ) as $o ) {
				$out .= '<li>' . esc_html( $o['title'] ) . '</li>';
			}
			$out .= '</ul><div class="empire-row">' . View::pill( View::page_url( 'parties' ), View::t( 'Parties & more' ), 'white' ) . View::pill( View::tel(), sprintf( View::t( 'Call %s' ), View::phone() ), 'ghost-light' ) . '</div></div>';
			if ( $photos ) {
				$out .= '<div class="empire-parties-band__photos">';
				foreach ( array_slice( $photos, 0, 3 ) as $id ) {
					$out .= View::image( $id, 'medium_large', '', array( 'sizes' => '(min-width: 900px) 200px, 33vw', 'max_width' => 768 ) );
				}
				$out .= '</div>';
			}
			return $out . '</div></section>';
		}
		$out = '<div ' . Blocks::wrap( 'empire-parties', $a ) . '><div class="empire-wrap empire-parties__grid">';
		foreach ( $list as $key => $o ) {
			$out .= '<article class="empire-card empire-offer empire-offer--' . esc_attr( $key ) . '">'
				. ( $o['image_id'] ? View::image( $o['image_id'], 'medium_large', 'empire-card__img', array( 'sizes' => '(max-width: 700px) 100vw, 400px', 'max_width' => 768 ) ) : '' )
				. '<div class="empire-card__body"><h2 class="empire-card__title">' . esc_html( $o['title'] ) . '</h2>'
				. ( $o['text'] ? '<p>' . esc_html( $o['text'] ) . '</p>' : '' )
				. self::offering_action( $o['action'] ) . '</div></article>';
		}
		return $out . '</div></div>';
	}

	public static function section_title( array $a ): string {
		$fr   = 'fr' === View::lang();
		$text = (string) ( $fr && ! empty( $a['textFr'] ) ? $a['textFr'] : ( $a['text'] ?? '' ) );
		$brow = (string) ( $fr && ! empty( $a['eyebrowFr'] ) ? $a['eyebrowFr'] : ( $a['eyebrow'] ?? '' ) );
		if ( '' === $text ) {
			return '';
		}
		return '<div ' . Blocks::wrap( 'empire-section-title', $a ) . '>' . ( $brow ? '<p class="empire-eyebrow is-red">' . esc_html( $brow ) . '</p>' : '' )
			. '<h2 class="empire-hd">' . esc_html( $text ) . '</h2></div>';
	}
}
