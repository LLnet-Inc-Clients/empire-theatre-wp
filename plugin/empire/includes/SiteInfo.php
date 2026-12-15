<?php
/**
 * Hours, holiday exceptions and notices.
 *
 * @package Empire
 */

namespace Empire;

use Empire\Util\Money;
use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class SiteInfo {

	public const NOTICE_LEVELS = array( 'info', 'warning', 'closed' );

	/**
	 * Opening ranges for an area on a date, honouring holiday exceptions.
	 *
	 * @return array{ranges:array<int,array{0:string,1:string}>,closed:bool,note:string,exception:bool}
	 */
	public static function hours_on( string $date, string $area = 'theatre' ): array {
		foreach ( (array) Settings::get( 'hours.exceptions', array() ) as $ex ) {
			if ( ( $ex['date'] ?? '' ) !== $date ) {
				continue;
			}
			$areas = (array) ( $ex['areas'] ?? array( 'all' ) );
			if ( in_array( 'all', $areas, true ) || in_array( $area, $areas, true ) ) {
				return array(
					'ranges'    => $ex['closed'] ? array() : (array) ( $ex['ranges'] ?? array() ),
					'closed'    => (bool) $ex['closed'],
					'note'      => (string) ( $ex['note'] ?? '' ),
					'exception' => true,
				);
			}
		}
		$dt  = Time::parse( $date . ' 12:00' );
		$day = $dt ? Time::weekday_key( $dt ) : 'mon';
		$r   = (array) Settings::get( "hours.weekly.$area.$day", array() );
		return array( 'ranges' => $r, 'closed' => ! $r, 'note' => '', 'exception' => false );
	}

	/** Is an area open at a moment? Ranges past midnight ("18:00"–"01:00") are supported. */
	public static function is_open( string $area, ?\DateTimeImmutable $at = null ): bool {
		$at   = $at ?? Time::now();
		$hm   = $at->format( 'H:i' );
		$day  = self::hours_on( $at->format( 'Y-m-d' ), $area );
		foreach ( $day['ranges'] as [ $open, $close ] ) {
			if ( $close > $open ? ( $hm >= $open && $hm < $close ) : ( $hm >= $open ) ) {
				return true;
			}
		}
		// Late tail of yesterday's range that crosses midnight.
		$prev = self::hours_on( $at->modify( '-1 day' )->format( 'Y-m-d' ), $area );
		foreach ( $prev['ranges'] as [ $open, $close ] ) {
			if ( $close < $open && $hm < $close ) {
				return true;
			}
		}
		return false;
	}

	/** Seven days of hours starting today, for display. */
	public static function week( string $area = 'theatre', int $days = 7 ): array {
		$out = array();
		$d   = Time::now();
		for ( $i = 0; $i < $days; $i++ ) {
			$date        = $d->modify( "+$i days" )->format( 'Y-m-d' );
			$out[ $date ] = self::hours_on( $date, $area );
		}
		return $out;
	}

	/**
	 * Validate a weekly hours map: {mon:[["17:00","22:00"]], tue:[], ...}.
	 *
	 * @return array|\WP_Error
	 */
	public static function clean_week( array $week ) {
		$out = array();
		foreach ( Settings::DAYS as $day ) {
			$ranges = array();
			foreach ( (array) ( $week[ $day ] ?? array() ) as $range ) {
				$range = array_values( (array) $range );
				if ( 2 !== count( $range ) || ! Time::is_hm( (string) $range[0] ) || ! Time::is_hm( (string) $range[1] ) ) {
					return new \WP_Error( 'empire_hours', sprintf( '%s: each range must be ["HH:MM","HH:MM"].', $day ) );
				}
				$ranges[] = array( (string) $range[0], (string) $range[1] );
			}
			$out[ $day ] = $ranges;
		}
		return $out;
	}

	/** Notices whose window includes now. */
	public static function active_notices(): array {
		$now = Time::now()->format( 'Y-m-d H:i' );
		$out = array();
		foreach ( (array) Settings::get( 'notices', array() ) as $n ) {
			$from = (string) ( $n['starts'] ?? '' );
			$to   = (string) ( $n['ends'] ?? '' );
			if ( ( ! $from || $from <= $now ) && ( ! $to || $to >= $now ) ) {
				$out[] = $n;
			}
		}
		return $out;
	}

	public static function add_notice( array $n ): array {
		$notice = array(
			'id'      => substr( bin2hex( random_bytes( 4 ) ), 0, 8 ),
			'text'    => sanitize_text_field( $n['text'] ?? '' ),
			'text_fr' => sanitize_text_field( $n['text_fr'] ?? '' ),
			'level'   => in_array( $n['level'] ?? 'info', self::NOTICE_LEVELS, true ) ? $n['level'] : 'info',
			'starts'  => (string) ( $n['starts'] ?? '' ),
			'ends'    => (string) ( $n['ends'] ?? '' ),
			'link'    => esc_url_raw( (string) ( $n['link'] ?? '' ) ),
		);
		$all   = (array) Settings::get( 'notices', array() );
		$now   = Time::now()->format( 'Y-m-d H:i' );
		// Drop expired notices while we are here.
		$all   = array_values( array_filter( $all, static fn( $x ) => empty( $x['ends'] ) || $x['ends'] >= $now ) );
		$all[] = $notice;
		Settings::set( 'notices', $all );
		return $notice;
	}

	public static function remove_notice( string $id ): bool {
		$all  = (array) Settings::get( 'notices', array() );
		$kept = array_values( array_filter( $all, static fn( $x ) => ( $x['id'] ?? '' ) !== $id ) );
		if ( count( $kept ) === count( $all ) ) {
			return false;
		}
		Settings::set( 'notices', $kept );
		return true;
	}

	/**
	 * Ticket groups with their till price. The till price (tax included) is
	 * what the theatre charges; the before-tax price is shown alongside it.
	 */
	public static function ticket_groups( string $lang = 'en' ): array {
		$out = array();
		foreach ( (array) Settings::get( 'tickets.groups', array() ) as $g ) {
			$price = (int) ( $g['price_cents'] ?? 0 );
			$total = isset( $g['total_cents'] ) ? (int) $g['total_cents'] : Money::with_hst( $price );
			$out[ $g['key'] ] = array(
				'key'         => $g['key'],
				'label'       => 'fr' === $lang && ! empty( $g['label_fr'] ) ? $g['label_fr'] : $g['label'],
				'price_cents' => $price,
				'total_cents' => $total,
			);
		}
		return $out;
	}

	/** Things still marked as placeholders, for the owner and developer. */
	public static function open_items(): array {
		$s     = Settings::all();
		$items = array();
		foreach ( $s['business']['confirmed'] as $key => $ok ) {
			if ( ! $ok ) {
				$items[] = 'business.' . $key;
			}
		}
		if ( empty( $s['hours']['confirmed'] ) ) {
			$items[] = 'hours (placeholder: evenings Wed–Sun)';
		}
		if ( empty( $s['tickets']['matinee_confirmed'] ) ) {
			$items[] = 'matinee rule (placeholder: shows starting before ' . $s['tickets']['matinee_before'] . ')';
		}
		if ( empty( $s['tax']['small_food_confirmed'] ) ) {
			$items[] = 'Ontario $4 food rule (on until confirmed)';
		}
		$unpriced = Menu\Menu::unpriced_orderable();
		if ( $unpriced ) {
			$items[] = count( $unpriced ) . ' menu items without a confirmed price';
		}
		if ( empty( $s['ordering']['channels']['email']['to'] ) ) {
			$items[] = 'order alert email address';
		}
		return $items;
	}
}
