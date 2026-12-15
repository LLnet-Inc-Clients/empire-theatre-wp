<?php
/**
 * End-to-end smoke test against a local WordPress site.
 *   wp --url=localhost:8080/empire/ eval-file tests/smoke.php
 * Creates test data (films, menu, an event, orders). Never run it on a live site.
 */

if ( 'production' === wp_get_environment_type() && false === strpos( home_url(), 'localhost' ) ) {
	WP_CLI::error( 'Refusing to run outside localhost.' );
}

$fails = 0;
$ok    = static function ( bool $cond, string $what ) use ( &$fails ) {
	echo ( $cond ? "  ok   " : "  FAIL " ) . $what . "\n";
	if ( ! $cond ) {
		++$fails;
	}
};
$run = static function ( string $name, array $in = array() ) {
	$a = wp_get_ability( $name );
	if ( ! $a ) {
		return new WP_Error( 'missing', $name );
	}
	return $a->execute( $in );
};
$day = static fn( int $n ) => ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( "+$n days" )->format( 'Y-m-d' );

// Start from a clean slate so the test can run again: drop earlier test data.
foreach ( array( 'empire_film', 'empire_event', 'empire_menu_item' ) as $type ) {
	foreach ( get_posts( array( 'post_type' => $type, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $pid ) {
		wp_delete_post( $pid, true );
	}
}
foreach ( array( 'booking_requests', 'customers', 'order_items', 'orders', 'push_subs', 'showtimes', 'subscribers' ) as $t ) {
	$GLOBALS['wpdb']->query( 'TRUNCATE TABLE ' . \Empire\Install::table( $t ) ); // phpcs:ignore
}
delete_option( \Empire\Settings::OPTION );
\Empire\Settings::ensure_defaults();

wp_set_current_user( 1 );
delete_transient( 'empire_order_ip_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ) ); // Order rate limit for the CLI "visitor".
echo "Abilities\n";

// Film now playing, with showtimes today and through the week.
$film = $run(
	'empire/add-film',
	array(
		'title'       => 'Test Picture',
		'synopsis'    => 'A family finds a map. Adventure follows.',
		'rating'      => 'PG',
		'runtime'     => 104,
		'genres'      => array( 'Family', 'Adventure' ),
		'trailer_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
		'showtimes'   => array(
			array( 'date' => $day( 0 ), 'times' => array( '23:58' ) ),
			array( 'date' => $day( 1 ), 'times' => array( '16:00', '19:00' ) ),
			array( 'date' => $day( 2 ), 'times' => array( '19:00' ), 'label' => 'Sensory-friendly' ),
		),
		'publish'     => true,
	)
);
$ok( ! is_wp_error( $film ) && ! empty( $film['film_id'] ) && 'publish' === $film['status'] && 'now_playing' === $film['lifecycle'], 'add-film publishes a film now playing' . ( is_wp_error( $film ) ? ': ' . $film->get_error_message() : '' ) );
$ok( ! is_wp_error( $film ) && ! empty( $film['poster_upload_link'] ), 'no poster: an upload link comes back' );

// Language: the title is the version shown, the same on /fr/; only the label changes.
$picture = \Empire\Films\Films::get( (int) $film['film_id'], false );
$ok( 'en' === $picture['language'] && 'Test Picture' === \Empire\Films\Films::title( (int) $film['film_id'], 'fr' ), 'an English film keeps its English title in French' );
$ok( '' === \Empire\Films\Films::language_label( $picture, 'en' ) && 'En anglais' === \Empire\Films\Films::language_label( $picture, 'fr' ), 'English print: no label in English, "En anglais" in French' );
$french = $run( 'empire/add-film', array( 'title' => 'Le film d’ici', 'title_en' => 'The Film From Here', 'language' => 'fr', 'rating' => 'G', 'start_date' => $day( 30 ), 'publish' => true ) );
$ff     = ! is_wp_error( $french ) ? \Empire\Films\Films::get( (int) $french['film_id'], false ) : array();
$ok( $ff && 'In French' === \Empire\Films\Films::language_label( $ff, 'en' ) && '' === \Empire\Films\Films::language_label( $ff, 'fr' ), 'French print: "In French" in English, no label in French' );
$other = $run( 'empire/add-film', array( 'title' => 'Otra', 'language' => 'other', 'dry_run' => true ) );
$ok( is_wp_error( $other ), 'language other without a note is refused' );

// French alt text for images.
$imgs = $run( 'empire/list-images', array( 'missing_fr' => true ) );
$ok( is_array( $imgs ) && isset( $imgs['images'] ), 'list-images answers' );
$ok( is_wp_error( $run( 'empire/set-image-alt', array( 'image' => (int) $french['film_id'], 'alt_fr' => 'Non' ) ) ), 'set-image-alt refuses a film id (not an image)' );

$soon = $run( 'empire/add-film', array( 'title' => 'Coming Attraction', 'rating' => 'G', 'start_date' => $day( 20 ), 'publish' => true ) );
$ok( ! is_wp_error( $soon ) && 'coming_soon' === $soon['lifecycle'], 'a future film is coming soon' );

$dry = $run( 'empire/set-showtimes', array( 'film' => 'Test Picture', 'days' => array( array( 'date' => $day( 3 ), 'times' => array( '19:00' ) ) ), 'mode' => 'add', 'dry_run' => true ) );
$ok( ! is_wp_error( $dry ), 'set-showtimes dry run' );

// Tickets: till price is the truth.
$t = $run( 'empire/set-ticket-price', array( 'group' => 'child', 'total' => 11 ) );
$ok( ! is_wp_error( $t ) && '$11.00' === $t['with_tax'] && '$9.74' === $t['before_tax'], 'set-ticket-price total 11 → $9.74 + HST = $11.00' );

// Menu.
$burger = $run(
	'empire/save-menu-item',
	array(
		'name'    => 'Cheeseburger',
		'section' => 'kitchen',
		'price'   => 9.5,
		'options' => array( array( 'label' => 'Extras', 'max' => 2, 'choices' => array( array( 'label' => 'Bacon', 'price' => 2 ), array( 'label' => 'Extra cheese', 'price' => 1 ) ) ) ),
	)
);
$ok( ! is_wp_error( $burger ) && 950 === $burger['price_cents'], 'save-menu-item with add-ons' );
$fries = $run( 'empire/save-menu-item', array( 'name' => 'Fries', 'section' => 'kitchen', 'sizes' => array( array( 'label' => 'Small', 'price' => 3.5 ), array( 'label' => 'Large', 'price' => 5 ) ) ) );
$ok( ! is_wp_error( $fries ) && 2 === count( $fries['sizes'] ), 'save-menu-item with sizes' );
$cone = $run( 'empire/save-menu-item', array( 'name' => 'Kids cone', 'section' => 'icecream', 'price' => 3 ) );
$ok( ! is_wp_error( $cone ) && 315 === $cone['with_tax_cents'], '$3 cone shows $3.15 with GST only ($4 rule)' );
$tbc = $run( 'empire/save-menu-item', array( 'name' => 'Poutine', 'section' => 'kitchen', 'price' => 8, 'price_confirmed' => false ) );
$ok( ! is_wp_error( $tbc ) && ! $tbc['price_confirmed'], 'a migrated price can stay unconfirmed' );
$sold = $run( 'empire/set-sold-out', array( 'item' => 'Poutine', 'sold_out' => true ) );
$ok( ! is_wp_error( $sold ), 'set-sold-out' );
$sp = $run( 'empire/set-daily-special', array( 'kind' => 'soup', 'text' => 'Cream of mushroom', 'text_fr' => 'Crème de champignons', 'price' => 5 ) );
$ok( ! is_wp_error( $sp ), 'set-daily-special' );

// Site.
$n = $run( 'empire/post-notice', array( 'text' => 'Closed Christmas Day', 'text_fr' => 'Fermé le jour de Noël', 'level' => 'closed' ) );
$ok( ! is_wp_error( $n ), 'post-notice' );
$ev = $run( 'empire/save-event', array( 'title' => 'Comedy Night', 'starts' => $day( 5 ) . ' 20:00', 'kind' => 'comedy', 'price' => 20, 'summary' => 'Three comics, one night.', 'publish' => true ) );
$ok( ! is_wp_error( $ev ), 'save-event' . ( is_wp_error( $ev ) ? ': ' . $ev->get_error_message() : '' ) );
$h = $run( 'empire/set-holiday-hours', array( 'dates' => array( $day( 10 ) ), 'closed' => true, 'note' => 'Holiday' ) );
$ok( ! is_wp_error( $h ), 'set-holiday-hours' . ( is_wp_error( $h ) ? ': ' . $h->get_error_message() : '' ) );

// Ordering stays off until prices and alert email are in place.
$on = $run( 'empire/set-ordering', array( 'enabled' => true ) );
$ok( is_wp_error( $on ), 'set-ordering refuses while a price is unconfirmed' );
$run( 'empire/save-menu-item', array( 'item' => 'Poutine', 'price' => 8 ) );
$on = $run( 'empire/set-ordering', array( 'enabled' => true ) );
$ok( is_wp_error( $on ) && false !== strpos( $on->get_error_message(), 'alert email' ), 'set-ordering refuses without an alert email' );
// Kitchen open all week, all day, so slots exist whatever the clock says.
$all = array();
foreach ( array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ) as $d ) {
	$all[ $d ] = array( array( '00:00', '23:59' ) );
}
$hrs = $run( 'empire/set-hours', array( 'area' => 'kitchen', 'week' => $all ) );
$ok( ! is_wp_error( $hrs ), 'set-hours kitchen' . ( is_wp_error( $hrs ) ? ': ' . $hrs->get_error_message() : '' ) );
$on = $run( 'empire/set-ordering', array( 'enabled' => true, 'alert_emails' => array( 'owner@example.test' ), 'auto_decline_minutes' => 20 ) );
$ok( ! is_wp_error( $on ) && $on['state']['enabled'], 'set-ordering switches on with configurable timers' . ( is_wp_error( $on ) ? ': ' . $on->get_error_message() : '' ) );

echo "Ordering (as a visitor)\n";
wp_set_current_user( 0 );
$rest = static function ( string $method, string $route, array $body = array() ) {
	$r = new WP_REST_Request( $method, '/empire/v1/' . $route );
	if ( 'GET' === $method ) {
		$r->set_query_params( $body );
	} else {
		$r->set_header( 'Content-Type', 'application/json' );
		$r->set_body( wp_json_encode( $body ) );
	}
	$res = rest_do_request( $r );
	return array( $res->get_status(), $res->get_data() );
};
[ $st, $m ] = $rest( 'GET', 'order/menu' );
$ok( 200 === $st && count( $m['sections'] ) >= 2, 'GET order/menu' );
$lines = array(
	array( 'item_id' => $burger['id'], 'qty' => 2, 'options' => array( 'extras' => array( 'Bacon' ) ) ),
	array( 'item_id' => $fries['id'], 'qty' => 1, 'size' => 'Large' ),
);
[ $st, $q ] = $rest( 'POST', 'order/quote', array( 'items' => $lines ) );
$ok( 200 === $st && 2800 === $q['subtotal'] && 364 === $q['tax'], 'quote: 2×(9.50+2) + 5 = $28.00 + $3.64 HST' );
[ $st, $q2 ] = $rest( 'POST', 'order/quote', array( 'items' => array( array( 'item_id' => $cone['id'], 'qty' => 1 ) ) ) );
$ok( 200 === $st && 15 === $q2['tax'], 'quote: $3 cone pays 5% GST only' );
[ $st, $big ] = $rest( 'POST', 'order', array( 'items' => array( array( 'item_id' => $burger['id'], 'qty' => 11 ) ), 'name' => 'Big', 'phone' => '7055550100', 'email' => 'big@example.test' ) );
$ok( 400 === $st, 'orders over $100 before tax are refused' );
[ $st, $o ] = $rest( 'POST', 'order', array( 'items' => $lines, 'name' => 'Pat Tester', 'phone' => '(705) 555-0199', 'email' => 'pat@example.test', 'notes' => 'No onions', 'dining' => 'takeout' ) );
$ok( 200 === $st && 'awaiting_confirmation' === ( $o['status'] ?? '' ), 'first-time customer must confirm by email' . ( 200 !== $st ? ': ' . wp_json_encode( $o ) : '' ) );

global $wpdb;
$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, email_token FROM ' . $wpdb->prefix . 'empire_orders WHERE public_id = %s', $o['public_id'] ?? '' ), ARRAY_A );
$verified = \Empire\Orders\Orders::verify_email( (string) $row['email_token'] );
$ok( $verified && 'new' === $verified['status'], 'email link moves the order to new' );

echo "Order desk (as the owner)\n";
wp_set_current_user( 1 );
$acc = $run( 'empire/accept-order', array( 'order' => (int) $row['id'], 'ready_in' => 20 ) );
$ok( is_wp_error( $acc ), 'accept refuses a first-time order until the owner has phoned' );
$acc = $run( 'empire/accept-order', array( 'order' => '#' . $row['id'], 'ready_in' => 20, 'phone_confirmed' => true ) );
$ok( ! is_wp_error( $acc ) && 'accepted' === $acc['order']['status'], 'accept-order with ready time' );
$rd = $run( 'empire/update-order', array( 'order' => (int) $row['id'], 'status' => 'ready' ) );
$ok( ! is_wp_error( $rd ) && 'ready' === $rd['order']['status'], 'mark ready' );
$pu = $run( 'empire/update-order', array( 'order' => (int) $row['id'], 'status' => 'picked_up' ) );
$ok( ! is_wp_error( $pu ), 'mark picked up' );

wp_set_current_user( 0 );
[ $st, $o2 ] = $rest( 'POST', 'order', array( 'items' => array( array( 'item_id' => $fries['id'], 'qty' => 1, 'size' => 'Small' ) ), 'name' => 'Pat Tester', 'phone' => '705-555-0199', 'email' => 'pat@example.test' ) );
$ok( 200 === $st && 'new' === ( $o2['status'] ?? '' ), 'returning customer goes straight to the kitchen' );
wp_set_current_user( 1 );
$dec = $run( 'empire/decline-order', array( 'order' => $o2['order'], 'reason' => 'Kitchen is closing' ) );
$ok( ! is_wp_error( $dec ) && 'declined' === $dec['order']['status'], 'decline-order with reason' );
$pz = $run( 'empire/pause-orders', array( 'minutes' => 30 ) );
$ok( ! is_wp_error( $pz ) && ! empty( $pz['paused'] ), 'pause-orders' );
wp_set_current_user( 0 );
[ $st ] = $rest( 'POST', 'order', array( 'items' => array( array( 'item_id' => $fries['id'], 'qty' => 1, 'size' => 'Small' ) ), 'name' => 'X', 'phone' => '7055550101', 'email' => 'x@example.test' ) );
$ok( 503 === $st, 'paused ordering refuses new orders' );
wp_set_current_user( 1 );
$rs = $run( 'empire/resume-orders' );
$ok( ! is_wp_error( $rs ) && empty( $rs['paused'] ), 'resume-orders' );
$lo = $run( 'empire/list-orders', array( 'status' => array( 'picked_up', 'declined' ) ) );
$ok( ! is_wp_error( $lo ) && count( $lo['orders'] ) >= 2, 'list-orders' );
$ov = $run( 'empire/get-overview' );
$ok( ! is_wp_error( $ov ), 'get-overview' );

echo "Printed menu\n";
wp_set_current_user( 1 );
$v1 = \Empire\Menu\MenuVersion::sync();
\Empire\Menu\MenuVersion::mark_served(); // As if someone downloaded it.
$run( 'empire/set-sold-out', array( 'item' => 'Fries', 'sold_out' => true ) );
$v2 = \Empire\Menu\MenuVersion::sync();
$ok( $v1['n'] === $v2['n'], 'sold out does not change the menu version' );
$run( 'empire/set-sold-out', array( 'item' => 'Fries', 'sold_out' => false ) );
$run( 'empire/save-menu-item', array( 'item' => 'Kids cone', 'price' => 3.25 ) );
$v3 = \Empire\Menu\MenuVersion::sync();
$ok( $v3['n'] === $v1['n'] + 1, 'a price change after a download starts a new menu version' );
$run( 'empire/save-menu-item', array( 'item' => 'Kids cone', 'description' => 'Vanilla or chocolate.' ) );
$v4 = \Empire\Menu\MenuVersion::sync();
$ok( $v4['n'] === $v3['n'] && $v4['hash'] !== $v3['hash'], 'edits before anyone downloads keep the version number' );
$v3 = $v4;
foreach ( array( 'en', 'fr' ) as $lang ) {
	$pdf = \Empire\Menu\MenuPdf::file( $lang );
	$ok( is_file( $pdf ) && '%PDF' === file_get_contents( $pdf, false, null, 0, 4 ), "menu PDF ($lang) builds" ); // phpcs:ignore
}
$gp = $run( 'empire/get-menu-pdf' );
$ok( ! is_wp_error( $gp ) && $v3['n'] === $gp['version'] && str_contains( $gp['en']['filename'], '-v' . $v3['n'] . '-' ), 'get-menu-pdf names the current version' );
$res = wp_remote_get( home_url( '/menu.pdf' ), array( 'timeout' => 30 ) );
$ok( 200 === wp_remote_retrieve_response_code( $res ) && 'application/pdf' === wp_remote_retrieve_header( $res, 'content-type' ), 'GET /menu.pdf → 200 PDF' );
$fl = $run( 'empire/set-flavours', array( 'flavours' => array( array( 'name' => 'Vanilla', 'name_fr' => 'Vanille' ) ) ) );
$ok( ! is_wp_error( $fl ) && 'Vanilla' === ( \Empire\Menu\Menu::flavours()[0]['name'] ?? '' ), 'set-flavours' );
$ok( \Empire\Menu\MenuVersion::sync()['n'] === $v3['n'], 'flavours do not change the printed menu' );

echo "Feeds\n";
$json = \Empire\Seo\Feeds::json();
$ok( ! empty( $json['films'] ) && ! empty( $json['films'][0]['showtimes'] ), 'showtimes.json has films and times' );
$llms = \Empire\Seo\Feeds::llms();
$ok( false !== strpos( $llms, 'Test Picture' ), 'llms.txt lists the film' );

echo "Pages, offerings, privacy\n";
wp_set_current_user( 1 );
$setup = $run( 'empire/setup-pages' );
$ok( ! is_wp_error( $setup ) && ! empty( $setup['home']['id'] ) && (int) get_option( 'page_on_front' ) === (int) $setup['home']['id'], 'setup-pages makes Home the front page' );
$ok( ! is_wp_error( $setup ) && 'kept' === $setup['movies']['status'], 'setup-pages keeps existing pages' );
$off = $run( 'empire/set-offering', array( 'key' => 'arcade', 'text' => 'Ten machines.', 'text_fr' => 'Dix machines.' ) );
$ok( ! is_wp_error( $off ) && 'Ten machines.' === \Empire\Settings::get( 'offerings.arcade.text' ) && \Empire\Settings::get( 'offerings.birthday.title' ), 'set-offering changes one listing only' );
$ok( is_wp_error( $run( 'empire/set-offering', array( 'key' => 'arcade', 'image_id' => 999999 ) ) ), 'set-offering refuses a missing photo' );
$ok( 'call' === \Empire\Settings::get( 'offerings.catering.action' ), 'the catering listing exists' );
$story = $run( 'empire/set-story', array( 'title' => 'A test history', 'body' => "First paragraph.\n\nSecond paragraph.", 'body_fr' => "Premier paragraphe.\n\nDeuxième.", 'credit' => 'A. Writer' ) );
$ok( ! is_wp_error( $story ) && 'A test history' === \Empire\Settings::get( 'story.title' ) && ! empty( $story['url_fr'] ), 'set-story saves the story' );
$ok( is_wp_error( $run( 'empire/set-story', array( 'image_id' => 999999 ) ) ), 'set-story refuses a missing photo' );
$ok( ! is_wp_error( $setup ) && ! empty( $setup['story']['id'] ), 'setup-pages makes the story page' );
foreach ( array( '' => 'Movies, dinner', 'fr/' => 'Cinéma, repas', 'fr/movies/' => 'À l’affiche', 'parties/' => 'Ten machines.', 'privacy/' => 'How long we keep it', 'our-story/' => 'Second paragraph.', 'fr/our-story/' => 'Premier paragraphe.' ) as $path => $needle ) {
	$res  = wp_remote_get( home_url( '/' . $path ), array( 'redirection' => 0, 'timeout' => 20 ) );
	$code = wp_remote_retrieve_response_code( $res );
	$ok( 200 === $code && false !== strpos( wp_remote_retrieve_body( $res ), $needle ), "GET /$path → 200 with “{$needle}”" . ( 200 === $code ? '' : " (got $code)" ) );
}
global $wpdb;
$ot = \Empire\Install::table( 'orders' );
$wpdb->query( "UPDATE $ot SET created_at = '2020-01-01 00:00:00' WHERE id = (SELECT id FROM (SELECT MIN(id) id FROM $ot) x)" ); // phpcs:ignore
delete_transient( 'empire_privacy_cleanup' );
\Empire\Privacy::cleanup();
$old = $wpdb->get_row( "SELECT name, phone, email FROM $ot WHERE created_at = '2020-01-01 00:00:00'", ARRAY_A ); // phpcs:ignore
$ok( $old && '' === $old['name'] . $old['phone'] . $old['email'], 'privacy clean-up strips old orders' );

echo "Redirects and photos\n";
foreach ( array( 'now-playing/' => 'movies/', 'our-theater/' => 'movies/#coming-soon', 'frozen-treats/' => 'menu/#icecream', 'contact/' => 'visit/', 'fr/contact/' => 'fr/visit/' ) as $from => $to ) {
	$res = wp_remote_get( home_url( '/' . $from ), array( 'redirection' => 0, 'timeout' => 20 ) );
	$ok( 301 === wp_remote_retrieve_response_code( $res ) && home_url( '/' . $to ) === wp_remote_retrieve_header( $res, 'location' ), "GET /$from → 301 to /$to" );
}
$home_id = (int) get_option( 'page_on_front' );
wp_update_post( array( 'ID' => $home_id, 'post_content' => str_replace( '<!-- wp:empire/hero /-->', '<!-- wp:empire/hero {"imageId":4242} /-->', get_post_field( 'post_content', $home_id ) ) ) );
$run( 'empire/setup-pages', array( 'refresh' => true ) );
$ok( str_contains( get_post_field( 'post_content', $home_id ), '"imageId":4242' ), 'setup-pages refresh keeps the hero photo' );

echo "Permissions\n";
$u = wp_insert_user( array( 'user_login' => 'nobody_' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
wp_set_current_user( $u );
$no = $run( 'empire/set-ticket-price', array( 'group' => 'general', 'total' => 1 ) );
$ok( is_wp_error( $no ), 'a subscriber cannot change prices' );
wp_delete_user( $u );

echo $fails ? "\n$fails FAILED\n" : "\nAll passed\n";
