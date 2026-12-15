<?php
/**
 * Film and showtime abilities.
 *
 * @package Empire
 */

namespace Empire\Abilities;

use Empire\Audit;
use Empire\Films\Films;
use Empire\Films\FilmType;
use Empire\Films\Notify;
use Empire\Films\Showtimes;
use Empire\Uploads;

defined( 'ABSPATH' ) || exit;

final class FilmAbilities {

	private static function film_fields(): array {
		return array(
			'title'        => S::str( 'Title of the version being shown, as billed in Canada. It is shown on English and French pages alike, so it is the English title unless the print is in French or Cree (then that version\'s title).', array( 'maxLength' => 200 ) ),
			'synopsis'     => S::text( 'Synopsis, 2–4 sentences, spoiler-free, in your own words.' ),
			'tagline'      => S::str( 'One-line hook for cards.', array( 'maxLength' => 160 ) ),
			'rating'       => S::enum( 'Ontario Film Review Board rating. NR when not yet rated.', FilmType::RATINGS ),
			'advisory'     => S::str( 'Rating advisory, e.g. "Violence, coarse language".', array( 'maxLength' => 160 ) ),
			'runtime'      => S::int( 'Running time, minutes.', array( 'minimum' => 1, 'maximum' => 400 ) ),
			'genres'       => S::strings( 'Genres, e.g. ["Animation","Family"].', 6 ),
			'start_date'   => S::date( 'First day it plays here' ),
			'end_date'     => S::date( 'Last day it plays here. Leave out to use the last showtime' ),
			'release_date' => S::date( 'Canadian release date' ),
			'language'     => S::enum( 'Language this print is shown in. Default en (almost every film). Set fr or crm (Cree) only when the owner says the film is shown in that language; other needs language_note.', FilmType::LANGUAGES ),
			'language_note'    => S::str( 'Optional, shown instead of the standard language label, e.g. "In French with English subtitles" or "In Spanish with English subtitles".', array( 'maxLength' => 120 ) ),
			'language_note_fr' => S::str( 'The language note in French, e.g. "En français, sous-titres anglais".', array( 'maxLength' => 120 ) ),
			'trailer_url'  => S::str( 'Official trailer on YouTube or Vimeo (https).', array( 'format' => 'uri' ) ),
			'director'     => S::str( 'Director(s).', array( 'maxLength' => 200 ) ),
			'cast'         => S::str( 'Up to five main cast, comma separated.', array( 'maxLength' => 300 ) ),
			'title_en'     => S::str( 'English title, only when the print is not in English: shown small under the title.', array( 'maxLength' => 200 ) ),
			'synopsis_fr'  => S::text( 'French synopsis (translate yours).' ),
			'tmdb_id'      => S::int( 'The Movie Database id, if known.' ),
			'imdb_id'      => S::str( 'IMDb id, e.g. tt1234567.', array( 'pattern' => '^tt\d+$' ) ),
			'poster_url'   => S::str( 'https link to the official poster image (distributor, studio or TMDB). Leave out to get an upload link for the owner instead.', array( 'format' => 'uri' ) ),
			'poster_alt'   => S::str( 'Alt text describing the poster for blind visitors.', array( 'maxLength' => 300 ) ),
			'poster_alt_fr' => S::str( 'The same alt text in French, read on /fr/ pages.', array( 'maxLength' => 300 ) ),
			'announce'     => S::bool( 'Show under Coming Soon even before dates are known.' ),
		);
	}

