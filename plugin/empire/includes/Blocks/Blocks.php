<?php
/**
 * Registers the Empire blocks. All are rendered on the server from the
 * plugin's data, so pages never hold copies of prices, times or hours.
 *
 * The editor gets one small script that previews every block with
 * ServerSideRender and builds its settings panel from the attributes below.
 *
 * @package Empire
 */

namespace Empire\Blocks;

use Empire\Events;
use Empire\Films\FilmType;

defined( 'ABSPATH' ) || exit;

final class Blocks {

	/**
	 * name => [title, description, render callable, attributes, icon].
	 * Attribute 'enum' lists drive the editor's select controls.
	 */
	public static function definitions(): array {
		$s = SiteBlocks::class;
		$f = FilmBlocks::class;
		$m = MenuBlocks::class;
		return array(
			'site-header'       => array( 'Site header', 'Logo, main menu, language switch and order button.', array( $s, 'header' ), array(), 'admin-site' ),
			'site-footer'       => array( 'Site footer', 'Address, phone, links and the checkered strip.', array( $s, 'footer' ), array(), 'admin-site' ),
			'logo'              => array( 'Empire logo', 'The Empire wordmark.', array( $s, 'logo' ), array( 'height' => array( 'type' => 'number', 'default' => 52 ) ), 'star-filled' ),
			'language-switcher' => array( 'Language switch', 'EN · FR (and Cree once labels are verified).', array( $s, 'languages' ), array(), 'translation' ),
			'notices'           => array( 'Notices', 'Current notices, such as holiday closures.', array( $s, 'notices' ), array(), 'megaphone' ),
			'hero'              => array(
				'Home banner',
				'Building photo with tonight’s shows and the main buttons.',
				array( $s, 'hero' ),
				array(
					'imageId'   => array( 'type' => 'number', 'default' => 0 ),
					'heading'   => array( 'type' => 'string', 'default' => 'Movies, dinner & ice cream in Cochrane' ),
					'headingFr' => array( 'type' => 'string', 'default' => 'Cinéma, repas et crème glacée à Cochrane' ),
				),
				'cover-image',
			),
			'parties'           => array(
				'Parties and more',
				'Birthdays, PlayStation parties, private screenings, live shows, arcade, gift cards and donations.',
				array( $s, 'parties' ),
				array( 'layout' => array( 'type' => 'string', 'default' => 'full', 'enum' => array( 'full', 'band' ) ) ),
				'buddicons-groups',
			),
			'section-title'     => array(
				'Section heading',
				'A heading with its French text, for pages built from Empire blocks.',
				array( $s, 'section_title' ),
				array(
					'text'      => array( 'type' => 'string', 'default' => '' ),
					'textFr'    => array( 'type' => 'string', 'default' => '' ),
					'eyebrow'   => array( 'type' => 'string', 'default' => '' ),
					'eyebrowFr' => array( 'type' => 'string', 'default' => '' ),
				),
				'heading',
			),
			'privacy'           => array( 'Privacy policy', 'What the site collects and how long it keeps it, in the visitor’s language.', array( \Empire\Privacy::class, 'render' ), array(), 'privacy' ),
			'checker'           => array( 'Checkered strip', 'The red-and-white diner strip.', array( $s, 'checker' ), array(), 'grid-view' ),
			'event-banner'      => array( 'Live event banner', 'The next live show. Shows nothing when none is booked.', array( $s, 'event_banner' ), array(), 'tickets-alt' ),
			'events'            => array( 'Live events', 'All upcoming live events.', array( $s, 'events' ), array(), 'tickets-alt' ),
			'event-details'     => array( 'Event details', 'One live event (used on event pages).', array( $s, 'event_details' ), array( 'eventId' => array( 'type' => 'number', 'default' => 0 ) ), 'tickets-alt' ),
			'ticket-prices'     => array( 'Ticket prices', 'Ticket prices before tax and with HST.', array( $s, 'tickets' ), array( 'heading' => array( 'type' => 'boolean', 'default' => true ) ), 'money-alt' ),
			'visit'             => array(
				'Visit us',
				'Address, phone, hours, payment and directions.',
				array( $s, 'visit' ),
				array(
					'heading' => array( 'type' => 'boolean', 'default' => true ),
					'imageId' => array( 'type' => 'number', 'default' => 0 ),
				),
				'location',
			),
			'story'             => array( 'Our story', 'The history of the Empire, in the visitor’s language, with photos and the original article.', array( $s, 'story' ), array(), 'book' ),
			'hours'             => array(
				'Opening hours',
				'The next seven days, including holiday hours.',
				array( $s, 'hours' ),
				array( 'area' => array( 'type' => 'string', 'default' => 'all', 'enum' => array( 'all', 'theatre', 'kitchen', 'icecream' ) ) ),
				'clock',
			),
			'feature-film'      => array( 'This week at the movies', 'The film now playing, with its week of showtimes.', array( $f, 'feature' ), array(), 'format-video' ),
			'films'             => array(
				'Films',
				'Poster grid of films now playing or coming soon.',
				array( $f, 'grid' ),
				array(
					'show'  => array( 'type' => 'string', 'default' => 'now_playing', 'enum' => array( 'now_playing', 'coming_soon' ) ),
					'limit' => array( 'type' => 'number', 'default' => 12 ),
				),
				'format-video',
			),
			'film-details'      => array( 'Film details', 'One film: poster, trailer, showtimes, calendar and sharing.', array( $f, 'details' ), array( 'filmId' => array( 'type' => 'number', 'default' => 0 ) ), 'format-video' ),
			'showtimes'         => array( 'Showtimes', 'Every showtime for the coming days, day by day.', array( $f, 'showtimes' ), array( 'days' => array( 'type' => 'number', 'default' => 7 ) ), 'calendar-alt' ),
			'notify'            => array( 'Tell me when it opens', 'Email sign-up for one film’s opening day.', array( $f, 'notify' ), array( 'filmId' => array( 'type' => 'number', 'default' => 0 ) ), 'bell' ),
			'menu-highlights'   => array(
				'From the kitchen',
				'Featured dishes with photos and the order button.',
				array( $m, 'highlights' ),
				array(
					'section' => array( 'type' => 'string', 'default' => 'kitchen' ),
					'count'   => array( 'type' => 'number', 'default' => 5 ),
				),
				'food',
			),
			'ice-cream'         => array( 'Ice cream window', 'The ice cream and slush counter.', array( $m, 'ice_cream' ), array( 'imageId' => array( 'type' => 'number', 'default' => 0 ) ), 'food' ),
			'menu'              => array( 'Menu', 'The full menu, or one section, with prices before tax and with tax.', array( $m, 'menu' ), array( 'section' => array( 'type' => 'string', 'default' => '' ) ), 'food' ),
			'order'             => array( 'Order for pickup', 'The online pickup order form and order status.', array( OrderBlock::class, 'render' ), array(), 'cart' ),
		);
	}

