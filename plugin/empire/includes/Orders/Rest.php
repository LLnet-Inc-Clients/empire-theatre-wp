<?php
/**
 * REST routes: public ordering (empire/v1/order…) and the order desk
 * (empire/v1/desk…, logged-in staff with empire_manage_orders).
 *
 * @package Empire
 */

namespace Empire\Orders;

use Empire\Audit;
use Empire\Menu\Menu;
use Empire\Settings;
use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class Rest {

	public const NS = 'empire/v1';

	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	public static function staff(): bool {
		return current_user_can( 'empire_manage_orders' );
	}

	public static function routes(): void {
		$public = '__return_true';

		register_rest_route( self::NS, '/order/menu', array( 'methods' => 'GET', 'permission_callback' => $public, 'callback' => array( self::class, 'menu' ) ) );
		register_rest_route(
			self::NS,
			'/order/slots',
			array(
				'methods'             => 'GET',
				'permission_callback' => $public,
				'args'                => array( 'date' => array( 'type' => 'string', 'required' => true, 'pattern' => '^\d{4}-\d{2}-\d{2}$' ) ),
				'callback'            => static fn( $r ) => array( 'date' => $r['date'], 'slots' => Orders::slots( $r['date'] ), 'state' => Orders::state() ),
			)
		);
		register_rest_route(
			self::NS,
			'/order/quote',
			array(
				'methods'             => 'POST',
				'permission_callback' => $public,
				'callback'            => static function ( \WP_REST_Request $r ) {
					$p = Orders::price( (array) $r->get_param( 'items' ), 'fr' === $r->get_param( 'lang' ) ? 'fr' : 'en' );
					return is_wp_error( $p ) ? $p : array_diff_key( $p, array( 'lines' => 1 ) ) + array( 'lines' => $p['lines'] );
				},
			)
		);
		register_rest_route(
			self::NS,
			'/order',
			array(
				'methods'             => 'POST',
				'permission_callback' => $public,
				'callback'            => array( self::class, 'place' ),
			)
		);
		register_rest_route(
			self::NS,
			'/order/status/(?P<public_id>[A-Za-z0-9]{12})',
			array(
				'methods'             => 'GET',
				'permission_callback' => $public,
				'callback'            => static function ( $r ) {
					$o = Orders::get( $r['public_id'] );
					return $o ? Orders::public_view( $o ) : new \WP_Error( 'empire_order', 'Not found', array( 'status' => 404 ) );
				},
			)
		);
		register_rest_route(
			self::NS,
			'/order/verify',
			array(
				'methods'             => 'GET',
				'permission_callback' => $public,
				'args'                => array( 'token' => array( 'type' => 'string', 'required' => true, 'pattern' => '^[a-f0-9]{32}$' ) ),
				'callback'            => static function ( $r ) {
					$o = Orders::verify_email( $r['token'] );
					wp_safe_redirect( add_query_arg( array( 'order' => $o ? $o['public_id'] : 'invalid' ), \Empire\Blocks\View::page_url( 'order', $o['lang'] ?? 'en' ) ) );
					exit;
				},
			)
		);

		// Order desk.
		$staff = array( self::class, 'staff' );
		register_rest_route(
			self::NS,
			'/desk/orders',
			array(
				'methods'             => 'GET',
				'permission_callback' => $staff,
				'callback'            => array( self::class, 'desk_orders' ),
			)
		);
		register_rest_route(
			self::NS,
			'/desk/orders/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'permission_callback' => $staff,
				'args'                => array(
					'action'          => array( 'type' => 'string', 'required' => true, 'enum' => array( 'accept', 'decline', 'ready', 'picked_up', 'no_show', 'cancelled' ) ),
					'ready_in'        => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 600 ),
					'ready_at'        => array( 'type' => 'string' ),
					'reason'          => array( 'type' => 'string' ),
					'phone_confirmed' => array( 'type' => 'boolean', 'default' => false ),
				),
				'callback'            => array( self::class, 'desk_action' ),
			)
		);
		register_rest_route(
			self::NS,
			'/desk/pause',
			array(
				'methods'             => 'POST',
				'permission_callback' => $staff,
				'args'                => array(
					'minutes' => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 1440, 'default' => 60 ),
					'message' => array( 'type' => 'string', 'default' => '' ),
				),
				'callback'            => static function ( $r ) {
					Audit::$source = 'desk';
					return $r['minutes'] ? Orders::pause( Time::now()->modify( '+' . (int) $r['minutes'] . ' minutes' ), (string) $r['message'] ) : Orders::resume();
				},
			)
		);
		register_rest_route(
			self::NS,
			'/desk/push',
			array(
				'methods'             => 'POST',
				'permission_callback' => $staff,
				'args'                => array(
					'endpoint' => array( 'type' => 'string', 'required' => true ),
					'label'    => array( 'type' => 'string', 'default' => '' ),
					'remove'   => array( 'type' => 'boolean', 'default' => false ),
				),
				'callback'            => static function ( $r ) {
					if ( $r['remove'] ) {
						WebPush::remove_subscription( $r['endpoint'] );
						return array( 'ok' => true );
					}
					return array( 'ok' => WebPush::save_subscription( $r['endpoint'], $r['label'] ) );
				},
			)
		);
		register_rest_route(
			self::NS,
			'/desk/test-alert',
			array(
				'methods'             => 'POST',
				'permission_callback' => $staff,
				'callback'            => static fn() => array( 'devices_reached' => WebPush::notify_all() ),
			)
		);
	}

	public static function menu(): array {
		$sections = array();
		foreach ( Menu::sections() as $s ) {
			$items = array_values(
				array_filter(
					$s['items'],
					static fn( $i ) => $i['orderable'] && ( null !== $i['price_cents'] || $i['sizes'] )
				)
			);
			if ( $items ) {
				$s['items'] = $items;
				$sections[] = $s;
			}
		}
		return array( 'state' => Orders::state(), 'sections' => $sections );
	}

	public static function place( \WP_REST_Request $r ) {
		if ( '' !== (string) $r->get_param( 'website' ) ) {
			return new \WP_Error( 'empire_spam', 'Rejected', array( 'status' => 400 ) );
		}
		$key   = 'empire_order_ip_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ); // phpcs:ignore
		$count = (int) get_transient( $key );
		if ( $count >= 5 ) {
			return new \WP_Error( 'empire_rate', 'Too many orders from here. Please call us.', array( 'status' => 429 ) );
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
		return Orders::place( (array) $r->get_json_params() );
	}

	public static function desk_orders(): array {
		Orders::tick();
		$open = Orders::list( array( 'status' => Orders::OPEN_STATUSES, 'limit' => 100 ) );
		$done = Orders::list( array( 'status' => Orders::CLOSED_STATUSES, 'date' => Time::today(), 'limit' => 50 ) );
		return array(
			'now'    => Time::now()->format( 'Y-m-d H:i:s' ),
			'state'  => Orders::state(),
			'open'   => $open,
			'today'  => $done,
			'reasons'=> array( 'Kitchen is closing', 'Too busy right now', 'An item is sold out', 'Couldn’t reach you to confirm' ),
		);
	}

	public static function desk_action( \WP_REST_Request $r ) {
		Audit::$source = 'desk';
		$id = (int) $r['id'];
		switch ( $r['action'] ) {
			case 'accept':
				$ready = null;
				if ( $r['ready_at'] ) {
					$ready = Time::parse( (string) $r['ready_at'] );
				} elseif ( null !== $r['ready_in'] ) {
					$ready = Time::now()->modify( '+' . (int) $r['ready_in'] . ' minutes' );
				}
				return Orders::accept( $id, $ready, (bool) $r['phone_confirmed'] );
			case 'decline':
				$reason = trim( (string) $r['reason'] );
				return '' === $reason ? new \WP_Error( 'empire_reason', 'Give a reason.', array( 'status' => 400 ) ) : Orders::decline( $id, $reason );
			default:
				return Orders::set_status( $id, $r['action'] );
		}
	}
}
