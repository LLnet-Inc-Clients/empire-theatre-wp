<?php
/**
 * French alt text for images.
 *
 * WordPress keeps one alt text per image. The French one is stored on the
 * image as `_empire_alt_fr` and used on /fr/ pages wherever the image would
 * show its English alt text. An image with no French alt text keeps the
 * English one on /fr/ pages, marked lang="en" so screen readers pronounce it
 * in English.
 *
 * @package Empire
 */

namespace Empire;

defined( 'ABSPATH' ) || exit;

final class ImageAlt {

	public const META = '_empire_alt_fr';

	public static function register(): void {
		add_action( 'init', array( self::class, 'register_meta' ) );
		// Before Head::alt_fallback (10), which fills in alt text that is still empty.
		add_filter( 'wp_get_attachment_image_attributes', array( self::class, 'localize' ), 5, 2 );
	}

	public static function register_meta(): void {
		register_post_meta(
			'attachment',
			self::META,
			array(
				'type'          => 'string',
				'single'        => true,
				'description'   => 'French alt text, used on /fr/ pages.',
				'show_in_rest'  => true,
				'auth_callback' => static fn( $allowed, $key, $id ) => current_user_can( 'edit_post', (int) $id ),
			)
		);
	}

	/** The image's English alt text (WordPress's own). */
	public static function en( int $id ): string {
		return trim( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
	}

	/** The image's French alt text, or '' when none is set. */
	public static function fr( int $id ): string {
		return trim( (string) get_post_meta( $id, self::META, true ) );
	}

	/** Alt text for a page language: French on French pages when set, else English. */
	public static function get( int $id, string $lang ): string {
		return ( 'fr' === $lang ? self::fr( $id ) : '' ) ?: self::en( $id );
	}

	/**
	 * Set an image's alt text. Null leaves a language as it is; '' clears it
	 * (an image's English alt text can't be cleared here: every image needs one).
	 */
	public static function set( int $id, ?string $en, ?string $fr ): void {
		if ( null !== $en && '' !== trim( $en ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( $en ) );
		}
		if ( null !== $fr ) {
			$fr = sanitize_text_field( $fr );
			'' === $fr ? delete_post_meta( $id, self::META ) : update_post_meta( $id, self::META, $fr );
		}
	}

	/** Is this attachment an image? */
	public static function is_image( int $id ): bool {
		return 'attachment' === get_post_type( $id ) && wp_attachment_is_image( $id );
	}

	/**
	 * On /fr/ pages, swap an image's English alt text for its French one.
	 * Only the image's own English text is swapped: alt text a block chose on
	 * purpose (a film title, an empty alt for a decorative image) is kept.
	 */
	public static function localize( array $attr, \WP_Post $att ): array {
		if ( 'fr' !== I18n::lang() || ! isset( $attr['alt'] ) ) {
			return $attr;
		}
		$alt = trim( (string) $attr['alt'] );
		if ( '' === $alt || self::en( $att->ID ) !== $alt ) {
			return $attr;
		}
		$fr = self::fr( $att->ID );
		if ( '' !== $fr ) {
			$attr['alt'] = $fr;
		} else {
			$attr['lang'] = 'en';
		}
		return $attr;
	}

	/**
	 * Images on this site, with both alt texts.
	 *
	 * @param bool $missing_fr Only images with no French alt text.
	 */
	public static function list( bool $missing_fr = false ): array {
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image',
				'posts_per_page' => 500,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			$fr = self::fr( (int) $id );
			if ( $missing_fr && '' !== $fr ) {
				continue;
			}
			$parent = (int) wp_get_post_parent_id( (int) $id );
			$out[]  = array(
				'id'      => (int) $id,
				'title'   => html_entity_decode( get_the_title( (int) $id ), ENT_QUOTES, 'UTF-8' ),
				'alt'     => self::en( (int) $id ),
				'alt_fr'  => $fr,
				'url'     => wp_get_attachment_image_url( (int) $id, 'medium' ) ?: null,
				'used_by' => $parent ? html_entity_decode( get_the_title( $parent ), ENT_QUOTES, 'UTF-8' ) : null,
			);
		}
		return $out;
	}
}
