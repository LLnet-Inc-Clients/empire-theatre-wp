<?php
/**
 * Live shows, stand-up and other events.
 *
 * @package Empire
 */

namespace Empire;

use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class Events {

	public const POST_TYPE = 'empire_event';

	public const FIELDS = array(
		'starts'      => array( 'string', 'Start, Y-m-d H:i (site time).' ),
		'ends'        => array( 'string', 'End, Y-m-d H:i (optional).' ),
		'kind'        => array( 'string', 'comedy, music, special or other.' ),
		'price_cents' => array( 'integer', 'Ticket price before tax, cents (empty: free or TBA).' ),
		'ticket_url'  => array( 'string', 'Where to buy tickets, if not at the door.' ),
		'performer'   => array( 'string', 'Performer or headliner.' ),
		'title_fr'    => array( 'string', 'French title.' ),
		'summary_fr'  => array( 'string', 'French summary.' ),
		'status'      => array( 'string', 'scheduled, cancelled, postponed or sold_out.' ),
	);

	public static function register(): void {
		add_action( 'init', array( self::class, 'init' ) );
	}

	public static function init(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'        => array(
					'name'          => __( 'Events', 'empire' ),
					'singular_name' => __( 'Event', 'empire' ),
					'add_new_item'  => __( 'Add event', 'empire' ),
				),
				'public'        => true,
				'show_in_rest'  => true,
				'menu_icon'     => 'dashicons-tickets-alt',
				'menu_position' => 23,
				'rewrite'       => array( 'slug' => 'events', 'with_front' => false ),
				'supports'      => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'custom-fields' ),
				'map_meta_cap'  => true,
			)
		);
		foreach ( self::FIELDS as $key => [ $type, $desc ] ) {
			register_post_meta(
				self::POST_TYPE,
				'_empire_' . $key,
				array(
					'type'          => $type,
					'description'   => $desc,
					'single'        => true,
					'show_in_rest'  => true,
					'auth_callback' => static fn() => current_user_can( 'empire_manage' ),
				)
			);
		}
	}

	public static function get( int $id ): ?array {
		$post = get_post( $id );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}
		$m     = static fn( $k ) => get_post_meta( $id, '_empire_' . $k, true );
		$price = $m( 'price_cents' );
		$img   = get_post_thumbnail_id( $id );
		return array(
			'id'          => $id,
			'title'       => html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' ),
			'title_fr'    => (string) $m( 'title_fr' ),
			'summary'     => $post->post_excerpt,
			'summary_fr'  => (string) $m( 'summary_fr' ),
			'description' => wp_strip_all_tags( $post->post_content ),
			'status'      => $post->post_status,
			'event_status'=> (string) $m( 'status' ) ?: 'scheduled',
			'starts'      => (string) $m( 'starts' ),
			'ends'        => (string) $m( 'ends' ),
			'kind'        => (string) $m( 'kind' ) ?: 'other',
			'performer'   => (string) $m( 'performer' ),
			'price_cents' => '' === $price ? null : (int) $price,
			'ticket_url'  => (string) $m( 'ticket_url' ),
			'url'         => get_permalink( $id ),
			'image'       => $img ? wp_get_attachment_image_url( $img, 'large' ) : null,
		);
	}

	/** Published events that have not ended, soonest first. */
	public static function upcoming( int $limit = 20 ): array {
		$ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'meta_key'       => '_empire_starts', // phpcs:ignore
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
			)
		);
		$now = Time::now()->format( 'Y-m-d H:i' );
		$out = array();
		foreach ( $ids as $id ) {
			$e   = self::get( $id );
			$end = $e['ends'] ?: $e['starts'];
			if ( $e && $end && $end >= substr( $now, 0, 10 ) ) {
				$out[] = $e;
			}
		}
		return array_slice( $out, 0, $limit );
	}

	/** @return int|\WP_Error */
	public static function save( array $in, int $id = 0 ) {
		$post = array( 'post_type' => self::POST_TYPE );
		if ( $id ) {
			$post['ID'] = $id;
		} else {
			$post['post_status'] = 'draft';
		}
		foreach ( array( 'title' => 'post_title', 'summary' => 'post_excerpt' ) as $k => $f ) {
			if ( isset( $in[ $k ] ) ) {
				$post[ $f ] = sanitize_text_field( $in[ $k ] );
			}
		}
		if ( isset( $in['description'] ) ) {
			$post['post_content'] = wp_kses_post( wpautop( $in['description'] ) );
		}
		$id = $id ? wp_update_post( $post, true ) : wp_insert_post( $post, true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		foreach ( self::FIELDS as $key => [ $type ] ) {
			if ( ! array_key_exists( $key, $in ) ) {
				continue;
			}
			$v = $in[ $key ];
			if ( 'integer' === $type ) {
				$v = null === $v ? '' : (int) $v;
			} elseif ( 'ticket_url' === $key ) {
				$v = esc_url_raw( (string) $v );
			} else {
				$v = sanitize_text_field( (string) $v );
			}
			update_post_meta( $id, '_empire_' . $key, $v );
		}
		return $id;
	}
}
