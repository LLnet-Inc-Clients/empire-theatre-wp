<?php
/**
 * A record of every change made through abilities, the order desk or REST.
 *
 * @package Empire
 */

namespace Empire;

defined( 'ABSPATH' ) || exit;

final class Audit {

	public static string $source = 'admin';

	public static function log( string $action, string $object_type, int $object_id, string $summary, array $data = array() ): void {
		global $wpdb;
		$wpdb->insert(
			Install::table( 'audit' ),
			array(
				'created_at'  => current_time( 'mysql', true ),
				'user_id'     => get_current_user_id(),
				'source'      => self::$source,
				'action'      => substr( $action, 0, 60 ),
				'object_type' => substr( $object_type, 0, 30 ),
				'object_id'   => $object_id,
				'summary'     => mb_substr( $summary, 0, 255 ),
				'data'        => $data ? wp_json_encode( $data ) : null,
			)
		);
	}

	/** Newest first. */
	public static function recent( int $limit = 50, string $object_type = '', int $object_id = 0 ): array {
		global $wpdb;
		$table = Install::table( 'audit' );
		$where = '1=1';
		$args  = array();
		if ( $object_type ) {
			$where .= ' AND object_type = %s';
			$args[] = $object_type;
		}
		if ( $object_id ) {
			$where .= ' AND object_id = %d';
			$args[] = $object_id;
		}
		$args[] = max( 1, min( 200, $limit ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, created_at, user_id, source, action, object_type, object_id, summary FROM $table WHERE $where ORDER BY id DESC LIMIT %d", $args ), ARRAY_A );
		foreach ( $rows as &$row ) {
			$row['id']        = (int) $row['id'];
			$row['user_id']   = (int) $row['user_id'];
			$row['object_id'] = (int) $row['object_id'];
			$row['when']      = get_date_from_gmt( $row['created_at'], 'Y-m-d H:i' );
			unset( $row['created_at'] );
		}
		return $rows;
	}
}
