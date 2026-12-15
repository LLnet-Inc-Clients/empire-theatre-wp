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
		'language'     => array( 'string', 'Spoken language of this print: en or fr.' ),
		'trailer_url'  => array( 'string', 'YouTube or Vimeo link to the official trailer.' ),
		'director'     => array( 'string', 'Director(s).' ),
		'cast'         => array( 'string', 'Main cast, comma separated.' ),
		'title_fr'     => array( 'string', 'French title.' ),
		'synopsis_fr'  => array( 'string', 'French synopsis.' ),
		'tmdb_id'      => array( 'integer', 'The Movie Database id.' ),
		'imdb_id'      => array( 'string', 'IMDb id (tt…).' ),
		'facebook'     => array( 'string', 'Ready-to-post Facebook text.' ),
		'poster_alt'   => array( 'string', 'Alt text for the poster.' ),
		'ticket_url'   => array( 'string', 'Reserved for online ticket sales.' ),
		'announce'     => array( 'boolean', 'List under Coming Soon before showtimes are set.' ),
	);

	public const RATINGS = array( 'G', 'PG', '14A', '18A', 'R', 'NR' );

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
