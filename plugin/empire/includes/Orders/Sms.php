<?php
/**
 * Text messages through Twilio. Off until keys are set in
 * ordering.channels.sms (owner alerts) and ordering.customer_sms (customers).
 *
 * Another provider can take over with the `empire_sms_send` filter: return
 * true when it sent the message.
 *
 * @package Empire
 */

namespace Empire\Orders;

use Empire\Settings;

defined( 'ABSPATH' ) || exit;

final class Sms {

	public static function send( string $to, string $text ): bool {
		$digits = Orders::phone( $to );
		if ( ! $digits ) {
			return false;
		}
		$handled = apply_filters( 'empire_sms_send', null, '+1' . $digits, $text );
		if ( null !== $handled ) {
			return (bool) $handled;
		}
		$c = (array) Settings::get( 'ordering.channels.sms', array() );
		if ( empty( $c['account_sid'] ) || empty( $c['auth_token'] ) || empty( $c['from'] ) ) {
			return false;
		}
		$r = wp_remote_post(
			'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode( $c['account_sid'] ) . '/Messages.json',
			array(
				'timeout' => 10,
				'headers' => array( 'Authorization' => 'Basic ' . base64_encode( $c['account_sid'] . ':' . $c['auth_token'] ) ), // phpcs:ignore
				'body'    => array(
					'To'   => '+1' . $digits,
					'From' => $c['from'],
					'Body' => mb_substr( $text, 0, 600 ),
				),
			)
		);
		return ! is_wp_error( $r ) && wp_remote_retrieve_response_code( $r ) < 300;
	}
}