	public static function register(): void {
		add_action( 'init', array( self::class, 'init' ) );
		add_filter( 'block_categories_all', array( self::class, 'category' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'front_assets' ) );
		add_action( 'wp_head', array( self::class, 'preload_fonts' ), 1 );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'editor_assets' ) );
		add_action( 'enqueue_block_assets', array( self::class, 'editor_styles' ) );
	}

	public static function init(): void {
		wp_register_style( 'empire', EMPIRE_URL . 'assets/css/empire.css', array(), EMPIRE_VERSION );
		wp_register_script( 'empire', EMPIRE_URL . 'assets/js/empire.js', array(), EMPIRE_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
		wp_register_script( 'empire-order', EMPIRE_URL . 'assets/js/order.js', array(), EMPIRE_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );

		foreach ( self::definitions() as $name => [ $title, $description, $render, $attributes, $icon ] ) {
			$attrs = array();
			foreach ( $attributes as $key => $a ) {
				$attrs[ $key ] = array_intersect_key( $a, array( 'type' => 1, 'default' => 1, 'enum' => 1 ) );
			}
			$attrs['className'] = array( 'type' => 'string' );
			register_block_type(
				'empire/' . $name,
				array(
					'api_version'     => 3,
					'title'           => $title,
					'description'     => $description,
					'category'        => 'empire',
					'icon'            => $icon,
					'attributes'      => $attrs,
					'supports'        => array( 'html' => false, 'align' => array( 'wide', 'full' ), 'customClassName' => true ),
					'render_callback' => static function ( $a, $content = '', $block = null ) use ( $render ) {
						return (string) call_user_func( $render, (array) $a, $block );
					},
				)
			);
		}

		// Page templates: the Empire header and footer around the page content,
		// so the theme's own header, footer and search bar never appear.
		if ( function_exists( 'register_block_template' ) ) {
			$head = '<!-- wp:empire/site-header /--><!-- wp:empire/notices /-->';
			$foot = '<!-- wp:empire/site-footer /-->';
			$main = static fn( string $class, string $inner ) => '<!-- wp:group {"tagName":"main","className":"' . $class . '","layout":{"type":"default"}} --><main class="wp-block-group ' . $class . '">' . $inner . '</main><!-- /wp:group -->';
			$templates = array(
				'empire-home'          => array( 'Empire: home (full width)', array( 'page' ), $main( 'empire-main', '<!-- wp:post-content {"layout":{"type":"default"}} /-->' ) ),
				'empire-page'          => array( 'Empire: page with title', array( 'page' ), $main( 'empire-main', '<!-- wp:group {"className":"empire-pagehead","layout":{"type":"default"}} --><div class="wp-block-group empire-pagehead"><!-- wp:post-title {"level":1,"className":"empire-hd"} /--></div><!-- /wp:group --><!-- wp:group {"className":"empire-wrap empire-content","layout":{"type":"default"}} --><div class="wp-block-group empire-wrap empire-content"><!-- wp:post-content {"layout":{"type":"default"}} /--></div><!-- /wp:group -->' ) ),
				'single-' . FilmType::POST_TYPE => array( 'Single film', array( FilmType::POST_TYPE ), $main( 'empire-main', '<!-- wp:empire/film-details /-->' ) ),
				'single-' . Events::POST_TYPE   => array( 'Single live event', array( Events::POST_TYPE ), $main( 'empire-main', '<!-- wp:empire/event-details /-->' ) ),
			);
			foreach ( $templates as $slug => [ $title, $types, $body ] ) {
				register_block_template(
					'empire//' . $slug,
					array(
						'title'       => $title,
						'description' => 'From the Empire plugin.',
						'post_types'  => $types,
						'content'     => $head . $body . $foot,
					)
				);
			}
		}
	}

	public static function category( array $cats ): array {
		array_unshift( $cats, array( 'slug' => 'empire', 'title' => 'Empire Theatre' ) );
		return $cats;
	}

	public static function front_assets(): void {
		wp_enqueue_style( 'empire' );
		wp_enqueue_script( 'empire' );
		wp_localize_script(
			'empire',
			'EMPIRE',
			array(
				'rest' => esc_url_raw( rest_url( 'empire/v1/' ) ),
				'lang' => View::lang(),
				'i18n' => array(
					'copied'   => View::t( 'Link copied' ),
					'thanks'   => View::t( 'Thanks! Check your email and click the link to confirm.' ),
					'error'    => View::t( 'Something went wrong. Please try again or call us.' ),
					'sending'  => View::t( 'Sending…' ),
				),
			)
		);
	}

	public static function preload_fonts(): void {
		if ( is_admin() ) {
			return;
		}
		foreach ( array( 'inter-latin-var.woff2', 'archivo-black-latin.woff2' ) as $font ) {
			printf( '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n", esc_url( EMPIRE_URL . 'assets/fonts/' . $font ) );
		}
	}

	public static function editor_assets(): void {
		wp_enqueue_script(
			'empire-editor',
			EMPIRE_URL . 'assets/js/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render' ),
			EMPIRE_VERSION,
			true
		);
		$defs = array();
		foreach ( self::definitions() as $name => [ $title, $description, , $attributes ] ) {
			$defs[ 'empire/' . $name ] = $attributes;
		}
		wp_add_inline_script( 'empire-editor', 'window.EMPIRE_BLOCKS=' . wp_json_encode( $defs ) . ';', 'before' );
	}

	/** Block styles inside the editor canvas too. */
	public static function editor_styles(): void {
		if ( is_admin() ) {
			wp_enqueue_style( 'empire', EMPIRE_URL . 'assets/css/empire.css', array(), EMPIRE_VERSION );
		}
	}

	/** Wrapper attributes for a block's outer element. */
	public static function wrap( string $class, array $a = array(), array $extra = array() ): string {
		$classes = trim( 'empire-block ' . $class . ( ! empty( $a['align'] ) ? ' align' . $a['align'] : '' ) . ( ! empty( $a['className'] ) ? ' ' . $a['className'] : '' ) );
		$out     = 'class="' . esc_attr( $classes ) . '"';
		foreach ( $extra as $k => $v ) {
			$out .= ' ' . esc_attr( $k ) . '="' . esc_attr( $v ) . '"';
		}
		return $out;
	}
}
