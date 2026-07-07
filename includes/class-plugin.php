<?php
/**
 * Main plugin orchestrator.
 *
 * @package DP\CommentSpamCloudflare
 */

declare( strict_types=1 );

namespace DP\CommentSpamCloudflare;

defined( 'ABSPATH' ) || exit;

/**
 * Instantiates the components and wires their hooks.
 */
class Plugin {

	private Settings $settings;
	private Spam_Handler $spam_handler;
	private Blocklist_Screen $blocklist;
	private Cron $cron;

	public function __construct() {
		$this->settings     = new Settings();
		$this->spam_handler = new Spam_Handler();
		$this->blocklist    = new Blocklist_Screen();
		$this->cron         = new Cron();

		$this->settings->hooks();
		$this->spam_handler->hooks();
		$this->blocklist->hooks();
		$this->cron->hooks();

		add_action( 'init', array( $this, 'load_textdomain' ) );
		add_action( 'admin_notices', array( $this->settings, 'maybe_show_test_notice' ) );
		add_action( 'admin_notices', array( $this->blocklist, 'maybe_show_notice' ) );
		add_action( 'admin_notices', array( $this, 'maybe_config_nag' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( DPCSB_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Load translations.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'dp-cloudflare-spam-block', false, dirname( plugin_basename( DPCSB_FILE ) ) . '/languages' );
	}

	/**
	 * Nudge the admin to finish setup when enabled but unconfigured.
	 */
	public function maybe_config_nag(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s = Settings::get();
		if ( empty( $s['enabled'] ) ) {
			return;
		}
		if ( Settings::client()->is_configured() ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && 'settings_page_dp-cloudflare-spam-block' === $screen->id ) {
			return; // Don't nag on the settings page itself.
		}
		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'Comment Spam → Cloudflare Block is enabled but missing its API token or Zone ID.', 'dp-cloudflare-spam-block' ),
			esc_url( admin_url( 'options-general.php?page=dp-cloudflare-spam-block' ) ),
			esc_html__( 'Finish setup', 'dp-cloudflare-spam-block' )
		);
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param array<int,string> $links Existing links.
	 * @return array<int,string>
	 */
	public function action_links( array $links ): array {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'options-general.php?page=dp-cloudflare-spam-block' ) ),
			esc_html__( 'Settings', 'dp-cloudflare-spam-block' )
		);
		array_unshift( $links, $settings_link );
		return $links;
	}
}