	public static function defs(): array {
		return array(
			'empire/list-films'         => array(
				'label'       => 'List films',
				'description' => 'Films by state: now_playing, coming_soon, ended, unscheduled (published but no dates), drafts, or any. States come from the dates, so films move from Coming Soon to Now Playing and drop off by themselves.',
				'readonly'    => true,
				'input'       => array( 'state' => S::enum( 'Which films. Default now_playing and coming_soon together.', array( 'current', 'now_playing', 'coming_soon', 'ended', 'unscheduled', 'drafts', 'any' ) ) ),
				'run'         => array( self::class, 'list_films' ),
			),
			'empire/get-film'           => array(
				'label'       => 'Get a film',
				'description' => 'One film with its details, upcoming showtimes (with ids), schedule summary and Facebook text.',
				'readonly'    => true,
				'input'       => array( 'film' => S::ref( 'Film id or exact title.' ) ),
				'required'    => array( 'film' ),
				'run'         => array( self::class, 'get_film' ),
			),
			'empire/add-film'           => array(
				'label'       => 'Add a film',
				'description' => 'Add a film with its details and, optionally, showtimes. The owner usually sends a poster and dates in plain words: look up the details yourself, convert the times to days/times, call with dry_run true, read the summary back to the owner, and only after his yes call again with dry_run false. Saved as a draft unless publish is true. Returns the film id, its page, the Facebook post text, and an upload link when there is no poster_url.',
				'input'       => array_merge(
					self::film_fields(),
					array(
						'showtimes' => S::days(),
						'publish'   => S::bool( 'Publish now (default false: save as draft).' ),
						'dry_run'   => S::bool( 'Validate and preview only; nothing is saved. Default false.' ),
					)
				),
				'required'    => array( 'title' ),
				'run'         => array( self::class, 'add_film' ),
			),
			'empire/update-film'        => array(
				'label'       => 'Update a film',
				'description' => 'Change any details of a film. Only the fields given change. Use set-showtimes for times.',
				'idempotent'  => true,
				'input'       => array_merge( array( 'film' => S::ref( 'Film id or exact title.' ) ), self::film_fields() ),
				'required'    => array( 'film' ),
				'run'         => array( self::class, 'update_film' ),
			),
			'empire/set-showtimes'      => array(
				'label'       => 'Set showtimes',
				'description' => 'Set a film\'s showtimes. mode "replace" (default) replaces every showtime of that film on the days covered by the first to last date given; "add" only adds. Times are 24-hour theatre time. Call with dry_run true first and read the schedule back to the owner; past times are skipped.',
				'input'       => array(
					'film'    => S::ref( 'Film id or exact title.' ),
					'days'    => S::days(),
					'mode'    => S::enum( 'replace (default) or add.', array( 'replace', 'add' ) ),
					'dry_run' => S::bool( 'Preview only. Default false.' ),
				),
				'required'    => array( 'film', 'days' ),
				'run'         => array( self::class, 'set_showtimes' ),
			),
			'empire/set-showtime-status' => array(
				'label'       => 'Cancel or restore a showtime',
				'description' => 'Mark one showtime cancelled, sold_out or scheduled again. Get ids from get-film.',
				'idempotent'  => true,
				'input'       => array(
					'showtime_id' => S::int( 'Showtime id.' ),
					'status'      => S::enum( 'New status.', Showtimes::STATUSES ),
				),
				'required'    => array( 'showtime_id', 'status' ),
				'run'         => array( self::class, 'set_showtime_status' ),
			),
			'empire/publish-film'       => array(
				'label'       => 'Publish or unpublish a film',
				'description' => 'Make a draft film public (publish true) or hide it again (false). Confirm with the owner first.',
				'idempotent'  => true,
				'input'       => array(
					'film'    => S::ref( 'Film id or exact title.' ),
					'publish' => S::bool( 'true to publish, false to hide.' ),
				),
				'required'    => array( 'film', 'publish' ),
				'run'         => array( self::class, 'publish_film' ),
			),
			'empire/remove-film'        => array(
				'label'       => 'Remove a film',
				'description' => 'Move a film to the trash with its future showtimes. Films leave the listings by themselves after their last date, so use this only for mistakes or cancelled bookings, and only after the owner confirms.',
				'destructive' => true,
				'input'       => array( 'film' => S::ref( 'Film id or exact title.' ) ),
				'required'    => array( 'film' ),
				'run'         => array( self::class, 'remove_film' ),
			),
			'empire/get-upload-link'    => array(
				'label'       => 'Get a photo upload link',
				'description' => 'A one-time link (valid 48 h) the owner taps on his phone to upload a poster, menu photo or event picture. Use when he sends a picture in chat: you can see it but cannot pass the file to a tool.',
				'input'       => array(
					'kind' => S::enum( 'What the picture is for.', array( 'poster', 'menu_photo', 'event_image' ) ),
					'id'   => S::int( 'Film, menu item or event id.' ),
					'alt'  => S::str( 'Alt text describing the picture.', array( 'maxLength' => 300 ) ),
					'alt_fr' => S::str( 'The same alt text in French, read on /fr/ pages.', array( 'maxLength' => 300 ) ),
				),
				'required'    => array( 'kind', 'id' ),
				'run'         => array( self::class, 'upload_link' ),
			),
			'empire/get-facebook-post'  => array(
				'label'       => 'Get Facebook post text',
				'description' => 'Ready-to-post Facebook text for a film, rebuilt from its current details and showtimes. Give it to the owner to copy.',
				'readonly'    => true,
				'input'       => array( 'film' => S::ref( 'Film id or exact title.' ) ),
				'required'    => array( 'film' ),
				'run'         => array( self::class, 'facebook' ),
			),
		);
	}

