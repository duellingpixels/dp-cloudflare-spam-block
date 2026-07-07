<?php
/**
 * Daily pruning of expired blocks.
 *
 * @package DP\CommentSpamCloudflare
 */

declare( strict_types=1 );

namespace DP\CommentSpamCloudflare;

defined( 'ABSPATH' ) || exit;

/**
 * Removes blocks older than the configured retention window, at Cloudflare and
 * locally. Disabled when retention is 0 (keep forever).
 */
class Cron {

	/**
	 * Register the recurring event handler.
	 */
	public function hooks(): void {
		add_action( DPCSB_CRON_HOOK, array( $this, 'run' ) );
		// Self-heal the schedule if it went missing (e.g. after a migration).
		if ( ! wp_next_scheduled( DPCSB_CRON_HOOK ) ) {
			self::schedule();
		}
	}

	/**
	 * Schedule the daily event.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( DPCSB_CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', DPCSB_CRON_HOOK );
		}
	}

	/**
	 * Clear the scheduled event (on deactivation).
	 */
	public static function unschedule(): void {
		$timestamp = wp_next_scheduled( DPCSB_CRON_HOOK );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, DPCSB_CRON_HOOK );
		}
	}

	/**
	 * Prune expired blocks.
	 */
	public function run(): void {
		$settings  = Settings::get();
		$retention = (int) $settings['retention_days'];
		if ( $retention <= 0 ) {
			return; // Keep forever.
		}

		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $retention * DAY_IN_SECONDS ) );
		$rows   = Store::older_than( $cutoff );
		if ( empty( $rows ) ) {
			return;
		}

		$client = Settings::client();
		foreach ( $rows as $row ) {
			// If we cannot reach Cloudflare, keep the local record so we retry
			// next run rather than silently losing track of the rule.
			$result = $client->unblock_rule( (string) $row['cf_rule_id'] );
			if ( is_wp_error( $result ) ) {
				continue;
			}
			Store::delete( (int) $row['id'] );
		}
	}
}
