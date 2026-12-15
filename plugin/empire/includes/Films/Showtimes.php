<?php
/**
 * Showtimes: one row per screening.
 *
 * @package Empire
 */

namespace Empire\Films;

use Empire\Install;
use Empire\Settings;
use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class Showtimes {

	public const STATUSES = array( 'scheduled', 'cancelled', 'sold_out' );

	private static function table(): string {
		return Install::table( 'showtimes' );
	}

	/** Rows for one film, oldest first. */
	public static function for_film( int $film_id, bool $include_past = false, bool $include_cancelled = true ): array {
		global $wpdb;
		$t    = self::table();
		$sql  = "SELECT * FROM $t WHERE film_id = %d";
		$args = array( $film_id );
		if ( ! $include_past ) {
			$sql   .= ' AND starts_at >= %s';
			$args[] = Time::now()->modify( '-30 minutes' )->format( 'Y-m-d H:i:s' );
		}
		if ( ! $include_cancelled ) {
			$sql .= " AND status <> 'cancelled'";
		}
		$sql .= ' ORDER BY starts_at ASC';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return array_map( array( self::class, 'shape' ), $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ) );
	}

	/** Upcoming rows across films within N days, oldest first. */
	public static function upcoming( int $days = 14, bool $include_cancelled = false ): array {
		global $wpdb;
		$t     = self::table();
		$from  = Time::now()->modify( '-30 minutes' )->format( 'Y-m-d H:i:s' );
		$to    = Time::now()->modify( '+' . max( 1, $days ) . ' days' )->format( 'Y-m-d 23:59:59' );
		$extra = $include_cancelled ? '' : " AND status <> 'cancelled'";
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE starts_at BETWEEN %s AND %s$extra ORDER BY starts_at ASC", $from, $to ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $row ) {
			if ( 'publish' === get_post_status( (int) $row['film_id'] ) ) {
				$out[] = self::shape( $row );
			}
		}
		return $out;
	}

	public static function get( int $id ): ?array {
		global $wpdb;
		$t   = self::table();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore
		return $row ? self::shape( $row ) : null;
	}

	/** First and last scheduled dates (Y-m-d) for a film, or nulls. */
	public static function span( int $film_id ): array {
		global $wpdb;
		$t   = self::table();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT MIN(starts_at) a, MAX(starts_at) b FROM $t WHERE film_id = %d AND status <> 'cancelled'", $film_id ), ARRAY_A ); // phpcs:ignore
		return array(
			'first' => $row && $row['a'] ? substr( $row['a'], 0, 10 ) : null,
			'last'  => $row && $row['b'] ? substr( $row['b'], 0, 10 ) : null,
		);
	}

	/**
	 * Normalise showtime input into sorted unique "Y-m-d H:i" => label pairs.
	 *
	 * @param array $days [{date:"2026-12-19", times:["19:00","21:30"], label?:"French"}].
	 * @return array{ok:array<string,string>,errors:string[]}
	 */
	public static function normalise( array $days ): array {
		$ok     = array();
		$errors = array();
		foreach ( $days as $i => $day ) {
			$date  = (string) ( $day['date'] ?? '' );
			$label = sanitize_text_field( (string) ( $day['label'] ?? '' ) );
			if ( ! Time::is_date( $date ) ) {
				$errors[] = sprintf( 'Entry %d: "%s" is not a date (use YYYY-MM-DD).', $i + 1, $date );
				continue;
			}
			foreach ( (array) ( $day['times'] ?? array() ) as $time ) {
				$time = (string) $time;
				if ( ! Time::is_hm( $time ) ) {
					$errors[] = sprintf( '%s: "%s" is not a 24-hour time (use HH:MM).', $date, $time );
					continue;
				}
				$ok[ $date . ' ' . $time ] = $label;
			}
		}
		ksort( $ok );
		return array( 'ok' => $ok, 'errors' => $errors );
	}

	/**
	 * Write showtimes for a film.
	 *
	 * Mode "replace": every scheduled showtime of this film between the first and
	 * last date given (whole days) is replaced by the new list. Showtimes with
	 * tickets sold are never removed. Mode "add": new times are added; exact
	 * duplicates are skipped.
	 *
	 * @return array{added:int,removed:int,kept:int,skipped_past:int}
	 */
	public static function write( int $film_id, array $slots, string $mode = 'replace' ): array {
		global $wpdb;
		$t      = self::table();
		$now    = Time::now();
		$stamp  = current_time( 'mysql' );
		$result = array( 'added' => 0, 'removed' => 0, 'kept' => 0, 'skipped_past' => 0 );
		if ( ! $slots ) {
			return $result;
		}
		$keys  = array_keys( $slots );
		$first = substr( reset( $keys ), 0, 10 ) . ' 00:00:00';
		$last  = substr( end( $keys ), 0, 10 ) . ' 23:59:59';

		$existing = $wpdb->get_results( $wpdb->prepare( "SELECT id, starts_at, seats_sold, status FROM $t WHERE film_id = %d AND starts_at BETWEEN %s AND %s", $film_id, $first, $last ), ARRAY_A ); // phpcs:ignore
		$have     = array();
		foreach ( $existing as $row ) {
			$have[ substr( $row['starts_at'], 0, 16 ) ] = $row;
		}

		if ( 'replace' === $mode ) {
			foreach ( $have as $key => $row ) {
				if ( isset( $slots[ $key ] ) ) {
					continue;
				}
				if ( (int) $row['seats_sold'] > 0 ) {
					++$result['kept'];
					continue;
				}
				$wpdb->delete( $t, array( 'id' => (int) $row['id'] ) );
				++$result['removed'];
				unset( $have[ $key ] );
			}
		}

		foreach ( $slots as $key => $label ) {
			$dt = Time::parse( $key );
			if ( ! $dt ) {
				continue;
			}
			if ( $dt < $now ) {
				++$result['skipped_past'];
				continue;
			}
			if ( isset( $have[ $key ] ) ) {
				// Re-instate a cancelled show and refresh its label.
				$wpdb->update(
					$t,
					array(
						'status'      => 'scheduled',
						'label'       => $label,
						'price_group' => self::price_group( $dt ),
						'updated_at'  => $stamp,
					),
					array( 'id' => (int) $have[ $key ]['id'] )
				);
				continue;
			}
			$wpdb->insert(
				$t,
				array(
					'film_id'       => $film_id,
					'starts_at'     => $dt->format( 'Y-m-d H:i:s' ),
					'starts_at_gmt' => Time::to_gmt( $dt ),
					'status'        => 'scheduled',
					'label'         => $label,
					'price_group'   => self::price_group( $dt ),
					'created_at'    => $stamp,
					'updated_at'    => $stamp,
				)
			);
			++$result['added'];
		}
		do_action( 'empire_showtimes_changed', $film_id );
		return $result;
	}

	public static function set_status( int $id, string $status ): bool {
		global $wpdb;
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return false;
		}
		$ok = false !== $wpdb->update( self::table(), array( 'status' => $status, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ) );
		$row = self::get( $id );
		if ( $row ) {
			do_action( 'empire_showtimes_changed', $row['film_id'] );
		}
		return $ok;
	}

	public static function delete_for_film( int $film_id ): void {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'film_id' => $film_id ) );
	}

	/** Re-derive price groups of future showtimes after the matinee or Tuesday rule changes. */
	public static function recompute_price_groups(): void {
		global $wpdb;
		$t    = self::table();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, starts_at, price_group FROM $t WHERE starts_at >= %s", Time::now()->format( 'Y-m-d 00:00:00' ) ), ARRAY_A ); // phpcs:ignore
		foreach ( $rows as $row ) {
			$dt = Time::parse( substr( $row['starts_at'], 0, 16 ) );
			if ( $dt && self::price_group( $dt ) !== $row['price_group'] ) {
				$wpdb->update( $t, array( 'price_group' => self::price_group( $dt ) ), array( 'id' => (int) $row['id'] ) );
			}
		}
	}

	/** Which ticket price applies: tuesday, matinee or '' (regular). */
	public static function price_group( \DateTimeImmutable $dt ): string {
		if ( 'tue' === Time::weekday_key( $dt ) && Settings::get( 'tickets.tuesday_all_day', true ) ) {
			return 'tuesday';
		}
		$before = (string) Settings::get( 'tickets.matinee_before', '18:00' );
		if ( Time::is_hm( $before ) && $dt->format( 'H:i' ) < $before ) {
			return 'matinee';
		}
		return '';
	}

	/** Plain-language schedule, one line per day: "Fri Dec 19: 7 pm, 9:30 pm". */
	public static function describe( array $rows_or_slots, string $lang = 'en' ): string {
		$by_day = array();
		foreach ( $rows_or_slots as $key => $value ) {
			if ( is_array( $value ) ) {
				$start = $value['starts_at'];
				$extra = 'cancelled' === $value['status'] ? ' (cancelled)' : ( $value['label'] ? ' (' . $value['label'] . ')' : '' );
				$group = $value['price_group'];
			} else {
				$start = $key;
				$extra = $value ? ' (' . $value . ')' : '';
				$dt    = Time::parse( $key );
				$group = $dt ? self::price_group( $dt ) : '';
			}
			if ( 'matinee' === $group ) {
				$extra .= ' matinee';
			}
			$dt = Time::parse( substr( $start, 0, 16 ) );
			if ( ! $dt ) {
				continue;
			}
			$day                = wp_date( 'fr' === $lang ? 'D j M' : 'D M j', $dt->getTimestamp() );
			$by_day[ $day ][]   = Time::hm_label( $dt->format( 'H:i' ), $lang ) . $extra;
		}
		$lines = array();
		foreach ( $by_day as $day => $times ) {
			$lines[] = $day . ': ' . implode( ', ', $times );
		}
		return implode( "\n", $lines );
	}

	public static function shape( array $row ): array {
		$dt = Time::parse( substr( $row['starts_at'], 0, 16 ) );
		return array(
			'id'          => (int) $row['id'],
			'film_id'     => (int) $row['film_id'],
			'starts_at'   => substr( $row['starts_at'], 0, 16 ),
			'iso'         => $dt ? Time::iso( $dt ) : '',
			'status'      => $row['status'],
			'label'       => $row['label'],
			'price_group' => $row['price_group'],
			'capacity'    => null === $row['capacity'] ? null : (int) $row['capacity'],
			'seats_sold'  => (int) $row['seats_sold'],
		);
	}
}
