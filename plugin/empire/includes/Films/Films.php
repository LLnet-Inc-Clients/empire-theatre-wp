<?php
/**
 * Film service: create, update, read, lifecycle by date.
 *
 * @package Empire
 */

namespace Empire\Films;

use Empire\Audit;
use Empire\ImageAlt;
use Empire\Settings;
use Empire\Util\Money;
use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class Films {

	/** A film with dates but no end date and no showtimes is treated as a one-week run. */
	public const DEFAULT_RUN_DAYS = 7;

	public static function meta( int $id, string $key ) {
		return get_post_meta( $id, '_empire_' . $key, true );
	}

	/**
	 * Lifecycle by date: coming_soon, now_playing, ended or unscheduled.
	 */
	public static function lifecycle( int $id, ?string $today = null ): string {
		$today = $today ?? Time::today();
		$span  = Showtimes::span( $id );
		$start = (string) self::meta( $id, 'start_date' ) ?: $span['first'];
		$end   = (string) self::meta( $id, 'end_date' ) ?: $span['last'];

		if ( ! $start ) {
			return self::meta( $id, 'announce' ) ? 'coming_soon' : 'unscheduled';
		}
		if ( ! $end ) {
			$end = gmdate( 'Y-m-d', strtotime( $start . ' +' . ( self::DEFAULT_RUN_DAYS - 1 ) . ' days' ) );
		}
		if ( $today < $start ) {
			return 'coming_soon';
		}
		if ( $today > $end ) {
			return 'ended';
		}
		return 'now_playing';
	}

	/** Published films in one lifecycle state, soonest first. */
	public static function list( string $state, int $limit = 50 ): array {
		$ids = get_posts(
			array(
				'post_type'      => FilmType::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			if ( 'any' === $state || self::lifecycle( $id ) === $state ) {
				$out[] = $id;
			}
		}
		usort(
			$out,
			static function ( $a, $b ) {
				$sa = (string) self::meta( $a, 'start_date' ) ?: ( Showtimes::span( $a )['first'] ?? '9999' );
				$sb = (string) self::meta( $b, 'start_date' ) ?: ( Showtimes::span( $b )['first'] ?? '9999' );
				return strcmp( (string) $sa, (string) $sb );
			}
		);
		return array_slice( $out, 0, $limit );
	}

	/**
	 * Display title: the title of the version being shown, the same on every
	 * page language (see FilmType::LANGUAGES). $lang is kept for callers.
	 */
	public static function title( int $id, string $lang = 'en' ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		return html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' ); // Plain text: mail, ICS and JSON escape it themselves.
	}

	/** Standard labels by print language: [English, French]. */
	private const LANGUAGE_LABELS = array(
		'en'  => array( 'In English', 'En anglais' ),
		'fr'  => array( 'In French', 'En français' ),
		'crm' => array( 'In Cree', 'En cri' ),
	);

	/** A genre's name in a language: French from the term's meta, then FilmType::GENRES_FR, else English. */
	public static function genre_name( string $genre, string $lang = 'en' ): string {
		if ( 'fr' !== $lang ) {
			return $genre;
		}
		$term = get_term_by( 'name', $genre, FilmType::GENRE );
		$fr   = $term ? (string) get_term_meta( $term->term_id, '_empire_name_fr', true ) : '';
		return $fr ?: ( FilmType::GENRES_FR[ mb_strtolower( trim( $genre ) ) ] ?? $genre );
	}

	/** Genres with no French name, for a warning when a film is saved. */
	public static function genres_without_french( array $genres ): array {
		return array_values( array_filter( $genres, static fn( $g ) => self::genre_name( (string) $g, 'fr' ) === $g && ! isset( FilmType::GENRES_FR[ mb_strtolower( trim( (string) $g ) ) ] ) ) );
	}

	/** Language of a print: en unless set. */
	public static function language( int $id ): string {
		$l = (string) self::meta( $id, 'language' );
		return in_array( $l, FilmType::LANGUAGES, true ) ? $l : 'en';
	}

	/**
	 * The language label to show on a page in $page_lang (en or fr), or '' when
	 * none is needed. Shown when there is a note (subtitles, another language)
	 * or when the print is not in the page's language: an English film says
	 * "En anglais" on French pages and nothing on English ones.
	 *
	 * @param array $f language, language_note, language_note_fr.
	 */
	public static function language_label( array $f, string $page_lang ): string {
		$fr   = 'fr' === $page_lang;
		$lang = in_array( $f['language'] ?? '', FilmType::LANGUAGES, true ) ? $f['language'] : 'en';
		$note = trim( (string) ( $fr ? ( $f['language_note_fr'] ?? '' ) : ( $f['language_note'] ?? '' ) ) );
		if ( $note ) {
			return $note;
		}
		$std = self::LANGUAGE_LABELS[ $lang ][ $fr ? 1 : 0 ] ?? '';
		if ( $std && $lang !== ( $fr ? 'fr' : 'en' ) ) {
			return $std;
		}
		return $fr ? trim( (string) ( $f['language_note'] ?? '' ) ) : ''; // No French note: the English one beats nothing.
	}

	/** The language fields of a film, for language_label(). */
	public static function language_info( int $id ): array {
		return array(
			'language'         => self::language( $id ),
			'language_note'    => (string) self::meta( $id, 'language_note' ),
			'language_note_fr' => (string) self::meta( $id, 'language_note_fr' ),
		);
	}

	public static function synopsis( int $id, string $lang = 'en' ): string {
		if ( 'fr' === $lang ) {
			$fr = (string) self::meta( $id, 'synopsis_fr' );
			if ( $fr ) {
				return $fr;
			}
		}
		return wp_strip_all_tags( (string) get_post_field( 'post_content', $id ) );
	}

	/** Full read model for abilities and blocks. */
	public static function get( int $id, bool $with_showtimes = true ): ?array {
		$post = get_post( $id );
		if ( ! $post || FilmType::POST_TYPE !== $post->post_type ) {
			return null;
		}
		$poster = get_post_thumbnail_id( $id );
		$out    = array(
			'id'          => $id,
			'title'       => html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' ),
			'status'      => $post->post_status,
			'lifecycle'   => self::lifecycle( $id ),
			'url'         => get_permalink( $id ),
			'synopsis'    => self::synopsis( $id ),
			'synopsis_fr' => (string) self::meta( $id, 'synopsis_fr' ),
			'tagline'     => $post->post_excerpt,
			'genres'      => wp_get_post_terms( $id, FilmType::GENRE, array( 'fields' => 'names' ) ),
			'poster'      => $poster ? wp_get_attachment_image_url( $poster, 'large' ) : null,
			'poster_id'   => $poster ?: null,
		);
		foreach ( array_keys( FilmType::FIELDS ) as $key ) {
			if ( 'synopsis_fr' === $key ) {
				continue;
			}
			$val          = self::meta( $id, $key );
			$out[ $key ]  = 'runtime' === $key || 'tmdb_id' === $key ? ( $val ? (int) $val : null ) : ( 'announce' === $key ? (bool) $val : (string) $val );
		}
		$out['language'] = self::language( $id );
		if ( is_wp_error( $out['genres'] ) ) {
			$out['genres'] = array();
		}
		if ( $with_showtimes ) {
			$out['showtimes']        = Showtimes::for_film( $id );
			$out['schedule_summary'] = Showtimes::describe( $out['showtimes'] );
		}
		return $out;
	}

	/** Find a film by id or (case-insensitive) title. */
	public static function find( $id_or_title ): ?int {
		if ( is_numeric( $id_or_title ) ) {
			$post = get_post( (int) $id_or_title );
			return $post && FilmType::POST_TYPE === $post->post_type ? $post->ID : null;
		}
		$title = trim( (string) $id_or_title );
		if ( '' === $title ) {
			return null;
		}
		$q = get_posts(
			array(
				'post_type'      => FilmType::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'future', 'pending' ),
				'title'          => $title,
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		return $q ? (int) $q[0] : null;
	}

	/**
	 * Create or update a film from validated ability input.
	 *
	 * @return int|\WP_Error Film id.
	 */
	public static function save( array $in, int $id = 0 ) {
		$post = array( 'post_type' => FilmType::POST_TYPE );
		if ( $id ) {
			$post['ID'] = $id;
		}
		if ( isset( $in['title'] ) ) {
			$post['post_title'] = sanitize_text_field( $in['title'] );
		}
		if ( isset( $in['synopsis'] ) ) {
			$post['post_content'] = wp_kses_post( wpautop( $in['synopsis'] ) );
		}
		if ( isset( $in['tagline'] ) ) {
			$post['post_excerpt'] = sanitize_text_field( $in['tagline'] );
		}
		if ( ! $id ) {
			$post['post_status'] = 'draft';
		}
		$id = $id ? wp_update_post( $post, true ) : wp_insert_post( $post, true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		foreach ( FilmType::FIELDS as $key => [ $type ] ) {
			if ( ! array_key_exists( $key, $in ) || in_array( $key, array( 'facebook' ), true ) ) {
				continue;
			}
			$value = $in[ $key ];
			if ( 'integer' === $type ) {
				$value = null === $value ? '' : (int) $value;
			} elseif ( 'boolean' === $type ) {
				$value = (bool) $value;
			} elseif ( in_array( $key, array( 'trailer_url', 'ticket_url' ), true ) ) {
				$value = esc_url_raw( (string) $value );
			} elseif ( 'synopsis_fr' === $key ) {
				$value = sanitize_textarea_field( (string) $value );
			} else {
				$value = sanitize_text_field( (string) $value );
			}
			update_post_meta( $id, '_empire_' . $key, $value );
		}
		if ( isset( $in['genres'] ) ) {
			wp_set_post_terms( $id, array_map( 'sanitize_text_field', (array) $in['genres'] ), FilmType::GENRE );
		}
		// Keep the poster image's own alt text in step: /fr/ pages read the French one from it.
		$poster = (int) get_post_thumbnail_id( $id );
		if ( $poster && ( isset( $in['poster_alt'] ) || isset( $in['poster_alt_fr'] ) ) ) {
			ImageAlt::set( $poster, isset( $in['poster_alt'] ) ? (string) $in['poster_alt'] : null, isset( $in['poster_alt_fr'] ) ? (string) $in['poster_alt_fr'] : null );
		}
		update_post_meta( $id, '_empire_facebook', self::facebook_text( $id ) );
		return $id;
	}

	public static function set_status( int $id, string $status ): bool {
		$r = wp_update_post( array( 'ID' => $id, 'post_status' => $status ), true );
		if ( ! is_wp_error( $r ) ) {
			update_post_meta( $id, '_empire_facebook', self::facebook_text( $id ) );
		}
		return ! is_wp_error( $r );
	}

	/**
	 * Download a poster from a public https URL and make it the featured image.
	 *
	 * @return int|\WP_Error Attachment id.
	 */
	public static function sideload_poster( int $id, string $url, string $alt = '', string $alt_fr = '' ) {
		if ( ! wp_http_validate_url( $url ) || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return new \WP_Error( 'empire_bad_url', 'The poster must be a public https link to an image.' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( $url, 20 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}
		$type = wp_get_image_mime( $tmp );
		$ext  = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif' )[ $type ] ?? null;
		if ( ! $ext ) {
			wp_delete_file( $tmp );
			return new \WP_Error( 'empire_not_image', 'That link is not a JPEG, PNG, WebP or GIF image.' );
		}
		$file = array(
			'name'     => sanitize_file_name( get_post_field( 'post_name', $id ) ?: 'poster' ) . '-poster.' . $ext,
			'tmp_name' => $tmp,
		);
		$att  = media_handle_sideload( $file, $id, self::title( $id ) . ' poster' );
		if ( is_wp_error( $att ) ) {
			wp_delete_file( $tmp );
			return $att;
		}
		self::attach_poster( $id, (int) $att, $alt, $alt_fr );
		return (int) $att;
	}

	/**
	 * Make an image the film's poster, with its alt text. A new poster gets
	 * new alt text: with none given, "Poster for …" and "Affiche de …".
	 */
	public static function attach_poster( int $id, int $attachment_id, string $alt = '', string $alt_fr = '' ): void {
		set_post_thumbnail( $id, $attachment_id );
		if ( '' === trim( $alt ) ) {
			$alt    = sprintf( 'Poster for %s', self::title( $id ) );
			$alt_fr = $alt_fr ?: sprintf( 'Affiche de %s', self::title( $id ) );
		}
		ImageAlt::set( $attachment_id, $alt, $alt_fr );
		update_post_meta( $id, '_empire_poster_alt', sanitize_text_field( $alt ) );
		update_post_meta( $id, '_empire_poster_alt_fr', sanitize_text_field( $alt_fr ) );
		Audit::log( 'set_poster', 'film', $id, 'Poster set (attachment ' . $attachment_id . ')' );
	}

	/** Ready-to-post Facebook text, English then French. */
	public static function facebook_text( int $id ): string {
		$title   = self::title( $id );
		$rating  = (string) self::meta( $id, 'rating' );
		$runtime = (int) self::meta( $id, 'runtime' );
		$state   = self::lifecycle( $id );
		$rows    = Showtimes::for_film( $id, false, false );
		$langs   = self::language_info( $id );
		$facts   = array_filter( array( $rating, $runtime ? $runtime . ' min' : '', self::language_label( $langs, 'en' ) ) );
		$lang_fr = self::language_label( $langs, 'fr' );
		$head    = 'coming_soon' === $state ? 'Coming soon to the Empire' : 'Now playing at the Empire';
		$head_fr = 'coming_soon' === $state ? 'Bientôt à l’Empire' : 'À l’affiche à l’Empire';

		$lines   = array();
		$lines[] = '🎬 ' . $head . ': ' . $title . ( $facts ? ' (' . implode( ', ', $facts ) . ')' : '' );
		$blurb   = wp_trim_words( self::synopsis( $id ), 40, '…' );
		if ( $blurb ) {
			$lines[] = '';
			$lines[] = $blurb;
		}
		if ( $rows ) {
			$lines[] = '';
			$lines[] = 'Showtimes:';
			$lines[] = Showtimes::describe( $rows );
		}
		$groups  = \Empire\SiteInfo::ticket_groups();
		$general = $groups['general']['total_cents'] ?? null;
		$child   = $groups['child']['total_cents'] ?? null;
		if ( $general ) {
			$lines[] = '';
			$lines[] = sprintf( 'Tickets %s, kids and seniors %s, tax included. Grab dinner from our kitchen before the show!', \Empire\Blocks\View::money_short( $general ), \Empire\Blocks\View::money_short( (int) $child ) );
		}
		$lines[] = '';
		$lines[] = $head_fr . ' : ' . self::title( $id, 'fr' ) . ( $lang_fr ? ' (' . mb_strtolower( $lang_fr ) . ')' : '' );
		$lines[] = '';
		$lines[] = get_permalink( $id );
		$lines[] = '#Cochrane #EmpireTheatre';
		return implode( "\n", $lines );
	}

}
