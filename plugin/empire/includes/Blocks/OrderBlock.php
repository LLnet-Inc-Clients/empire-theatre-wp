<?php
/**
 * The pickup order block. The server renders the fallback (ordering off,
 * paused, or no JavaScript); order.js builds the menu, cart and checkout
 * from the public REST routes and shows the order's status afterwards.
 *
 * @package Empire
 */

namespace Empire\Blocks;

use Empire\Orders\Orders;
use Empire\Settings;
use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class OrderBlock {

	/** UI strings, translated on the server. Keys are what order.js uses. */
	private static function strings(): array {
		$s = array(
			'add'           => 'Add',
			'addToOrder'    => 'Add to order',
			'remove'        => 'Remove',
			'qty'           => 'Quantity',
			'choose'        => 'Choose',
			'required'      => 'Required',
			'upTo'          => 'Choose up to %d',
			'yourOrder'     => 'Your order',
			'empty'         => 'Nothing here yet. Add something from the menu.',
			'subtotal'      => 'Subtotal',
			'tax'           => 'Tax',
			'total'         => 'Total',
			'checkout'      => 'Continue',
			'back'          => 'Back to the menu',
			'pickup'        => 'Pickup',
			'asap'          => 'As soon as possible (about %d min)',
			'later'         => 'Pick a time',
			'day'           => 'Day',
			'time'          => 'Time',
			'noSlots'       => 'No pickup times left that day.',
			'dining'        => 'Eat here or take out?',
			'takeout'       => 'Take out',
			'eatin'         => 'Eat in (limited seating)',
			'name'          => 'Name',
			'phone'         => 'Phone',
			'email'         => 'Email',
			'notes'         => 'Notes for the kitchen (optional)',
			'notesHint'     => 'Allergies, no onions, cut in half…',
			'payNote'       => 'You pay when you pick up: cash, debit, Visa, Mastercard or tap.',
			'firstNote'     => 'First order with us? We’ll ask you to confirm by email, and may call you.',
			'place'         => 'Place order',
			'placing'       => 'Sending your order…',
			'tooBig'        => 'Orders over %1$s before tax need a phone call: %2$s.',
			'soldOut'       => 'Sold out',
			'orderNo'       => 'Order %s',
			'refresh'       => 'This page updates by itself.',
			'st_awaiting_confirmation' => 'Check your email and click the link to confirm your order. We start on it once you do.',
			'st_new'        => 'Your order is with the kitchen. We’ll confirm your pickup time shortly.',
			'st_accepted'   => 'Accepted! Your order will be ready %s.',
			'st_ready'      => 'Your order is ready at the counter.',
			'st_picked_up'  => 'Picked up. Enjoy!',
			'st_no_show'    => 'This order was not picked up.',
			'st_declined'   => 'Sorry, we can’t take this order: %s',
			'st_expired'    => 'This order wasn’t confirmed in time, so it was cancelled.',
			'st_cancelled'  => 'This order was cancelled.',
			'newOrder'      => 'Start a new order',
			'error'         => 'Something went wrong. Please try again or call us.',
			'notFound'      => 'We couldn’t find that order.',
			'today'         => 'Today',
			'tomorrow'      => 'Tomorrow',
			'at'            => 'at %s',
		);
		foreach ( $s as $k => $v ) {
			$s[ $k ] = View::t( $v );
		}
		return $s;
	}

	public static function render( array $a ): string {
		$state = Orders::state();
		$phone = View::phone();
		$tel   = esc_url( View::tel() );

		if ( ! $state['enabled'] ) {
			$fallback = '<p class="empire-lead">' . View::e( 'Online ordering is coming soon. For now, please call us to order for pickup.' ) . '</p>'
				. '<p><a class="empire-pill is-blue is-big" href="' . $tel . '">' . View::icon( 'phone' ) . '<span>' . esc_html( $phone ) . '</span></a></p>'
				. '<p><a href="' . esc_url( View::page_url( 'menu' ) ) . '">' . View::e( 'See the full menu' ) . '</a></p>';
			// A status link from an email still works while ordering is off.
			return '<div ' . Blocks::wrap( 'empire-order is-off', $a ) . ' data-empire-order>' . $fallback . '</div>' . self::script( $state, false );
		}

		$intro = '<p class="empire-lead">' . esc_html( sprintf( View::t( 'Order ahead, pick up at the theatre and pay at the counter. Orders over %1$s before tax: please call %2$s.' ), $state['max_subtotal'], $phone ) ) . '</p>';
		if ( $state['paused'] ) {
			$intro = '<p class="empire-notice is-warning" role="status">' . esc_html( $state['pause_message'] ?: View::t( 'We’re very busy right now and have paused online orders. Please try again a little later or call us.' ) ) . '</p>';
		}
		return '<div ' . Blocks::wrap( 'empire-order', $a ) . ' data-empire-order>' . $intro
			. '<noscript><p>' . esc_html( sprintf( View::t( 'Online ordering needs JavaScript. Please call %s to order.' ), $phone ) ) . '</p></noscript>'
			. '<div class="empire-order__app" aria-live="polite"></div></div>' . self::script( $state, true );
	}

	private static function script( array $state, bool $app ): string {
		wp_enqueue_script( 'empire-order' );
		$days = array();
		for ( $i = 0; $i <= (int) $state['days_ahead']; $i++ ) {
			$d      = Time::now()->modify( "+$i days" );
			$days[] = array( 'date' => $d->format( 'Y-m-d' ), 'label' => View::relative_day( $d->format( 'Y-m-d' ) ) );
		}
		wp_localize_script(
			'empire-order',
			'EMPIRE_ORDER',
			array(
				'rest'    => esc_url_raw( rest_url( 'empire/v1/' ) ),
				'lang'    => View::lang(),
				'app'     => $app && ! $state['paused'],
				'phone'   => View::phone(),
				'tel'     => View::tel(),
				'max'     => (int) Settings::get( 'ordering.max_subtotal_cents', 10000 ),
				'dining'  => array_values( (array) Settings::get( 'ordering.dining', array( 'takeout' ) ) ),
				'days'    => $days,
				'strings' => self::strings(),
			)
		);
		return '';
	}
}
