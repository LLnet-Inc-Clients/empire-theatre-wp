<?php
/**
 * Scheduled jobs.
 *
 * @package Empire
 */

namespace Empire;

defined( 'ABSPATH' ) || exit;

final class Cron {

	public const HOURLY = 'empire_hourly';
	public const MINUTE = 'empire_every_minute';

	public static function register(): void {
		add_filter(
			'cron_schedules',
			static function ( array $s ): array {
				$s['empire_minute'] = array(
					'interval' => 60,
					'display'  => 'Every minute (Empire)',
				);
				return $s;
			}
		);
		add_action( 'init', array( self::class, 'schedule' ) );
		add_action( self::HOURLY, array( Films\Notify::class, 'send_opening_mail' ) );
		add_action( self::HOURLY, array( Privacy::class, 'cleanup' ) );
		add_action( self::MINUTE, array( Orders\Orders::class, 'tick' ) );
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOURLY ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::HOURLY );
		}
		// The minute tick only matters while ordering is on.
		$want_minute = (bool) Settings::get( 'ordering.enabled' );
		$next        = wp_next_scheduled( self::MINUTE );
		if ( $want_minute && ! $next ) {
			wp_schedule_event( time() + 60, 'empire_minute', self::MINUTE );
		} elseif ( ! $want_minute && $next ) {
			wp_clear_scheduled_hook( self::MINUTE );
		}
	}

	public static function unschedule_all(): void {
		wp_clear_scheduled_hook( self::HOURLY );
		wp_clear_scheduled_hook( self::MINUTE );
	}
}
