<?php
/**
 * <head> output: meta description, Open Graph, and JSON-LD built from the
 * plugin's data (MovieTheater + Restaurant on every page; ScreeningEvent,
 * Movie, Menu and Event where the page shows them).
 *
 * @package Empire
 */

namespace Empire\Seo;

use Empire\Blocks\FilmBlocks;
use Empire\Blocks\View;
use Empire\Events;
use Empire\Films\Films;
use Empire\Films\FilmType;
use Empire\Films\Showtimes;
use Empire\I18n;
use Empire\Menu\Menu;
use Empire\Settings;
use Empire\SiteInfo;
use Empire\Util\Money;
use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class Head {

	public static function register(): void {
		add_action( 'wp_head', array( self::class, 'meta' ), 3 );
		add_action( 'wp_head', array( self::class, 'json_ld' ), 20 );
		add_filter( 'document_title_parts', array( self::class, 'title' ) );
		add_filter( 'wp_get_attachment_image_attributes', array( self::class, 'alt_fallback' ), 10, 2 );
	}

	/* ------------------------------------------------------------- helpers */

	private static function theatre_id(): string {
		return home_url( '/#theatre' );
	}

	private static function clip( string $text, int $max = 158 ): string {
		$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $text ) ) );
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut = mb_substr( $text, 0, $max - 1 );
		$sp  = mb_strrpos( $cut, ' ' );
		return rtrim( mb_substr( $cut, 0, $sp ?: $max - 1 ), ' ,.;:' ) . '…';
	}

	private static function page_has( string $block ): bool {
		$post = get_queried_object();
		return $post instanceof \WP_Post && has_block( 'empire/' . $block, $post );
	}

	/** Every image needs alt text: fall back to the attachment's title or its post's title. */
	public static function alt_fallback( array $attr, \WP_Post $att ): array {
		if ( isset( $attr['alt'] ) && '' !== trim( (string) $attr['alt'] ) ) {
			return $attr;
		}
		$parent = $att->post_parent ? get_the_title( $att->post_parent ) : '';
		$attr['alt'] = $parent ?: ( $att->post_title && ! preg_match( '/^(img|dsc|image|photo)?[_-]?\d+$/i', $att->post_title ) ? $att->post_title : (string) Settings::get( 'business.name' ) );
		return $attr;
	}

	public static function title( array $parts ): array {
		// On the home page WordPress's title is the site name alone: keep it (a
		// French page name there would replace the site name, e.g. "Accueil").
		// A film keeps the title of the version shown.
		if ( 'fr' === View::lang() && is_singular() && ! is_front_page() && ! is_singular( FilmType::POST_TYPE ) ) {
			$id = get_queried_object_id();
			$fr = (string) get_post_meta( $id, '_empire_title_fr', true ); // Same key for pages and events.
			if ( $fr ) {
				$parts['title'] = $fr;
			}
		}
		return $parts;
	}

	/* ---------------------------------------------------------- description */

	public static function description(): string {
		$fr   = 'fr' === View::lang();
		$b    = (array) Settings::get( 'business' );
		$town = $b['address']['city'] . ', Ontario';
		if ( is_singular( FilmType::POST_TYPE ) ) {
			$f = Films::get( get_queried_object_id(), false );
			$t = FilmBlocks::title( $f );
			$lead = sprintf( $fr ? '%1$s au %2$s, %3$s.' : '%1$s at the %2$s, %3$s.', $t, $b['name'], $town );
			if ( 'coming_soon' === $f['lifecycle'] ) {
				$lead = FilmBlocks::status_label( $f ) . '. ' . $lead;
			}
			return self::clip( $lead . ' ' . FilmBlocks::synopsis( $f ) );
		}
		if ( is_singular( Events::POST_TYPE ) ) {
			$e = Events::get( get_queried_object_id() );
			$d = Time::parse( $e['starts'] );
			return self::clip( ( $d ? View::date_long( $d ) . ', ' . View::time( $d ) . '. ' : '' ) . ( $fr && $e['summary_fr'] ? $e['summary_fr'] : ( $e['summary'] ?: $e['description'] ) ) );
		}
		if ( is_front_page() ) {
			$now = array_map( static fn( $id ) => Films::title( $id, View::lang() ), Films::list( 'now_playing', 2 ) );
			$s   = $fr
				? sprintf( 'Cinéma, cuisine maison, crème glacée et fêtes à %s. ', $town )
				: sprintf( 'Movies, a real kitchen, ice cream and parties in %s. ', $town );
			if ( $now ) {
				$s .= ( $fr ? 'À l’affiche : ' : 'Now showing: ' ) . implode( ', ', $now ) . '. ';
			}
			return self::clip( $s . $b['address']['street'] . ' · ' . $b['phone'] );
		}
		if ( is_singular() ) {
			$post = get_queried_object();
			$text = $fr ? (string) get_post_meta( $post->ID, '_empire_content_fr', true ) : '';
			$text = $text ?: ( $post->post_excerpt ?: $post->post_content );
			$text = trim( wp_strip_all_tags( excerpt_remove_blocks( strip_shortcodes( $text ) ) ) );
			if ( $text ) {
				return self::clip( $text );
			}
			if ( self::page_has( 'menu' ) ) {
				return self::clip( $fr ? 'Le menu de la cuisine de l’Empire : burgers faits à la main, fish and chips, poutine aux pommes de terre locales, chili, crème glacée et plus. Sur place ou pour emporter.' : 'The Empire kitchen menu: handmade burgers, fish and chips, poutine with fresh-cut local potatoes, chili, ice cream and more. Eat in or take out.' );
			}
		}
		return self::clip( (string) $b['tagline'] . ' ' . $b['address']['street'] . ', ' . $town . '.' );
	}

	public static function meta(): void {
		if ( is_admin() || is_feed() || is_404() ) {
			return;
		}
		$desc  = self::description();
		$title = wp_get_document_title();
		$url   = is_singular() ? get_permalink() : I18n::url( home_url( add_query_arg( array() ) ) );
		$image = '';
		if ( is_singular() && has_post_thumbnail() ) {
			$image = (string) get_the_post_thumbnail_url( null, 'large' );
			if ( str_ends_with( strtolower( $image ), '.webp' ) ) { // Not every app shows WebP in link previews: share the original JPEG.
				$image = (string) wp_get_attachment_url( (int) get_post_thumbnail_id() );
			}
		} elseif ( function_exists( 'get_site_icon_url' ) ) {
			$image = (string) get_site_icon_url( 512 );
		}
		$type = is_singular( FilmType::POST_TYPE ) ? 'video.movie' : ( is_singular( Events::POST_TYPE ) ? 'article' : 'website' );
		$lang = I18n::LANGS[ View::lang() ]['og'];

		echo "\n<!-- Empire SEO -->\n";
		printf( '<meta name="description" content="%s">' . "\n", esc_attr( $desc ) );
		printf( '<meta property="og:site_name" content="%s">' . "\n", esc_attr( Settings::get( 'business.name' ) ) );
		printf( '<meta property="og:title" content="%s">' . "\n", esc_attr( $title ) );
		printf( '<meta property="og:description" content="%s">' . "\n", esc_attr( $desc ) );
		printf( '<meta property="og:type" content="%s">' . "\n", esc_attr( $type ) );
		printf( '<meta property="og:url" content="%s">' . "\n", esc_url( $url ) );
		printf( '<meta property="og:locale" content="%s">' . "\n", esc_attr( $lang ) );
		printf( '<meta property="og:locale:alternate" content="%s">' . "\n", esc_attr( 'fr_CA' === $lang ? 'en_CA' : 'fr_CA' ) );
		if ( $image ) {
			printf( '<meta property="og:image" content="%s">' . "\n", esc_url( $image ) );
		}
		printf( '<meta name="twitter:card" content="%s">' . "\n", $image ? 'summary_large_image' : 'summary' );
	}

	/* ------------------------------------------------------------- JSON-LD */

	private static function address(): array {
		$a = (array) Settings::get( 'business.address' );
		return array(
			'@type'           => 'PostalAddress',
			'streetAddress'   => $a['street'],
			'addressLocality' => $a['city'],
			'addressRegion'   => $a['region'],
			'postalCode'      => $a['postal'],
			'addressCountry'  => $a['country'],
		);
	}

	private static function hours_spec( string $area ): array {
		$map = array( 'mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday', 'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday' );
		$out = array();
		foreach ( (array) Settings::get( "hours.weekly.$area", array() ) as $day => $ranges ) {
			foreach ( (array) $ranges as [ $o, $c ] ) {
				$out[] = array( '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => 'https://schema.org/' . $map[ $day ], 'opens' => $o, 'closes' => $c );
			}
		}
		foreach ( (array) Settings::get( 'hours.exceptions', array() ) as $ex ) {
			$areas = (array) ( $ex['areas'] ?? array( 'all' ) );
			if ( ! in_array( 'all', $areas, true ) && ! in_array( $area, $areas, true ) ) {
				continue;
			}
			if ( ! empty( $ex['closed'] ) ) {
				$out[] = array( '@type' => 'OpeningHoursSpecification', 'validFrom' => $ex['date'], 'validThrough' => $ex['date'], 'opens' => '00:00', 'closes' => '00:00' );
			} else {
				foreach ( (array) $ex['ranges'] as [ $o, $c ] ) {
					$out[] = array( '@type' => 'OpeningHoursSpecification', 'validFrom' => $ex['date'], 'validThrough' => $ex['date'], 'opens' => $o, 'closes' => $c );
				}
			}
		}
		return $out;
	}

	private static function places(): array {
		$b      = (array) Settings::get( 'business' );
		$logo   = function_exists( 'get_site_icon_url' ) ? (string) get_site_icon_url( 512 ) : '';
		$social = array_values( array_filter( (array) $b['social'] ) );
		$theatre = array(
			'@type'              => 'MovieTheater',
			'@id'                => self::theatre_id(),
			'name'               => $b['name'],
			'url'                => home_url( '/' ),
			'telephone'          => '+1-' . $b['phone'],
			'address'            => self::address(),
			'currenciesAccepted' => 'CAD',
			'paymentAccepted'    => 'Cash, Debit, Visa, Mastercard, Contactless',
			'availableLanguage'  => array( 'en', 'fr' ),
		);
		if ( $b['email'] ) {
			$theatre['email'] = $b['email'];
		}
		if ( $b['seats'] ) {
			$theatre['screenCount']     = 1;
			$theatre['maximumAttendeeCapacity'] = (int) $b['seats'];
		} else {
			$theatre['screenCount'] = 1;
		}
		if ( ! empty( $b['geo']['lat'] ) ) {
			$theatre['geo'] = array( '@type' => 'GeoCoordinates', 'latitude' => $b['geo']['lat'], 'longitude' => $b['geo']['lng'] );
		}
		if ( $logo ) {
			$theatre['logo']  = $logo;
			$theatre['image'] = $logo;
		}
		if ( $social ) {
			$theatre['sameAs'] = $social;
		}
		$restaurant = array(
			'@type'               => 'Restaurant',
			'@id'                 => home_url( '/#kitchen' ),
			'name'                => $b['name'] . ' Kitchen',
			'url'                 => View::page_url( 'menu', 'en' ),
			'telephone'           => '+1-' . $b['phone'],
			'address'             => self::address(),
			'servesCuisine'       => array( 'Canadian', 'Burgers', 'Ice cream' ),
			'hasMenu'             => View::page_url( 'menu', 'en' ),
			'acceptsReservations' => false,
			'containedInPlace'    => array( '@id' => self::theatre_id() ),
			'currenciesAccepted'  => 'CAD',
		);
		if ( Settings::get( 'hours.confirmed' ) ) {
			$theatre['openingHoursSpecification']    = self::hours_spec( 'theatre' );
			$restaurant['openingHoursSpecification'] = self::hours_spec( 'kitchen' );
		}
		return array( $theatre, $restaurant );
	}

	private static function iso_duration( ?int $min ): ?string {
		return $min ? sprintf( 'PT%dH%dM', intdiv( $min, 60 ), $min % 60 ) : null;
	}

	private static function movie( array $f ): array {
		$m = array_filter(
			array(
				'@type'         => 'Movie',
				'name'          => $f['title'],
				'url'           => $f['url'],
				'image'         => $f['poster'],
				'description'   => $f['synopsis'] ? self::clip( $f['synopsis'], 300 ) : null,
				'duration'      => self::iso_duration( $f['runtime'] ),
				'contentRating' => $f['rating'] ?: null,
				'genre'         => $f['genres'] ?: null,
				'inLanguage'    => 'other' === $f['language'] ? null : $f['language'],
				'director'      => $f['director'] ? array( '@type' => 'Person', 'name' => $f['director'] ) : null,
				'actor'         => $f['cast'] ? array_map( static fn( $n ) => array( '@type' => 'Person', 'name' => trim( $n ) ), array_slice( explode( ',', $f['cast'] ), 0, 6 ) ) : null,
				'sameAs'        => $f['imdb_id'] ? 'https://www.imdb.com/title/' . $f['imdb_id'] . '/' : null,
				'trailer'       => $f['trailer_url'] ? array( '@type' => 'VideoObject', 'name' => $f['title'] . ' trailer', 'embedUrl' => $f['trailer_url'], 'thumbnailUrl' => $f['poster'], 'uploadDate' => get_the_date( 'c', $f['id'] ), 'description' => $f['title'] . ' trailer' ) : null,
			)
		);
		if ( isset( $m['trailer'] ) && ! $f['poster'] ) {
			unset( $m['trailer'] );
		}
		return $m;
	}

	private static function screenings( array $rows, int $limit = 40 ): array {
		$groups = SiteInfo::ticket_groups();
		$films  = array();
		$out    = array();
		foreach ( array_slice( $rows, 0, $limit ) as $s ) {
			$fid           = $s['film_id'];
			$films[ $fid ] = $films[ $fid ] ?? Films::get( $fid, false );
			$f             = $films[ $fid ];
			$price         = $groups[ $s['price_group'] ?: 'general' ]['total_cents'] ?? ( $groups['general']['total_cents'] ?? null );
			$ev            = array(
				'@type'               => 'ScreeningEvent',
				'name'                => $f['title'],
				'startDate'           => $s['iso'],
				'eventStatus'         => 'cancelled' === $s['status'] ? 'https://schema.org/EventCancelled' : 'https://schema.org/EventScheduled',
				'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
				'location'            => array( '@id' => self::theatre_id() ),
				'workPresented'       => self::movie( $f ),
				'url'                 => $f['url'],
				'organizer'           => array( '@id' => self::theatre_id() ),
			);
			if ( $f['runtime'] ) {
				$ev['endDate'] = Time::iso( Time::parse( $s['starts_at'] )->modify( '+' . (int) $f['runtime'] . ' minutes' ) );
			}
			if ( $f['poster'] ) {
				$ev['image'] = $f['poster'];
			}
			if ( null !== $price ) {
				$ev['offers'] = array(
					'@type'         => 'Offer',
					'price'         => number_format( $price / 100, 2, '.', '' ),
					'priceCurrency' => 'CAD',
					'availability'  => 'sold_out' === $s['status'] ? 'https://schema.org/SoldOut' : 'https://schema.org/InStoreOnly',
					'url'           => $f['url'],
				);
			}
			if ( $s['label'] ) {
				$ev['description'] = $s['label'];
			}
			$out[] = $ev;
		}
		return $out;
	}

	private static function menu_schema(): array {
		$sections = array();
		$diet     = array( 'vegetarian' => 'https://schema.org/VegetarianDiet', 'gluten-friendly' => 'https://schema.org/GlutenFreeDiet' );
		foreach ( Menu::sections() as $s ) {
			$items = array();
			foreach ( $s['items'] as $i ) {
				$it = array( '@type' => 'MenuItem', 'name' => $i['name'] );
				if ( $i['description'] ) {
					$it['description'] = $i['description'];
				}
				if ( $i['photo'] ) {
					$it['image'] = $i['photo'];
				}
				if ( $i['price_confirmed'] && null !== $i['price_cents'] ) {
					$it['offers'] = array( '@type' => 'Offer', 'price' => number_format( $i['price_cents'] / 100, 2, '.', '' ), 'priceCurrency' => 'CAD' );
				} elseif ( $i['price_confirmed'] && $i['sizes'] ) {
					$it['offers'] = array_map( static fn( $z ) => array( '@type' => 'Offer', 'name' => $z['label'], 'price' => number_format( (int) $z['price_cents'] / 100, 2, '.', '' ), 'priceCurrency' => 'CAD' ), $i['sizes'] );
				}
				$suit = array_values( array_intersect_key( $diet, array_flip( $i['labels'] ) ) );
				if ( $suit ) {
					$it['suitableForDiet'] = $suit;
				}
				$items[] = $it;
			}
			if ( $items ) {
				$sections[] = array( '@type' => 'MenuSection', 'name' => $s['name'], 'hasMenuItem' => $items );
			}
		}
		return $sections ? array(
			'@type'          => 'Menu',
			'@id'            => home_url( '/#menu' ),
			'name'           => Settings::get( 'business.name' ) . ' menu',
			'url'            => View::page_url( 'menu', 'en' ),
			'inLanguage'     => 'en',
			'hasMenuSection' => $sections,
		) : array();
	}

	private static function event_schema( array $e ): array {
		$types = array( 'comedy' => 'ComedyEvent', 'music' => 'MusicEvent', 'theatre' => 'TheaterEvent', 'screening' => 'ScreeningEvent', 'kids' => 'ChildrensEvent' );
		$ev    = array(
			'@type'               => $types[ $e['kind'] ] ?? 'Event',
			'name'                => $e['title'],
			'url'                 => $e['url'],
			'startDate'           => ( $d = Time::parse( $e['starts'] ) ) ? Time::iso( $d ) : $e['starts'],
			'eventStatus'         => 'cancelled' === $e['event_status'] ? 'https://schema.org/EventCancelled' : ( 'postponed' === $e['event_status'] ? 'https://schema.org/EventPostponed' : 'https://schema.org/EventScheduled' ),
			'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
			'location'            => array( '@id' => self::theatre_id() ),
			'organizer'           => array( '@id' => self::theatre_id() ),
		);
		if ( $e['ends'] && ( $end = Time::parse( $e['ends'] ) ) ) {
			$ev['endDate'] = Time::iso( $end );
		}
		if ( $e['summary'] || $e['description'] ) {
			$ev['description'] = self::clip( $e['summary'] ?: $e['description'], 300 );
		}
		if ( $e['image'] ) {
			$ev['image'] = $e['image'];
		}
		if ( $e['performer'] ) {
			$ev['performer'] = array( '@type' => 'PerformingGroup', 'name' => $e['performer'] );
		}
		if ( null !== $e['price_cents'] ) {
			$ev['offers'] = array(
				'@type'         => 'Offer',
				'price'         => number_format( Money::with_hst( $e['price_cents'] ) / 100, 2, '.', '' ),
				'priceCurrency' => 'CAD',
				'url'           => $e['ticket_url'] ?: $e['url'],
				'availability'  => 'https://schema.org/InStock',
			);
		}
		return $ev;
	}

	public static function graph(): array {
		$graph = self::places();
		if ( is_singular( FilmType::POST_TYPE ) ) {
			$f       = Films::get( get_queried_object_id() );
			$rows    = array_values( array_filter( $f['showtimes'], static fn( $s ) => 'cancelled' !== $s['status'] ) );
			$graph[] = self::movie( $f );
			$graph   = array_merge( $graph, self::screenings( $rows, 30 ) );
		} elseif ( is_singular( Events::POST_TYPE ) ) {
			$graph[] = self::event_schema( Events::get( get_queried_object_id() ) );
		} else {
			if ( is_front_page() || self::page_has( 'showtimes' ) || self::page_has( 'films' ) || self::page_has( 'feature-film' ) ) {
				$graph = array_merge( $graph, self::screenings( Showtimes::upcoming( 14 ), is_front_page() ? 20 : 60 ) );
			}
			if ( self::page_has( 'menu' ) || self::page_has( 'menu-highlights' ) ) {
				$m = self::menu_schema();
				if ( $m ) {
					$graph[] = $m;
				}
			}
			if ( is_front_page() || self::page_has( 'events' ) || self::page_has( 'event-banner' ) ) {
				foreach ( Events::upcoming( 10 ) as $e ) {
					$graph[] = self::event_schema( $e );
				}
			}
		}
		return $graph;
	}

	public static function json_ld(): void {
		if ( is_admin() || is_feed() || is_404() ) {
			return;
		}
		$data = array( '@context' => 'https://schema.org', '@graph' => self::graph() );
		echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . "</script>\n";
	}
}
