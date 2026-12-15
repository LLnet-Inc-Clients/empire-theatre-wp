<?php
/**
 * Emails to customers, in their language. Each one also fires
 * `empire_customer_notify` so an SMS sender can be added later.
 *
 * @package Empire
 */

namespace Empire\Orders;

use Empire\I18n;
use Empire\Mail;
use Empire\Settings;
use Empire\Util\Money;
use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class CustomerMail {

	private static function t( string $en, string $lang ): string {
		return 'fr' === $lang ? I18n::t( $en, 'fr' ) : $en;
	}

	private static function when( string $local, string $lang ): string {
		$dt = Time::parse( $local );
		if ( ! $dt ) {
			return $local;
		}
		return \Empire\Blocks\View::when( $dt, $lang );
	}

	/** Where the customer can watch the order's status. */
	private static function track( array $o ): string {
		return "\n\n" . self::t( 'Follow your order:', $o['lang'] ) . ' ' . add_query_arg( 'order', $o['public_id'], \Empire\Blocks\View::page_url( 'order', $o['lang'] ) );
	}

	private static function footer( string $lang ): string {
		$b = (array) Settings::get( 'business' );
		return "\n\n— " . $b['name'] . "\n" . $b['address']['street'] . ', ' . $b['address']['city'] . "\n" . $b['phone'] . "\n" . self::t( 'Pay at pickup: cash, debit, Visa, Mastercard or tap.', $lang );
	}

	private static function items( array $o ): string {
		$out = array();
		foreach ( $o['items'] as $i ) {
			$opts  = $i['options'] ? ' (' . implode( ', ', array_column( $i['options'], 'choice' ) ) . ')' : '';
			$out[] = sprintf( '%d × %s%s%s', $i['qty'], $i['name'], $i['size'] ? ' ' . $i['size'] : '', $opts );
		}
		$out[] = sprintf( self::t( 'Total %s, tax included', $o['lang'] ), Money::format( $o['total_cents'], $o['lang'] ) );
		return implode( "\n", $out );
	}

	private static function send( array $o, string $kind, string $subject, string $body ): void {
		Mail::send( $o['email'], $subject, $body . self::footer( $o['lang'] ) );
		do_action( 'empire_customer_notify', $o, $kind, $subject );
		if ( Settings::get( 'ordering.customer_sms.enabled' ) && in_array( $kind, array( 'accepted', 'declined', 'ready' ), true ) ) {
			Sms::send( $o['phone'], $subject );
		}
	}

	public static function verify( array $o ): void {
		$l    = $o['lang'];
		$link = rest_url( 'empire/v1/order/verify' ) . '?token=' . $o['email_token'];
		self::send(
			$o,
			'verify',
			sprintf( self::t( 'Please confirm your order %s', $l ), $o['number'] ),
			sprintf( self::t( 'Thanks for your first order with us! Please click this link within 30 minutes to confirm it, and we will start on it:', $l ) ) . "\n\n" . $link . "\n\n" . self::items( $o )
		);
	}

	public static function received( array $o ): void {
		$l    = $o['lang'];
		$body = self::t( 'We have your order and will confirm the pickup time shortly.', $l );
		if ( $o['call_to_confirm'] ) {
			$body .= ' ' . self::t( 'As it is your first order, we may give you a quick call to confirm.', $l );
		}
		self::send( $o, 'received', sprintf( self::t( 'Order %s received', $l ), $o['number'] ), $body . "\n\n" . self::items( $o ) . self::track( $o ) );
	}

	public static function status( array $o ): void {
		$l = $o['lang'];
		switch ( $o['status'] ) {
			case 'accepted':
				self::send( $o, 'accepted', sprintf( self::t( 'Order %1$s accepted: ready %2$s', $l ), $o['number'], self::when( (string) $o['ready_at'], $l ) ), self::t( 'Your order is confirmed. See you soon!', $l ) . "\n\n" . self::items( $o ) . self::track( $o ) );
				break;
			case 'ready':
				self::send( $o, 'ready', sprintf( self::t( 'Order %s is ready for pickup', $l ), $o['number'] ), self::t( 'Your order is ready at the counter.', $l ) . "\n\n" . self::items( $o ) );
				break;
			case 'declined':
			case 'expired':
				$reason = 'expired' === $o['status'] && str_starts_with( $o['decline_reason'], 'No answer' )
					? self::t( 'We’re sorry: we couldn’t confirm your order in time. Please call us if you would still like it.', $l )
					: ( 'expired' === $o['status']
						? self::t( 'Your order was not confirmed by email in time, so it was cancelled.', $l )
						: sprintf( self::t( 'We’re sorry, we can’t take this order: %s', $l ), $o['decline_reason'] ) );
				self::send( $o, 'declined', sprintf( self::t( 'Order %s could not be accepted', $l ), $o['number'] ), $reason );
				break;
			case 'cancelled':
				self::send( $o, 'cancelled', sprintf( self::t( 'Order %s cancelled', $l ), $o['number'] ), self::t( 'Your order has been cancelled. Please call us with any questions.', $l ) );
				break;
		}
	}
}
