<?php
/**
 * One-shot site setup: the public pages, the static front page and the theme's
 * header and footer parts. Safe to run again: existing pages are left alone
 * unless `refresh` is set, and a refresh keeps the photos chosen for blocks.
 *
 * @package Empire
 */

namespace Empire;

defined( 'ABSPATH' ) || exit;

final class Setup {

	/** Bilingual section heading, as block markup. */
	private static function title( string $en, string $fr, string $eyebrow = '', string $eyebrow_fr = '' ): string {
		$attrs = array( 'text' => $en, 'textFr' => $fr );
		if ( $eyebrow ) {
			$attrs['eyebrow']   = $eyebrow;
			$attrs['eyebrowFr'] = $eyebrow_fr;
		}
		return '<!-- wp:empire/section-title ' . wp_json_encode( $attrs, JSON_UNESCAPED_UNICODE ) . ' /-->';
	}

	/** key => [title, French title, template, content]. Slugs come from settings.pages. */
	public static function pages(): array {
		$b = static fn( string $name, array $attrs = array() ) => '<!-- wp:empire/' . $name . ( $attrs ? ' ' . wp_json_encode( $attrs, JSON_UNESCAPED_UNICODE ) : '' ) . ' /-->';
		return array(
			'home'    => array(
				'Home',
				'Accueil',
				'empire-home',
				$b( 'hero' ) . $b( 'checker' ) . $b( 'event-banner' ) . $b( 'feature-film' ) . $b( 'menu-highlights' ) . $b( 'ice-cream' ) . $b( 'parties', array( 'layout' => 'band' ) )
					. '<!-- wp:group {"className":"empire-twocol","layout":{"type":"default"}} --><div class="wp-block-group empire-twocol">' . $b( 'ticket-prices' ) . $b( 'visit' ) . '</div><!-- /wp:group -->',
			),
			'movies'  => array(
				'Movies',
				'Films',
				'empire-page',
				self::title( 'Now playing', 'À l’affiche' ) . $b( 'films' ) . self::title( 'Showtimes', 'Horaire des projections' ) . $b( 'showtimes', array( 'days' => 14 ) )
					. self::title( 'Coming soon', 'Bientôt à l’affiche' ) . $b( 'films', array( 'show' => 'coming_soon' ) ) . $b( 'ticket-prices' ),
			),
			'events'  => array( 'Live events', 'Spectacles', 'empire-page', $b( 'events' ) ),
			'menu'    => array( 'Menu', 'Menu', 'empire-page', $b( 'menu' ) ),
			'parties' => array( 'Parties & more', 'Fêtes et plus', 'empire-page', $b( 'parties' ) ),
			'visit'   => array( 'Visit us', 'Nous visiter', 'empire-page', $b( 'visit', array( 'heading' => false ) ) . $b( 'hours' ) . $b( 'ticket-prices' ) ),
			'order'   => array( 'Order for pickup', 'Commander pour emporter', 'empire-page', $b( 'order' ) ),
			'privacy' => array( 'Privacy', 'Confidentialité', 'empire-page', $b( 'privacy' ) ),
			'story'   => array( 'Our story', 'Notre histoire', 'empire-page', $b( 'story' ) ),
		);
	}