	private static function film_id( $ref ): int {
		$id = Films::find( $ref );
		if ( ! $id ) {
			throw new \RuntimeException( 'No film matches "' . $ref . '". Use list-films to find its id.' );
		}
		return $id;
	}

	private static function brief( int $id ): array {
		$f = Films::get( $id, false );
		return array(
			'id'        => $id,
			'title'     => $f['title'],
			'status'    => $f['status'],
			'lifecycle' => $f['lifecycle'],
			'dates'     => trim( $f['start_date'] . ' to ' . $f['end_date'], ' to' ),
			'rating'    => $f['rating'],
			'poster'    => (bool) $f['poster_id'],
			'url'       => $f['url'],
		);
	}

	public static function list_films( array $in ): array {
		$state = $in['state'] ?? 'current';
		if ( 'drafts' === $state ) {
			$ids = get_posts( array( 'post_type' => FilmType::POST_TYPE, 'post_status' => 'draft', 'posts_per_page' => 100, 'fields' => 'ids' ) );
		} elseif ( 'current' === $state ) {
			$ids = array_merge( Films::list( 'now_playing' ), Films::list( 'coming_soon' ) );
		} else {
			$ids = Films::list( $state );
		}
		return array( 'films' => array_map( array( self::class, 'brief' ), $ids ) );
	}

	public static function get_film( array $in ): array {
		$film = Films::get( self::film_id( $in['film'] ) );
		$film['notify_subscribers'] = Notify::count_for_film( $film['id'] );
		return $film;
	}

	/** Validate showtimes and dates; returns [slots, warnings]. */
	private static function check_schedule( array $in ): array {
		$warnings = array();
		$slots    = array();
		if ( ! empty( $in['showtimes'] ) || ! empty( $in['days'] ) ) {
			$norm = Showtimes::normalise( $in['showtimes'] ?? $in['days'] );
			if ( $norm['errors'] ) {
				throw new \InvalidArgumentException( implode( ' ', $norm['errors'] ) );
			}
			$slots = $norm['ok'];
			$now   = \Empire\Util\Time::now()->format( 'Y-m-d H:i' );
			foreach ( array_keys( $slots ) as $k ) {
				if ( $k < $now ) {
					$warnings[] = "$k is in the past and will be skipped.";
				}
				$h = (int) substr( $k, 11, 2 );
				if ( $h < 10 ) {
					$warnings[] = "$k starts before 10 am: check it was not meant as pm.";
				}
			}
		}
		if ( ! empty( $in['start_date'] ) && ! empty( $in['end_date'] ) && $in['end_date'] < $in['start_date'] ) {
			throw new \InvalidArgumentException( 'end_date is before start_date.' );
		}
		if ( $slots && ! empty( $in['start_date'] ) && substr( array_key_first( $slots ), 0, 10 ) < $in['start_date'] ) {
			$warnings[] = 'A showtime is before start_date.';
		}
		if ( $slots && ! empty( $in['end_date'] ) && substr( array_key_last( $slots ), 0, 10 ) > $in['end_date'] ) {
			$warnings[] = 'A showtime is after end_date: the film would drop off before it.';
		}
		return array( $slots, $warnings );
	}

	/** Genres that would show in English on French pages. */
	private static function genre_warnings( array $in ): array {
		$missing = Films::genres_without_french( (array) ( $in['genres'] ?? array() ) );
		return $missing ? array( 'No French name for genre ' . implode( ', ', $missing ) . ': it shows in English on French pages. Prefer a standard genre (' . implode( ', ', array_map( 'ucfirst', array_keys( FilmType::GENRES_FR ) ) ) . ').' ) : array();
	}

