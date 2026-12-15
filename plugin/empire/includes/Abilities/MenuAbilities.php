<?php
/**
 * Menu abilities.
 *
 * @package Empire
 */

namespace Empire\Abilities;

use Empire\Audit;
use Empire\Menu\Menu;
use Empire\Menu\MenuType;
use Empire\Util\Money;
use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class MenuAbilities {

	public static function defs(): array {
		$option_group = array(
			'type'                 => 'object',
			'properties'           => array(
				'label'    => array( 'type' => 'string' ),
				'label_fr' => array( 'type' => 'string' ),
				'required' => array( 'type' => 'boolean' ),
				'max'      => array( 'type' => 'integer', 'minimum' => 1 ),
				'choices'  => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'properties'           => array(
							'label'    => array( 'type' => 'string' ),
							'label_fr' => array( 'type' => 'string' ),
							'price'    => array( 'type' => array( 'number', 'string' ) ),
						),
						'required'             => array( 'label' ),
						'additionalProperties' => false,
					),
				),
			),
			'required'             => array( 'label', 'choices' ),
			'additionalProperties' => false,
		);
		$size = array(
			'type'                 => 'object',
			'properties'           => array(
				'label'    => array( 'type' => 'string' ),
				'label_fr' => array( 'type' => 'string' ),
				'price'    => array( 'type' => array( 'number', 'string' ) ),
			),
			'required'             => array( 'label', 'price' ),
			'additionalProperties' => false,
		);

		return array(
			'empire/list-menu'         => array(
				'label'       => 'List the menu',
				'description' => 'The menu by section with ids, before-tax and with-tax prices (cents), sizes, add-ons, labels, sold-out state, and today\'s specials. Prices with price_confirmed false are placeholders.',
				'readonly'    => true,
				'input'       => array(
					'section'        => S::enum( 'Only this section.', array_keys( MenuType::SECTIONS ) ),
					'include_hidden' => S::bool( 'Include hidden items.' ),
				),
				'run'         => array( self::class, 'list_menu' ),
			),
			'empire/set-menu-price'    => array(
				'label'       => 'Change a price',
				'description' => 'Set the before-tax price of a menu item, or of one of its sizes. Repeat the new price and the with-tax total back to the owner.',
				'idempotent'  => true,
				'input'       => array(
					'item'  => S::ref( 'Item id or exact name.' ),
					'price' => S::price( 'New price.' ),
					'size'  => S::str( 'Size label, when the item has sizes (e.g. "Large").' ),
				),
				'required'    => array( 'item', 'price' ),
				'run'         => array( self::class, 'set_price' ),
			),
			'empire/set-sold-out'      => array(
				'label'       => 'Mark sold out or back in stock',
				'description' => 'Mark an item sold out (optionally until a time, then it comes back by itself) or available again.',
				'idempotent'  => true,
				'input'       => array(
					'item'     => S::ref( 'Item id or exact name.' ),
					'sold_out' => S::bool( 'true: sold out; false: available.' ),
					'until'    => S::datetime( 'Optional: back on sale automatically at this time' ),
				),
				'required'    => array( 'item', 'sold_out' ),
				'run'         => array( self::class, 'sold_out' ),
			),
			'empire/save-menu-item'    => array(
				'label'       => 'Add or edit a menu item',
				'description' => 'Create a menu item (leave out item) or change one (give item). Only the fields given change. Write a French name and description too.',
				'input'       => array(
					'item'           => S::ref( 'Existing item id or exact name, to edit it.' ),
					'name'           => S::str( 'Name.', array( 'maxLength' => 120 ) ),
					'name_fr'        => S::str( 'French name.', array( 'maxLength' => 120 ) ),
					'section'        => S::enum( 'Menu section.', array_keys( MenuType::SECTIONS ) ),
					'description'    => S::text( 'Short description.', 400 ),
					'description_fr' => S::text( 'French description.', 400 ),
					'price'          => array( 'type' => array( 'number', 'string', 'null' ), 'description' => 'Base price in dollars before tax, e.g. 8.50. null means "price to be confirmed".' ),
					'price_confirmed' => S::bool( 'Default true. false keeps the price stored but shows "Price TBC" to the public until the owner confirms it.' ),
					'sizes'          => S::list_of( $size, 'Sizes with their own prices, replacing any existing sizes.', 6 ),
					'options'        => S::list_of( $option_group, 'Add-on groups, e.g. [{"label":"Extras","max":3,"choices":[{"label":"Cheese","price":1.5}]}]. Replaces existing groups.', 8 ),
					'labels'         => S::strings( 'Any of: vegetarian, gluten-friendly, spicy, contains-nuts.', 4 ),
					'orderable'      => S::bool( 'Can be ordered online (default true).' ),
					'tax_class'      => S::enum( 'food (prepared food or drink, default) or standard.', array( 'food', 'standard' ) ),
					'hidden'         => S::bool( 'Hide from the menu without deleting.' ),
					'order'          => S::int( 'Sort order within its section.' ),
					'photo'          => S::int( 'Id of an image already in the media library to show as the item\'s photo (see list-images); 0 removes the photo. For a new picture from the owner, use the upload link instead.' ),
				),
				'run'         => array( self::class, 'save_item' ),
			),
			'empire/set-daily-special' => array(
				'label'       => 'Set today\'s soup, dessert or special',
				'description' => 'Set the soup, dessert or special for a day (default today). Empty text clears it. Translate it into French as text_fr.',
				'input'       => array(
					'kind'    => S::enum( 'Which one.', \Empire\Menu\Menu::SPECIAL_KINDS ),
					'text'    => S::str( 'What it is, e.g. "Cream of mushroom".', array( 'maxLength' => 160 ) ),
					'text_fr' => S::str( 'French.', array( 'maxLength' => 160 ) ),
					'price'   => S::price( 'Optional price.' ),
					'date'    => S::date( 'Day (default today)' ),
				),
				'required'    => array( 'kind', 'text' ),
				'run'         => array( self::class, 'special' ),
			),
			'empire/set-flavours'      => array(
				'label'       => 'Set today\'s ice cream flavours',
				'description' => 'Optional. The flavours at the ice cream window and slush machine right now, shown on the website menu and the home page (never in the printed menu). The list is hidden after 14 days without an update, so it never goes stale. An empty list clears it. Write the French names too.',
				'idempotent'  => true,
				'input'       => array(
					'flavours' => S::list_of(
						S::object(
							array(
								'name'    => S::str( 'Flavour, e.g. "Vanilla".', array( 'maxLength' => 60 ) ),
								'name_fr' => S::str( 'French, e.g. "Vanille".', array( 'maxLength' => 60 ) ),
							),
							array( 'name' )
						),
						'Flavours available now.',
						40
					),
				),
				'required'    => array( 'flavours' ),
				'run'         => array( self::class, 'flavours' ),
			),
			'empire/get-menu-pdf'      => array(
				'label'       => 'Get the printable menu (PDF)',
				'description' => 'Links to the printable menu PDF in English and French, with its version number and date. The PDF is rebuilt by itself whenever a menu item, price, photo or the business details printed on it change; each change starts a new version. Give the owner the link to print or share.',
				'readonly'    => true,
				'run'         => array( self::class, 'menu_pdf' ),
			),
		);
	}

	private static function item_id( $ref ): int {
		$ids = Menu::find( $ref );
		if ( ! $ids ) {
			throw new \RuntimeException( 'No menu item matches "' . $ref . '". Use list-menu to find its id.' );
		}
		if ( count( $ids ) > 1 ) {
			throw new \RuntimeException( 'Several items are called "' . $ref . '" (ids ' . implode( ', ', $ids ) . '). Use the id.' );
		}
		return $ids[0];
	}

	public static function list_menu( array $in ): array {
		return array(
			'sections'       => Menu::sections( $in['section'] ?? '', ! empty( $in['include_hidden'] ) ),
			'today_specials' => Menu::specials_for(),
			'tax_note'       => 'with_tax_cents assumes the item is bought on its own; Ontario charges only 5% GST when a food bill is $4.00 or less.',
		);
	}

	public static function set_price( array $in ): array {
		$id    = self::item_id( $in['item'] );
		$cents = Money::to_cents( $in['price'] );
		if ( null === $cents ) {
			throw new \InvalidArgumentException( 'Price must look like 12.39.' );
		}
		$item = Menu::get( $id );
		$old  = $item['price_cents'];
		if ( ! empty( $in['size'] ) ) {
			$sizes = Menu::json_meta( $id, 'sizes' );
			$found = false;
			foreach ( $sizes as &$s ) {
				if ( 0 === strcasecmp( $s['label'], $in['size'] ) ) {
					$old              = $s['price_cents'];
					$s['price_cents'] = $cents;
					$found            = true;
				}
			}
			unset( $s );
			if ( ! $found ) {
				throw new \RuntimeException( 'That item has no size "' . $in['size'] . '". Sizes: ' . implode( ', ', array_column( $sizes, 'label' ) ) );
			}
			update_post_meta( $id, '_empire_sizes', wp_json_encode( $sizes ) );
			update_post_meta( $id, '_empire_price_confirmed', true );
		} else {
			Menu::save( array( 'price' => $cents ), $id );
		}
		Audit::log( 'set_price', 'menu_item', $id, sprintf( '%s%s: %s → %s', $item['name'], empty( $in['size'] ) ? '' : ' (' . $in['size'] . ')', Money::format( $old ), Money::format( $cents ) ) );
		return array(
			'item'           => $item['name'],
			'size'           => $in['size'] ?? null,
			'old_price'      => Money::format( $old ),
			'new_price'      => Money::format( $cents ),
			'with_tax'       => Money::format( Money::item_with_tax( $cents, $item['tax_class'] ) ),
		);
	}

	public static function sold_out( array $in ): array {
		$id = self::item_id( $in['item'] );
		update_post_meta( $id, '_empire_sold_out', (bool) $in['sold_out'] );
		update_post_meta( $id, '_empire_sold_out_until', $in['sold_out'] ? (string) ( $in['until'] ?? '' ) : '' );
		Audit::log( $in['sold_out'] ? 'sold_out' : 'back_in_stock', 'menu_item', $id, get_the_title( $id ) . ( empty( $in['until'] ) ? '' : ' until ' . $in['until'] ) );
		return array( 'item' => get_the_title( $id ), 'sold_out' => (bool) $in['sold_out'], 'until' => $in['until'] ?? null );
	}

	public static function save_item( array $in ): array {
		$id = 0;
		if ( isset( $in['item'] ) ) {
			$id = self::item_id( $in['item'] );
			unset( $in['item'] );
		} elseif ( empty( $in['name'] ) || empty( $in['section'] ) ) {
			throw new \InvalidArgumentException( 'A new item needs name and section.' );
		}
		$r = Menu::save( $in, $id );
		if ( is_wp_error( $r ) ) {
			throw new \RuntimeException( $r->get_error_message() );
		}
		Audit::log( $id ? 'edit_menu_item' : 'add_menu_item', 'menu_item', $r, ( $id ? 'Edited ' : 'Added ' ) . get_the_title( $r ) );
		$out = Menu::get( $r );
		if ( ! $out['photo_id'] ) {
			$out['photo_upload_link'] = \Empire\Uploads::create_link( 'menu_photo', $r, $out['name'] );
		}
		return $out;
	}

	public static function flavours( array $in ): array {
		$list = Menu::set_flavours( (array) $in['flavours'] );
		Audit::log( 'set_flavours', 'menu', 0, $list ? implode( ', ', array_column( $list, 'name' ) ) : 'Cleared' );
		return array( 'flavours' => $list, 'shown_until' => $list ? Time::now()->modify( '+' . Menu::FLAVOURS_DAYS . ' days' )->format( 'Y-m-d' ) : null );
	}

	public static function menu_pdf(): array {
		$v = \Empire\Menu\MenuVersion::sync();
		return array(
			'version'  => (int) $v['n'],
			'updated'  => $v['updated'],
			'en'       => array( 'url' => \Empire\Menu\MenuPdf::url( 'en' ), 'filename' => \Empire\Menu\MenuPdf::filename( 'en', $v ) ),
			'fr'       => array( 'url' => \Empire\Menu\MenuPdf::url( 'fr' ), 'filename' => \Empire\Menu\MenuPdf::filename( 'fr', $v ) ),
			'history'  => $v['history'],
			'tell_owner' => 'This link always opens the latest menu. Printed copies show their version and date at the bottom of each page.',
		);
	}

	public static function special( array $in ): array {
		$date  = $in['date'] ?? Time::today();
		$price = isset( $in['price'] ) ? Money::to_cents( $in['price'] ) : null;
		$e     = Menu::set_special( $in['kind'], $in['text'], (string) ( $in['text_fr'] ?? '' ), $price, $date );
		Audit::log( 'set_special', 'menu', 0, $in['kind'] . ' ' . $date . ': ' . $in['text'] );
		return array( 'special' => $e, 'today' => Menu::specials_for() );
	}
}
