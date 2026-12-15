<?php
/**
 * Registers the empire/* abilities.
 *
 * Every ability: a narrow job, a strict input schema, a capability check, and
 * an audit-log entry for each change. Write abilities that publish take
 * `dry_run`, so Claude can read the result back to the owner before saving.
 *
 * @package Empire
 */

namespace Empire\Abilities;

use Empire\Audit;

defined( 'ABSPATH' ) || exit;

final class Registry {

	public const CATEGORY = 'empire';

	public static function register(): void {
		add_action( 'wp_abilities_api_categories_init', array( self::class, 'category' ) );
		add_action( 'wp_abilities_api_init', array( self::class, 'abilities' ) );
	}

	public static function category(): void {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => 'Empire Theatre',
				'description' => 'Films, showtimes, menu, hours, notices and orders for Empire Theatre Cochrane.',
			)
		);
	}

	/** All definitions, keyed by ability name. */
	public static function definitions(): array {
		return array_merge(
			SiteAbilities::defs(),
			FilmAbilities::defs(),
			MenuAbilities::defs(),
			OrderAbilities::defs()
		);
	}

	public static function abilities(): void {
		foreach ( self::definitions() as $name => $d ) {
			$annotations = array(
				'readonly'    => ! empty( $d['readonly'] ),
				'destructive' => ! empty( $d['destructive'] ),
				'idempotent'  => ! empty( $d['idempotent'] ) || ! empty( $d['readonly'] ),
			);
			wp_register_ability(
				$name,
				array(
					'label'                 => $d['label'],
					'description'           => $d['description'],
					'category'              => self::CATEGORY,
					'required_capabilities' => array( $d['cap'] ?? 'empire_manage' ),
					'input_schema'          => S::object( $d['input'] ?? array(), $d['required'] ?? array() ),
					'execute_callback'      => self::wrap( $name, $d['run'] ),
					'meta'                  => array(
						'annotations'  => $annotations,
						'public'       => true,
						'show_in_rest' => true,
					),
				)
			);
		}
	}

	private static function wrap( string $name, callable $run ): \Closure {
		return static function ( $input = null ) use ( $name, $run ) {
			Audit::$source = 'ability';
			try {
				return $run( is_array( $input ) ? $input : array() );
			} catch ( \Throwable $e ) {
				return new \WP_Error( 'empire_failed', $name . ': ' . $e->getMessage() );
			}
		};
	}
}