	/** A print in another language must say which one. */
	private static function check_language( array $in, int $id = 0 ): void {
		$lang = $in['language'] ?? ( $id ? Films::language( $id ) : 'en' );
		$note = array_key_exists( 'language_note', $in ) ? (string) $in['language_note'] : ( $id ? (string) Films::meta( $id, 'language_note' ) : '' );
		if ( 'other' === $lang && '' === trim( $note ) ) {
			throw new \InvalidArgumentException( 'language "other" needs a language_note naming the language, e.g. "In Spanish with English subtitles".' );
		}
	}

	public static function add_film( array $in ): array {
		self::check_language( $in );
		[ $slots, $warnings ] = self::check_schedule( $in );
		if ( Films::find( $in['title'] ) ) {
			$warnings[] = 'A film with this title already exists; this adds a second one. Use update-film to change the existing one.';
		}
		if ( empty( $in['poster_url'] ) ) {
			$warnings[] = 'No poster_url: an upload link will be returned for the owner.';
		}
		$warnings = array_merge( $warnings, self::genre_warnings( $in ) );
		if ( ! empty( $in['dry_run'] ) ) {
			return array(
				'dry_run'          => true,
				'title'            => $in['title'],
				'dates'            => trim( ( $in['start_date'] ?? '' ) . ' to ' . ( $in['end_date'] ?? '' ), ' to' ),
				'schedule_summary' => Showtimes::describe( $slots ),
				'showtime_count'   => count( $slots ),
				'publish'          => ! empty( $in['publish'] ),
				'warnings'         => $warnings,
				'next'             => 'Read this back to the owner. After his yes, call again with dry_run false.',
			);
		}
		$id = Films::save( $in );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$result = array( 'film_id' => $id );
		if ( $slots ) {
			$result['showtimes'] = Showtimes::write( $id, $slots, 'replace' );
		}
		if ( ! empty( $in['poster_url'] ) ) {
			$att = Films::sideload_poster( $id, $in['poster_url'], (string) ( $in['poster_alt'] ?? '' ), (string) ( $in['poster_alt_fr'] ?? '' ) );
			if ( is_wp_error( $att ) ) {
				$warnings[] = 'Poster not saved: ' . $att->get_error_message();
			}
		}
		if ( ! has_post_thumbnail( $id ) ) {
			$result['poster_upload_link'] = Uploads::create_link( 'poster', $id, (string) ( $in['poster_alt'] ?? '' ), (string) ( $in['poster_alt_fr'] ?? '' ) );
		}
		if ( ! empty( $in['publish'] ) ) {
			Films::set_status( $id, 'publish' );
		}
		update_post_meta( $id, '_empire_facebook', Films::facebook_text( $id ) );
		Audit::log( 'add_film', 'film', $id, 'Added film ' . $in['title'], array( 'showtimes' => count( $slots ) ) );
		$film = Films::get( $id );
		return array_merge(
			$result,
			array(
				'status'           => $film['status'],
				'lifecycle'        => $film['lifecycle'],
				'url'              => $film['url'],
				'schedule_summary' => $film['schedule_summary'],
				'facebook_text'    => $film['facebook'],
				'warnings'         => $warnings,
			)
		);
	}

	public static function update_film( array $in ): array {
		$id = self::film_id( $in['film'] );
		unset( $in['film'] );
		self::check_language( $in, $id );
		[ , $warnings ] = self::check_schedule( $in );
		$warnings       = array_merge( $warnings, self::genre_warnings( $in ) );
		$r = Films::save( $in, $id );
		if ( is_wp_error( $r ) ) {
			throw new \RuntimeException( $r->get_error_message() );
		}
		if ( ! empty( $in['poster_url'] ) ) {
			$att = Films::sideload_poster( $id, $in['poster_url'], (string) ( $in['poster_alt'] ?? '' ), (string) ( $in['poster_alt_fr'] ?? '' ) );
			if ( is_wp_error( $att ) ) {
				$warnings[] = 'Poster not saved: ' . $att->get_error_message();
			}
		}
		Audit::log( 'update_film', 'film', $id, 'Updated ' . implode( ', ', array_keys( $in ) ) );
		return array( 'film' => self::brief( $id ), 'warnings' => $warnings );
	}

