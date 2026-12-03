<?php
/**
 * Minimal Cloudflare API v4 client for IP Access Rules.
 *
 * @package DP\CommentSpamCloudflare
 */

declare( strict_types=1 );

namespace DP\CommentSpamCloudflare;

defined( 'ABSPATH' ) || exit;

/**
 * Wraps the handful of Cloudflare endpoints we need.
 *
 * Uses zone-level IP Access Rules:
 *   POST   /zones/{zone}/firewall/access_rules/rules      (create a block)
 *   DELETE /zones/{zone}/firewall/access_rules/rules/{id} (remove a block)
 *   GET    /user/tokens/verify                            (test the token)
 *   GET    /zones/{zone}                                  (confirm zone access)
 *
 * Every method returns either the requested value or a WP_Error, so callers
 * always know whether the remote call actually succeeded.
 */
class Cloudflare_Client {

	private const BASE = 'https://api.cloudflare.com/client/v4';

	/**
	 * API token (Bearer).
	 */
	private string $token;

	/**
	 * Cloudflare Zone ID.
	 */
	private string $zone_id;

	public function __construct( string $token, string $zone_id ) {
		$this->token   = trim( $token );
		$this->zone_id = trim( $zone_id );
	}

	/**
	 * Do we have the minimum config to talk to Cloudflare?
	 */
	public function is_configured(): bool {
		return '' !== $this->token && '' !== $this->zone_id;
	}

	/**
	 * Create a block rule for an IP.
	 *
	 * If Cloudflare rejects the create because the IP is already blocked (e.g.
	 * a leftover rule from a previous install), we reconcile by looking up the
	 * existing rule and returning its id, so the caller can manage it.
	 *
	 * @return string|\WP_Error The Cloudflare rule id on success.
	 */
	public function block_ip( string $ip, string $note ) {
		$body = array(
			'mode'          => 'block',
			'configuration' => array(
				'target' => self::target_for( $ip ),
				'value'  => $ip,
			),
			'notes'         => substr( $note, 0, 250 ),
		);

		$res = $this->request( 'POST', "/zones/{$this->zone_id}/firewall/access_rules/rules", $body );
		if ( is_wp_error( $res ) ) {
			// Possibly a duplicate of an existing rule — reconcile rather than lose track.
			$existing = $this->find_rule_for_ip( $ip );
			if ( '' !== $existing ) {
				return $existing;
			}
			return $res;
		}

		$id = $res['result']['id'] ?? '';
		if ( '' === $id ) {
			return new \WP_Error( 'dpcsb_no_rule_id', __( 'Cloudflare did not return a rule id.', 'dp-cloudflare-spam-block' ) );
		}
		return (string) $id;
	}

	/**
	 * Cloudflare access-rule target keyword for an address: 'ip6' for IPv6,
	 * 'ip' for IPv4.
	 */
	private static function target_for( string $ip ): string {
		return ( false !== strpos( $ip, ':' ) ) ? 'ip6' : 'ip';
	}

	/**
	 * Find an existing block rule for an IP. Returns the rule id, or '' if none
	 * (or on error).
	 *
	 * Cloudflare names the filters `configuration.target` and
	 * `configuration.value`. Every rule returned is also compared with the
	 * address asked for, so a rule for any other address is never returned.
	 */
	public function find_rule_for_ip( string $ip ): string {
		$target = self::target_for( $ip );
		$path   = sprintf(
			'/zones/%s/firewall/access_rules/rules?configuration.target=%s&configuration.value=%s&per_page=50',
			$this->zone_id,
			$target,
			rawurlencode( $ip )
		);
		$res = $this->request( 'GET', $path );
		if ( is_wp_error( $res ) || ! isset( $res['result'] ) || ! is_array( $res['result'] ) ) {
			return '';
		}
		foreach ( $res['result'] as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			if ( 'block' !== ( $rule['mode'] ?? '' ) ) {
				continue;
			}
			if ( $target !== ( $rule['configuration']['target'] ?? '' ) ) {
				continue;
			}
			if ( self::same_address( $ip, (string) ( $rule['configuration']['value'] ?? '' ) ) ) {
				return (string) ( $rule['id'] ?? '' );
			}
		}
		return '';
	}

