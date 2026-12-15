<?php
/**
 * Date helpers in the site's time zone.
 *
 * @package Empire
 */

namespace Empire\Util;

defined( 'ABSPATH' ) || exit;

final class Time {

	public static function tz(): \DateTimeZone {
		return wp_timezone();
	}

	public static function now(): \DateTimeImmutable {
		return new \DateTimeImmutable( 'now', self::tz() );
	}

	public static function today(): string {
		return self::now()->format( 'Y-m-d' );
	}

	/** Parse "Y-m-d H:i" (or any strtotime-able string) in the site zone. Returns null when invalid. */
	public static function parse( string $value ): ?\DateTimeImmutable {
		$value = trim( $value );
		if ( '' === $value ) {
			return null;
		}
		foreach ( array( 'Y-m-d H:i', 'Y-m-d H:i:s', 'Y-m-d\TH:i', 'Y-m-d\TH:i:s' ) as $format ) {
			$dt = \DateTimeImmutable::createFromFormat( '!' . $format, $value, self::tz() );
			if ( $dt && $dt->format( $format ) === $value ) {
				return $dt;
			}
		}
		try {
			return new \DateTimeImmutable( $value, self::tz() );
		} catch ( \Exception $e ) {
			return null;
		}
	}

	public static function is_date( string $value ): bool {
		$dt = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, self::tz() );
		return $dt && $dt->format( 'Y-m-d' ) === $value;
	}

	public static function is_hm( string $value ): bool {
		return (bool) preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value );
	}

	/** "19:00" → "7:00 pm" (English) or "19 h 00" (French). */
	public static function hm_label( string $hm, string $lang = 'en' ): string {
		[ $h, $m ] = array_map( 'intval', explode( ':', $hm ) );
		if ( 'fr' === $lang ) {
			return sprintf( '%d h %02d', $h, $m );
		}
		$suffix = $h >= 12 ? 'pm' : 'am';
		$h12    = $h % 12 ?: 12;
		return $m ? sprintf( '%d:%02d %s', $h12, $m, $suffix ) : sprintf( '%d %s', $h12, $suffix );
	}

	public static function to_gmt( \DateTimeImmutable $dt ): string {
		return $dt->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	public static function iso( \DateTimeImmutable $dt ): string {
		return $dt->format( 'c' );
	}

	public static function weekday_key( \DateTimeImmutable $dt ): string {
		return strtolower( $dt->format( 'D' ) );
	}
}
