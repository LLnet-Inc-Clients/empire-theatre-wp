<?php
/**
 * A read-only "Empire" overview in wp-admin: what is live, what is still a
 * placeholder, and recent changes. Day-to-day changes go through Claude
 * (the abilities) or the order desk, so there are no settings forms here.
 *
 * @package Empire
 */

namespace Empire\Admin;

use Empire\Audit;
use Empire\Films\Films;
use Empire\Orders\Desk;
use Empire\Orders\Orders;
use Empire\Orders\WebPush;
use Empire\Seo\Feeds;
use Empire\SiteInfo;

defined( 'ABSPATH' ) || exit;

final class Admin {

	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( EMPIRE_FILE ), array( self::class, 'links' ) );
	}

	public static function menu(): void {
		add_menu_page( 'Empire Theatre', 'Empire', 'empire_manage', 'empire', array( self::class, 'page' ), 'dashicons-tickets-alt', 3 );
	}

	public static function links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=empire' ) ) . '">Overview</a>' );
		return $links;
	}

	public static function page(): void {
		$state = Orders::state();
		$open  = SiteInfo::open_items();
		echo '<div class="wrap"><h1>Empire Theatre</h1>';
		echo '<p>Films, showtimes, menu, hours, prices and notices are changed by asking Claude (the Empire abilities). Orders are answered on the <a href="' . esc_url( Desk::url() ) . '">order desk</a>.</p>';

		echo '<h2>Right now</h2><ul class="ul-disc">';
		printf( '<li>Films now playing: %d · coming soon: %d</li>', count( Films::list( 'now_playing' ) ), count( Films::list( 'coming_soon' ) ) );
		printf( '<li>Online ordering: <strong>%s</strong>%s</li>', $state['enabled'] ? ( $state['paused'] ? 'paused until ' . esc_html( (string) $state['paused_until'] ) : 'on' ) : 'off', $state['enabled'] ? '' : ' (switched on with the empire/set-ordering ability once prices and the alert email are set)' );
		printf( '<li>Open orders: %d</li>', Orders::count_by_status( Orders::OPEN_STATUSES ) );
		printf( '<li>Devices with order alerts: %d</li>', count( WebPush::devices() ) );
		echo '</ul>';

		echo '<h2>Still placeholders</h2>';
		if ( $open ) {
			echo '<ul class="ul-disc">';
			foreach ( $open as $item ) {
				echo '<li>' . esc_html( $item ) . '</li>';
			}
			echo '</ul>';
		} else {
			echo '<p>Nothing: every fact on the site is confirmed.</p>';
		}

		echo '<h2>Feeds</h2><ul class="ul-disc">';
		foreach ( array( 'json' => 'Showtimes (JSON)', 'ics' => 'Showtimes (calendar)', 'llms' => 'llms.txt' ) as $k => $label ) {
			printf( '<li><a href="%s">%s</a></li>', esc_url( Feeds::url( $k ) ), esc_html( $label ) );
		}
		printf( '<li><a href="%s">Sitemap</a></li>', esc_url( home_url( '/wp-sitemap.xml' ) ) );
		echo '</ul>';

		echo '<h2>Recent changes</h2><table class="widefat striped"><thead><tr><th>When</th><th>Who</th><th>Through</th><th>What</th></tr></thead><tbody>';
		foreach ( Audit::recent( 40 ) as $row ) {
			$user = $row['user_id'] ? get_userdata( $row['user_id'] ) : null;
			printf(
				'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
				esc_html( $row['when'] ),
				esc_html( $user ? $user->display_name : '—' ),
				esc_html( $row['source'] ),
				esc_html( $row['action'] . ': ' . $row['summary'] )
			);
		}
		echo '</tbody></table></div>';
	}
}