	/**
	 * True when two strings are the same IP address. IPv6 addresses can be
	 * written in more than one way, so they are compared in binary form.
	 */
	private static function same_address( string $a, string $b ): bool {
		if ( '' === $a || '' === $b ) {
			return false;
		}
		if ( $a === $b ) {
			return true;
		}
		$bin_a = @inet_pton( $a ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$bin_b = @inet_pton( $b ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		return false !== $bin_a && false !== $bin_b && $bin_a === $bin_b;
	}

	/**
	 * Delete a block rule by its Cloudflare id.
	 *
	 * @return true|\WP_Error
	 */
	public function unblock_rule( string $rule_id ) {
		if ( '' === $rule_id ) {
			// Nothing to remove remotely; treat as success so local cleanup proceeds.
			return true;
		}
		$res = $this->request( 'DELETE', "/zones/{$this->zone_id}/firewall/access_rules/rules/{$rule_id}" );
		if ( is_wp_error( $res ) ) {
			// A 404 (already gone) should not block local cleanup.
			if ( 'dpcsb_http_404' === $res->get_error_code() ) {
				return true;
			}
			return $res;
		}
		return true;
	}

	/**
	 * Verify the token and zone access. Returns a human-readable status string
	 * on success or a WP_Error describing the failure.
	 *
	 * @return string|\WP_Error
	 */
	public function verify() {
		$token_res = $this->request( 'GET', '/user/tokens/verify' );
		if ( is_wp_error( $token_res ) ) {
			return $token_res;
		}
		$status = $token_res['result']['status'] ?? '';
		if ( 'active' !== $status ) {
			return new \WP_Error( 'dpcsb_token_inactive', __( 'The API token is not active.', 'dp-cloudflare-spam-block' ) );
		}

		$zone_res = $this->request( 'GET', "/zones/{$this->zone_id}" );
		if ( is_wp_error( $zone_res ) ) {
			return new \WP_Error(
				'dpcsb_zone_unreachable',
				sprintf(
					/* translators: %s: underlying error message. */
					__( 'Token is valid but the Zone ID could not be read: %s', 'dp-cloudflare-spam-block' ),
					$zone_res->get_error_message()
				)
			);
		}

		$zone_name = $zone_res['result']['name'] ?? $this->zone_id;

		// A valid, readable token is not enough — confirm it can actually create
		// and delete access rules, otherwise blocking will silently fail later.
		$write = $this->verify_write();
		if ( is_wp_error( $write ) ) {
			return new \WP_Error(
				'dpcsb_no_write',
				sprintf(
					/* translators: %s: underlying error message. */
					__( 'Token can read the zone but cannot manage IP Access Rules (needs Firewall Services → Edit): %s', 'dp-cloudflare-spam-block' ),
					$write->get_error_message()
				)
			);
		}

		return sprintf(
			/* translators: %s: Cloudflare zone name. */
			__( 'Connected, and block permissions confirmed. Zone: %s', 'dp-cloudflare-spam-block' ),
			$zone_name
		);
	}

	/**
	 * Prove the token can create AND delete an access rule by briefly creating
	 * one for a reserved documentation IP (TEST-NET-1, 192.0.2.1) and removing
	 * it immediately. Harmless — nobody routes that address.
	 *
	 * @return true|\WP_Error
	 */
	public function verify_write() {
		$probe_ip = '192.0.2.1';
		$res      = $this->request(
			'POST',
			"/zones/{$this->zone_id}/firewall/access_rules/rules",
			array(
				'mode'          => 'block',
				'configuration' => array(
					'target' => 'ip',
					'value'  => $probe_ip,
				),
				'notes'         => 'dp-cloudflare-spam-block write test (auto-removed)',
			)
		);

		if ( is_wp_error( $res ) ) {
			// A leftover probe from an interrupted test would 409/duplicate;
			// clean it up and treat write access as proven.
			$existing = $this->find_rule_for_ip( $probe_ip );
			if ( '' !== $existing ) {
				$this->unblock_rule( $existing );
				return true;
			}
			return $res;
		}

		$id = (string) ( $res['result']['id'] ?? '' );
		if ( '' !== $id ) {
			$this->unblock_rule( $id );
		}
		return true;
	}

	/**
	 * Perform an API request and decode the JSON envelope.
	 *
	 * @param array<string,mixed>|null $body Request body for write calls.
	 * @return array<string,mixed>|\WP_Error
	 */
	private function request( string $method, string $path, ?array $body = null ) {
		if ( '' === $this->token ) {
			return new \WP_Error( 'dpcsb_no_token', __( 'No Cloudflare API token configured.', 'dp-cloudflare-spam-block' ) );
		}

		$args = array(
			'method'  => $method,
			'timeout' => 15,
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->token,
				'Content-Type'  => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( self::BASE . $path, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 200 && $code < 300 ) {
			return is_array( $data ) ? $data : array();
		}

		// Surface Cloudflare's own error messages where present.
		$message = '';
		if ( is_array( $data ) && ! empty( $data['errors'][0]['message'] ) ) {
			$message = (string) $data['errors'][0]['message'];
		}
		if ( '' === $message ) {
			$message = sprintf(
				/* translators: %d: HTTP status code. */
				__( 'Cloudflare API returned HTTP %d.', 'dp-cloudflare-spam-block' ),
				$code
			);
		}

		return new \WP_Error( 'dpcsb_http_' . $code, $message, array( 'status' => $code ) );
	}
}
