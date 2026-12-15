<?php
/**
 * Plain-text email through wp_mail, with the theatre as sender name.
 *
 * @package Empire
 */

namespace Empire;

defined( 'ABSPATH' ) || exit;

final class Mail {

	/** @param string|string[] $to */
	public static function send( $to, string $subject, string $body, array $extra_headers = array() ): bool {
		$to = array_filter( array_map( 'sanitize_email', (array) $to ) );
		if ( ! $to ) {
			return false;
		}
		$name    = (string) Settings::get( 'ordering.from_name', 'Empire Theatre Cochrane' );
		$from_cb = static fn() => $name;
		add_filter( 'wp_mail_from_name', $from_cb );
		$headers = array_merge( array( 'Content-Type: text/plain; charset=UTF-8' ), $extra_headers );
		$reply   = (string) Settings::get( 'business.email' );
		if ( $reply && is_email( $reply ) ) {
			$headers[] = 'Reply-To: ' . $name . ' <' . $reply . '>';
		}
		$ok = wp_mail( $to, $subject, $body, $headers );
		remove_filter( 'wp_mail_from_name', $from_cb );
		return (bool) $ok;
	}
}
