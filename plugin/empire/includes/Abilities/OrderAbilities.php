<?php
/**
 * Ordering abilities.
 *
 * @package Empire
 */

namespace Empire\Abilities;

use Empire\Audit;
use Empire\Menu\Menu;
use Empire\Orders\Desk;
use Empire\Orders\Orders;
use Empire\Orders\WebPush;
use Empire\Settings;
use Empire\Util\Money;
use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class OrderAbilities {

	public static function defs(): array {
		$order = S::ref( 'Order number (e.g. 42 or "#42").' );
		return array(
			'empire/list-orders'  => array(
				'label'       => 'List orders',
				'description' => 'Online orders: open ones by default (new, accepted, ready, unconfirmed), or by status and pickup date.',
				'cap'         => 'empire_manage_orders',
				'readonly'    => true,
				'input'       => array(
					'status' => S::list_of( S::enum( 'Status', array_merge( Orders::OPEN_STATUSES, Orders::CLOSED_STATUSES ) ), 'Statuses.', 9 ),
					'date'   => S::date( 'Pickup date' ),
				),
				'run'         => array( self::class, 'list' ),
			),
			'empire/get-order'    => array(
				'label'       => 'Get an order',
				'description' => 'One order with items, options, notes, customer phone and whether a first-time customer still needs a call.',
				'cap'         => 'empire_manage_orders',
				'readonly'    => true,
				'input'       => array( 'order' => $order ),
				'required'    => array( 'order' ),
				'run'         => array( self::class, 'get' ),
			),
			'empire/accept-order' => array(
				'label'       => 'Accept an order',
				'description' => 'Accept an order with a ready time; the customer gets an email. For a first-time customer, the owner must have phoned them: set phone_confirmed true only when he says he did.',
				'cap'         => 'empire_manage_orders',
				'input'       => array(
					'order'           => $order,
					'ready_in'        => S::int( 'Ready in this many minutes from now.', array( 'minimum' => 0, 'maximum' => 600 ) ),
					'ready_at'        => S::datetime( 'Or ready at this time' ),
					'phone_confirmed' => S::bool( 'The owner phoned the customer and confirmed.' ),
				),
				'required'    => array( 'order' ),
				'run'         => array( self::class, 'accept' ),
			),
			'empire/decline-order' => array(
				'label'       => 'Decline an order',
				'description' => 'Decline an order with a short reason the customer will read by email.',
				'cap'         => 'empire_manage_orders',
				'destructive' => true,
				'input'       => array(
					'order'  => $order,
					'reason' => S::str( 'Reason, polite and short.', array( 'maxLength' => 200 ) ),
				),
				'required'    => array( 'order', 'reason' ),
				'run'         => array( self::class, 'decline' ),
			),
			'empire/update-order' => array(
				'label'       => 'Mark an order ready, picked up, no-show or cancelled',
				'description' => 'Move an accepted order along. ready emails the customer.',
				'cap'         => 'empire_manage_orders',
				'input'       => array(
					'order'  => $order,
					'status' => S::enum( 'New status.', array( 'ready', 'picked_up', 'no_show', 'cancelled' ) ),
				),
				'required'    => array( 'order', 'status' ),
				'run'         => array( self::class, 'update' ),
			),
			'empire/pause-orders' => array(
				'label'       => 'Pause online orders',
				'description' => 'Stop new online orders for a while on a busy night. They resume by themselves at the end.',
				'cap'         => 'empire_manage_orders',
				'idempotent'  => true,
				'input'       => array(
					'minutes' => S::int( 'For how long (default 60).', array( 'minimum' => 5, 'maximum' => 1440 ) ),
					'until'   => S::datetime( 'Or until this time' ),
					'message' => S::str( 'Optional message for customers.', array( 'maxLength' => 200 ) ),
				),
				'run'         => array( self::class, 'pause' ),
			),
			'empire/resume-orders' => array(
				'label'       => 'Resume online orders',
				'description' => 'Take online orders again after a pause.',
				'cap'         => 'empire_manage_orders',
				'idempotent'  => true,
				'run'         => static fn() => Orders::resume(),
			),
			'empire/set-ordering' => array(
				'label'       => 'Ordering settings',
				'description' => 'Switch online ordering on or off and change its rules. Turning it on is refused while orderable items lack confirmed prices or no alert email is set.',
				'cap'         => 'empire_manage_settings',
				'idempotent'  => true,
				'input'       => array(
					'enabled'              => S::bool( 'Online ordering on or off.' ),
					'prep_minutes'         => S::int( 'Default preparation time.', array( 'minimum' => 5, 'maximum' => 180 ) ),
					'max_subtotal'         => S::price( 'Largest online order before tax; bigger orders must phone.' ),
					'days_ahead'           => S::int( 'How many days ahead people can order.', array( 'minimum' => 0, 'maximum' => 14 ) ),
					'last_order_minutes'   => S::int( 'Last pickup this many minutes before the kitchen closes.', array( 'minimum' => 0, 'maximum' => 180 ) ),
					'realert_minutes'      => S::int( 'Repeat alerts this often while an order waits.', array( 'minimum' => 1, 'maximum' => 30 ) ),
					'auto_decline_minutes' => S::int( 'Decline with an apology after this long unanswered (0 = never).', array( 'minimum' => 0, 'maximum' => 120 ) ),
					'first_time'           => S::enum( 'First-time customers: phone call, email link, or both.', array( 'phone', 'email', 'both' ) ),
					'alert_emails'         => S::list_of( array( 'type' => 'string', 'format' => 'email' ), 'Who gets new-order emails.', 5 ),
					'email_alerts'         => S::bool( 'Email channel on/off.' ),
					'push_alerts'          => S::bool( 'Order-desk push alerts on/off.' ),
				),
				'run'         => array( self::class, 'settings' ),
			),
		);
	}

	private static function order_id( $ref ): int {
		$id = (int) ltrim( (string) $ref, '#' );
		if ( ! $id || ! Orders::get( $id ) ) {
			throw new \RuntimeException( 'No order ' . $ref . '.' );
		}
		return $id;
	}

	private static function result( $r ) {
		if ( is_wp_error( $r ) ) {
			throw new \RuntimeException( $r->get_error_message() );
		}
		return array( 'order' => $r );
	}

	public static function list( array $in ): array {
		$orders = Orders::list(
			array(
				'status' => $in['status'] ?? Orders::OPEN_STATUSES,
				'date'   => $in['date'] ?? '',
			)
		);
		foreach ( $orders as &$o ) {
			unset( $o['email_token'] );
		}
		return array( 'orders' => $orders, 'state' => Orders::state(), 'desk' => Desk::url() );
	}

	public static function get( array $in ): array {
		$o = Orders::get( self::order_id( $in['order'] ) );
		unset( $o['email_token'] );
		return $o;
	}

	public static function accept( array $in ): array {
		$id    = self::order_id( $in['order'] );
		$order = Orders::get( $id );
		if ( $order['call_to_confirm'] && empty( $in['phone_confirmed'] ) ) {
			throw new \RuntimeException( 'First-time customer: the owner must phone ' . $order['phone_display'] . ' to confirm, then accept with phone_confirmed true.' );
		}
		$ready = null;
		if ( ! empty( $in['ready_at'] ) ) {
			$ready = Time::parse( $in['ready_at'] );
		} elseif ( isset( $in['ready_in'] ) ) {
			$ready = Time::now()->modify( '+' . (int) $in['ready_in'] . ' minutes' );
		}
		return self::result( Orders::accept( $id, $ready, ! empty( $in['phone_confirmed'] ) ) );
	}

	public static function decline( array $in ): array {
		return self::result( Orders::decline( self::order_id( $in['order'] ), $in['reason'] ) );
	}

	public static function update( array $in ): array {
		return self::result( Orders::set_status( self::order_id( $in['order'] ), $in['status'] ) );
	}

	public static function pause( array $in ): array {
		$until = null;
		if ( ! empty( $in['until'] ) ) {
			$until = Time::parse( $in['until'] );
		} elseif ( ! empty( $in['minutes'] ) ) {
			$until = Time::now()->modify( '+' . (int) $in['minutes'] . ' minutes' );
		}
		return Orders::pause( $until, (string) ( $in['message'] ?? '' ) );
	}

	public static function settings( array $in ): array {
		$map = array(
			'prep_minutes'         => 'prep_minutes',
			'days_ahead'           => 'days_ahead',
			'last_order_minutes'   => 'last_order_minutes',
			'realert_minutes'      => 'realert_minutes',
			'auto_decline_minutes' => 'auto_decline_minutes',
			'first_time'           => 'first_time',
		);
		foreach ( $map as $in_key => $key ) {
			if ( isset( $in[ $in_key ] ) ) {
				Settings::set( 'ordering.' . $key, $in[ $in_key ] );
			}
		}
		if ( isset( $in['max_subtotal'] ) ) {
			$c = Money::to_cents( $in['max_subtotal'] );
			if ( null !== $c ) {
				Settings::set( 'ordering.max_subtotal_cents', $c );
			}
		}
		if ( isset( $in['alert_emails'] ) ) {
			Settings::set( 'ordering.channels.email.to', array_values( array_filter( array_map( 'sanitize_email', $in['alert_emails'] ) ) ) );
		}
		if ( isset( $in['email_alerts'] ) ) {
			Settings::set( 'ordering.channels.email.enabled', (bool) $in['email_alerts'] );
		}
		if ( isset( $in['push_alerts'] ) ) {
			Settings::set( 'ordering.channels.webpush.enabled', (bool) $in['push_alerts'] );
		}
		$warnings = array();
		if ( isset( $in['enabled'] ) ) {
			if ( $in['enabled'] ) {
				$unpriced = Menu::unpriced_orderable();
				if ( $unpriced ) {
					throw new \RuntimeException( 'Not switched on: these orderable items have no confirmed price: ' . implode( ', ', array_slice( $unpriced, 0, 15 ) ) . ( count( $unpriced ) > 15 ? '…' : '' ) . '. Set their prices or mark them not orderable.' );
				}
				if ( ! array_filter( (array) Settings::get( 'ordering.channels.email.to', array() ) ) ) {
					throw new \RuntimeException( 'Not switched on: add an alert email address first (alert_emails).' );
				}
				if ( ! WebPush::devices() ) {
					$warnings[] = 'No device has turned on order-desk alerts yet: open ' . Desk::url() . ' on the phone, add it to the Home Screen and tap "Turn on alerts".';
				}
			}
			Settings::set( 'ordering.enabled', (bool) $in['enabled'] );
			\Empire\Cron::schedule();
		}
		Audit::log( 'ordering_settings', 'settings', 0, wp_json_encode( $in ) );
		$o = (array) Settings::get( 'ordering' );
		unset( $o['channels']['pushover']['app_token'], $o['channels']['sms']['auth_token'] );
		return array( 'ordering' => $o, 'state' => Orders::state(), 'alert_devices' => WebPush::devices(), 'warnings' => $warnings );
	}
}
