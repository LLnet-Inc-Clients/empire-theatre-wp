<?php
/**
 * Site info and configuration, stored as one option.
 *
 * Anything still unknown carries `confirmed => false`, so templates can mark it
 * and the open-items report can list it.
 *
 * @package Empire
 */

namespace Empire;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'empire_settings';

	/** Weekday keys, Monday first. */
	public const DAYS = array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );

	/** Hour areas. */
	public const AREAS = array( 'theatre', 'kitchen', 'icecream' );

	private static ?array $cache = null;

	public static function defaults(): array {
		$week = static function ( array $ranges ): array {
			$out = array();
			foreach ( self::DAYS as $d ) {
				$out[ $d ] = $ranges[ $d ] ?? array();
			}
			return $out;
		};
		// Placeholder hours: evenings Wed–Sun. Clearly marked unconfirmed.
		$evenings = array(
			'wed' => array( array( '17:00', '22:30' ) ),
			'thu' => array( array( '17:00', '22:30' ) ),
			'fri' => array( array( '17:00', '23:30' ) ),
			'sat' => array( array( '12:00', '23:30' ) ),
			'sun' => array( array( '12:00', '21:30' ) ),
		);

		return array(
			'business' => array(
				'name'      => 'Empire Theatre Cochrane',
				'tagline'   => 'Good films, good food & great fun for the whole family!',
				'phone'     => '705-272-4555',
				'email'     => '',
				'address'   => array(
					'street'  => '156 6th Avenue',
					'city'    => 'Cochrane',
					'region'  => 'ON',
					'postal'  => 'P0L 1C0',
					'country' => 'CA',
				),
				'geo'       => array( 'lat' => null, 'lng' => null ),
				'social'    => array(),
				'languages' => array( 'en', 'fr' ),
				'seats'     => null,
				'donate_url'  => 'https://gofund.me/6d8ed176', // From the old home page.
				'footer_note' => 'Service bilingue · Bilingual service',
				'confirmed' => array(
					'address' => true,
					'email'   => false,
					'social'  => false,
					'seats'   => false,
				),
			),
			'hours'    => array(
				'weekly'     => array(
					'theatre'  => $week( $evenings ),
					'kitchen'  => $week( $evenings ),
					'icecream' => $week( $evenings ),
				),
				'exceptions' => array(),
				'confirmed'  => false,
			),
			'tickets'  => array(
				'groups'    => array(
					array( 'key' => 'child', 'label' => 'Child (3–13)', 'label_fr' => 'Enfant (3 à 13 ans)', 'price_cents' => 974, 'total_cents' => 1100 ),
					array( 'key' => 'general', 'label' => 'General (14–64)', 'label_fr' => 'Général (14 à 64 ans)', 'price_cents' => 1239, 'total_cents' => 1400 ),
					array( 'key' => 'senior', 'label' => 'Seniors (65+)', 'label_fr' => 'Aînés (65 ans et plus)', 'price_cents' => 974, 'total_cents' => 1100 ),
					array( 'key' => 'matinee', 'label' => 'Matinees', 'label_fr' => 'Matinées', 'price_cents' => 797, 'total_cents' => 900 ),
					array( 'key' => 'tuesday', 'label' => 'Tuesdays', 'label_fr' => 'Mardis', 'price_cents' => 974, 'total_cents' => 1100 ),
				),
				'matinee_before'     => '18:00',
				'matinee_confirmed'  => false,
				'tuesday_all_day'    => true,
				'confirmed'          => true,
			),
			'tax'      => array(
				'hst_rate'         => 0.13,
				'gst_rate'         => 0.05,
				// Ontario point-of-sale rebate: prepared food and drinks totalling $4 or less pay GST only.
				'small_food_rule'  => true,
				'small_food_limit' => 400,
				'small_food_confirmed' => false,
			),
			'payments' => array( 'cash', 'debit', 'visa_mc', 'tap' ),
			'notices'  => array(),
			'specials' => array(),
			'ordering' => array(
				'enabled'              => false,
				'paused_until'         => null,
				'pause_message'        => '',
				'prep_minutes'         => 25,
				'max_subtotal_cents'   => 10000,
				'days_ahead'           => 7,
				'last_order_minutes'   => 30,
				'slot_minutes'         => 15,
				'realert_minutes'      => 3,
				'auto_decline_minutes' => 15,
				'first_time'           => 'both', // phone | email | both.
				'dining'               => array( 'takeout', 'eatin' ),
				'from_name'            => 'Empire Theatre Cochrane',
				'channels'             => array(
					'email'    => array( 'enabled' => true, 'to' => array() ),
					'webpush'  => array( 'enabled' => true ),
					'pushover' => array( 'enabled' => false, 'user_key' => '', 'app_token' => '' ),
					'sms'      => array( 'enabled' => false, 'provider' => 'twilio', 'to' => '', 'account_sid' => '', 'auth_token' => '', 'from' => '' ),
				),
				'customer_sms'         => array( 'enabled' => false ),
			),
			// Page slugs the blocks link to (header menu, buttons, redirects).
			'pages'    => array(
				'movies'  => 'movies',
				'events'  => 'events',
				'menu'    => 'menu',
				'parties' => 'parties',
				'visit'   => 'visit',
				'order'   => 'order',
				'privacy' => 'privacy',
				'story'   => 'our-story',
			),
			// What the parties page offers. Keyed, so a stored change merges per offering.
			'offerings' => array(
				'birthday'          => array( 'title' => 'Birthday parties', 'title_fr' => 'Fêtes d\'anniversaire', 'text' => 'A movie, food and arcade games for the birthday crew. Call us to book a date.', 'text_fr' => 'Un film, de la bouffe et l\'arcade pour la bande de fêtés. Appelez-nous pour réserver une date.', 'action' => 'call', 'image_id' => 0, 'show' => true ),
				'playstation'       => array( 'title' => 'PlayStation parties', 'title_fr' => 'Fêtes PlayStation', 'text' => 'A one-of-a-kind gaming experience. Fun for all ages!', 'text_fr' => 'Une expérience de jeu unique. Du plaisir pour tous les âges!', 'action' => 'call', 'image_id' => 0, 'show' => true ),
				'private_screening' => array( 'title' => 'Private screenings', 'title_fr' => 'Projections privées', 'text' => 'Have the theatre to yourselves: a private show for your family, class, team or staff.', 'text_fr' => 'La salle juste pour vous : une projection privée pour votre famille, votre classe, votre équipe ou votre personnel.', 'action' => 'call', 'image_id' => 0, 'show' => true ),
				'live'              => array( 'title' => 'Live shows', 'title_fr' => 'Spectacles', 'text' => 'Comedy, music and more on our stage.', 'text_fr' => 'Humour, musique et plus encore sur notre scène.', 'action' => 'events', 'image_id' => 0, 'show' => true ),
				'arcade'            => array( 'title' => 'Arcade', 'title_fr' => 'Arcade', 'text' => 'Arcade games for all ages.', 'text_fr' => 'Des jeux d\'arcade pour tous les âges.', 'action' => 'none', 'image_id' => 0, 'show' => true ),
				'gift_cards'        => array( 'title' => 'Gift cards', 'title_fr' => 'Cartes-cadeaux', 'text' => 'Ask for one at the counter.', 'text_fr' => 'Demandez-en une au comptoir.', 'action' => 'none', 'image_id' => 0, 'show' => true ),
				'catering'          => array( 'title' => 'Catering', 'title_fr' => 'Service de traiteur', 'text' => 'Empire Eats caters small private events. Call to ask.', 'text_fr' => 'Empire Eats offre un service de traiteur pour les petits événements privés. Appelez-nous.', 'action' => 'call', 'image_id' => 0, 'show' => true ),
				'donate'            => array( 'title' => 'Support the Empire', 'title_fr' => 'Soutenez l\'Empire', 'text' => 'Help us continue to provide entertainment for northern Ontario.', 'text_fr' => 'Aidez-nous à continuer d\'offrir du divertissement au Nord de l\'Ontario.', 'action' => 'donate', 'image_id' => 0, 'show' => true ),
			),
			// The "Our story" page (empire/story). Paragraphs are separated by blank lines.
			'story'    => array(
				'intro'    => '',
				'intro_fr' => '',
				'title'    => '',
				'title_fr' => '',
				'body'     => '',
				'body_fr'  => '',
				'credit'   => '',
				'today'    => '',
				'today_fr' => '',
				'image_id' => 0,
				'gallery'  => array(),
				'scans'    => array(),
			),
			// How long customer details are kept (see Privacy::cleanup).
			'privacy'  => array( 'order_days' => 180 ),
			'booking'  => array(
				'kinds'      => array( 'birthday', 'playstation', 'private_screening', 'rental' ),
				'open_dates' => array(),
				'enabled'    => false,
			),
		);
	}

	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = self::merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		}
		return self::$cache;
	}

	/** Dot-path read, e.g. get( 'ordering.prep_minutes' ). */
	public static function get( string $path, $fallback = null ) {
		$value = self::all();
		foreach ( explode( '.', $path ) as $key ) {
			if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
				return $fallback;
			}
			$value = $value[ $key ];
		}
		return $value;
	}

	/** Dot-path write of one value. Lists are replaced, not merged. */
	public static function set( string $path, $new_value ): void {
		$all  = self::all();
		$ref  = &$all;
		$keys = explode( '.', $path );
		foreach ( $keys as $key ) {
			if ( ! isset( $ref[ $key ] ) || ! is_array( $ref[ $key ] ) ) {
				$ref[ $key ] = $ref[ $key ] ?? array();
			}
			$ref = &$ref[ $key ];
		}
		$ref = $new_value;
		unset( $ref );
		self::save( $all );
	}

	public static function save( array $all ): void {
		update_option( self::OPTION, $all, true );
		self::$cache = null;
		do_action( 'empire_settings_changed' );
	}

	public static function ensure_defaults(): void {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, self::defaults(), '', true );
		}
		self::$cache = null;
	}

	public static function flush_cache(): void {
		self::$cache = null;
	}

	/**
	 * Recursive merge: associative arrays merge key by key; lists (and scalars) from
	 * $stored win outright so removing an entry sticks.
	 */
	private static function merge( array $defaults, array $stored ): array {
		foreach ( $stored as $key => $value ) {
			if ( is_array( $value ) && isset( $defaults[ $key ] ) && is_array( $defaults[ $key ] ) && ! array_is_list( $defaults[ $key ] ) && ! array_is_list( $value ) ) {
				$defaults[ $key ] = self::merge( $defaults[ $key ], $value );
			} else {
				$defaults[ $key ] = $value;
			}
		}
		return $defaults;
	}
}
