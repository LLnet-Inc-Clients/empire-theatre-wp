<?php
/**
 * One-time, phone-friendly upload links (posters and menu photos).
 *
 * Claude in the owner's chat can see an image but cannot hand the file to a
 * tool, so an ability returns a link like /?empire_upload=TOKEN that the owner
 * taps to pick the file on his phone. The link works once and expires in 48 h.
 *
 * @package Empire
 */

namespace Empire;

use Empire\Films\Films;

defined( 'ABSPATH' ) || exit;

final class Uploads {

	private const TTL = 2 * DAY_IN_SECONDS;

	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'maybe_render' ), 0 );
	}

	/** @param string $kind poster | menu_photo | event_image */
	public static function create_link( string $kind, int $object_id, string $alt = '', string $alt_fr = '' ): string {
		$token = bin2hex( random_bytes( 16 ) );
		set_transient(
			'empire_up_' . $token,
			array(
				'kind'   => $kind,
				'id'     => $object_id,
				'alt'    => $alt,
				'alt_fr' => $alt_fr,
				'user'   => get_current_user_id(),
			),
			self::TTL
		);
		return add_query_arg( 'empire_upload', $token, home_url( '/' ) );
	}

	public static function maybe_render(): void {
		$token = isset( $_GET['empire_upload'] ) ? sanitize_key( wp_unslash( $_GET['empire_upload'] ) ) : ''; // phpcs:ignore
		if ( ! $token ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		$job = preg_match( '/^[a-f0-9]{32}$/', $token ) ? get_transient( 'empire_up_' . $token ) : false;
		if ( ! $job ) {
			self::page( 'This upload link has expired or was already used. Ask Claude for a new one.' );
		}
		$title = get_the_title( (int) $job['id'] );

		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && ! empty( $_FILES['image'] ) ) { // phpcs:ignore
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$type = wp_check_filetype_and_ext( $_FILES['image']['tmp_name'], $_FILES['image']['name'] ); // phpcs:ignore
			if ( ! in_array( $type['type'], array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ), true ) ) {
				self::page( 'Please choose a JPEG, PNG or WebP photo.', $token, $title );
			}
			if ( (int) $job['user'] ) {
				wp_set_current_user( (int) $job['user'] );
			}
			$att = media_handle_upload( 'image', (int) $job['id'], array(), array( 'test_form' => false ) );
			if ( is_wp_error( $att ) ) {
				self::page( 'Upload failed: ' . $att->get_error_message(), $token, $title );
			}
			delete_transient( 'empire_up_' . $token );
			Audit::$source = 'upload-link';
			if ( 'poster' === $job['kind'] ) {
				Films::attach_poster( (int) $job['id'], (int) $att, (string) $job['alt'], (string) ( $job['alt_fr'] ?? '' ) );
			} else {
				set_post_thumbnail( (int) $job['id'], (int) $att );
				$alt = (string) $job['alt'] ?: $title;
				ImageAlt::set( (int) $att, $alt, (string) ( $job['alt_fr'] ?? '' ) );
				Audit::log( 'set_photo', $job['kind'], (int) $job['id'], 'Photo set by upload link' );
			}
			self::page( 'Done! The picture for “' . $title . '” is saved. You can close this page and tell Claude it’s uploaded.' );
		}
		self::page( '', $token, $title, $job['kind'] );
	}

	private static function page( string $message, string $token = '', string $title = '', string $kind = '' ): void {
		$what = 'poster' === $kind ? 'poster' : 'photo';
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Upload</title>';
		echo '<style>body{font:18px/1.5 system-ui,sans-serif;margin:0;padding:24px;max-width:520px;margin:auto;background:#140a0c;color:#f3ece9}h1{font-size:26px}input[type=file]{font-size:18px;margin:16px 0;width:100%}button{font:inherit;font-weight:600;background:#f4c34d;color:#2a0a10;border:0;border-radius:10px;padding:14px 22px;width:100%}p.msg{background:#2a1418;padding:12px 14px;border-radius:10px}</style></head><body>';
		echo '<h1>Empire Theatre</h1>';
		if ( $message ) {
			echo '<p class="msg">' . esc_html( $message ) . '</p>';
		}
		if ( $token ) {
			echo '<p>Choose the ' . esc_html( $what ) . ' for <strong>' . esc_html( $title ) . '</strong>.</p>';
			echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( add_query_arg( 'empire_upload', $token, home_url( '/' ) ) ) . '">';
			echo '<input type="file" name="image" accept="image/*" required><button type="submit">Upload</button></form>';
		}
		echo '</body></html>';
		exit;
	}
}
