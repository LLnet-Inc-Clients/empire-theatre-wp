<?php
/**
 * Menu items, sections and dietary labels.
 *
 * @package Empire
 */

namespace Empire\Menu;

defined( 'ABSPATH' ) || exit;

final class MenuType {

	public const POST_TYPE = 'empire_menu_item';
	public const SECTION   = 'empire_menu_section';
	public const LABEL     = 'empire_menu_label';

	public const FIELDS = array(
		'price_cents'     => array( 'integer', 'Base price before tax, in cents. Empty when not yet known.' ),
		'price_confirmed' => array( 'boolean', 'The owner has confirmed this price.' ),
		'sizes'           => array( 'string', 'JSON list of sizes: [{"label":"Large","label_fr":"Grand","price_cents":650}].' ),
		'options'         => array( 'string', 'JSON list of option groups: [{"key":"extras","label":"Extras","required":false,"max":3,"choices":[{"label":"Cheese","price_cents":150}]}].' ),
		'sold_out'        => array( 'boolean', 'Temporarily unavailable.' ),
		'sold_out_until'  => array( 'string', 'Back on sale automatically after this time (Y-m-d H:i).' ),
		'orderable'       => array( 'boolean', 'Can be ordered online.' ),
		'tax_class'       => array( 'string', 'food (prepared food or drink) or standard (always 13%).' ),
		'name_fr'         => array( 'string', 'French name.' ),
		'description_fr'  => array( 'string', 'French description.' ),
	);

	/** Default sections, in menu order. */
	public const SECTIONS = array(
		'kitchen'  => array( 'Kitchen', 'Cuisine' ),
		'combos'   => array( 'Combos', 'Combos' ),
		'specials' => array( 'Daily specials', 'Spéciaux du jour' ),
		'icecream' => array( 'Ice cream & frozen treats', 'Crème glacée et gâteries glacées' ),
		'slushies' => array( 'Slushies', 'Barbotines' ),
		'snacks'   => array( 'Concession', 'Casse-croûte' ),
	);

	public const LABELS = array(
		'vegetarian'      => array( 'Vegetarian', 'Végétarien' ),
		'gluten-friendly' => array( 'Gluten-friendly', 'Convient sans gluten' ),
		'spicy'           => array( 'Spicy', 'Épicé' ),
		'contains-nuts'   => array( 'Contains nuts', 'Contient des noix' ),
	);

	public static function register(): void {
		add_action( 'init', array( self::class, 'init' ) );
	}

	public static function init(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'        => array(
					'name'          => __( 'Menu items', 'empire' ),
					'singular_name' => __( 'Menu item', 'empire' ),
					'add_new_item'  => __( 'Add menu item', 'empire' ),
				),
				'public'        => false,
				'show_ui'       => true,
				'show_in_rest'  => true,
				'menu_icon'     => 'dashicons-food',
				'menu_position' => 22,
				'supports'      => array( 'title', 'excerpt', 'thumbnail', 'page-attributes', 'custom-fields' ),
				'map_meta_cap'  => true,
			)
		);
		register_taxonomy(
			self::SECTION,
			self::POST_TYPE,
			array(
				'labels'            => array( 'name' => __( 'Menu sections', 'empire' ), 'singular_name' => __( 'Menu section', 'empire' ) ),
				'public'            => false,
				'show_ui'           => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'hierarchical'      => true,
			)
		);
		register_taxonomy(
			self::LABEL,
			self::POST_TYPE,
			array(
				'labels'            => array( 'name' => __( 'Dietary labels', 'empire' ), 'singular_name' => __( 'Dietary label', 'empire' ) ),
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
		foreach ( array( 'order' => 'integer', 'name_fr' => 'string', 'note' => 'string', 'note_fr' => 'string' ) as $key => $type ) {
			register_term_meta( self::SECTION, '_empire_' . $key, array( 'type' => $type, 'single' => true, 'show_in_rest' => true ) );
		}
		register_term_meta( self::LABEL, '_empire_name_fr', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true ) );

		self::seed_terms();
	}

	/** Create the default sections and labels once. */
	private static function seed_terms(): void {
		if ( get_option( 'empire_menu_seeded' ) ) {
			return;
		}
		$i = 0;
		foreach ( self::SECTIONS as $slug => [ $en, $fr ] ) {
			$term = term_exists( $slug, self::SECTION ) ?: wp_insert_term( $en, self::SECTION, array( 'slug' => $slug ) );
			if ( ! is_wp_error( $term ) ) {
				update_term_meta( (int) $term['term_id'], '_empire_order', $i * 10 );
				update_term_meta( (int) $term['term_id'], '_empire_name_fr', $fr );
			}
			++$i;
		}
		foreach ( self::LABELS as $slug => [ $en, $fr ] ) {
			$term = term_exists( $slug, self::LABEL ) ?: wp_insert_term( $en, self::LABEL, array( 'slug' => $slug ) );
			if ( ! is_wp_error( $term ) ) {
				update_term_meta( (int) $term['term_id'], '_empire_name_fr', $fr );
			}
		}
		update_option( 'empire_menu_seeded', 1, false );
	}
}
