<?php
/**
 * Menu blocks: kitchen highlights, ice cream window and the full menu.
 * Prices show before tax with the tax-included price beside them.
 *
 * @package Empire
 */

namespace Empire\Blocks;

use Empire\Menu\Menu;
use Empire\Menu\MenuPdf;
use Empire\Menu\MenuVersion;
use Empire\Menu\MenuType;
use Empire\Orders\Orders;
use Empire\Settings;
use Empire\SiteInfo;
use Empire\Util\Money;
use Empire\Util\Time;

defined( 'ABSPATH' ) || exit;

final class MenuBlocks {

	private static array $label_names = array();

	public static function name( array $i ): string {
		return 'fr' === View::lang() && $i['name_fr'] ? $i['name_fr'] : $i['name'];
	}

	public static function desc( array $i ): string {
		return 'fr' === View::lang() && $i['description_fr'] ? $i['description_fr'] : (string) $i['description'];
	}

	private static function section_name( array $s ): string {
		return 'fr' === View::lang() && $s['name_fr'] ? $s['name_fr'] : $s['name'];
	}

	private static function label_name( string $slug ): string {
		if ( ! isset( self::$label_names[ $slug ] ) ) {
			$t = get_term_by( 'slug', $slug, MenuType::LABEL );
			$fr = $t ? (string) get_term_meta( $t->term_id, '_empire_name_fr', true ) : '';
			self::$label_names[ $slug ] = $t ? ( 'fr' === View::lang() && $fr ? $fr : $t->name ) : $slug;
		}
		return self::$label_names[ $slug ];
	}

	/** Can the public see this price? Unconfirmed prices show only to managers. */
	private static function price_public( array $i ): bool {
		return $i['price_confirmed'] || View::is_manager();
	}

	/** "$12.39 · $14.00 with tax", sizes listed, or "Price TBC". */
	public static function price_html( array $i, bool $compact = false ): string {
		if ( ! self::price_public( $i ) ) {
			return $compact ? '' : '<span class="empire-muted">' . esc_html( Money::format( null, View::lang() ) ) . '</span>';
		}
		$badge = $i['price_confirmed'] ? '' : View::placeholder_badge( 'price not confirmed' );
		if ( $i['sizes'] ) {
			$parts = array();
			foreach ( $i['sizes'] as $s ) {
				if ( null === $s['price_cents'] ) {
					continue;
				}
				$label   = 'fr' === View::lang() && $s['label_fr'] ? $s['label_fr'] : $s['label'];
				$parts[] = '<span class="empire-size"><span>' . esc_html( $label ) . '</span> <b>' . esc_html( View::money( $s['price_cents'] ) ) . '</b>' . ( $compact ? '' : ' <small class="empire-muted">' . esc_html( sprintf( View::t( '%s with tax' ), View::money( $s['with_tax_cents'] ) ) ) . '</small>' ) . '</span>';
			}
			return $parts ? '<span class="empire-sizes">' . implode( '', $parts ) . '</span>' . $badge : '';
		}
		if ( null === $i['price_cents'] ) {
			return $compact ? '' : '<span class="empire-muted">' . esc_html( Money::format( null, View::lang() ) ) . '</span>';
		}
		if ( $compact ) {
			return '<span class="empire-price">' . esc_html( View::money( $i['price_cents'] ) ) . '</span>' . $badge;
		}
		return '<span class="empire-price">' . esc_html( View::money( $i['price_cents'] ) ) . '</span> <small class="empire-muted">' . esc_html( sprintf( View::t( '%s with tax' ), View::money( $i['with_tax_cents'] ) ) ) . '</small>' . $badge;
	}

	private static function labels_html( array $i ): string {
		$out = '';
		foreach ( $i['labels'] as $slug ) {
			$out .= '<span class="empire-tag is-' . esc_attr( $slug ) . '">' . esc_html( self::label_name( $slug ) ) . '</span>';
		}
		if ( $i['sold_out'] ) {
			$out .= '<span class="empire-tag is-soldout">' . View::e( 'Sold out' ) . '</span>';
		}
		return $out ? '<span class="empire-tags">' . $out . '</span>' : '';
	}

	private static function photo( array $i, string $class, string $size = 'medium_large' ): string {
		return $i['photo_id'] ? View::image( (int) $i['photo_id'], $size, $class, array( 'alt' => trim( (string) get_post_meta( (int) $i['photo_id'], '_wp_attachment_image_alt', true ) ) ?: self::name( $i ) ) ) : '';
	}

