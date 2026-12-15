<?php
/**
 * Small JSON-schema builders for ability inputs.
 *
 * @package Empire
 */

namespace Empire\Abilities;

defined( 'ABSPATH' ) || exit;

final class S {

	public static function object( array $props, array $required = array() ): array {
		$schema = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'default'              => array(),
		);
		if ( $props ) {
			$schema['properties'] = $props;
		}
		if ( $required ) {
			$schema['required'] = $required;
		}
		return $schema;
	}

	public static function str( string $desc, array $extra = array() ): array {
		return array_merge( array( 'type' => 'string', 'description' => $desc ), $extra );
	}

	public static function text( string $desc, int $max = 5000 ): array {
		return array( 'type' => 'string', 'description' => $desc, 'maxLength' => $max );
	}

	public static function int( string $desc, array $extra = array() ): array {
		return array_merge( array( 'type' => 'integer', 'description' => $desc ), $extra );
	}

	public static function bool( string $desc ): array {
		return array( 'type' => 'boolean', 'description' => $desc );
	}

	public static function enum( string $desc, array $values ): array {
		return array( 'type' => 'string', 'enum' => $values, 'description' => $desc );
	}

	public static function date( string $desc ): array {
		return array( 'type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$', 'description' => $desc . ' (YYYY-MM-DD)' );
	}

	public static function datetime( string $desc ): array {
		return array( 'type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$', 'description' => $desc . ' (YYYY-MM-DD HH:MM, theatre time)' );
	}

	public static function hm( string $desc ): array {
		return array( 'type' => 'string', 'pattern' => '^([01]\d|2[0-3]):[0-5]\d$', 'description' => $desc . ' (HH:MM, 24-hour)' );
	}

	public static function ref( string $desc ): array {
		return array( 'type' => array( 'integer', 'string' ), 'description' => $desc );
	}

	public static function price( string $desc ): array {
		return array( 'type' => array( 'number', 'string' ), 'description' => $desc . ' Dollars before tax, e.g. 12.39.' );
	}

	public static function list_of( array $items, string $desc, int $max = 100 ): array {
		return array( 'type' => 'array', 'items' => $items, 'description' => $desc, 'maxItems' => $max );
	}

	public static function strings( string $desc, int $max = 50 ): array {
		return self::list_of( array( 'type' => 'string' ), $desc, $max );
	}

	/** Showtime days: [{date, times[], label?}]. */
	public static function days(): array {
		return self::list_of(
			array(
				'type'                 => 'object',
				'properties'           => array(
					'date'  => self::date( 'Day' ),
					'times' => self::list_of( self::hm( 'Start time' ), 'Start times that day', 12 ),
					'label' => self::str( 'Optional note shown with these times, e.g. "French", "Sensory-friendly".', array( 'maxLength' => 60 ) ),
				),
				'required'             => array( 'date', 'times' ),
				'additionalProperties' => false,
			),
			'Showtimes grouped by day.',
			120
		);
	}

	/** Weekly hours: {mon:[["17:00","22:00"]], ...}. */
	public static function week(): array {
		$range = array(
			'type'     => 'array',
			'items'    => array( 'type' => 'string', 'pattern' => '^([01]\d|2[0-3]):[0-5]\d$' ),
			'minItems' => 2,
			'maxItems' => 2,
		);
		$props = array();
		foreach ( \Empire\Settings::DAYS as $d ) {
			$props[ $d ] = array( 'type' => 'array', 'items' => $range, 'maxItems' => 3, 'description' => 'Open ranges; [] means closed.' );
		}
		return array(
			'type'                 => 'object',
			'properties'           => $props,
			'additionalProperties' => false,
			'description'          => 'Open–close ranges per weekday, e.g. {"fri":[["17:00","23:30"]],"mon":[]}. Days left out keep their current hours.',
		);
	}
}