	/**
	 * Create missing pages and wire up the front page and header/footer parts.
	 *
	 * @param bool $refresh Rewrite the content and template of pages that already exist.
	 */
	public static function run( bool $refresh = false ): array {
		$slugs  = (array) Settings::get( 'pages', array() );
		$report = array();
		$home   = 0;
		foreach ( self::pages() as $key => [ $title, $title_fr, $template, $content ] ) {
			$slug     = 'home' === $key ? 'home' : (string) ( $slugs[ $key ] ?? $key );
			$existing = get_page_by_path( $slug, OBJECT, 'page' );
			if ( $existing && ! $refresh ) {
				$id     = $existing->ID;
				$status = 'kept';
			} else {
				$data = array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => $title,
					'post_name'    => $slug,
					'post_content' => $content,
				);
				if ( $existing ) {
					$data['ID']           = $existing->ID;
					$data['post_content'] = self::keep_images( $existing->post_content, $content );
				}
				$id = wp_insert_post( wp_slash( $data ), true );
				if ( is_wp_error( $id ) ) {
					$report[ $key ] = 'error: ' . $id->get_error_message();
					continue;
				}
				update_post_meta( $id, '_wp_page_template', $template );
				update_post_meta( $id, '_empire_title_fr', $title_fr );
				$status = $existing ? 'refreshed' : 'created';
			}
			if ( 'home' === $key ) {
				$home = $id;
			}
			if ( 'privacy' === $key && ! (int) get_option( 'wp_page_for_privacy_policy' ) ) {
				update_option( 'wp_page_for_privacy_policy', $id );
			}
			$report[ $key ] = array( 'id' => $id, 'status' => $status, 'url' => get_permalink( $id ) );
		}
		if ( $home ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', $home );
		}
		$report['parts'] = self::parts();
		update_option( 'empire_flush_rewrites', 1 );
		Audit::log( 'setup_pages', 'settings', 0, $refresh ? 'Pages refreshed' : 'Pages set up' );
		return $report;
	}

	/**
	 * Carry each block's chosen photo (imageId) from the old content into the
	 * rebuilt content, so a refresh changes the layout but not the pictures.
	 */
	public static function keep_images( string $old, string $new ): string {
		$chosen  = array();
		$collect = static function ( array $blocks ) use ( &$collect, &$chosen ): void {
			foreach ( $blocks as $b ) {
				if ( $b['blockName'] && ! empty( $b['attrs']['imageId'] ) && ! isset( $chosen[ $b['blockName'] ] ) ) {
					$chosen[ $b['blockName'] ] = (int) $b['attrs']['imageId'];
				}
				$collect( $b['innerBlocks'] );
			}
		};
		$collect( parse_blocks( $old ) );
		if ( ! $chosen ) {
			return $new;
		}
		$apply = static function ( array $blocks ) use ( &$apply, $chosen ): array {
			foreach ( $blocks as &$b ) {
				if ( isset( $chosen[ $b['blockName'] ] ) && empty( $b['attrs']['imageId'] ) ) {
					$b['attrs']['imageId'] = $chosen[ $b['blockName'] ];
				}
				$b['innerBlocks'] = $apply( $b['innerBlocks'] );
			}
			return $blocks;
		};
		return serialize_blocks( $apply( parse_blocks( $new ) ) );
	}

	/**
	 * Save the active theme's header and footer parts with the Empire blocks, the
	 * way the site editor would, so every theme template shows the Empire header.
	 */
	public static function parts(): array {
		$theme = get_stylesheet();
		$out   = array();
		foreach ( array(
			'header' => '<!-- wp:empire/site-header /--><!-- wp:empire/notices /-->',
			'footer' => '<!-- wp:empire/site-footer /-->',
		) as $slug => $content ) {
			$found = get_posts(
				array(
					'post_type'      => 'wp_template_part',
					'name'           => $slug,
					'post_status'    => array( 'publish', 'draft' ),
					'posts_per_page' => 1,
					'tax_query'      => array( array( 'taxonomy' => 'wp_theme', 'field' => 'name', 'terms' => $theme ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
				)
			);
			$data  = array(
				'post_type'    => 'wp_template_part',
				'post_status'  => 'publish',
				'post_name'    => $slug,
				'post_title'   => ucfirst( $slug ),
				'post_content' => $content,
			);
			if ( $found ) {
				$data['ID'] = $found[0]->ID;
			}
			$id = wp_insert_post( wp_slash( $data ), true );
			if ( is_wp_error( $id ) ) {
				$out[ $slug ] = 'error: ' . $id->get_error_message();
				continue;
			}
			wp_set_post_terms( $id, array( $theme ), 'wp_theme' );
			wp_set_post_terms( $id, array( $slug ), 'wp_template_part_area' );
			$out[ $slug ] = $found ? 'updated' : 'created';
		}
		return $out;
	}
}