	/** "Extras: Cheese +$1.50, Bacon +$2.00", as on the printed menu. */
	private static function options_html( array $i ): string {
		$out = '';
		foreach ( (array) $i['options'] as $g ) {
			$choices = array();
			foreach ( (array) ( $g['choices'] ?? array() ) as $c ) {
				$label     = 'fr' === View::lang() && ! empty( $c['label_fr'] ) ? $c['label_fr'] : (string) $c['label'];
				$choices[] = esc_html( $label ) . ( ! empty( $c['price_cents'] ) && self::price_public( $i ) ? ' +' . esc_html( View::money( (int) $c['price_cents'] ) ) : '' );
			}
			if ( $choices ) {
				$glabel = 'fr' === View::lang() && ! empty( $g['label_fr'] ) ? $g['label_fr'] : (string) ( $g['label'] ?? '' );
				$out   .= '<p class="empire-item__opts">' . ( $glabel ? '<b>' . esc_html( $glabel ) . ':</b> ' : '' ) . implode( ', ', $choices ) . '</p>';
			}
		}
		return $out;
	}

	/** Today's flavours as chips, or a line asking to ask at the window. */
	public static function flavours_html( bool $ask_when_empty = true ): string {
		$list = Menu::flavours();
		if ( ! $list ) {
			return $ask_when_empty ? '<p class="empire-flavours is-empty">' . View::e( 'Ask about today’s flavours.' ) . '</p>' : '';
		}
		$chips = '';
		foreach ( $list as $f ) {
			$chips .= '<li class="empire-chip">' . esc_html( 'fr' === View::lang() && $f['name_fr'] ? $f['name_fr'] : $f['name'] ) . '</li>';
		}
		$at = \Empire\Util\Time::parse( Menu::flavours_updated() );
		return '<div class="empire-flavours"><p><b>' . View::e( 'Today’s flavours' ) . '</b>'
			. ( $at ? ' <small class="empire-muted">' . esc_html( sprintf( View::t( 'Flavours as of %s' ), View::date_short( $at ) ) ) . '</small>' : '' )
			. '</p><ul>' . $chips . '</ul></div>';
	}

	/** Order button, or the phone number while online ordering is off. */
	public static function order_cta( bool $big = false ): string {
		$size = $big ? ' is-big' : '';
		if ( Orders::state()['enabled'] ) {
			return View::pill( View::page_url( 'order' ), View::t( 'Start a pickup order' ), 'blue' . $size );
		}
		return '<a class="empire-pill is-blue' . $size . '" href="' . esc_url( View::tel() ) . '">' . View::icon( 'phone' ) . '<span>' . esc_html( sprintf( View::t( 'Call to order: %s' ), View::phone() ) ) . '</span></a>';
	}

	private static function kitchen_note(): string {
		$bits = array( sprintf( View::t( 'Ready in about %d min' ), (int) Settings::get( 'ordering.prep_minutes', 25 ) ) );
		if ( View::hours_public() ) {
			$h = SiteInfo::hours_on( Time::today(), 'kitchen' );
			if ( ! $h['closed'] ) {
				$bits[] = sprintf( View::t( 'Kitchen until %s' ), Time::hm_label( end( $h['ranges'] )[1], View::lang() ) );
			}
		}
		return implode( ' · ', $bits );
	}

	private static function specials_html(): string {
		$sp = Menu::specials_for();
		if ( ! $sp ) {
			return '';
		}
		$kinds = array( 'soup' => 'Soup of the day', 'dessert' => 'Dessert of the day', 'special' => 'Today’s special' );
		$out   = '<div class="empire-specials"><h2 class="empire-hd empire-h3">' . View::e( 'Today' ) . '</h2><ul>';
		foreach ( $sp as $s ) {
			$text = 'fr' === View::lang() && $s['text_fr'] ? $s['text_fr'] : $s['text'];
			$out .= '<li><b>' . View::e( $kinds[ $s['kind'] ] ?? 'Today’s special' ) . ':</b> ' . esc_html( $text )
				. ( null !== $s['price_cents'] ? ' <span class="empire-price">' . esc_html( View::money( (int) $s['price_cents'] ) ) . '</span> <small class="empire-muted">' . esc_html( sprintf( View::t( '%s with tax' ), View::money( Money::item_with_tax( (int) $s['price_cents'] ) ) ) ) . '</small>' : '' ) . '</li>';
		}
		return $out . '</ul></div>';
	}

