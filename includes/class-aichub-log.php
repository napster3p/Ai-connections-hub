<?php
/**
 * Activity log of what AI connections did.
 *
 * @package AI_Connections_Hub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Log storage.
 */
class AICHUB_Log {

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'aichub_log';
	}

	/**
	 * Create or update the table.
	 */
	public static function create_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$table   = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			connection_id bigint(20) unsigned NOT NULL DEFAULT 0,
			channel varchar(10) NOT NULL DEFAULT 'rest',
			action varchar(20) NOT NULL DEFAULT '',
			resource varchar(64) NOT NULL DEFAULT '',
			object_id bigint(20) unsigned NULL DEFAULT NULL,
			result smallint(5) unsigned NOT NULL DEFAULT 200,
			message varchar(255) NOT NULL DEFAULT '',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY connection_id (connection_id),
			KEY created_at (created_at)
			) {$charset};"
		);
	}

	/**
	 * Add an entry.
	 *
	 * @param int    $connection_id Connection.
	 * @param string $channel       rest|mcp.
	 * @param string $action        list|get|create|update|denied|auth.
	 * @param string $resource_key  Resource key.
	 * @param int    $object_id     Item id.
	 * @param int    $result        HTTP-like status.
	 * @param string $message       Short note.
	 */
	public static function add( $connection_id, $channel, $action, $resource_key, $object_id, $result, $message = '' ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			self::table(),
			array(
				'connection_id' => (int) $connection_id,
				'channel'       => substr( sanitize_key( $channel ), 0, 10 ),
				'action'        => substr( sanitize_key( $action ), 0, 20 ),
				'resource'      => substr( sanitize_key( $resource_key ), 0, 64 ),
				'object_id'     => $object_id ? (int) $object_id : null,
				'result'        => (int) $result,
				'message'       => substr( sanitize_text_field( $message ), 0, 255 ),
				'created_at'    => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * Recent entries.
	 *
	 * @param int $limit         Rows.
	 * @param int $connection_id Optional filter.
	 * @return array
	 */
	public static function recent( $limit = 100, $connection_id = 0 ) {
		global $wpdb;
		if ( $connection_id ) {
			return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE connection_id = %d ORDER BY id DESC LIMIT %d', self::table(), $connection_id, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', self::table(), $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Count of requests in the last day.
	 *
	 * @return int
	 */
	public static function count_last_day() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at > %s', self::table(), gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Delete entries older than the retention setting.
	 */
	public static function cleanup() {
		global $wpdb;
		$days = max( 1, (int) aichub_setting( 'log_retention', 30 ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', self::table(), gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Delete everything.
	 */
	public static function clear() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	}
}
