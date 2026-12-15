<?php
/**
 * The film post type, its genre taxonomy and its fields.
 *
 * @package Empire
 */

namespace Empire\Films;

defined( 'ABSPATH' ) || exit;

final class FilmType {

	public const POST_TYPE = 'empire_film';
	public const GENRE     = 'empire_genre';

	/** Meta key => [type, description]. Every key is stored with the "_empire_" prefix. */
	public const FIELDS = array(
		'rating'       => array( 'string', 'Ontario rating: G, PG, 14A, 18A, R or NR (not rated).' ),
		'advisory'     => array( 'string', 'Rating advisory, e.g. "Violence, coarse language".' ),
		'runtime'      => array( 'integer', 'Running time in minutes.' ),
		'start_date'   => array( 'string', 'First day it plays here (Y-m-d).' ),
		'end_date'     => array( 'string', 'Last day it plays here (Y-m-d). Empty: the day of its last showtime.' ),
		'release_date' => array( 'string', 'General release date (Y-m-d).' ),
		'language'     => array( 'string', 'Language this print is shown in: en (default), fr, crm (Cree) or other.' ),
		'language_note'    => array( 'string', 'Optional language note, e.g. "In Spanish with English subtitles". Replaces the standard label.' ),
		'language_note_fr' => array( 'string', 'The language note in French.' ),
		'trailer_url'  => array( 'string', 'YouTube or Vimeo link to the official trailer.' ),
		'director'     => array( 'string', 'Director(s).' ),
		'cast'         => array( 'string', 'Main cast, comma separated.' ),
		'title_en'     => array( 'string', 'English title, only for a print shown in another language.' ),
		'synopsis_fr'  => array( 'string', 'French synopsis.' ),
		'tmdb_id'      => array( 'integer', 'The Movie Database id.' ),
		'imdb_id'      => array( 'string', 'IMDb id (tt…).' ),
		'facebook'     => array( 'string', 'Ready-to-post Facebook text.' ),
		'poster_alt'   => array( 'string', 'Alt text for the poster.' ),
		'poster_alt_fr' => array( 'string', 'French alt text for the poster (also stored on the poster image).' ),
		'ticket_url'   => array( 'string', 'Reserved for online ticket sales.' ),
		'announce'     => array( 'boolean', 'List under Coming Soon before showtimes are set.' ),
	);

	public const RATINGS = array( 'G', 'PG', '14A', '18A', 'R', 'NR' );

	/**
	 * Languages a print can be shown in. A film's title is always the title of
	 * the version being shown, on every page language: an English print keeps
	 * its English title on /fr/ too, so nobody mistakes it for the French
	 * version. "other" needs a language note.
	 */
	public const LANGUAGES = array( 'en', 'fr', 'crm', 'other' );

	/**
	 * French (Canada) names for common genres, keyed by lower-case English
	 * name. A genre term's `_empire_name_fr` meta overrides these; a genre in
	 * neither shows in English.
	 */
	public const GENRES_FR = array(
		'action'          => 'Action',
		'adventure'       => 'Aventure',
		'animation'       => 'Animation',
		'biography'       => 'Biographie',
		'comedy'          => 'Comédie',
		'crime'           => 'Policier',
		'documentary'     => 'Documentaire',
		'drama'           => 'Drame',
		'family'          => 'Famille',
		'fantasy'         => 'Fantastique',
		'history'         => 'Historique',
		'horror'          => 'Horreur',
		'music'           => 'Musique',
		'musical'         => 'Comédie musicale',
		'mystery'         => 'Mystère',
		'romance'         => 'Romance',
		'science fiction' => 'Science-fiction',
		'sci-fi'          => 'Science-fiction',
		'sport'           => 'Sport',
		'sports'          => 'Sport',
		'thriller'        => 'Suspense',
		'war'             => 'Guerre',
		'western'         => 'Western',
		'superhero'       => 'Superhéros',
	);

	public static function register(): void {
		add_action( 'init', array( self::class, 'init' ) );
	}

	public static function init(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Films', 'empire' ),
					'singular_name' => __( 'Film', 'empire' ),
					'add_new_item'  => __( 'Add film', 'empire' ),
					'edit_item'     => __( 'Edit film', 'empire' ),
				),
				'public'          => true,
				'show_in_rest'    => true,
				'menu_icon'       => 'dashicons-format-video',
				'menu_position'   => 21,
				'has_archive'     => false,
				'rewrite'         => array( 'slug' => 'films', 'with_front' => false ),
				'supports'        => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'custom-fields' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
				'template'        => array( array( 'empire/film-details' ) ),
			)
		);

		register_taxonomy(
			self::GENRE,
			self::POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Genres', 'empire' ),
					'singular_name' => __( 'Genre', 'empire' ),
				),
				'public'            => false,
				'show_ui'           => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'hierarchical'      => false,
			)
		);

		register_term_meta( self::GENRE, '_empire_name_fr', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true ) );

		foreach ( self::FIELDS as $key => [ $type, $desc ] ) {
			register_post_meta(
				self::POST_TYPE,
				'_empire_' . $key,
				array(
					'type'          => $type,
					'description'   => $desc,
					'single'        => true,
					'show_in_rest'  => true,
					'auth_callback' => static fn() => current_user_can( 'empire_manage' ),
				)
			);
		}
	}
}