	/* ---------------------------------------------------------------- blocks */

	public static function highlights( array $a ): string {
		$section = sanitize_key( $a['section'] ?? 'kitchen' );
		$count   = max( 1, min( 9, (int) ( $a['count'] ?? 5 ) ) );
		$items   = Menu::sections( $section )[0]['items'] ?? array();
		$with    = array_values( array_filter( $items, static fn( $i ) => $i['photo_id'] && ! $i['sold_out'] ) );
		$feature = array_slice( $with, 0, $count );
		$shown   = array_column( $feature, 'id' );
		$rest    = array_filter( $items, static fn( $i ) => ! in_array( $i['id'], $shown, true ) );

		$cards = '';
		foreach ( $feature as $n => $i ) {
			$desc   = self::desc( $i );
			$cards .= '<article class="empire-dish' . ( 0 === $n ? ' is-big' : '' ) . '">' . self::photo( $i, 'empire-dish__img', 0 === $n ? 'large' : 'medium_large' )
				. '<div class="empire-dish__body"><div><h3 class="' . ( 0 === $n ? 'empire-hd' : '' ) . '">' . esc_html( self::name( $i ) ) . '</h3>' . ( $desc ? '<p>' . esc_html( $desc ) . '</p>' : '' ) . '</div>'
				. self::price_html( $i, true ) . '</div></article>';
		}
		$chips = '';
		foreach ( array_slice( $rest, 0, 14 ) as $i ) {
			$chips .= '<li>' . esc_html( self::name( $i ) ) . '</li>';
		}
		return '<section ' . Blocks::wrap( 'empire-kitchen', $a ) . '><div class="empire-wrap">'
			. '<div class="empire-kitchen__head"><div>'
			. '<p class="empire-eyebrow is-blue">' . View::e( 'From the kitchen' ) . '</p>'
			. '<h2 class="empire-hd empire-h1">' . View::e( 'Real food, made here' ) . '</h2>'
			. '<p class="empire-lead empire-muted">' . View::e( 'Eat in, take out, or order ahead and pay when you pick up.' ) . '</p></div>'
			. '<div class="empire-kitchen__cta">' . self::order_cta( true ) . '<span class="empire-small empire-muted">' . esc_html( self::kitchen_note() ) . '</span></div></div>'
			. ( $cards ? '<div class="empire-dishes">' . $cards . '</div>' : '' )
			. '<div class="empire-alsoon">' . ( $chips ? '<b>' . View::e( 'Also on the menu:' ) . '</b><ul>' . $chips . '</ul>' : '' )
			. '<a href="' . esc_url( View::page_url( 'menu' ) ) . '"><b>' . View::e( 'See the full menu' ) . '</b></a></div>'
			. '</div></section>';
	}

	public static function ice_cream( array $a ): string {
		$s    = Menu::sections( 'icecream' )[0] ?? null;
		$note = $s ? ( 'fr' === View::lang() && $s['note_fr'] ? $s['note_fr'] : $s['note'] ) : '';
		$img  = (int) ( $a['imageId'] ?? 0 );
		$hrs  = '';
		if ( View::hours_public() ) {
			$h   = SiteInfo::hours_on( Time::today(), 'icecream' );
			$hrs = $h['closed'] ? View::t( 'The window is closed today.' ) : sprintf( View::t( 'Open today until %s.' ), Time::hm_label( end( $h['ranges'] )[1], View::lang() ) );
		}
		return '<section ' . Blocks::wrap( 'empire-icecream', $a ) . '><div class="empire-wrap"><div class="empire-icecream__card' . ( $img ? '' : ' is-plain' ) . '">'
			. ( $img ? View::image( $img, 'large', 'empire-icecream__img', array( 'sizes' => '(max-width: 700px) 100vw, 360px', 'max_width' => 1024 ) ) : '' )
			. '<div class="empire-stack">'
			. '<p class="empire-eyebrow is-red">' . View::e( 'At the ice cream window' ) . '</p>'
			. '<h2 class="empire-hd empire-h2">' . View::e( 'Soft serve, sundaes & slushies' ) . '</h2>'
			. ( $note ? '<p class="empire-lead empire-muted">' . esc_html( $note ) . '</p>' : '' )
			. ( $hrs ? '<p>' . esc_html( $hrs ) . '</p>' : '' )
			. self::flavours_html( false )
			. '<p><a href="' . esc_url( View::page_url( 'menu' ) . '#icecream' ) . '"><b>' . View::e( 'Flavours and prices' ) . '</b></a></p>'
			. '</div></div></div></section>';
	}

