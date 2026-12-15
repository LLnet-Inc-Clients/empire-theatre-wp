<?php
/**
 * "Tell me when it opens": double opt-in email sign-ups per film (CASL).
 *
 * @package Empire
 */

namespace Empire\Films;

use Empire\Install;
use Empire\Mail;
use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class Notify {

	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	public static function routes(): void {
		register_rest_route(
			'empire/v1',
			'/notify',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'args'                => array(
					'email'   => array( 'type' => 'string', 'format' => 'email', 'required' => true ),
					'film_id' => array( 'type' => 'integer', 'required' => true ),
					'lang'    => array( 'type' => 'string', 'enum' => array( 'en', 'fr' ), 'default' => 'en' ),
					'consent' => array( 'type' => 'boolean', 'required' => true ),
					'website' => array( 'type' => 'string', 'default' => '' ), // Honeypot.
				),
				'callback'            => array( self::class, 'subscribe' ),
			)
		);
		foreach ( array( 'confirm', 'unsubscribe' ) as $action ) {
			register_rest_route(
				'empire/v1',
				'/notify/' . $action,
				array(
					'methods'             => 'GET',
					'permission_callback' => '__return_true',
					'args'                => array( 'token' => array( 'type' => 'string', 'required' => true, 'pattern' => '^[a-f0-9]{32}$' ) ),
					'callback'            => array( self::class, $action ),
				)
			);
		}
	}

	public static function subscribe( \WP_REST_Request $req ) {
		global $wpdb;
		if ( '' !== $req['website'] ) {
			return array( 'ok' => true ); // Quietly drop bots.
		}
		if ( ! $req['consent'] ) {
			return new \WP_Error( 'empire_consent', __( 'Please tick the box to agree to the email.', 'empire' ), array( 'status' => 400 ) );
		}
		$film = (int) $req['film_id'];
		if ( 'publish' !== get_post_status( $film ) || FilmType::POST_TYPE !== get_post_type( $film ) ) {
			return new \WP_Error( 'empire_film', 'Unknown film.', array( 'status' => 404 ) );
		}
		$ip_key = 'empire_notify_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ); // phpcs:ignore
		$count  = (int) get_transient( $ip_key );
		if ( $count >= 10 ) {
			return new \WP_Error( 'empire_rate', __( 'Too many sign-ups from here. Please try again later.', 'empire' ), array( 'status' => 429 ) );
		}
		set_transient( $ip_key, $count + 1, HOUR_IN_SECONDS );

		$email = sanitize_email( $req['email'] );
		$t     = Install::table( 'subscribers' );
		$dupe  = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE email = %s AND film_id = %d AND unsubscribed_at IS NULL", $email, $film ) ); // phpcs:ignore
		if ( $dupe ) {
			return array( 'ok' => true );
		}
		$token = bin2hex( random_bytes( 16 ) );
		$wpdb->insert(
			$t,
			array(
				'email'      => $email,
				'topic'      => 'film_opening',
				'film_id'    => $film,
				'lang'       => $req['lang'],
				'token'      => $token,
				'created_at' => current_time( 'mysql', true ),
			)
		);
		$fr    = 'fr' === $req['lang'];
		$title = Films::title( $film, $req['lang'] );
		$link  = rest_url( 'empire/v1/notify/confirm' ) . '?token=' . $token;
		Mail::send(
			$email,
			$fr ? sprintf( 'Confirmez : %s à l’Empire', $title ) : sprintf( 'Confirm: %s at the Empire', $title ),
			$fr
				? sprintf( "Bonjour,\n\nCliquez sur ce lien pour recevoir un seul courriel quand « %s » prendra l’affiche à l’Empire Theatre Cochrane :\n\n%s\n\nSi vous n’avez rien demandé, ignorez ce message.", $title, $link )
				: sprintf( "Hi,\n\nClick this link to get one email when \"%s\" opens at the Empire Theatre Cochrane:\n\n%s\n\nIf you didn't ask for this, just ignore this message.", $title, $link )
		);
		return array( 'ok' => true );
	}

	public static function confirm( \WP_REST_Request $req ) {
		global $wpdb;
		$t   = Install::table( 'subscribers' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE token = %s", $req['token'] ), ARRAY_A ); // phpcs:ignore
		if ( $row && ! $row['confirmed_at'] ) {
			$wpdb->update( $t, array( 'confirmed_at' => current_time( 'mysql', true ) ), array( 'id' => $row['id'] ) );
		}
		$url = $row ? get_permalink( (int) $row['film_id'] ) : home_url( '/' );
		wp_safe_redirect( add_query_arg( 'empire_notify', $row ? 'confirmed' : 'invalid', $url ) );
		exit;
	}

	public static function unsubscribe( \WP_REST_Request $req ) {
		global $wpdb;
		$t = Install::table( 'subscribers' );
		$wpdb->update( $t, array( 'unsubscribed_at' => current_time( 'mysql', true ) ), array( 'token' => $req['token'] ) );
		wp_safe_redirect( add_query_arg( 'empire_notify', 'unsubscribed', home_url( '/' ) ) );
		exit;
	}

	/** Hourly: mail confirmed subscribers of films that have opened. */
	public static function send_opening_mail(): void {
		global $wpdb;
		$t    = Install::table( 'subscribers' );
		$rows = $wpdb->get_results( "SELECT * FROM $t WHERE confirmed_at IS NOT NULL AND sent_at IS NULL AND unsubscribed_at IS NULL LIMIT 200", ARRAY_A ); // phpcs:ignore
		foreach ( $rows as $row ) {
			$film = (int) $row['film_id'];
			if ( 'publish' !== get_post_status( $film ) || 'now_playing' !== Films::lifecycle( $film ) ) {
				continue;
			}
			$fr    = 'fr' === $row['lang'];
			$title = Films::title( $film, $row['lang'] );
			$times = Showtimes::describe( Showtimes::for_film( $film, false, false ), $row['lang'] );
			$unsub = rest_url( 'empire/v1/notify/unsubscribe' ) . '?token=' . $row['token'];
			Mail::send(
				$row['email'],
				$fr ? sprintf( '%s est à l’affiche à l’Empire', $title ) : sprintf( '%s is now playing at the Empire', $title ),
				( $fr
					? sprintf( "« %s » est maintenant à l’affiche.\n\n%s\n\n%s", $title, $times, get_permalink( $film ) )
					: sprintf( "\"%s\" is now playing.\n\n%s\n\n%s", $title, $times, get_permalink( $film ) ) )
				. "\n\n" . ( $fr ? 'Vous recevez ce courriel parce que vous l’avez demandé. Se désabonner : ' : 'You asked for this email. Unsubscribe: ' ) . $unsub
			);
			$wpdb->update( $t, array( 'sent_at' => current_time( 'mysql', true ) ), array( 'id' => $row['id'] ) );
		}
	}

	public static function count_for_film( int $film_id ): int {
		global $wpdb;
		$t = Install::table( 'subscribers' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE film_id = %d AND confirmed_at IS NOT NULL AND unsubscribed_at IS NULL AND sent_at IS NULL", $film_id ) ); // phpcs:ignore
	}
}
