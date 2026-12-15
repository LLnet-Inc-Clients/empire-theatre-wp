<?php
/**
 * Online ordering: pickup only, pay at pickup.
 *
 * Statuses
 *   awaiting_confirmation  first-time customer who has not clicked the email link yet
 *   new                    waiting for the owner (alerts repeat until answered)
 *   accepted               owner gave a ready time
 *   ready                  food is ready at the counter
 *   picked_up | no_show    closed
 *   declined | expired | cancelled  closed without a sale
 *
 * @package Empire
 */

namespace Empire\Orders;

use Empire\Audit;
use Empire\Install;
use Empire\Menu\Menu;
use Empire\Settings;
use Empire\SiteInfo;
use Empire\Util\Money;
use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class Orders {

	public const OPEN_STATUSES   = array( 'awaiting_confirmation', 'new', 'accepted', 'ready' );
	public const CLOSED_STATUSES = array( 'picked_up', 'no_show', 'declined', 'expired', 'cancelled' );
	public const VERIFY_MINUTES  = 30;
	public const MAX_LINES       = 30;
	public const MAX_QTY         = 20;

	private static function t( string $name ): string {
		return Install::table( $name );
	}

	/* ------------------------------------------------------------------ state */

	/** Is ordering on, paused, and can it take an order now? */
	public static function state(): array {
		$o       = (array) Settings::get( 'ordering' );
		$paused  = false;
		$until   = $o['paused_until'] ?? null;
		if ( $until ) {
			$dt = Time::parse( (string) $until );
			if ( $dt && $dt > Time::now() ) {
				$paused = true;
			} else {
				Settings::set( 'ordering.paused_until', null );
				$until = null;
			}
		}
		$kitchen_open = SiteInfo::is_open( 'kitchen' );
		return array(
			'enabled'        => (bool) $o['enabled'],
			'paused'         => $paused,
			'paused_until'   => $until,
			'pause_message'  => $paused ? (string) $o['pause_message'] : '',
			'kitchen_open'   => $kitchen_open,
			'asap_available' => $o['enabled'] && ! $paused && (bool) self::asap_time(),
			'prep_minutes'   => (int) $o['prep_minutes'],
			'max_subtotal'   => Money::format( (int) $o['max_subtotal_cents'] ),
			'days_ahead'     => (int) $o['days_ahead'],
		);
	}

	/* ---------------------------------------------------------------- pickup */

	/** Latest pickup and earliest pickup for each kitchen range on a date. */
	private static function windows( string $date ): array {
		$prep = (int) Settings::get( 'ordering.prep_minutes', 25 );
		$last = (int) Settings::get( 'ordering.last_order_minutes', 30 );
		$out  = array();
		foreach ( SiteInfo::hours_on( $date, 'kitchen' )['ranges'] as [ $open, $close ] ) {
			$o = Time::parse( "$date $open" );
			$c = Time::parse( "$date $close" );
			if ( ! $o || ! $c ) {
				continue;
			}
			if ( $c <= $o ) {
				$c = $c->modify( '+1 day' );
			}
			$from = $o->modify( "+$prep minutes" );
			$to   = $c->modify( "-$last minutes" );
			if ( $to >= $from ) {
				$out[] = array( $from, $to );
			}
		}
		return $out;
	}

	/** Earliest ASAP pickup if the kitchen can take one right now, else null. */
	public static function asap_time(): ?\DateTimeImmutable {
		$prep  = (int) Settings::get( 'ordering.prep_minutes', 25 );
		$ready = Time::now()->modify( "+$prep minutes" );
		if ( ! SiteInfo::is_open( 'kitchen' ) ) {
			return null;
		}
		foreach ( array( Time::today(), Time::now()->modify( '-1 day' )->format( 'Y-m-d' ) ) as $date ) {
			foreach ( self::windows( $date ) as [ $from, $to ] ) {
				if ( $ready <= $to && Time::now() >= $from->modify( "-$prep minutes" ) ) {
					return $ready < $from ? $from : $ready;
				}
			}
		}
		return null;
	}

	/** Pickup slots ("H:i") still open on a date. */
	public static function slots( string $date ): array {
		$step   = max( 5, (int) Settings::get( 'ordering.slot_minutes', 15 ) );
		$prep   = (int) Settings::get( 'ordering.prep_minutes', 25 );
		$days   = (int) Settings::get( 'ordering.days_ahead', 7 );
		$limit  = Time::now()->modify( "+$days days" )->format( 'Y-m-d' );
		if ( ! Time::is_date( $date ) || $date < Time::today() || $date > $limit ) {
			return array();
		}
		$soonest = Time::now()->modify( "+$prep minutes" );
		$out     = array();
		foreach ( self::windows( $date ) as [ $from, $to ] ) {
			// Round the first slot up to the step.
			$m     = (int) $from->format( 'i' );
			$slot  = $from->modify( '+' . ( ( $step - $m % $step ) % $step ) . ' minutes' );
			while ( $slot <= $to ) {
				if ( $slot >= $soonest ) {
					$out[] = $slot->format( 'Y-m-d H:i' );
				}
				$slot = $slot->modify( "+$step minutes" );
			}
		}
		return $out;
	}

	/* ----------------------------------------------------------------- price */

	/**
	 * Price a cart server-side.
	 *
	 * @param array $lines [{item_id, qty, size?, options?: {group_key: [choice labels]}}].
	 * @return array|\WP_Error {lines, subtotal, tax, total, tax_note}
	 */
	public static function price( array $lines, string $lang = 'en' ) {
		if ( ! $lines ) {
			return new \WP_Error( 'empire_empty', self::msg( 'Your order is empty.', $lang ) );
		}
		if ( count( $lines ) > self::MAX_LINES ) {
			return new \WP_Error( 'empire_too_many', self::msg( 'That is a lot of items: please call us to order.', $lang ) );
		}
		$out      = array();
		$food     = 0;
		$standard = 0;
		foreach ( $lines as $line ) {
			$item = Menu::get( (int) ( $line['item_id'] ?? 0 ) );
			$qty  = (int) ( $line['qty'] ?? 1 );
			if ( ! $item || 'publish' !== $item['status'] || ! $item['orderable'] ) {
				return new \WP_Error( 'empire_item', self::msg( 'An item in your order is no longer available.', $lang ) );
			}
			if ( $item['sold_out'] ) {
				return new \WP_Error( 'empire_sold_out', sprintf( self::msg( 'Sorry, %s is sold out.', $lang ), $item['name'] ) );
			}
			if ( $qty < 1 || $qty > self::MAX_QTY ) {
				return new \WP_Error( 'empire_qty', self::msg( 'Please check the quantities.', $lang ) );
			}
			$unit = $item['price_cents'];
			$size = '';
			if ( $item['sizes'] ) {
				$want = (string) ( $line['size'] ?? '' );
				$hit  = null;
				foreach ( $item['sizes'] as $s ) {
					if ( $s['label'] === $want ) {
						$hit = $s;
					}
				}
				if ( ! $hit ) {
					return new \WP_Error( 'empire_size', sprintf( self::msg( 'Please choose a size for %s.', $lang ), $item['name'] ) );
				}
				$unit = $hit['price_cents'];
				$size = $hit['label'];
			}
			if ( null === $unit ) {
				return new \WP_Error( 'empire_unpriced', sprintf( self::msg( '%s can’t be ordered online yet.', $lang ), $item['name'] ) );
			}
			$chosen = array();
			$given  = (array) ( $line['options'] ?? array() );
			foreach ( $item['options'] as $group ) {
				$picked = array_values( array_unique( (array) ( $given[ $group['key'] ] ?? array() ) ) );
				if ( $group['required'] && ! $picked ) {
					return new \WP_Error( 'empire_option', sprintf( self::msg( 'Please choose %1$s for %2$s.', $lang ), mb_strtolower( $group['label'] ), $item['name'] ) );
				}
				if ( count( $picked ) > $group['max'] ) {
					return new \WP_Error( 'empire_option', sprintf( self::msg( 'Too many choices for %s.', $lang ), $item['name'] ) );
				}
				foreach ( $picked as $label ) {
					$choice = null;
					foreach ( $group['choices'] as $c ) {
						if ( $c['label'] === $label ) {
							$choice = $c;
						}
					}
					if ( ! $choice ) {
						return new \WP_Error( 'empire_option', sprintf( self::msg( 'Please check the options for %s.', $lang ), $item['name'] ) );
					}
					$unit    += (int) $choice['price_cents'];
					$chosen[] = array( 'group' => $group['label'], 'choice' => $choice['label'], 'price_cents' => (int) $choice['price_cents'] );
				}
			}
			$line_cents = $unit * $qty;
			if ( 'food' === $item['tax_class'] ) {
				$food += $line_cents;
			} else {
				$standard += $line_cents;
			}
			$out[] = array(
				'item_id'    => $item['id'],
				'name'       => $item['name'],
				'size'       => $size,
				'options'    => $chosen,
				'qty'        => $qty,
				'unit_cents' => $unit,
				'line_cents' => $line_cents,
				'tax_class'  => $item['tax_class'],
			);
		}
		$tax = Money::bill_tax( $food, $standard );
		return array(
			'lines'    => $out,
			'subtotal' => $food + $standard,
			'tax'      => $tax['tax'],
			'total'    => $food + $standard + $tax['tax'],
			'tax_note' => self::msg( $tax['note'], $lang ),
		);
	}

	/* ----------------------------------------------------------------- place */

	/**
	 * Validate and store a customer order.
	 *
	 * @return array|\WP_Error Public summary.
	 */
	public static function place( array $p ) {
		global $wpdb;
		$lang  = 'fr' === ( $p['lang'] ?? 'en' ) ? 'fr' : 'en';
		$state = self::state();
		if ( ! $state['enabled'] ) {
			return new \WP_Error( 'empire_off', self::msg( 'Online ordering isn’t available yet. Please call us.', $lang ), array( 'status' => 503 ) );
		}
		if ( $state['paused'] ) {
			return new \WP_Error( 'empire_paused', $state['pause_message'] ?: self::msg( 'We’re very busy right now and have paused online orders. Please try again a little later or call us.', $lang ), array( 'status' => 503 ) );
		}

		$name  = sanitize_text_field( (string) ( $p['name'] ?? '' ) );
		$email = sanitize_email( (string) ( $p['email'] ?? '' ) );
		$phone = self::phone( (string) ( $p['phone'] ?? '' ) );
		if ( '' === $name || ! is_email( $email ) || ! $phone ) {
			return new \WP_Error( 'empire_contact', self::msg( 'Please give your name, a valid email and a 10-digit phone number.', $lang ), array( 'status' => 400 ) );
		}

		$priced = self::price( (array) ( $p['items'] ?? array() ), $lang );
		if ( is_wp_error( $priced ) ) {
			$priced->add_data( array( 'status' => 400 ) );
			return $priced;
		}
		$max = (int) Settings::get( 'ordering.max_subtotal_cents', 10000 );
		if ( $priced['subtotal'] > $max ) {
			return new \WP_Error( 'empire_too_big', sprintf( self::msg( 'Orders over %1$s before tax need a phone call: %2$s.', $lang ), Money::format( $max, $lang ), Settings::get( 'business.phone' ) ), array( 'status' => 400 ) );
		}

		// Pickup time.
		$asap = empty( $p['pickup_at'] );
		if ( $asap ) {
			$pickup = self::asap_time();
			if ( ! $pickup ) {
				return new \WP_Error( 'empire_closed', self::msg( 'The kitchen isn’t taking orders right now. Please choose a pickup time.', $lang ), array( 'status' => 400 ) );
			}
		} else {
			$slot = (string) $p['pickup_at'];
			if ( ! in_array( $slot, self::slots( substr( $slot, 0, 10 ) ), true ) ) {
				return new \WP_Error( 'empire_slot', self::msg( 'That pickup time isn’t available any more. Please pick another.', $lang ), array( 'status' => 400 ) );
			}
			$pickup = Time::parse( $slot );
		}

		// Customer and first-time check.
		$customer = self::customer( $phone, $email, $name );
		if ( ! empty( $customer['blocked'] ) ) {
			return new \WP_Error( 'empire_call', self::msg( 'Please call us to place your order.', $lang ), array( 'status' => 403 ) );
		}
		$first  = 0 === (int) $customer['completed_orders'];
		$policy = (string) Settings::get( 'ordering.first_time', 'both' );
		$verify = $first && in_array( $policy, array( 'email', 'both' ), true );

		$now       = current_time( 'mysql' );
		$public_id = self::public_id();
		$token     = bin2hex( random_bytes( 16 ) );
		$wpdb->insert(
			self::t( 'orders' ),
			array(
				'public_id'      => $public_id,
				'status'         => $verify ? 'awaiting_confirmation' : 'new',
				'customer_id'    => (int) $customer['id'],
				'name'           => $name,
				'phone'          => $phone,
				'email'          => $email,
				'lang'           => $lang,
				'pickup_at'      => $pickup->format( 'Y-m-d H:i:s' ),
				'asap'           => $asap ? 1 : 0,
				'dining'         => 'eatin' === ( $p['dining'] ?? '' ) ? 'eatin' : 'takeout',
				'subtotal_cents' => $priced['subtotal'],
				'tax_cents'      => $priced['tax'],
				'total_cents'    => $priced['total'],
				'tax_note'       => $priced['tax_note'],
				'notes'          => sanitize_textarea_field( mb_substr( (string) ( $p['notes'] ?? '' ), 0, 500 ) ),
				'first_time'     => $first ? 1 : 0,
				'email_token'    => $token,
				'new_at'         => $verify ? null : $now,
				'created_at'     => $now,
				'updated_at'     => $now,
				'ip_hash'        => hash( 'sha256', wp_salt() . ( $_SERVER['REMOTE_ADDR'] ?? '' ) ), // phpcs:ignore
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( ! $id ) {
			return new \WP_Error( 'empire_db', self::msg( 'Something went wrong. Please call us.', $lang ), array( 'status' => 500 ) );
		}
		foreach ( $priced['lines'] as $line ) {
			$wpdb->insert(
				self::t( 'order_items' ),
				array(
					'order_id'   => $id,
					'item_id'    => $line['item_id'],
					'name'       => $line['name'],
					'size'       => $line['size'],
					'options'    => wp_json_encode( $line['options'] ),
					'qty'        => $line['qty'],
					'unit_cents' => $line['unit_cents'],
					'line_cents' => $line['line_cents'],
					'tax_class'  => $line['tax_class'],
				)
			);
		}
		$order = self::get( $id );
		Audit::$source = 'customer';
		Audit::log( 'order_placed', 'order', $id, $public_id . ' ' . Money::format( $priced['total'] ) );
		if ( $verify ) {
			CustomerMail::verify( $order );
		} else {
			CustomerMail::received( $order );
			Alerts::new_order( $order );
		}
		do_action( 'empire_order_status_changed', $order, '', $order['status'] );
		return self::public_view( $order );
	}

	/** Customer clicked the email link. */
	public static function verify_email( string $token ): ?array {
		global $wpdb;
		$t   = self::t( 'orders' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, status, customer_id FROM $t WHERE email_token = %s", $token ), ARRAY_A ); // phpcs:ignore
		if ( ! $row ) {
			return null;
		}
		if ( 'awaiting_confirmation' === $row['status'] ) {
			$now = current_time( 'mysql' );
			$wpdb->update( $t, array( 'status' => 'new', 'email_verified_at' => $now, 'new_at' => $now, 'updated_at' => $now ), array( 'id' => $row['id'] ) );
			$wpdb->update( self::t( 'customers' ), array( 'verified_at' => $now ), array( 'id' => $row['customer_id'] ) );
			$order = self::get( (int) $row['id'] );
			CustomerMail::received( $order );
			Alerts::new_order( $order );
			do_action( 'empire_order_status_changed', $order, 'awaiting_confirmation', 'new' );
		}
		return self::get( (int) $row['id'] );
	}

	/* --------------------------------------------------------------- owner */

	/** @return array|\WP_Error */
	public static function accept( int $id, ?\DateTimeImmutable $ready_at = null, bool $phone_confirmed = false ) {
		$order = self::get( $id );
		if ( ! $order ) {
			return new \WP_Error( 'empire_order', 'No such order.' );
		}
		if ( ! in_array( $order['status'], array( 'new', 'awaiting_confirmation' ), true ) ) {
			return new \WP_Error( 'empire_order_state', 'Order ' . $order['number'] . ' is already ' . $order['status'] . '.' );
		}
		$pickup   = Time::parse( $order['pickup_at'] );
		$ready_at = $ready_at ?? $pickup;
		$fields   = array(
			'status'      => 'accepted',
			'ready_at'    => $ready_at->format( 'Y-m-d H:i:s' ),
			'accepted_at' => current_time( 'mysql' ),
		);
		if ( $phone_confirmed ) {
			$fields['phone_confirmed_at'] = current_time( 'mysql' );
		}
		return self::transition( $order, $fields, 'Accepted, ready ' . $ready_at->format( 'D H:i' ) );
	}

	/** @return array|\WP_Error */
	public static function decline( int $id, string $reason, string $status = 'declined' ) {
		$order = self::get( $id );
		if ( ! $order ) {
			return new \WP_Error( 'empire_order', 'No such order.' );
		}
		if ( in_array( $order['status'], self::CLOSED_STATUSES, true ) ) {
			return new \WP_Error( 'empire_order_state', 'Order ' . $order['number'] . ' is already ' . $order['status'] . '.' );
		}
		return self::transition(
			$order,
			array(
				'status'         => $status,
				'decline_reason' => sanitize_text_field( $reason ),
				'closed_at'      => current_time( 'mysql' ),
			),
			ucfirst( $status ) . ': ' . $reason
		);
	}

	/** ready, picked_up, no_show or cancelled. @return array|\WP_Error */
	public static function set_status( int $id, string $status ) {
		$order   = self::get( $id );
		$allowed = array(
			'ready'     => array( 'accepted' ),
			'picked_up' => array( 'accepted', 'ready' ),
			'no_show'   => array( 'accepted', 'ready' ),
			'cancelled' => array( 'new', 'accepted', 'ready', 'awaiting_confirmation' ),
		);
		if ( ! $order ) {
			return new \WP_Error( 'empire_order', 'No such order.' );
		}
		if ( ! isset( $allowed[ $status ] ) || ! in_array( $order['status'], $allowed[ $status ], true ) ) {
			return new \WP_Error( 'empire_order_state', sprintf( 'Order %s is %s and cannot become %s.', $order['number'], $order['status'], $status ) );
		}
		$fields = array( 'status' => $status );
		if ( in_array( $status, self::CLOSED_STATUSES, true ) ) {
			$fields['closed_at'] = current_time( 'mysql' );
		}
		$result = self::transition( $order, $fields, ucfirst( str_replace( '_', ' ', $status ) ) );
		if ( ! is_wp_error( $result ) && in_array( $status, array( 'picked_up', 'no_show' ), true ) ) {
			global $wpdb;
			$col = 'picked_up' === $status ? 'completed_orders' : 'no_shows';
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'customers' ) . " SET $col = $col + 1 WHERE id = %d", $order['customer_id'] ) ); // phpcs:ignore
		}
		return $result;
	}

	private static function transition( array $order, array $fields, string $summary ) {
		global $wpdb;
		$fields['updated_at'] = current_time( 'mysql' );
		$wpdb->update( self::t( 'orders' ), $fields, array( 'id' => $order['id'] ) );
		$new = self::get( $order['id'] );
		Audit::log( 'order_' . $new['status'], 'order', $order['id'], $order['number'] . ': ' . $summary );
		CustomerMail::status( $new );
		do_action( 'empire_order_status_changed', $new, $order['status'], $new['status'] );
		return $new;
	}

	public static function pause( ?\DateTimeImmutable $until, string $message = '' ): array {
		$until = $until ?? Time::now()->modify( '+60 minutes' );
		Settings::set( 'ordering.paused_until', $until->format( 'Y-m-d H:i' ) );
		Settings::set( 'ordering.pause_message', sanitize_text_field( $message ) );
		Audit::log( 'orders_paused', 'settings', 0, 'Paused until ' . $until->format( 'Y-m-d H:i' ) );
		return self::state();
	}

	public static function resume(): array {
		Settings::set( 'ordering.paused_until', null );
		Settings::set( 'ordering.pause_message', '' );
		Audit::log( 'orders_resumed', 'settings', 0, 'Resumed' );
		return self::state();
	}

	/* ------------------------------------------------------------- timers */

	/** Every minute while ordering is on (and on each order-desk poll). */
	public static function tick(): void {
		global $wpdb;
		if ( get_transient( 'empire_tick_lock' ) ) {
			return;
		}
		set_transient( 'empire_tick_lock', 1, 50 );
		$t      = self::t( 'orders' );
		$now    = Time::now();
		$realert = max( 1, (int) Settings::get( 'ordering.realert_minutes', 3 ) );
		$decline = max( 0, (int) Settings::get( 'ordering.auto_decline_minutes', 15 ) );

		$waiting = $wpdb->get_results( "SELECT id, new_at, last_alert_at FROM $t WHERE status = 'new'", ARRAY_A ); // phpcs:ignore
		foreach ( $waiting as $row ) {
			$since = Time::parse( substr( (string) $row['new_at'], 0, 16 ) );
			if ( ! $since ) {
				continue;
			}
			$age = ( $now->getTimestamp() - $since->getTimestamp() ) / 60;
			if ( $decline && $age >= $decline ) {
				Audit::$source = 'timer';
				self::decline( (int) $row['id'], 'No answer within ' . $decline . ' minutes', 'expired' );
				continue;
			}
			$last = $row['last_alert_at'] ? Time::parse( substr( $row['last_alert_at'], 0, 16 ) ) : null;
			if ( ! $last || ( $now->getTimestamp() - $last->getTimestamp() ) / 60 >= $realert ) {
				Alerts::new_order( self::get( (int) $row['id'] ), true );
			}
		}

		$cutoff = $now->modify( '-' . self::VERIFY_MINUTES . ' minutes' )->format( 'Y-m-d H:i:s' );
		$stale  = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $t WHERE status = 'awaiting_confirmation' AND created_at < %s", $cutoff ) ); // phpcs:ignore
		foreach ( $stale as $id ) {
			Audit::$source = 'timer';
			self::decline( (int) $id, 'Email not confirmed', 'expired' );
		}
		delete_transient( 'empire_tick_lock' );
	}

	/* ---------------------------------------------------------------- read */

	public static function get( $id_or_public ): ?array {
		global $wpdb;
		$t   = self::t( 'orders' );
		$col = is_numeric( $id_or_public ) ? 'id' : 'public_id';
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE $col = %s", (string) $id_or_public ), ARRAY_A ); // phpcs:ignore
		if ( ! $row ) {
			return null;
		}
		$items = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'order_items' ) . ' WHERE order_id = %d ORDER BY id', $row['id'] ), ARRAY_A ); // phpcs:ignore
		return array(
			'id'              => (int) $row['id'],
			'number'          => '#' . $row['id'],
			'public_id'       => $row['public_id'],
			'status'          => $row['status'],
			'customer_id'     => (int) $row['customer_id'],
			'name'            => $row['name'],
			'phone'           => $row['phone'],
			'phone_display'   => self::phone_display( $row['phone'] ),
			'email'           => $row['email'],
			'lang'            => $row['lang'],
			'pickup_at'       => substr( $row['pickup_at'], 0, 16 ),
			'asap'            => (bool) $row['asap'],
			'dining'          => $row['dining'],
			'ready_at'        => $row['ready_at'] ? substr( $row['ready_at'], 0, 16 ) : null,
			'subtotal_cents'  => (int) $row['subtotal_cents'],
			'tax_cents'       => (int) $row['tax_cents'],
			'total_cents'     => (int) $row['total_cents'],
			'total'           => Money::format( (int) $row['total_cents'] ),
			'tax_note'        => $row['tax_note'],
			'notes'           => (string) $row['notes'],
			'first_time'      => (bool) $row['first_time'],
			'call_to_confirm' => (bool) $row['first_time'] && in_array( Settings::get( 'ordering.first_time' ), array( 'phone', 'both' ), true ) && ! $row['phone_confirmed_at'],
			'email_verified'  => (bool) $row['email_verified_at'],
			'decline_reason'  => $row['decline_reason'],
			'created_at'      => substr( $row['created_at'], 0, 16 ),
			'email_token'     => $row['email_token'],
			'items'           => array_map(
				static fn( $i ) => array(
					'name'       => $i['name'],
					'size'       => $i['size'],
					'options'    => json_decode( (string) $i['options'], true ) ?: array(),
					'qty'        => (int) $i['qty'],
					'unit_cents' => (int) $i['unit_cents'],
					'line_cents' => (int) $i['line_cents'],
				),
				$items
			),
		);
	}

	/** What the customer may see. */
	public static function public_view( array $o ): array {
		return array(
			'order'      => $o['number'],
			'public_id'  => $o['public_id'],
			'status'     => $o['status'],
			'pickup_at'  => $o['pickup_at'],
			'ready_at'   => $o['ready_at'],
			'total'      => Money::format( $o['total_cents'], $o['lang'] ),
			'subtotal'   => Money::format( $o['subtotal_cents'], $o['lang'] ),
			'tax'        => Money::format( $o['tax_cents'], $o['lang'] ),
			'items'      => array_map( static fn( $i ) => array_diff_key( $i, array( 'unit_cents' => 1 ) ), $o['items'] ),
			'reason'     => in_array( $o['status'], array( 'declined', 'expired' ), true ) ? $o['decline_reason'] : '',
			'verify'     => 'awaiting_confirmation' === $o['status'],
		);
	}

	public static function list( array $filter = array() ): array {
		global $wpdb;
		$t     = self::t( 'orders' );
		$where = array( '1=1' );
		$args  = array();
		if ( ! empty( $filter['status'] ) ) {
			$st      = (array) $filter['status'];
			$where[] = 'status IN (' . implode( ',', array_fill( 0, count( $st ), '%s' ) ) . ')';
			$args    = array_merge( $args, $st );
		}
		if ( ! empty( $filter['date'] ) ) {
			$where[] = 'DATE(pickup_at) = %s';
			$args[]  = $filter['date'];
		}
		$args[] = (int) ( $filter['limit'] ?? 50 );
		$sql    = "SELECT id FROM $t WHERE " . implode( ' AND ', $where ) . ' ORDER BY pickup_at ASC, id ASC LIMIT %d';
		$ids    = $wpdb->get_col( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore
		return array_map( static fn( $id ) => self::get( (int) $id ), $ids );
	}

	public static function count_by_status( array $statuses ): int {
		global $wpdb;
		$t = self::t( 'orders' );
		$p = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE status IN ($p)", $statuses ) ); // phpcs:ignore
	}

	/* ------------------------------------------------------------- helpers */

	public static function mark_alerted( int $id ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'orders' ) . ' SET alerts_sent = alerts_sent + 1, last_alert_at = %s WHERE id = %d', current_time( 'mysql' ), $id ) ); // phpcs:ignore
	}

	private static function customer( string $phone, string $email, string $name ): array {
		global $wpdb;
		$t   = self::t( 'customers' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE phone = %s", $phone ), ARRAY_A ); // phpcs:ignore
		if ( $row ) {
			$wpdb->update( $t, array( 'email' => $email, 'name' => $name ), array( 'id' => $row['id'] ) );
			return $row;
		}
		$wpdb->insert( $t, array( 'phone' => $phone, 'email' => $email, 'name' => $name, 'created_at' => current_time( 'mysql' ) ) );
		return array( 'id' => (int) $wpdb->insert_id, 'completed_orders' => 0, 'blocked' => 0 );
	}

	/** North American number → 10 digits, or '' if invalid. */
	public static function phone( string $raw ): string {
		$d = preg_replace( '/\D+/', '', $raw );
		if ( 11 === strlen( $d ) && '1' === $d[0] ) {
			$d = substr( $d, 1 );
		}
		return preg_match( '/^[2-9]\d{2}[2-9]\d{6}$/', $d ) ? $d : '';
	}

	public static function phone_display( string $d ): string {
		return 10 === strlen( $d ) ? substr( $d, 0, 3 ) . '-' . substr( $d, 3, 3 ) . '-' . substr( $d, 6 ) : $d;
	}

	private static function public_id(): string {
		return substr( strtr( base64_encode( random_bytes( 9 ) ), '+/', 'xy' ), 0, 12 );
	}

	/** Customer-facing message in English or French. */
	public static function msg( string $en, string $lang ): string {
		return 'fr' === $lang ? \Empire\I18n::t( $en, 'fr' ) : $en;
	}
}