	public static function menu( array $a ): string {
		$only     = sanitize_key( $a['section'] ?? '' );
		$sections = array_values( array_filter( Menu::sections( $only ), static fn( $s ) => (bool) $s['items'] ) );
		$out      = '<div ' . Blocks::wrap( 'empire-menu', $a ) . '>';
		if ( ! $only ) {
			$v    = MenuVersion::sync();
			$pdf  = MenuPdf::url( View::lang() );
			$out .= '<div class="empire-menu__bar"><div class="empire-row">'
				. View::pill( $pdf, View::t( 'Download the menu (PDF)' ), 'red', array( 'download' => MenuPdf::filename( View::lang(), $v ), 'type' => 'application/pdf' ) )
				. View::pill( $pdf, View::t( 'Print the menu' ), 'outline', array( 'target' => '_blank', 'rel' => 'noopener', 'type' => 'application/pdf' ) )
				. '</div><p class="empire-small empire-muted">' . esc_html( sprintf( View::t( 'Updated %1$s · Version %2$d' ), MenuVersion::date_label( View::lang(), $v ), (int) $v['n'] ) ) . '</p></div>';
			$out .= self::specials_html();
			if ( count( $sections ) > 1 ) {
				$out .= '<nav class="empire-menu__toc" aria-label="' . esc_attr( View::t( 'Menu sections' ) ) . '"><ul>';
				foreach ( $sections as $s ) {
					$out .= '<li><a href="#' . esc_attr( $s['slug'] ) . '">' . esc_html( self::section_name( $s ) ) . '</a></li>';
				}
				$out .= '</ul></nav>';
			}
		}
		if ( ! $sections ) {
			return $out . '<p class="empire-empty">' . esc_html( sprintf( View::t( 'Our menu is being updated. Call %s to ask what’s cooking.' ), View::phone() ) ) . '</p></div>';
		}
		foreach ( $sections as $s ) {
			$note = 'fr' === View::lang() && $s['note_fr'] ? $s['note_fr'] : $s['note'];
			$out .= '<section class="empire-menu__section" id="' . esc_attr( $s['slug'] ) . '" aria-labelledby="empire-m-' . esc_attr( $s['slug'] ) . '">'
				. '<h2 class="empire-hd empire-menu__hd" id="empire-m-' . esc_attr( $s['slug'] ) . '">' . esc_html( self::section_name( $s ) ) . '</h2>'
				. ( $note ? '<p class="empire-muted empire-menu__note">' . esc_html( $note ) . '</p>' : '' )
				. ( in_array( $s['slug'], array( 'icecream', 'slushies' ), true ) ? self::flavours_html( 'icecream' === $s['slug'] ) : '' )
				. '<ul class="empire-menu__items">';
			foreach ( $s['items'] as $i ) {
				$desc  = self::desc( $i );
				$photo = $i['photo_id'] ? View::image( (int) $i['photo_id'], 'medium', 'empire-item__img', array( 'alt' => trim( (string) get_post_meta( (int) $i['photo_id'], '_wp_attachment_image_alt', true ) ) ?: self::name( $i ), 'sizes' => '(max-width: 600px) 88px, 112px', 'max_width' => 300 ) ) : '';
				$out  .= '<li class="empire-item' . ( $photo ? ' has-photo' : '' ) . ( $i['sold_out'] ? ' is-soldout' : '' ) . '">'
					. $photo
					. '<div class="empire-item__text"><div class="empire-item__line"><h3 class="empire-item__name">' . esc_html( self::name( $i ) ) . '</h3>'
					. '<span class="empire-item__dots" aria-hidden="true"></span>'
					. '<div class="empire-item__price">' . self::price_html( $i ) . '</div></div>'
					. self::labels_html( $i )
					. ( $desc ? '<p class="empire-item__desc">' . esc_html( $desc ) . '</p>' : '' )
					. self::options_html( $i ) . '</div></li>';
			}
			$out .= '</ul></section>';
		}
		$note = Settings::get( 'tax.small_food_rule' ) ? View::t( 'Prices are before tax; the price with 13% HST is shown beside each. Food and drinks totalling $4 or less pay 5% GST only.' ) : View::t( 'Prices are before tax; the price with 13% HST is shown beside each.' );
		return $out . '<p class="empire-small empire-muted">' . esc_html( $note ) . '</p><div class="empire-row">' . self::order_cta() . '</div></div>';
	}
}
