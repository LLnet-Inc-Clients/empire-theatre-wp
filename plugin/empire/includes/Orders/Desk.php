<?php
/**
 * The order desk: /order-desk/, a small web app for staff.
 *
 * Add it to the Home Screen on iPhone/iPad (Share → Add to Home Screen) or
 * install it from Edge/Chrome on Windows, then tap "Turn on alerts".
 *
 * @package Empire
 */

namespace Empire\Orders;

use Empire\Settings;

defined( 'ABSPATH' ) || exit;

final class Desk {

	public static function register(): void {
		add_action( 'init', array( self::class, 'rewrite' ) );
		add_filter( 'query_vars', static fn( $v ) => array_merge( $v, array( 'empire_desk' ) ) );
		add_action( 'template_redirect', array( self::class, 'serve' ), 1 );
	}

	public static function rewrite(): void {
		add_rewrite_rule( '^order-desk/?$', 'index.php?empire_desk=app', 'top' );
		add_rewrite_rule( '^order-desk/manifest\.webmanifest$', 'index.php?empire_desk=manifest', 'top' );
		add_rewrite_rule( '^order-desk-sw\.js$', 'index.php?empire_desk=sw', 'top' );
	}

	public static function url(): string {
		return home_url( '/order-desk/' );
	}

	public static function serve(): void {
		$what = get_query_var( 'empire_desk' );
		if ( ! $what ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		if ( 'sw' === $what ) {
			header( 'Content-Type: application/javascript; charset=utf-8' );
			header( 'Service-Worker-Allowed: /order-desk/' );
			readfile( EMPIRE_DIR . 'assets/js/desk-sw.js' ); // phpcs:ignore
			exit;
		}
		if ( 'manifest' === $what ) {
			header( 'Content-Type: application/manifest+json' );
			echo wp_json_encode(
				array(
					'name'             => 'Empire order desk',
					'short_name'       => 'Empire orders',
					'start_url'        => self::url(),
					'scope'            => self::url(),
					'display'          => 'standalone',
					'background_color' => '#140a0c',
					'theme_color'      => '#6e0f1c',
					'icons'            => array(
						array( 'src' => EMPIRE_URL . 'assets/img/desk-192.png', 'sizes' => '192x192', 'type' => 'image/png' ),
						array( 'src' => EMPIRE_URL . 'assets/img/desk-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable' ),
					),
				)
			);
			exit;
		}
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( self::url() ) );
			exit;
		}
		if ( ! current_user_can( 'empire_manage_orders' ) ) {
			wp_die( esc_html__( 'You do not have access to the order desk.', 'empire' ), 403 );
		}
		$config = array(
			'rest'      => esc_url_raw( rest_url( 'empire/v1/' ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'vapid'     => WebPush::public_key(),
			'sw'        => home_url( '/order-desk-sw.js' ),
			'scope'     => wp_parse_url( self::url(), PHP_URL_PATH ),
			'phone'     => Settings::get( 'business.phone' ),
		);
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex">
<meta name="theme-color" content="#6e0f1c">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Empire orders">
<link rel="manifest" href="<?php echo esc_url( home_url( '/order-desk/manifest.webmanifest' ) ); ?>">
<link rel="apple-touch-icon" href="<?php echo esc_url( EMPIRE_URL . 'assets/img/desk-192.png' ); ?>">
<title>Empire order desk</title>
<link rel="stylesheet" href="<?php echo esc_url( EMPIRE_URL . 'assets/css/desk.css?v=' . EMPIRE_VERSION ); ?>">
</head>
<body>
<header class="top">
	<h1>Order desk</h1>
	<div id="state" class="state" aria-live="polite">Loading…</div>
	<div class="tools">
		<button id="pause" type="button">Pause orders</button>
		<button id="alerts" type="button" class="ghost">Turn on alerts</button>
	</div>
</header>
<p id="hint" class="hint" hidden></p>
<div id="unlock" class="unlock"><button type="button" id="unlockBtn">Tap to start the order desk (enables the sound)</button></div>
<main>
	<section><h2>Waiting and in progress</h2><div id="open" class="cards"></div></section>
	<section><h2>Done today</h2><div id="done" class="cards done"></div></section>
</main>
<dialog id="dlg"><form method="dialog" id="dlgForm"></form></dialog>
<script>window.EMPIRE_DESK = <?php echo wp_json_encode( $config ); ?>;</script>
<script src="<?php echo esc_url( EMPIRE_URL . 'assets/js/desk.js?v=' . EMPIRE_VERSION ); ?>"></script>
</body>
</html>
		<?php
		exit;
	}
}
