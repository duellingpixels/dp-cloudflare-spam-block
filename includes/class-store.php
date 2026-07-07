<?php
/**
 * Persistence for blocked IPs.
 *
 * @package DP\CommentSpamCloudflare
 */

declare( strict_types=1 );

namespace DP\CommentSpamCloudflare;

defined( 'ABSPATH' ) || exit;

/**
 * Thin data-access layer over a dedicated table of Cloudflare blocks.
 *
 * One row per IP we have asked Cloudflare to block, so we can (a) avoid
 * duplicate API calls, (b) show them in the admin, and (c) unblock/prune them.
 */
class Store {

	/**
	 * Fully-qualified table name.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'dpcsb_blocks';
	}

	/**
	 * Create/upgrade the table. Runs on activation.
	 */
	public static function install(): void {
		global $wpdb;

		$table           = self::table();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			ip VARBINARY(16) NOT NULL,
			ip_text VARCHAR(45) NOT NULL,
			cf_rule_id VARCHAR(64) NOT NULL DEFAULT '',
			comment_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			source VARCHAR(20) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY ip (ip),
			KEY created_at (created_at)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( 'dpcsb_db_version', '1' );
	}

	/**
	 * Is this IP already recorded as blocked?
	 */
	public static function exists( string $ip ): bool {
		global $wpdb;
		$packed = @inet_pton( $ip );
		if ( false === $packed ) {
			return false;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
		$found = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE ip = %s", $packed ) );
		return null !== $found;
	}

	/**
	 * Record a new block. Returns the row id or 0 on failure.
	 */
	public static function add( string $ip, string $cf_rule_id, int $comment_id, string $source ): int {
		global $wpdb;
		$packed = @inet_pton( $ip );
		if ( false === $packed ) {
			return 0;
		}
		$ok = $wpdb->insert(
			self::table(),
			array(
				'ip'         => $packed,
				'ip_text'    => $ip,
				'cf_rule_id' => $cf_rule_id,
				'comment_id' => $comment_id,
				'source'     => $source,
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Fetch a single row by id.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		return $row ?: null;
	}

	/**
	 * Delete a row by id.
	 */
	public static function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Total number of blocks.
	 */
	public static function count(): int {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	/**
	 * Page of blocks, newest first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function page( int $per_page, int $offset ): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT %d OFFSET %d", $per_page, $offset ),
			ARRAY_A
		);
		return $rows ?: array();
	}

	/**
	 * Rows created before a cutoff (UTC 'Y-m-d H:i:s'), for pruning.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function older_than( string $cutoff_utc ): array {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE created_at < %s", $cutoff_utc ),
			ARRAY_A
		);
		return $rows ?: array();
	}

	/**
	 * Drop the table entirely (used by uninstall).
	 */
	public static function drop(): void {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
		delete_option( 'dpcsb_db_version' );
	}
}
