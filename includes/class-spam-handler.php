<?php
/**
 * Turns "comment marked as spam" into a Cloudflare block.
 *
 * @package DP\CommentSpamCloudflare
 */

declare( strict_types=1 );

namespace DP\CommentSpamCloudflare;

defined( 'ABSPATH' ) || exit;

/**
 * Listens on the same comment events WP fail2ban uses and blocks the IP.
 */
class Spam_Handler {

	/**
	 * Register comment hooks.
	 */
	public function hooks(): void {
		// Born-spam: a new comment inserted with 'spam' status (e.g. Akismet).
		add_action( 'comment_post', array( $this, 'on_comment_post' ), 20, 2 );
		// Status change to spam: manual "mark as spam", or Akismet recheck.
		add_action( 'transition_comment_status', array( $this, 'on_transition' ), 20, 3 );
	}

	/**
	 * @param int        $comment_id      New comment id.
	 * @param int|string $comment_approved 1, 0, or 'spam'.
	 */
	public function on_comment_post( $comment_id, $comment_approved ): void {
		if ( 'spam' === $comment_approved ) {
			$this->handle( (int) $comment_id, 'auto' );
		}
	}

	/**
	 * @param string      $new_status New status.
	 * @param string      $old_status Old status.
	 * @param \WP_Comment $comment    Comment object.
	 */
	public function on_transition( $new_status, $old_status, $comment ): void {
		if ( 'spam' !== $new_status ) {
			return;
		}
		// In "auto only" mode we ignore status transitions (which include manual
		// mark-as-spam) and rely solely on born-spam via comment_post.
		if ( 'auto' === Settings::get()['trigger_mode'] ) {
			return;
		}
		$this->handle( (int) $comment->comment_ID, 'manual' );
	}

	/**
	 * Core routine: validate, dedupe, call Cloudflare, record.
	 */
	private function handle( int $comment_id, string $source ): void {
		$settings = Settings::get();
		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		$comment = get_comment( $comment_id );
		if ( ! $comment instanceof \WP_Comment ) {
			return;
		}

		$ip = trim( (string) $comment->comment_author_IP );
		if ( ! $this->is_blockable_ip( $ip ) ) {
			return;
		}

		/**
		 * Allow integrators to veto a block (e.g. an internal allow-list).
		 *
		 * @param bool        $should_block Whether to proceed.
		 * @param string      $ip           The IP under consideration.
		 * @param \WP_Comment $comment      The spam comment.
		 */
		if ( ! apply_filters( 'dpcsb_should_block', true, $ip, $comment ) ) {
			return;
		}

		if ( Store::exists( $ip ) ) {
			return; // Already blocked — avoid duplicate API calls.
		}

		$client = Settings::client();
		if ( ! $client->is_configured() ) {
			$this->log( 'Skipped: Cloudflare token/zone not configured.' );
			return;
		}

		$note   = sprintf(
			'Spam comment #%d on %s via %s [%s]',
			$comment_id,
			wp_parse_url( home_url(), PHP_URL_HOST ) ?: 'site',
			$source,
			gmdate( 'Y-m-d' )
		);
		$result = $client->block_ip( $ip, $note );

		if ( is_wp_error( $result ) ) {
			$this->log( 'Cloudflare block failed for ' . $ip . ': ' . $result->get_error_message() );
			return;
		}

		Store::add( $ip, (string) $result, $comment_id, $source );

		/**
		 * Fires after an IP has been successfully blocked at Cloudflare.
		 *
		 * @param string $ip         The blocked IP.
		 * @param string $rule_id    Cloudflare rule id.
		 * @param int    $comment_id The originating comment.
		 */
		do_action( 'dpcsb_ip_blocked', $ip, (string) $result, $comment_id );
	}

	/**
	 * A blockable IP is a syntactically valid, non-private, non-reserved,
	 * public address that is not this server itself.
	 */
	private function is_blockable_ip( string $ip ): bool {
		if ( '' === $ip ) {
			return false;
		}
		$valid = filter_var(
			$ip,
			FILTER_VALIDATE_IP,
			FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
		);
		if ( false === $valid ) {
			return false;
		}
		// Never block the server's own address.
		$self = (string) ( $_SERVER['SERVER_ADDR'] ?? '' );
		if ( '' !== $self && $ip === $self ) {
			return false;
		}
		// Never block Cloudflare's own edge IPs. If the origin isn't restoring the
		// real visitor IP, comment_author_IP would be a Cloudflare address, and
		// blocking it would blackhole legitimate traffic. Refuse outright.
		if ( $this->is_cloudflare_ip( $ip ) ) {
			$this->log( 'Refused to block ' . $ip . ' — looks like a Cloudflare edge IP. Is real-IP restoration configured on the origin?' );
			return false;
		}
		return true;
	}

	/**
	 * Published Cloudflare IP ranges (https://www.cloudflare.com/ips/).
	 * Filterable so they can be refreshed without a plugin update.
	 *
	 * @return array<int,string>
	 */
	private function cloudflare_ranges(): array {
		$ranges = array(
			// IPv4.
			'173.245.48.0/20',
			'103.21.244.0/22',
			'103.22.200.0/22',
			'103.31.4.0/22',
			'141.101.64.0/18',
			'108.162.192.0/18',
			'190.93.240.0/20',
			'188.114.96.0/20',
			'197.234.240.0/22',
			'198.41.128.0/17',
			'162.158.0.0/15',
			'104.16.0.0/13',
			'104.24.0.0/14',
			'172.64.0.0/13',
			'131.0.72.0/22',
			// IPv6.
			'2400:cb00::/32',
			'2606:4700::/32',
			'2803:f800::/32',
			'2405:b500::/32',
			'2405:8100::/32',
			'2a06:98c0::/29',
			'2c0f:f248::/32',
		);
		/**
		 * Filter the Cloudflare ranges used for the safety guard.
		 *
		 * @param array<int,string> $ranges CIDR strings.
		 */
		return (array) apply_filters( 'dpcsb_cloudflare_ranges', $ranges );
	}

	/**
	 * Is the IP within any Cloudflare range?
	 */
	private function is_cloudflare_ip( string $ip ): bool {
		foreach ( $this->cloudflare_ranges() as $cidr ) {
			if ( $this->ip_in_cidr( $ip, $cidr ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * CIDR membership test for IPv4 and IPv6, via packed-binary prefix compare.
	 */
	private function ip_in_cidr( string $ip, string $cidr ): bool {
		if ( false === strpos( $cidr, '/' ) ) {
			return false;
		}
		list( $subnet, $bits ) = explode( '/', $cidr, 2 );
		$bits                  = (int) $bits;

		$ip_bin  = @inet_pton( $ip );
		$net_bin = @inet_pton( $subnet );
		if ( false === $ip_bin || false === $net_bin || strlen( $ip_bin ) !== strlen( $net_bin ) ) {
			return false; // Invalid, or different address families.
		}

		$whole = intdiv( $bits, 8 );
		$rem   = $bits % 8;

		if ( $whole > 0 && strncmp( $ip_bin, $net_bin, $whole ) !== 0 ) {
			return false;
		}
		if ( $rem > 0 ) {
			$mask = chr( ( 0xff << ( 8 - $rem ) ) & 0xff );
			if ( ( ord( $ip_bin[ $whole ] ) & ord( $mask ) ) !== ( ord( $net_bin[ $whole ] ) & ord( $mask ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Write to the PHP error log when WP_DEBUG logging is on.
	 */
	private function log( string $message ): void {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( '[dp-cloudflare-spam-block] ' . $message );
		}
	}
}
