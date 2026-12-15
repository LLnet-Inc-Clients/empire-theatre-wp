<?php
/**
 * Owner alerts for new orders, on every channel that is switched on.
 *
 * Channels (settings ordering.channels): email, webpush (the order desk on a
 * phone, tablet or PC), pushover, sms (Twilio). Pushover and SMS are built but
 * off until keys are added.
 *
 * @package Empire
 */

namespace Empire\Orders;

use Empire\Mail;
use Empire\Settings;
use Empire\Util\Money;
use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class Alerts {

	public static function new_order( ?array $order, bool $repeat = false ): void {
		if ( ! $order ) {
			return;
		}
		$ch    = (array) Settings::get( 'ordering.channels', array() );
		$title = ( $repeat ? 'Still waiting: ' : 'New order ' ) . $order['number'] . ' · ' . Money::format( $order['total_cents'] );
		$body  = self::summary( $order );
		$desk  = Desk::url();

		// Email once per order; repeats go to the instant channels only.
		if ( ! empty( $ch['email']['enabled'] ) && ! $repeat ) {
			$to = array_filter( (array) ( $ch['email']['to'] ?? array() ) );
			if ( ! $to ) {
				$to = array( get_option( 'admin_email' ) );
			}
			Mail::send( $to, $title, $body . "\n\nAnswer it on the order desk: " . $desk );
		}
		if ( ! empty( $ch['webpush']['enabled'] ) ) {
			WebPush::notify_all();
		}
		if ( ! empty( $ch['pushover']['enabled'] ) && ! empty( $ch['pushover']['app_token'] ) && ! empty( $ch['pushover']['user_key'] ) ) {
			wp_remote_post(
				'https://api.pushover.net/1/messages.json',
				array(
					'timeout' => 8,
					'body'    => array(
						'token'     => $ch['pushover']['app_token'],
						'user'      => $ch['pushover']['user_key'],
						'title'     => $title,
						'message'   => $body,
						'priority'  => 1,
						'url'       => $desk,
						'url_title' => 'Open order desk',
					),
				)
			);
		}
		if ( ! empty( $ch['sms']['enabled'] ) && ! $repeat ) {
			Sms::send( (string) ( $ch['sms']['to'] ?? '' ), $title . ' – ' . $desk );
		}
		Orders::mark_alerted( $order['id'] );
	}

	public static function summary( array $o ): string {
		$lines   = array();
		$pickup  = Time::parse( $o['pickup_at'] );
		$lines[] = sprintf( '%s %s for %s', $o['asap'] ? 'ASAP, about' : 'Pickup', $pickup ? wp_date( 'D M j, g:i a', $pickup->getTimestamp() ) : $o['pickup_at'], 'eatin' === $o['dining'] ? 'eat-in' : 'take-out' );
		$lines[] = $o['name'] . ' · ' . $o['phone_display'] . ' · ' . $o['email'];
		if ( $o['call_to_confirm'] ) {
			$lines[] = 'FIRST-TIME CUSTOMER: call to confirm before making it.';
		}
		$lines[] = '';
		foreach ( $o['items'] as $i ) {
			$opts    = $i['options'] ? ' (' . implode( ', ', array_column( $i['options'], 'choice' ) ) . ')' : '';
			$lines[] = sprintf( '%d × %s%s%s  %s', $i['qty'], $i['name'], $i['size'] ? ' ' . $i['size'] : '', $opts, Money::format( $i['line_cents'] ) );
		}
		if ( $o['notes'] ) {
			$lines[] = '';
			$lines[] = 'Notes: ' . $o['notes'];
		}
		$lines[] = '';
		$lines[] = sprintf( 'Subtotal %s · Tax %s (%s) · Total %s, paid at pickup', Money::format( $o['subtotal_cents'] ), Money::format( $o['tax_cents'] ), $o['tax_note'], Money::format( $o['total_cents'] ) );
		return implode( "\n", $lines );
	}
}
