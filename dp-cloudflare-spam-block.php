<?php
/**
 * Plugin Name:       Comment Spam → Cloudflare Block
 * Plugin URI:        https://duellingpixels.com/
 * Description:       When a comment is marked as spam, the commenter's IP is added to a Cloudflare IP Access Rule (Block), stopping them at Cloudflare's edge. Built to complement WP fail2ban on Cloudflare-proxied sites.
 * Version:           1.0.0
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            Duelling Pixels
 * Author URI:        https://duellingpixels.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dp-cloudflare-spam-block
 *
 * @package DP\CommentSpamCloudflare
 */

declare( strict_types=1 );

namespace DP\CommentSpamCloudflare;

defined( 'ABSPATH' ) || exit;

define( 'DPCSB_VERSION', '1.0.0' );
define( 'DPCSB_FILE', __FILE__ );
define( 'DPCSB_DIR', plugin_dir_path( __FILE__ ) );
define( 'DPCSB_URL', plugin_dir_url( __FILE__ ) );
define( 'DPCSB_OPTION', 'dpcsb_settings' );
define( 'DPCSB_CRON_HOOK', 'dpcsb_prune_expired' );

require_once DPCSB_DIR . 'includes/class-store.php';
require_once DPCSB_DIR . 'includes/class-cloudflare-client.php';
require_once DPCSB_DIR . 'includes/class-settings.php';
require_once DPCSB_DIR . 'includes/class-spam-handler.php';
require_once DPCSB_DIR . 'includes/class-blocklist-screen.php';
require_once DPCSB_DIR . 'includes/class-cron.php';
require_once DPCSB_DIR . 'includes/class-plugin.php';

/**
 * Boot the plugin.
 */
function dpcsb(): Plugin {
	static $instance = null;
	if ( null === $instance ) {
		$instance = new Plugin();
	}
	return $instance;
}

add_action( 'plugins_loaded', __NAMESPACE__ . '\\dpcsb' );

// Lifecycle hooks must be registered against the main file, at file scope.
register_activation_hook( __FILE__, array( Store::class, 'install' ) );
register_activation_hook( __FILE__, array( Cron::class, 'schedule' ) );
register_deactivation_hook( __FILE__, array( Cron::class, 'unschedule' ) );
