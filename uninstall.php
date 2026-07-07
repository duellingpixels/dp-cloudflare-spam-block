<?php
/**
 * Uninstall cleanup.
 *
 * Removes the plugin's option and database table. It intentionally does NOT
 * delete existing block rules at Cloudflare — those are managed in the
 * Cloudflare dashboard and should outlive an accidental plugin removal.
 *
 * @package DP\CommentSpamCloudflare
 */

declare( strict_types=1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'dpcsb_settings' );
delete_option( 'dpcsb_db_version' );

$timestamp = wp_next_scheduled( 'dpcsb_prune_expired' );
if ( $timestamp ) {
	wp_unschedule_event( $timestamp, 'dpcsb_prune_expired' );
}

global $wpdb;
$table = $wpdb->prefix . 'dpcsb_blocks';
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed internal table name.
$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
