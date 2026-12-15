<?php
/**
 * Menu version: a number and a date that change whenever anything printed
 * on the menu changes, so a printed or downloaded copy can be told apart
 * from a newer one ("Menu updated 15 December 2026 · Version 3").
 *
 * The version follows a fingerprint of what the printed menu shows. Things
 * that change day to day (sold out, daily specials, today's flavours) are
 * left out: they live on the website only and never bump the version.
 *
 * @package Empire
 */

namespace Empire\Menu;

use Empire\Settings;
use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class MenuVersion {

	public const OPTION = 'empire_menu_version';

	/** Version check after any change to menu items, sections or the business info printed on the menu. */
	public static function register(): void {
		$queue = static function (): void {
			self::$pending = true;
		};
		add_action( 'save_post_' . MenuType::POST_TYPE, $queue );
		add_action( 'deleted_post', $queue );
		add_action( 'trashed_post', $queue );
		add_action( 'set_object_terms', $queue );
		add_action( 'edited_' . MenuType::SECTION, $queue );
		$meta = static function ( $mid, $object_id ) use ( $queue ): void {
			if ( MenuType::POST_TYPE === get_post_type( (int) $object_id ) ) {
				$queue();
			}
		};
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, $meta, 10, 2 );
		}
		add_action( 'update_option_empire_settings', $queue );
		add_action( 'shutdown', static function (): void {
			if ( self::$pending ) {
				self::sync();
			}
		} );
	}

	private static bool $pending = false;

	/** Everything the printed menu shows, in a stable shape. */
	public static function printed_data(): array {
		$sections = array();
		foreach ( Menu::sections() as $s ) {
			$items = array();
			foreach ( $s['items'] as $i ) {
				$photo   = (int) $i['photo_id'];
				$items[] = array(
					$i['id'], $i['name'], $i['name_fr'], $i['description'], $i['description_fr'],
					$i['price_cents'], $i['price_confirmed'], $i['tax_class'], $i['sizes'], $i['options'], $i['labels'],
					$photo, $photo ? (string) get_post_field( 'post_modified_gmt', $photo ) : '',
				);
			}
			$sections[] = array( $s['slug'], $s['name'], $s['name_fr'], $s['note'], $s['note_fr'], $items );
		}
		return array(
			'sections' => $sections,
			'business' => array(
				Settings::get( 'business.name' ),
				Settings::get( 'business.tagline' ),
				Settings::get( 'business.phone' ),
				Settings::get( 'business.address' ),
			),
			'hours'    => Settings::get( 'hours.confirmed' ) ? array( Settings::get( 'hours.weekly.kitchen' ), Settings::get( 'hours.weekly.icecream' ) ) : null,
			'tax'      => (bool) Settings::get( 'tax.small_food_rule' ),
		);
	}

	public static function fingerprint(): string {
		return sha1( (string) wp_json_encode( self::printed_data() ) );
	}

	/** { n, hash, updated (Y-m-d H:i, theatre time), history: [ { n, updated } ] } */
	public static function current(): array {
		$v = get_option( self::OPTION );
		if ( ! is_array( $v ) || empty( $v['n'] ) ) {
			return self::sync();
		}
		return $v;
	}

	/**
	 * Compare the menu with the last version and start a new version when it
	 * changed. Safe to call often: it only writes when something changed.
	 */
	public static function sync(): array {
		self::$pending = false;
		$hash = self::fingerprint();
		$v    = get_option( self::OPTION );
		if ( is_array( $v ) && ! empty( $v['n'] ) && $v['hash'] === $hash ) {
			return $v;
		}
		$history = is_array( $v ) && isset( $v['history'] ) ? (array) $v['history'] : array();
		$now     = Time::now()->format( 'Y-m-d H:i' );
		if ( is_array( $v ) && ! empty( $v['n'] ) && empty( $v['served'] ) ) {
			// Nobody has downloaded the current version yet, so no copy of it
			// is out there: keep its number and just restamp it. A run of
			// edits then makes one new version, not one per edit.
			$n = (int) $v['n'];
			array_shift( $history );
		} else {
			$n = is_array( $v ) && ! empty( $v['n'] ) ? (int) $v['n'] + 1 : 1;
		}
		array_unshift( $history, array( 'n' => $n, 'updated' => $now ) );
		$v = array(
			'n'       => $n,
			'hash'    => $hash,
			'updated' => $now,
			'served'  => false,
			'history' => array_slice( $history, 0, 20 ),
		);
		update_option( self::OPTION, $v, false );
		// Build the new PDFs in the background so the first download is quick.
		if ( ! wp_next_scheduled( MenuPdf::BUILD_HOOK ) ) {
			wp_schedule_single_event( time() + 10, MenuPdf::BUILD_HOOK );
		}
		return $v;
	}

	/**
	 * Note that the current version has been handed out (downloaded or
	 * printed), so the next change gets a new number.
	 */
	public static function mark_served(): void {
		$v = get_option( self::OPTION );
		if ( is_array( $v ) && ! empty( $v['n'] ) && empty( $v['served'] ) ) {
			$v['served'] = true;
			update_option( self::OPTION, $v, false );
		}
	}

	/** "15 December 2026" / "15 décembre 2026" */
	public static function date_label( string $lang, ?array $v = null ): string {
		$v  = $v ?? self::current();
		$dt = Time::parse( (string) $v['updated'] );
		if ( ! $dt ) {
			return (string) $v['updated'];
		}
		return $dt->format( 'j' ) . ' ' . \Empire\Blocks\View::month_name( (int) $dt->format( 'n' ), $lang ) . ' ' . $dt->format( 'Y' );
	}
}