	public static function set_showtimes( array $in ): array {
		$id                   = self::film_id( $in['film'] );
		[ $slots, $warnings ] = self::check_schedule( $in );
		$mode                 = $in['mode'] ?? 'replace';
		if ( ! empty( $in['dry_run'] ) ) {
			return array(
				'dry_run'          => true,
				'film'             => get_the_title( $id ),
				'mode'             => $mode,
				'schedule_summary' => Showtimes::describe( $slots ),
				'current_schedule' => Showtimes::describe( Showtimes::for_film( $id ) ),
				'warnings'         => $warnings,
				'next'             => 'Read the new schedule back to the owner; after his yes call again with dry_run false.',
			);
		}
		$r = Showtimes::write( $id, $slots, $mode );
		update_post_meta( $id, '_empire_facebook', Films::facebook_text( $id ) );
		Audit::log( 'set_showtimes', 'film', $id, sprintf( '%s: +%d −%d', $mode, $r['added'], $r['removed'] ), $r );
		return array(
			'result'           => $r,
			'schedule_summary' => Showtimes::describe( Showtimes::for_film( $id ) ),
			'lifecycle'        => Films::lifecycle( $id ),
			'warnings'         => $warnings,
		);
	}

	public static function set_showtime_status( array $in ): array {
		$row = Showtimes::get( (int) $in['showtime_id'] );
		if ( ! $row ) {
			throw new \RuntimeException( 'No showtime with that id.' );
		}
		Showtimes::set_status( $row['id'], $in['status'] );
		Audit::log( 'showtime_' . $in['status'], 'film', $row['film_id'], $row['starts_at'] . ' → ' . $in['status'] );
		return array( 'showtime' => Showtimes::get( $row['id'] ), 'film' => get_the_title( $row['film_id'] ) );
	}

	public static function publish_film( array $in ): array {
		$id = self::film_id( $in['film'] );
		Films::set_status( $id, $in['publish'] ? 'publish' : 'draft' );
		Audit::log( $in['publish'] ? 'publish_film' : 'unpublish_film', 'film', $id, get_the_title( $id ) );
		$out = self::brief( $id );
		if ( $in['publish'] && ! has_post_thumbnail( $id ) ) {
			$out['warning']            = 'Published without a poster.';
			$out['poster_upload_link'] = Uploads::create_link( 'poster', $id );
		}
		return $out;
	}

	public static function remove_film( array $in ): array {
		$id    = self::film_id( $in['film'] );
		$title = get_the_title( $id );
		foreach ( Showtimes::for_film( $id ) as $row ) {
			Showtimes::set_status( $row['id'], 'cancelled' );
		}
		wp_trash_post( $id );
		Audit::log( 'remove_film', 'film', $id, 'Trashed ' . $title );
		return array( 'removed' => $title, 'note' => 'In the trash; a developer can restore it.' );
	}

	public static function upload_link( array $in ): array {
		$kind = $in['kind'];
		$type = array( 'poster' => FilmType::POST_TYPE, 'menu_photo' => \Empire\Menu\MenuType::POST_TYPE, 'event_image' => \Empire\Events::POST_TYPE )[ $kind ];
		if ( get_post_type( (int) $in['id'] ) !== $type ) {
			throw new \RuntimeException( 'That id is not a ' . str_replace( '_', ' ', $kind ) . ' target.' );
		}
		return array(
			'link'       => Uploads::create_link( $kind, (int) $in['id'], (string) ( $in['alt'] ?? '' ), (string) ( $in['alt_fr'] ?? '' ) ),
			'expires'    => '48 hours, single use',
			'for'        => get_the_title( (int) $in['id'] ),
			'tell_owner' => 'Tap the link on your phone, choose the picture, press Upload.',
		);
	}

	public static function facebook( array $in ): array {
		$id = self::film_id( $in['film'] );
		$t  = Films::facebook_text( $id );
		update_post_meta( $id, '_empire_facebook', $t );
		return array( 'text' => $t );
	}
}
