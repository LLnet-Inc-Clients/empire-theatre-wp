<?php
/**
 * Money and Ontario sales tax. All amounts are integer cents.
 *
 * @package Empire
 */

namespace Empire\Util;

use Empire\Settings;

defined( 'ABSPATH' ) || exit;

final class Money {

	/** "12.39", "$12.39", 12.39 or 1239 (int cents) → 1239. Null when not a price. */
	public static function to_cents( $value ): ?int {
		if ( is_int( $value ) ) {
			return $value >= 0 ? $value : null;
		}
		if ( is_float( $value ) ) {
			return $value >= 0 ? (int) round( $value * 100 ) : null;
		}
		$s = trim( str_replace( array( '$', ',', ' ' ), array( '', '.', '' ), (string) $value ) );
		if ( ! preg_match( '/^\d+(\.\d{1,2})?$/', $s ) ) {
			return null;
		}
		return (int) round( (float) $s * 100 );
	}

	public static function format( ?int $cents, string $lang = 'en' ): string {
		if ( null === $cents ) {
			return 'fr' === $lang ? 'Prix à confirmer' : 'Price TBC';
		}
		$n = number_format( $cents / 100, 2, 'fr' === $lang ? ',' : '.', 'fr' === $lang ? ' ' : ',' );
		return 'fr' === $lang ? $n . ' $' : '$' . $n;
	}

	/** Tax on an amount at a rate, rounded half up to the cent. */
	public static function tax( int $cents, float $rate ): int {
		return (int) round( $cents * $rate, 0, PHP_ROUND_HALF_UP );
	}

	/**
	 * Before-tax price shown for a tax-included till price, rounded up to the
	 * cent the way the theatre's price board does ($14 → $12.39, $11 → $9.74).
	 */
	public static function before_hst( int $total_cents ): int {
		return (int) ceil( round( $total_cents / ( 1 + (float) Settings::get( 'tax.hst_rate', 0.13 ) ), 4 ) );
	}

	/** Ticket or any non-food amount: always full HST. */
	public static function with_hst( int $cents ): int {
		return $cents + self::tax( $cents, (float) Settings::get( 'tax.hst_rate', 0.13 ) );
	}

	/**
	 * Tax for a food bill. Ontario's point-of-sale rebate removes the provincial
	 * part when qualifying prepared food and drinks total $4.00 or less.
	 *
	 * @param int $food_cents     Subtotal of items in tax class "food".
	 * @param int $standard_cents Subtotal of anything else.
	 * @return array{tax:int,note:string}
	 */
	public static function bill_tax( int $food_cents, int $standard_cents = 0 ): array {
		$hst   = (float) Settings::get( 'tax.hst_rate', 0.13 );
		$gst   = (float) Settings::get( 'tax.gst_rate', 0.05 );
		$rule  = (bool) Settings::get( 'tax.small_food_rule', true );
		$limit = (int) Settings::get( 'tax.small_food_limit', 400 );

		if ( $rule && $food_cents > 0 && $food_cents <= $limit ) {
			return array(
				'tax'  => self::tax( $food_cents, $gst ) + self::tax( $standard_cents, $hst ),
				'note' => 'GST only on food $4 or less',
			);
		}
		return array(
			'tax'  => self::tax( $food_cents + $standard_cents, $hst ),
			'note' => 'HST 13%',
		);
	}

	/** Shelf price shown with tax, as if bought on its own. */
	public static function item_with_tax( int $cents, string $tax_class = 'food' ): int {
		$t = 'food' === $tax_class ? self::bill_tax( $cents ) : self::bill_tax( 0, $cents );
		return $cents + $t['tax'];
	}
}
