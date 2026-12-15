<?php
/**
 * Menu service: read the menu, change prices, sold-out, daily specials.
 *
 * @package Empire
 */

namespace Empire\Menu;

use Empire\Settings;
use Empire\Util\Money;
use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class Menu {

	public const SPECIAL_KINDS = array( 'soup', 'dessert', 'special' );

	/** Today's flavours stop showing this many days after their last update. */
	public const FLAVOURS_DAYS = 14;

	/** The flavours list, or [] when none was set in the last FLAVOURS_DAYS days. Each: { name, name_fr }. */
	public static function flavours(): array {
		$f = (array) Settings::get( 'flavours', array() );
		if ( empty( $f['items'] ) || empty( $f['updated'] ) ) {
			return array();
		}
		$at = Time::parse( (string) $f['updated'] );
		return $at && $at > Time::now()->modify( '-' . self::FLAVOURS_DAYS . ' days' ) ? (array) $f['items'] : array();
	}

	public static function flavours_updated(): string {
		return (string) ( ( (array) Settings::get( 'flavours', array() ) )['updated'] ?? '' );
	}

	public static function set_flavours( array $list ): array {
		$items = array();
		foreach ( $list as $f ) {
			$name = sanitize_text_field( is_array( $f ) ? (string) ( $f['name'] ?? '' ) : (string) $f );
			if ( '' !== $name ) {
				$items[] = array( 'name' => $name, 'name_fr' => sanitize_text_field( is_array( $f ) ? (string) ( $f['name_fr'] ?? '' ) : '' ) );
			}
		}
		Settings::set( 'flavours', array( 'items' => $items, 'updated' => $items ? Time::now()->format( 'Y-m-d H:i' ) : '' ) );
		return $items;
	}

	public static function meta( int $id, string $key ) {
		return get_post_meta( $id, '_empire_' . $key, true );
	}

	public static function json_meta( int $id, string $key ): array {
		$raw  = (string) self::meta( $id, $key );
		$data = $raw ? json_decode( $raw, true ) : array();
		return is_array( $data ) ? $data : array();
	}

	public static function is_sold_out( int $id ): bool {
		if ( ! self::meta( $id, 'sold_out' ) ) {
			return false;
		}
		$until = (string) self::meta( $id, 'sold_out_until' );
		if ( $until ) {
			$dt = Time::parse( $until );
			if ( $dt && $dt <= Time::now() ) {
				update_post_meta( $id, '_empire_sold_out', false );
				update_post_meta( $id, '_empire_sold_out_until', '' );
				return false;
			}
		}
		return true;
	}

	/** Sections in order, each with its published items. */
	public static function sections( string $only = '', bool $include_hidden = false ): array {
		$terms = get_terms(
			array(
				'taxonomy'   => MenuType::SECTION,
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		usort( $terms, static fn( $a, $b ) => (int) get_term_meta( $a->term_id, '_empire_order', true ) <=> (int) get_term_meta( $b->term_id, '_empire_order', true ) );
		$out = array();
		foreach ( $terms as $term ) {
			if ( $only && $only !== $term->slug ) {
				continue;
			}
			$ids = get_posts(
				array(
					'post_type'      => MenuType::POST_TYPE,
					'post_status'    => $include_hidden ? array( 'publish', 'draft', 'private' ) : 'publish',
					'posts_per_page' => 300,
					'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
					'fields'         => 'ids',
					'tax_query'      => array( array( 'taxonomy' => MenuType::SECTION, 'terms' => $term->term_id, 'include_children' => false ) ), // phpcs:ignore
				)
			);
			$out[] = array(
				'slug'    => $term->slug,
				'name'    => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
				'name_fr' => (string) get_term_meta( $term->term_id, '_empire_name_fr', true ),
				'note'    => (string) get_term_meta( $term->term_id, '_empire_note', true ),
				'note_fr' => (string) get_term_meta( $term->term_id, '_empire_note_fr', true ),
				'items'   => array_map( array( self::class, 'get' ), $ids ),
			);
		}
		return $out;
	}

	public static function get( int $id ): ?array {
		$post = get_post( $id );
		if ( ! $post || MenuType::POST_TYPE !== $post->post_type ) {
			return null;
		}
		$price = self::meta( $id, 'price_cents' );
		$price = '' === $price || null === $price ? null : (int) $price;
		$photo = get_post_thumbnail_id( $id );
		$tax   = (string) self::meta( $id, 'tax_class' ) ?: 'food';
		$sizes = array();
		foreach ( self::json_meta( $id, 'sizes' ) as $size ) {
			$c       = isset( $size['price_cents'] ) ? (int) $size['price_cents'] : null;
			$sizes[] = array(
				'label'          => (string) ( $size['label'] ?? '' ),
				'label_fr'       => (string) ( $size['label_fr'] ?? '' ),
				'price_cents'    => $c,
				'with_tax_cents' => null === $c ? null : Money::item_with_tax( $c, $tax ),
			);
		}
		$sections = wp_get_post_terms( $id, MenuType::SECTION, array( 'fields' => 'slugs' ) );
		$labels   = wp_get_post_terms( $id, MenuType::LABEL, array( 'fields' => 'slugs' ) );
		return array(
			'id'              => $id,
			'name'            => html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' ),
			'name_fr'         => (string) self::meta( $id, 'name_fr' ),
			'description'     => $post->post_excerpt,
			'description_fr'  => (string) self::meta( $id, 'description_fr' ),
			'status'          => $post->post_status,
			'section'         => is_wp_error( $sections ) ? '' : (string) ( $sections[0] ?? '' ),
			'labels'          => is_wp_error( $labels ) ? array() : $labels,
			'price_cents'     => $price,
			'with_tax_cents'  => null === $price ? null : Money::item_with_tax( $price, $tax ),
			'price_confirmed' => (bool) self::meta( $id, 'price_confirmed' ),
			'sizes'           => $sizes,
			'options'         => self::json_meta( $id, 'options' ),
			'sold_out'        => self::is_sold_out( $id ),
			'sold_out_until'  => (string) self::meta( $id, 'sold_out_until' ),
			'orderable'       => '' === self::meta( $id, 'orderable' ) ? true : (bool) self::meta( $id, 'orderable' ),
			'tax_class'       => $tax,
			'photo'           => $photo ? wp_get_attachment_image_url( $photo, 'medium_large' ) : null,
			'photo_id'        => $photo ?: null,
			'order'           => (int) $post->menu_order,
		);
	}

	/** Find an item by id or exact (case-insensitive) name. Returns ids; several when a name is ambiguous. */
	public static function find( $id_or_name ): array {
		if ( is_numeric( $id_or_name ) ) {
			return MenuType::POST_TYPE === get_post_type( (int) $id_or_name ) ? array( (int) $id_or_name ) : array();
		}
		$name = mb_strtolower( trim( (string) $id_or_name ) );
		$ids  = get_posts(
			array(
				'post_type'      => MenuType::POST_TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 300,
				'fields'         => 'ids',
			)
		);
		$hits = array();
		foreach ( $ids as $id ) {
			if ( mb_strtolower( (string) get_post_field( 'post_title', $id, 'raw' ) ) === $name || mb_strtolower( (string) self::meta( $id, 'name_fr' ) ) === $name ) {
				$hits[] = $id;
			}
		}
		return $hits;
	}

	/**
	 * Create or update an item.
	 *
	 * @return int|\WP_Error
	 */
	public static function save( array $in, int $id = 0 ) {
		$post = array( 'post_type' => MenuType::POST_TYPE );
		if ( $id ) {
			$post['ID'] = $id;
		} else {
			$post['post_status'] = 'publish';
		}
		if ( isset( $in['name'] ) ) {
			$post['post_title'] = sanitize_text_field( $in['name'] );
		}
		if ( isset( $in['description'] ) ) {
			$post['post_excerpt'] = sanitize_textarea_field( $in['description'] );
		}
		if ( isset( $in['order'] ) ) {
			$post['menu_order'] = (int) $in['order'];
		}
		if ( isset( $in['hidden'] ) ) {
			$post['post_status'] = $in['hidden'] ? 'draft' : 'publish';
		}
		$id = $id ? wp_update_post( $post, true ) : wp_insert_post( $post, true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( array_key_exists( 'price', $in ) ) {
			$cents = null === $in['price'] ? null : Money::to_cents( $in['price'] );
			update_post_meta( $id, '_empire_price_cents', null === $cents ? '' : $cents );
			update_post_meta( $id, '_empire_price_confirmed', null !== $cents && ! empty( $in['price_confirmed'] ?? true ) );
		}
		foreach ( array( 'name_fr', 'description_fr', 'tax_class' ) as $key ) {
			if ( isset( $in[ $key ] ) ) {
				update_post_meta( $id, '_empire_' . $key, sanitize_text_field( $in[ $key ] ) );
			}
		}
		foreach ( array( 'orderable', 'sold_out' ) as $key ) {
			if ( isset( $in[ $key ] ) ) {
				update_post_meta( $id, '_empire_' . $key, (bool) $in[ $key ] );
			}
		}
		if ( isset( $in['sizes'] ) ) {
			$sizes = array();
			foreach ( (array) $in['sizes'] as $s ) {
				$sizes[] = array(
					'label'       => sanitize_text_field( $s['label'] ?? '' ),
					'label_fr'    => sanitize_text_field( $s['label_fr'] ?? '' ),
					'price_cents' => Money::to_cents( $s['price'] ?? ( $s['price_cents'] ?? null ) ),
				);
			}
			update_post_meta( $id, '_empire_sizes', wp_json_encode( $sizes ) );
		}
		if ( isset( $in['options'] ) ) {
			update_post_meta( $id, '_empire_options', wp_json_encode( self::clean_options( (array) $in['options'] ) ) );
		}
		if ( isset( $in['section'] ) ) {
			$term = get_term_by( 'slug', sanitize_title( $in['section'] ), MenuType::SECTION );
			if ( $term ) {
				wp_set_post_terms( $id, array( $term->term_id ), MenuType::SECTION );
			}
		}
		if ( isset( $in['labels'] ) ) {
			$slugs = array_values( array_intersect( array_map( 'sanitize_title', (array) $in['labels'] ), array_keys( MenuType::LABELS ) ) );
			wp_set_post_terms( $id, $slugs, MenuType::LABEL );
		}
		if ( isset( $in['photo'] ) ) {
			$photo = (int) $in['photo'];
			if ( 0 === $photo ) {
				delete_post_thumbnail( $id );
			} elseif ( \Empire\ImageAlt::is_image( $photo ) ) {
				set_post_thumbnail( $id, $photo );
			} else {
				return new \WP_Error( 'empire_not_image', 'Photo ' . $photo . ' is not an image in the media library.' );
			}
		}
		return $id;
	}

	public static function clean_options( array $groups ): array {
		$out = array();
		foreach ( $groups as $g ) {
			$choices = array();
			foreach ( (array) ( $g['choices'] ?? array() ) as $c ) {
				$choices[] = array(
					'label'       => sanitize_text_field( $c['label'] ?? '' ),
					'label_fr'    => sanitize_text_field( $c['label_fr'] ?? '' ),
					'price_cents' => (int) ( Money::to_cents( $c['price'] ?? ( $c['price_cents'] ?? 0 ) ) ?? 0 ),
				);
			}
			$out[] = array(
				'key'      => sanitize_key( $g['key'] ?? sanitize_title( $g['label'] ?? 'options' ) ),
				'label'    => sanitize_text_field( $g['label'] ?? '' ),
				'label_fr' => sanitize_text_field( $g['label_fr'] ?? '' ),
				'required' => ! empty( $g['required'] ),
				'max'      => max( 1, (int) ( $g['max'] ?? 1 ) ),
				'choices'  => $choices,
			);
		}
		return $out;
	}

	/** Today's soup, dessert and specials, newest first. */
	public static function specials_for( string $date = '' ): array {
		$date = $date ?: Time::today();
		$out  = array();
		foreach ( (array) Settings::get( 'specials', array() ) as $s ) {
			if ( ( $s['date'] ?? '' ) === $date ) {
				$out[] = $s;
			}
		}
		return $out;
	}

	/** Set (replace) the special of one kind for a date and drop entries older than a week. */
	public static function set_special( string $kind, string $text, string $text_fr, ?int $price_cents, string $date ): array {
		$keep   = array();
		$cutoff = Time::now()->modify( '-7 days' )->format( 'Y-m-d' );
		foreach ( (array) Settings::get( 'specials', array() ) as $s ) {
			if ( ( $s['date'] ?? '' ) < $cutoff ) {
				continue;
			}
			if ( ( $s['date'] ?? '' ) === $date && ( $s['kind'] ?? '' ) === $kind ) {
				continue;
			}
			$keep[] = $s;
		}
		$entry = array(
			'date'        => $date,
			'kind'        => $kind,
			'text'        => sanitize_text_field( $text ),
			'text_fr'     => sanitize_text_field( $text_fr ),
			'price_cents' => $price_cents,
		);
		if ( '' !== trim( $text ) ) {
			$keep[] = $entry;
		}
		Settings::set( 'specials', $keep );
		return $entry;
	}

	/** Items that would block switching ordering on (orderable but no confirmed price). */
	public static function unpriced_orderable(): array {
		$out = array();
		foreach ( self::sections() as $section ) {
			foreach ( $section['items'] as $item ) {
				if ( $item['orderable'] && ( null === $item['price_cents'] || ! $item['price_confirmed'] ) && ! $item['sizes'] ) {
					$out[] = $item['name'];
				}
			}
		}
		return $out;
	}
}
