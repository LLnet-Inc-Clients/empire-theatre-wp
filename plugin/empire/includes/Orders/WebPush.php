<?php
/**
 * Web Push to the order desk (iPhone/iPad home-screen app, Windows browsers).
 *
 * Pushes carry no payload, so no message encryption is needed: the service
 * worker wakes, asks the site for waiting orders and shows the notification.
 * Requests are signed with a VAPID key pair (ES256) kept in an option.
 *
 * @package Empire
 */

namespace Empire\Orders;

use Empire\Install;

defined( 'ABSPATH' ) || exit;

final class WebPush {

	private const OPTION = 'empire_vapid';

	private static function b64u( string $bin ): string {
		return rtrim( strtr( base64_encode( $bin ), '+/', '-_' ), '=' );
	}

	/** @return array{public:string,private:string} */
	public static function keys(): array {
		$keys = get_option( self::OPTION );
		if ( is_array( $keys ) && ! empty( $keys['public'] ) && ! empty( $keys['private'] ) ) {
			return $keys;
		}
		$res = openssl_pkey_new( array( 'curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC ) );
		openssl_pkey_export( $res, $pem );
		$d    = openssl_pkey_get_details( $res );
		$pub  = "\x04" . str_pad( $d['ec']['x'], 32, "\0", STR_PAD_LEFT ) . str_pad( $d['ec']['y'], 32, "\0", STR_PAD_LEFT );
		$keys = array( 'public' => self::b64u( $pub ), 'private' => $pem );
		update_option( self::OPTION, $keys, false );
		return $keys;
	}

	public static function public_key(): string {
		return self::keys()['public'];
	}

	public static function save_subscription( string $endpoint, string $label = '' ): bool {
		global $wpdb;
		if ( ! wp_http_validate_url( $endpoint ) || 'https' !== wp_parse_url( $endpoint, PHP_URL_SCHEME ) ) {
			return false;
		}
		$hash = hash( 'sha256', $endpoint );
		$t    = Install::table( 'push_subs' );
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO $t (user_id, endpoint, endpoint_hash, label, created_at) VALUES (%d, %s, %s, %s, %s) ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), label = VALUES(label), failures = 0", // phpcs:ignore
				get_current_user_id(),
				$endpoint,
				$hash,
				mb_substr( sanitize_text_field( $label ), 0, 100 ),
				current_time( 'mysql' )
			)
		);
		return true;
	}

	public static function remove_subscription( string $endpoint ): void {
		global $wpdb;
		$wpdb->delete( Install::table( 'push_subs' ), array( 'endpoint_hash' => hash( 'sha256', $endpoint ) ) );
	}

	public static function devices(): array {
		global $wpdb;
		$t = Install::table( 'push_subs' );
		return $wpdb->get_results( "SELECT id, label, created_at, last_ok_at, failures FROM $t ORDER BY id", ARRAY_A ); // phpcs:ignore
	}

	public static function notify_all(): int {
		global $wpdb;
		$t    = Install::table( 'push_subs' );
		$subs = $wpdb->get_results( "SELECT id, endpoint FROM $t", ARRAY_A ); // phpcs:ignore
		$ok   = 0;
		foreach ( $subs as $sub ) {
			$code = self::send( $sub['endpoint'] );
			if ( $code >= 200 && $code < 300 ) {
				++$ok;
				$wpdb->update( $t, array( 'last_ok_at' => current_time( 'mysql' ), 'failures' => 0 ), array( 'id' => $sub['id'] ) );
			} elseif ( 404 === $code || 410 === $code ) {
				$wpdb->delete( $t, array( 'id' => $sub['id'] ) );
			} else {
				$wpdb->query( $wpdb->prepare( "UPDATE $t SET failures = failures + 1 WHERE id = %d", $sub['id'] ) ); // phpcs:ignore
			}
		}
		return $ok;
	}

	/** POST an empty push. Returns the HTTP status (0 on network error). */
	public static function send( string $endpoint ): int {
		$parts = wp_parse_url( $endpoint );
		if ( empty( $parts['host'] ) ) {
			return 0;
		}
		$aud  = $parts['scheme'] . '://' . $parts['host'];
		$keys = self::keys();
		$jwt  = self::jwt( $aud, $keys['private'] );
		if ( ! $jwt ) {
			return 0;
		}
		$r = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 8,
				'headers' => array(
					'Authorization'  => 'vapid t=' . $jwt . ', k=' . $keys['public'],
					'TTL'            => '600',
					'Urgency'        => 'high',
					'Content-Length' => '0',
				),
				'body'    => '',
			)
		);
		return is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
	}

	private static function jwt( string $aud, string $pem ): ?string {
		$head  = self::b64u( wp_json_encode( array( 'typ' => 'JWT', 'alg' => 'ES256' ) ) );
		$sub   = str_starts_with( home_url(), 'https://' ) ? home_url( '/' ) : 'mailto:' . get_option( 'admin_email' );
		$claim = self::b64u( wp_json_encode( array( 'aud' => $aud, 'exp' => time() + 12 * HOUR_IN_SECONDS, 'sub' => $sub ) ) );
		$input = $head . '.' . $claim;
		$key   = openssl_pkey_get_private( $pem );
		if ( ! $key || ! openssl_sign( $input, $der, $key, OPENSSL_ALGO_SHA256 ) ) {
			return null;
		}
		$raw = self::der_to_raw( $der );
		return $raw ? $input . '.' . self::b64u( $raw ) : null;
	}

	/** ECDSA DER signature → 64-byte r||s. */
	private static function der_to_raw( string $der ): ?string {
		$pos = 2;
		if ( "\x30" !== $der[0] ) {
			return null;
		}
		if ( ord( $der[1] ) & 0x80 ) {
			$pos += ord( $der[1] ) & 0x7f;
		}
		$out = '';
		for ( $i = 0; $i < 2; $i++ ) {
			if ( "\x02" !== $der[ $pos ] ) {
				return null;
			}
			$len  = ord( $der[ $pos + 1 ] );
			$int  = ltrim( substr( $der, $pos + 2, $len ), "\0" );
			$out .= str_pad( $int, 32, "\0", STR_PAD_LEFT );
			$pos += 2 + $len;
		}
		return $out;
	}
}
