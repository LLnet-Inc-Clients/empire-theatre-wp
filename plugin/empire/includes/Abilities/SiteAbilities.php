<?php
/**
 * Site info, hours, notices, tickets, events and language abilities.
 *
 * @package Empire
 */

namespace Empire\Abilities;

use Empire\Audit;
use Empire\Blocks\View;
use Empire\Events;
use Empire\Films\Films;
use Empire\Films\Showtimes;
use Empire\Films\FilmType;
use Empire\I18n;
use Empire\ImageAlt;
use Empire\Menu\Menu;
use Empire\Settings;
use Empire\Setup;
use Empire\SiteInfo;
use Empire\Util\Money;
use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class SiteAbilities {

	public static function defs(): array {
		$areas = array_merge( Settings::AREAS, array( 'all' ) );
		return array(
			'empire/get-overview'      => array(
				'label'       => 'Theatre overview (start here)',
				'description' => 'What is on today and this week: films now playing and coming soon, today\'s showtimes and hours, active notices, online ordering state, waiting orders, and items still to confirm. Call this first in a conversation.',
				'readonly'    => true,
				'run'         => array( self::class, 'overview' ),
			),
			'empire/get-site-info'     => array(
				'label'       => 'Get site info',
				'description' => 'Business details, weekly hours by area (theatre, kitchen, icecream), holiday exceptions, ticket prices and rules, tax, payment methods and notices.',
				'readonly'    => true,
				'run'         => array( self::class, 'site_info' ),
			),
			'empire/set-hours'         => array(
				'label'       => 'Set regular hours',
				'description' => 'Set the regular weekly hours of the theatre, kitchen, ice cream counter or all three. Read the new week back to the owner first. For one-off days use set-holiday-hours.',
				'cap'         => 'empire_manage_settings',
				'idempotent'  => true,
				'input'       => array(
					'area' => S::enum( 'Which hours.', $areas ),
					'week' => S::week(),
				),
				'required'    => array( 'area', 'week' ),
				'run'         => array( self::class, 'set_hours' ),
			),
			'empire/set-holiday-hours' => array(
				'label'       => 'Set holiday or special hours',
				'description' => 'Override the hours on particular dates (closed, or different times), e.g. Christmas. remove true deletes the override for those dates.',
				'cap'         => 'empire_manage_settings',
				'idempotent'  => true,
				'input'       => array(
					'dates'  => S::list_of( S::date( 'Date' ), 'Dates.', 60 ),
					'areas'  => S::list_of( S::enum( 'Area', $areas ), 'Areas (default all).', 4 ),
					'closed' => S::bool( 'Closed all day.' ),
					'ranges' => S::list_of( array( 'type' => 'array', 'items' => S::hm( 'Time' ), 'minItems' => 2, 'maxItems' => 2 ), 'Open ranges when not closed, e.g. [["12:00","17:00"]].', 3 ),
					'note'   => S::str( 'Shown beside the hours, e.g. "Christmas Day".', array( 'maxLength' => 80 ) ),
					'remove' => S::bool( 'Delete the override for these dates.' ),
				),
				'required'    => array( 'dates' ),
				'run'         => array( self::class, 'holiday' ),
			),
			'empire/post-notice'       => array(
				'label'       => 'Post a notice',
				'description' => 'Show a banner across the site, e.g. "Closed tonight for a private event". Give start and end times so it removes itself. Write a French version too.',
				'input'       => array(
					'text'    => S::str( 'Notice, one or two short sentences.', array( 'maxLength' => 240 ) ),
					'text_fr' => S::str( 'French version.', array( 'maxLength' => 240 ) ),
					'level'   => S::enum( 'info, warning or closed.', SiteInfo::NOTICE_LEVELS ),
					'starts'  => S::datetime( 'Show from (default now)' ),
					'ends'    => S::datetime( 'Remove at' ),
					'link'    => S::str( 'Optional link for "More".', array( 'format' => 'uri' ) ),
				),
				'required'    => array( 'text' ),
				'run'         => array( self::class, 'post_notice' ),
			),
			'empire/clear-notice'      => array(
				'label'       => 'Remove a notice',
				'description' => 'Remove one notice by id (from get-overview), or all of them.',
				'destructive' => true,
				'input'       => array(
					'id'  => S::str( 'Notice id.' ),
					'all' => S::bool( 'Remove every notice.' ),
				),
				'run'         => array( self::class, 'clear_notice' ),
			),
			'empire/set-ticket-price'  => array(
				'label'       => 'Change a ticket price',
				'description' => 'Set a ticket price: child, general, senior, matinee or tuesday. Prefer the tax-included price the owner charges at the till (total, e.g. 14); the before-tax price shown beside it is worked out. Say both back to the owner.',
				'cap'         => 'empire_manage_settings',
				'idempotent'  => true,
				'input'       => array(
					'group' => S::str( 'Group key.', array( 'enum' => array( 'child', 'general', 'senior', 'matinee', 'tuesday' ) ) ),
					'total' => S::price( 'Tax-included price charged at the till, e.g. 14.' ),
					'price' => S::price( 'Before-tax price, only if the owner gives one.' ),
				),
				'required'    => array( 'group' ),
				'run'         => array( self::class, 'ticket_price' ),
			),
			'empire/set-ticket-rules'  => array(
				'label'       => 'Set matinee and Tuesday rules',
				'description' => 'Which shows count as matinees (starting before a time) and whether Tuesday pricing applies all day.',
				'cap'         => 'empire_manage_settings',
				'idempotent'  => true,
				'input'       => array(
					'matinee_before'  => S::hm( 'Shows starting before this time are matinees' ),
					'tuesday_all_day' => S::bool( 'Tuesday price for every Tuesday show.' ),
				),
				'run'         => array( self::class, 'ticket_rules' ),
			),
			'empire/set-business-info' => array(
				'label'       => 'Set business details',
				'description' => 'Phone, public email, address, social links, number of seats or tagline. Only fields given change.',
				'cap'         => 'empire_manage_settings',
				'idempotent'  => true,
				'input'       => array(
					'phone'   => S::str( 'Public phone.', array( 'maxLength' => 30 ) ),
					'email'   => S::str( 'Public email.', array( 'format' => 'email' ) ),
					'street'  => S::str( 'Street address.' ),
					'postal'  => S::str( 'Postal code.' ),
					'tagline' => S::str( 'Tagline.', array( 'maxLength' => 160 ) ),
					'seats'   => S::int( 'Seats in the auditorium.', array( 'minimum' => 1 ) ),
					'social'  => array(
						'type'                 => 'object',
						'description'          => 'Social links by network, e.g. {"facebook":"https://…"}.',
						'additionalProperties' => array( 'type' => 'string', 'format' => 'uri' ),
					),
				),
				'run'         => array( self::class, 'business' ),
			),
			'empire/set-offering'      => array(
				'label'       => 'Change a party or service listing',
				'description' => 'Change the text, photo or visibility of one listing on the parties page: birthday, playstation, private_screening, live, arcade, gift_cards or donate. Also sets the donation link. Give French text whenever English text changes. Only fields given change.',
				'cap'         => 'empire_manage',
				'idempotent'  => true,
				'input'       => array(
					'key'        => S::enum( 'Which listing.', array_keys( (array) Settings::defaults()['offerings'] ) ),
					'title'      => S::str( 'English title.', array( 'maxLength' => 80 ) ),
					'title_fr'   => S::str( 'French title.', array( 'maxLength' => 80 ) ),
					'text'       => S::str( 'English text, one or two sentences.', array( 'maxLength' => 400 ) ),
					'text_fr'    => S::str( 'French text.', array( 'maxLength' => 400 ) ),
					'image_id'   => S::int( 'Media library photo id; 0 removes the photo.', array( 'minimum' => 0 ) ),
					'show'       => S::bool( 'Show it on the site.' ),
					'donate_url' => S::str( 'Donation page link (key donate only).', array( 'format' => 'uri' ) ),
				),
				'required'    => array( 'key' ),
				'run'         => array( self::class, 'offering' ),
			),
			'empire/set-story'         => array(
				'label'       => 'Change the Our story page',
				'description' => 'Change the text or photos of the Our story page (the history of the Empire). Separate paragraphs with a blank line. Give French text whenever English text changes. Only fields given change.',
				'cap'         => 'empire_manage',
				'idempotent'  => true,
				'input'       => array(
					'intro'    => S::text( 'English introduction, one or two sentences.', 600 ),
					'intro_fr' => S::text( 'French introduction.', 600 ),
					'title'    => S::str( 'English title of the history article.', array( 'maxLength' => 160 ) ),
					'title_fr' => S::str( 'French title of the history article.', array( 'maxLength' => 160 ) ),
					'body'     => S::text( 'The history in English.', 30000 ),
					'body_fr'  => S::text( 'The history in French.', 30000 ),
					'credit'   => S::str( 'Who wrote the history.', array( 'maxLength' => 120 ) ),
					'today'    => S::text( 'English: the Empire today.', 3000 ),
					'today_fr' => S::text( 'French: the Empire today.', 3000 ),
					'image_id' => S::int( 'Main photo id; 0 removes it.', array( 'minimum' => 0 ) ),
					'gallery'  => S::list_of( S::int( 'Photo id.', array( 'minimum' => 1 ) ), 'Photo row, in order. Replaces the current row.', 8 ),
					'scans'    => S::list_of( S::int( 'Image id.', array( 'minimum' => 1 ) ), 'Images of the original article, in page order.', 6 ),
				),
				'run'         => array( self::class, 'story' ),
			),
			'empire/list-events'       => array(
				'label'       => 'List events',
				'description' => 'Upcoming live shows, stand-up and special events, with ids.',
				'readonly'    => true,
				'run'         => array( self::class, 'list_events' ),
			),
			'empire/save-event'        => array(
				'label'       => 'Add or edit an event',
				'description' => 'Create (leave out event) or change a live show, stand-up night or special event. Drafts unless publish is true. Confirm details with the owner before publishing.',
				'input'       => array(
					'event'       => S::int( 'Existing event id, to edit.' ),
					'title'       => S::str( 'Title.', array( 'maxLength' => 160 ) ),
					'title_fr'    => S::str( 'French title.', array( 'maxLength' => 160 ) ),
					'summary'     => S::str( 'One-line summary.', array( 'maxLength' => 240 ) ),
					'summary_fr'  => S::str( 'French summary.', array( 'maxLength' => 240 ) ),
					'description' => S::text( 'Longer description.' ),
					'starts'      => S::datetime( 'Start' ),
					'ends'        => S::datetime( 'End' ),
					'kind'        => S::enum( 'Kind.', array( 'comedy', 'music', 'special', 'other' ) ),
					'performer'   => S::str( 'Performer.', array( 'maxLength' => 160 ) ),
					'price'       => S::price( 'Ticket price; leave out if free or TBA.' ),
					'ticket_url'  => S::str( 'Where to buy tickets.', array( 'format' => 'uri' ) ),
					'status'      => S::enum( 'Event status.', array( 'scheduled', 'cancelled', 'postponed', 'sold_out' ) ),
					'publish'     => S::bool( 'Publish now.' ),
				),
				'run'         => array( self::class, 'save_event' ),
			),
			'empire/get-activity'      => array(
				'label'       => 'Recent changes',
				'description' => 'The latest changes made to the site through Claude, the order desk or upload links.',
				'readonly'    => true,
				'input'       => array( 'limit' => S::int( 'How many (default 20).', array( 'minimum' => 1, 'maximum' => 200 ) ) ),
				'run'         => static fn( $in ) => array( 'changes' => Audit::recent( (int) ( $in['limit'] ?? 20 ) ) ),
			),
			'empire/list-images'       => array(
				'label'       => 'List images',
				'description' => 'Images in the media library with their English and French alt text (alt, alt_fr) and the film or page they belong to. missing_fr true lists only images with no French alt text.',
				'readonly'    => true,
				'input'       => array( 'missing_fr' => S::bool( 'Only images with no French alt text.' ) ),
				'run'         => static fn( $in ) => array( 'images' => ImageAlt::list( ! empty( $in['missing_fr'] ) ) ),
			),
			'empire/set-image-alt'     => array(
				'label'       => 'Set an image\'s alt text',
				'description' => 'Set the English and/or French alt text of an image: a short description for blind visitors of what the picture shows. The French text is read on /fr/ pages; an image without one keeps its English text there. For a film poster this also updates the film. Write the French yourself (Canadian French) from the English and the picture.',
				'idempotent'  => true,
				'input'       => array(
					'image'  => S::int( 'Image (attachment) id, from list-images.' ),
					'alt'    => S::str( 'English alt text. Leave out to keep it.', array( 'maxLength' => 300 ) ),
					'alt_fr' => S::str( 'French alt text. Leave out to keep it; empty clears it.', array( 'maxLength' => 300 ) ),
				),
				'required'    => array( 'image' ),
				'run'         => array( self::class, 'image_alt' ),
			),
			'empire/set-page-french'   => array(
				'label'       => 'Set a page\'s French version',
				'description' => 'Store the French title and French block content of a page, served on its /fr/ address. For the developer\'s Claude, not the owner.',
				'cap'         => 'empire_manage_settings',
				'idempotent'  => true,
				'input'       => array(
					'page'       => S::int( 'Page id.' ),
					'title_fr'   => S::str( 'French title.' ),
					'content_fr' => S::text( 'French content as block markup, same blocks as the English page.', 200000 ),
				),
				'required'    => array( 'page' ),
				'run'         => array( self::class, 'page_french' ),
			),
			'empire/setup-pages'       => array(
				'label'       => 'Set up the site pages',
				'description' => 'Create the public pages (home, movies, live events, menu, parties, visit, order, privacy, our story) from Empire blocks, make Home the front page and put the Empire header and footer in the theme. Existing pages are kept unless refresh is true. For the developer\'s Claude, not the owner.',
				'cap'         => 'empire_manage_settings',
				'idempotent'  => true,
				'input'       => array( 'refresh' => S::bool( 'Rewrite the content of pages that already exist.' ) ),
				'run'         => static fn( $in ) => Setup::run( ! empty( $in['refresh'] ) ),
			),
			'empire/set-cree-label'    => array(
				'label'       => 'Store a Moose Cree label',
				'description' => 'Store a Moose Cree (l-dialect) UI label. Status draft is never shown; only mark verified when a fluent speaker has checked it, and name them in verified_by.',
				'cap'         => 'empire_manage_settings',
				'idempotent'  => true,
				'input'       => array(
					'en'          => S::str( 'English label it replaces, e.g. "Now playing".' ),
					'roman'       => S::str( 'Roman orthography.' ),
					'syllabics'   => S::str( 'Syllabics.' ),
					'status'      => S::enum( 'draft or verified.', array( 'draft', 'verified' ) ),
					'source'      => S::str( 'Where it comes from (dictionary, speaker).' ),
					'verified_by' => S::str( 'Who checked it.' ),
				),
				'required'    => array( 'en', 'roman', 'status' ),
				'run'         => array( self::class, 'cree_label' ),
			),
		);
	}

	public static function overview(): array {
		$today = Time::today();
		$now   = array_map( static fn( $id ) => array( 'id' => $id, 'title' => Films::title( $id ) ), Films::list( 'now_playing' ) );
		$soon  = array_map( static fn( $id ) => array( 'id' => $id, 'title' => Films::title( $id ), 'opens' => (string) Films::meta( $id, 'start_date' ) ), Films::list( 'coming_soon' ) );
		$shows = array();
		foreach ( Showtimes::upcoming( 1 ) as $row ) {
			if ( str_starts_with( $row['starts_at'], $today ) ) {
				$shows[] = Films::title( (int) $row['film_id'] ) . ' ' . Time::hm_label( substr( $row['starts_at'], 11 ) ) . ( 'scheduled' !== $row['status'] ? ' (' . $row['status'] . ')' : '' );
			}
		}
		$hours = array();
		foreach ( Settings::AREAS as $area ) {
			$h              = SiteInfo::hours_on( $today, $area );
			$hours[ $area ] = $h['closed'] ? 'closed' : implode( ', ', array_map( static fn( $r ) => Time::hm_label( $r[0] ) . '–' . Time::hm_label( $r[1] ), $h['ranges'] ) );
		}
		return array(
			'today'            => wp_date( 'l, F j, Y' ),
			'now_playing'      => $now,
			'coming_soon'      => $soon,
			'showtimes_today'  => $shows,
			'hours_today'      => $hours,
			'notices'          => SiteInfo::active_notices(),
			'specials_today'   => Menu::specials_for(),
			'ordering'         => \Empire\Orders\Orders::state(),
			'orders_waiting'   => \Empire\Orders\Orders::count_by_status( array( 'new', 'awaiting_confirmation' ) ),
			'still_to_confirm' => SiteInfo::open_items(),
			'site'             => home_url( '/' ),
		);
	}

	public static function site_info(): array {
		$s       = Settings::all();
		$tickets = array();
		foreach ( SiteInfo::ticket_groups() as $g ) {
			$tickets[] = array(
				'group'      => $g['key'],
				'label'      => $g['label'],
				'before_tax' => Money::format( $g['price_cents'] ),
				'with_tax'   => Money::format( $g['total_cents'] ),
			);
		}
		return array(
			'business'   => $s['business'],
			'hours'      => $s['hours'],
			'tickets'    => $tickets,
			'rules'      => array(
				'matinee_before'    => $s['tickets']['matinee_before'],
				'matinee_confirmed' => $s['tickets']['matinee_confirmed'],
				'tuesday_all_day'   => $s['tickets']['tuesday_all_day'],
			),
			'tax'        => $s['tax'],
			'payments'   => $s['payments'],
			'notices'    => $s['notices'],
			'languages'  => I18n::available(),
		);
	}

	public static function set_hours( array $in ): array {
		$clean = SiteInfo::clean_week( (array) $in['week'] );
		if ( is_wp_error( $clean ) ) {
			throw new \InvalidArgumentException( $clean->get_error_message() );
		}
		$areas = 'all' === $in['area'] ? Settings::AREAS : array( $in['area'] );
		foreach ( $areas as $area ) {
			$current = (array) Settings::get( "hours.weekly.$area", array() );
			foreach ( array_keys( (array) $in['week'] ) as $day ) {
				$current[ $day ] = $clean[ $day ];
			}
			Settings::set( "hours.weekly.$area", $current );
		}
		Settings::set( 'hours.confirmed', true );
		Audit::log( 'set_hours', 'settings', 0, 'Hours for ' . $in['area'], $in['week'] );
		$out = array();
		foreach ( $areas as $area ) {
			$out[ $area ] = Settings::get( "hours.weekly.$area" );
		}
		return array( 'hours' => $out );
	}

	public static function holiday( array $in ): array {
		$dates = array_unique( (array) $in['dates'] );
		$all   = array_values(
			array_filter(
				(array) Settings::get( 'hours.exceptions', array() ),
				static fn( $e ) => ! in_array( $e['date'] ?? '', $dates, true ) && ( $e['date'] ?? '' ) >= Time::now()->modify( '-7 days' )->format( 'Y-m-d' )
			)
		);
		if ( empty( $in['remove'] ) ) {
			if ( empty( $in['closed'] ) && empty( $in['ranges'] ) ) {
				throw new \InvalidArgumentException( 'Give closed true or open ranges.' );
			}
			foreach ( $dates as $date ) {
				$all[] = array(
					'date'   => $date,
					'areas'  => $in['areas'] ?? array( 'all' ),
					'closed' => ! empty( $in['closed'] ),
					'ranges' => empty( $in['closed'] ) ? array_values( $in['ranges'] ?? array() ) : array(),
					'note'   => sanitize_text_field( $in['note'] ?? '' ),
				);
			}
		}
		usort( $all, static fn( $a, $b ) => strcmp( $a['date'], $b['date'] ) );
		Settings::set( 'hours.exceptions', $all );
		Audit::log( empty( $in['remove'] ) ? 'holiday_hours' : 'remove_holiday_hours', 'settings', 0, implode( ', ', $dates ) );
		return array( 'exceptions' => $all );
	}

	public static function post_notice( array $in ): array {
		$in['starts'] = $in['starts'] ?? Time::now()->format( 'Y-m-d H:i' );
		if ( ! empty( $in['ends'] ) && $in['ends'] <= $in['starts'] ) {
			throw new \InvalidArgumentException( 'ends must be after starts.' );
		}
		$n = SiteInfo::add_notice( $in );
		Audit::log( 'post_notice', 'notice', 0, $n['text'] );
		return array( 'notice' => $n, 'active' => SiteInfo::active_notices() );
	}

	public static function clear_notice( array $in ): array {
		if ( ! empty( $in['all'] ) ) {
			Settings::set( 'notices', array() );
			Audit::log( 'clear_notices', 'notice', 0, 'All notices removed' );
			return array( 'removed' => 'all' );
		}
		if ( empty( $in['id'] ) || ! SiteInfo::remove_notice( $in['id'] ) ) {
			throw new \RuntimeException( 'No notice with that id. Active ids are in get-overview.' );
		}
		Audit::log( 'clear_notice', 'notice', 0, $in['id'] );
		return array( 'removed' => $in['id'] );
	}

	public static function ticket_price( array $in ): array {
		$price = isset( $in['price'] ) ? Money::to_cents( $in['price'] ) : null;
		$total = isset( $in['total'] ) ? Money::to_cents( $in['total'] ) : null;
		if ( null === $price && null === $total ) {
			throw new \InvalidArgumentException( 'Give the tax-included total (preferred) or the before-tax price, like 14 or 12.39.' );
		}
		if ( null === $total ) {
			$total = Money::with_hst( $price );
		}
		if ( null === $price ) {
			$price = Money::before_hst( $total );
		}
		$groups = (array) Settings::get( 'tickets.groups' );
		$old    = null;
		foreach ( $groups as &$g ) {
			if ( $g['key'] === $in['group'] ) {
				$old              = isset( $g['total_cents'] ) ? (int) $g['total_cents'] : Money::with_hst( (int) $g['price_cents'] );
				$g['price_cents'] = $price;
				$g['total_cents'] = $total;
			}
		}
		unset( $g );
		if ( null === $old ) {
			throw new \InvalidArgumentException( 'Unknown ticket group.' );
		}
		Settings::set( 'tickets.groups', $groups );
		Audit::log( 'ticket_price', 'settings', 0, sprintf( '%s: %s → %s (%s before tax)', $in['group'], Money::format( $old ), Money::format( $total ), Money::format( $price ) ) );
		return array(
			'group'      => $in['group'],
			'with_tax'   => Money::format( $total ),
			'before_tax' => Money::format( $price ),
			'was'        => Money::format( $old ),
		);
	}

	public static function ticket_rules( array $in ): array {
		if ( isset( $in['matinee_before'] ) ) {
			Settings::set( 'tickets.matinee_before', $in['matinee_before'] );
			Settings::set( 'tickets.matinee_confirmed', true );
		}
		if ( isset( $in['tuesday_all_day'] ) ) {
			Settings::set( 'tickets.tuesday_all_day', (bool) $in['tuesday_all_day'] );
		}
		Showtimes::recompute_price_groups();
		Audit::log( 'ticket_rules', 'settings', 0, wp_json_encode( $in ) );
		return array( 'matinee_before' => Settings::get( 'tickets.matinee_before' ), 'tuesday_all_day' => Settings::get( 'tickets.tuesday_all_day' ) );
	}

	public static function business( array $in ): array {
		$b = (array) Settings::get( 'business' );
		foreach ( array( 'phone', 'tagline' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$b[ $k ] = sanitize_text_field( $in[ $k ] );
			}
		}
		if ( isset( $in['email'] ) ) {
			$b['email']              = sanitize_email( $in['email'] );
			$b['confirmed']['email'] = true;
		}
		if ( isset( $in['street'] ) ) {
			$b['address']['street'] = sanitize_text_field( $in['street'] );
		}
		if ( isset( $in['postal'] ) ) {
			$b['address']['postal'] = strtoupper( sanitize_text_field( $in['postal'] ) );
		}
		if ( isset( $in['seats'] ) ) {
			$b['seats']              = (int) $in['seats'];
			$b['confirmed']['seats'] = true;
		}
		if ( isset( $in['social'] ) ) {
			$b['social']              = array_map( 'esc_url_raw', (array) $in['social'] );
			$b['confirmed']['social'] = true;
		}
		Settings::set( 'business', $b );
		Audit::log( 'business_info', 'settings', 0, 'Changed ' . implode( ', ', array_keys( $in ) ) );
		return array( 'business' => $b );
	}

	public static function offering( array $in ): array {
		$key = (string) $in['key'];
		$o   = (array) Settings::get( 'offerings.' . $key, array() );
		if ( ! $o ) {
			throw new \InvalidArgumentException( 'Unknown listing: ' . $key );
		}
		foreach ( array( 'title', 'title_fr', 'text', 'text_fr' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$o[ $k ] = sanitize_text_field( $in[ $k ] );
			}
		}
		if ( isset( $in['image_id'] ) ) {
			$id = (int) $in['image_id'];
			if ( $id && ! wp_attachment_is_image( $id ) ) {
				throw new \InvalidArgumentException( 'Not an image in the media library: ' . $id );
			}
			$o['image_id'] = $id;
		}
		if ( isset( $in['show'] ) ) {
			$o['show'] = (bool) $in['show'];
		}
		Settings::set( 'offerings.' . $key, $o );
		if ( isset( $in['donate_url'] ) ) {
			Settings::set( 'business.donate_url', esc_url_raw( $in['donate_url'] ) );
		}
		Audit::log( 'offering', 'settings', 0, 'Changed ' . $key . ': ' . implode( ', ', array_diff( array_keys( $in ), array( 'key' ) ) ) );
		return array( 'key' => $key, 'offering' => $o, 'donate_url' => Settings::get( 'business.donate_url' ) );
	}

	public static function story( array $in ): array {
		$s = (array) Settings::get( 'story', array() );
		foreach ( array( 'title', 'title_fr', 'credit' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$s[ $k ] = sanitize_text_field( $in[ $k ] );
			}
		}
		foreach ( array( 'intro', 'intro_fr', 'body', 'body_fr', 'today', 'today_fr' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$s[ $k ] = trim( sanitize_textarea_field( $in[ $k ] ) );
			}
		}
		$image = static function ( $id ): int {
			$id = (int) $id;
			if ( $id && ! wp_attachment_is_image( $id ) ) {
				throw new \InvalidArgumentException( 'Not an image in the media library: ' . $id );
			}
			return $id;
		};
		if ( isset( $in['image_id'] ) ) {
			$s['image_id'] = $image( $in['image_id'] );
		}
		foreach ( array( 'gallery', 'scans' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$s[ $k ] = array_values( array_filter( array_map( $image, (array) $in[ $k ] ) ) );
			}
		}
		Settings::set( 'story', $s );
		Audit::log( 'story', 'settings', 0, 'Changed our story: ' . implode( ', ', array_keys( $in ) ) );
		return array( 'story' => $s, 'url' => View::page_url( 'story', 'en' ), 'url_fr' => View::page_url( 'story', 'fr' ) );
	}

	public static function list_events(): array {
		return array( 'events' => Events::upcoming( 50 ) );
	}

	public static function save_event( array $in ): array {
		$id = (int) ( $in['event'] ?? 0 );
		if ( $id && Events::POST_TYPE !== get_post_type( $id ) ) {
			throw new \RuntimeException( 'No event with that id.' );
		}
		if ( ! $id && ( empty( $in['title'] ) || empty( $in['starts'] ) ) ) {
			throw new \InvalidArgumentException( 'A new event needs title and starts.' );
		}
		if ( isset( $in['price'] ) ) {
			$in['price_cents'] = Money::to_cents( $in['price'] );
		}
		$r = Events::save( $in, $id );
		if ( is_wp_error( $r ) ) {
			throw new \RuntimeException( $r->get_error_message() );
		}
		if ( isset( $in['publish'] ) ) {
			wp_update_post( array( 'ID' => $r, 'post_status' => $in['publish'] ? 'publish' : 'draft' ) );
		}
		Audit::log( $id ? 'edit_event' : 'add_event', 'event', $r, get_the_title( $r ) );
		$e = Events::get( $r );
		if ( ! $e['image'] ) {
			$e['image_upload_link'] = \Empire\Uploads::create_link( 'event_image', $r, $e['title'] );
		}
		return $e;
	}

	public static function page_french( array $in ): array {
		$id = (int) $in['page'];
		if ( ! in_array( get_post_type( $id ), array( 'page', 'post' ), true ) ) {
			throw new \RuntimeException( 'Not a page.' );
		}
		if ( isset( $in['title_fr'] ) ) {
			update_post_meta( $id, '_empire_title_fr', sanitize_text_field( $in['title_fr'] ) );
		}
		if ( isset( $in['content_fr'] ) ) {
			update_post_meta( $id, '_empire_content_fr', wp_slash( wp_kses_post( $in['content_fr'] ) ) );
		}
		Audit::log( 'page_french', 'page', $id, 'French version saved' );
		return array( 'page' => $id, 'fr_url' => I18n::url( get_permalink( $id ), 'fr' ) );
	}

	public static function image_alt( array $in ): array {
		$id = (int) $in['image'];
		if ( ! ImageAlt::is_image( $id ) ) {
			throw new \RuntimeException( 'That id is not an image in the media library.' );
		}
		if ( ! isset( $in['alt'] ) && ! isset( $in['alt_fr'] ) ) {
			throw new \InvalidArgumentException( 'Give alt, alt_fr or both.' );
		}
		if ( isset( $in['alt'] ) && '' === trim( (string) $in['alt'] ) ) {
			throw new \InvalidArgumentException( 'Every image needs English alt text: alt can\'t be empty.' );
		}
		ImageAlt::set( $id, $in['alt'] ?? null, $in['alt_fr'] ?? null );
		// A film's poster: keep the film's own copy in step.
		$film = (int) wp_get_post_parent_id( $id );
		if ( $film && FilmType::POST_TYPE === get_post_type( $film ) && (int) get_post_thumbnail_id( $film ) === $id ) {
			update_post_meta( $film, '_empire_poster_alt', ImageAlt::en( $id ) );
			update_post_meta( $film, '_empire_poster_alt_fr', ImageAlt::fr( $id ) );
		} else {
			$film = 0;
		}
		Audit::log( 'image_alt', 'media', $id, 'Alt text set (' . implode( ', ', array_keys( array_intersect_key( $in, array( 'alt' => 1, 'alt_fr' => 1 ) ) ) ) . ')' );
		return array(
			'image'  => $id,
			'alt'    => ImageAlt::en( $id ),
			'alt_fr' => ImageAlt::fr( $id ),
			'film'   => $film ?: null,
		);
	}

	public static function cree_label( array $in ): array {
		if ( 'verified' === $in['status'] && empty( $in['verified_by'] ) ) {
			throw new \InvalidArgumentException( 'A verified label needs verified_by.' );
		}
		$all = array_values( array_filter( I18n::cree_labels(), static fn( $l ) => $l['en'] !== $in['en'] ) );
		$all[] = array(
			'en'          => sanitize_text_field( $in['en'] ),
			'roman'       => sanitize_text_field( $in['roman'] ),
			'syllabics'   => sanitize_text_field( $in['syllabics'] ?? '' ),
			'status'      => $in['status'],
			'source'      => sanitize_text_field( $in['source'] ?? '' ),
			'verified_by' => sanitize_text_field( $in['verified_by'] ?? '' ),
		);
		update_option( I18n::CREE_OPTION, $all, false );
		Audit::log( 'cree_label', 'settings', 0, $in['en'] . ' → ' . $in['roman'] . ' (' . $in['status'] . ')' );
		return array( 'labels' => $all, 'shown_on_site' => count( I18n::cree_labels( true ) ) );
	}
}
