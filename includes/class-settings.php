<?php
/**
 * Settings storage, admin page, and connection test.
 *
 * @package DP\CommentSpamCloudflare
 */

declare( strict_types=1 );

namespace DP\CommentSpamCloudflare;

defined( 'ABSPATH' ) || exit;

/**
 * Owns the plugin options and the Settings screen.
 */
class Settings {

	private const GROUP = 'dpcsb_group';
	private const PAGE  = 'dp-cloudflare-spam-block';

	/**
	 * Wire up admin hooks.
	 */
	public function hooks(): void {
		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_dpcsb_test', array( $this, 'handle_test' ) );
	}

	/**
	 * Default option values.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'enabled'        => 1,
			'api_token'      => '',
			'zone_id'        => '',
			'retention_days' => 90,
			'trigger_mode'   => 'all', // 'all' = auto + manual; 'auto' = Akismet/born-spam only.
		);
	}

	/**
	 * Current settings, merged over defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function get(): array {
		$saved = get_option( DPCSB_OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * Effective API token: a wp-config constant wins over the stored option.
	 */
	public static function token(): string {
		if ( defined( 'DPCSB_CF_API_TOKEN' ) && '' !== (string) DPCSB_CF_API_TOKEN ) {
			return (string) DPCSB_CF_API_TOKEN;
		}
		$s = self::get();
		return (string) $s['api_token'];
	}

	/**
	 * Build a client from current settings.
	 */
	public static function client(): Cloudflare_Client {
		$s = self::get();
		return new Cloudflare_Client( self::token(), (string) $s['zone_id'] );
	}

	/**
	 * Register the setting and its sanitiser.
	 */
	public function register(): void {
		register_setting(
			self::GROUP,
			DPCSB_OPTION,
			array( 'sanitize_callback' => array( $this, 'sanitize' ) )
		);
	}

	/**
	 * Sanitise incoming settings.
	 *
	 * @param mixed $input Raw form input.
	 * @return array<string,mixed>
	 */
	public function sanitize( $input ): array {
		$input   = is_array( $input ) ? $input : array();
		$current = self::get();

		$out                   = self::defaults();
		$out['enabled']        = empty( $input['enabled'] ) ? 0 : 1;
		$out['zone_id']        = isset( $input['zone_id'] ) ? sanitize_text_field( $input['zone_id'] ) : '';
		$out['retention_days'] = isset( $input['retention_days'] ) ? max( 0, absint( $input['retention_days'] ) ) : 90;
		$out['trigger_mode']   = ( isset( $input['trigger_mode'] ) && 'auto' === $input['trigger_mode'] ) ? 'auto' : 'all';

		// Token: keep the stored value if the field is blank (so we never wipe it
		// by accident), and never overwrite when a constant is in force.
		if ( defined( 'DPCSB_CF_API_TOKEN' ) ) {
			$out['api_token'] = '';
		} else {
			$submitted        = isset( $input['api_token'] ) ? trim( sanitize_text_field( $input['api_token'] ) ) : '';
			$out['api_token'] = '' !== $submitted ? $submitted : (string) $current['api_token'];
		}

		return $out;
	}

	/**
	 * Add the admin menu entries.
	 */
	public function menu(): void {
		add_options_page(
			__( 'Comment Spam → Cloudflare', 'dp-cloudflare-spam-block' ),
			__( 'Spam → Cloudflare', 'dp-cloudflare-spam-block' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render' )
		);
	}

	/**
	 * Render the settings screen.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s              = self::get();
		$token_constant = defined( 'DPCSB_CF_API_TOKEN' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Comment Spam → Cloudflare Block', 'dp-cloudflare-spam-block' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'When a comment is marked as spam, the commenter\'s IP is blocked at Cloudflare via an IP Access Rule.', 'dp-cloudflare-spam-block' ); ?>
			</p>

			<form action="options.php" method="post">
				<?php settings_fields( self::GROUP ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable blocking', 'dp-cloudflare-spam-block' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( DPCSB_OPTION ); ?>[enabled]" value="1" <?php checked( 1, (int) $s['enabled'] ); ?> />
								<?php esc_html_e( 'Push spam-comment IPs to Cloudflare', 'dp-cloudflare-spam-block' ); ?>
							</label>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="dpcsb_token"><?php esc_html_e( 'Cloudflare API token', 'dp-cloudflare-spam-block' ); ?></label></th>
						<td>
							<?php if ( $token_constant ) : ?>
								<p><em><?php esc_html_e( 'Defined in wp-config.php via DPCSB_CF_API_TOKEN — this field is disabled.', 'dp-cloudflare-spam-block' ); ?></em></p>
							<?php else : ?>
								<input type="password" id="dpcsb_token" class="regular-text" autocomplete="new-password"
									name="<?php echo esc_attr( DPCSB_OPTION ); ?>[api_token]"
									value="" placeholder="<?php echo '' !== $s['api_token'] ? esc_attr__( '•••••••• (saved — leave blank to keep)', 'dp-cloudflare-spam-block' ) : ''; ?>" />
								<p class="description">
									<?php esc_html_e( 'Scoped token with permissions: Zone → Firewall Services → Edit, and Zone → Zone → Read.', 'dp-cloudflare-spam-block' ); ?>
								</p>
							<?php endif; ?>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="dpcsb_zone"><?php esc_html_e( 'Cloudflare Zone ID', 'dp-cloudflare-spam-block' ); ?></label></th>
						<td>
							<input type="text" id="dpcsb_zone" class="regular-text" name="<?php echo esc_attr( DPCSB_OPTION ); ?>[zone_id]" value="<?php echo esc_attr( $s['zone_id'] ); ?>" />
							<p class="description"><?php esc_html_e( 'Cloudflare dashboard → your domain → Overview → API section (right sidebar).', 'dp-cloudflare-spam-block' ); ?></p>
						</td>
					</tr>

					<tr>
						<th scope="row"><?php esc_html_e( 'What triggers a block', 'dp-cloudflare-spam-block' ); ?></th>
						<td>
							<label><input type="radio" name="<?php echo esc_attr( DPCSB_OPTION ); ?>[trigger_mode]" value="all" <?php checked( 'all', $s['trigger_mode'] ); ?> /> <?php esc_html_e( 'Any spam (auto-detected + manually marked)', 'dp-cloudflare-spam-block' ); ?></label><br />
							<label><input type="radio" name="<?php echo esc_attr( DPCSB_OPTION ); ?>[trigger_mode]" value="auto" <?php checked( 'auto', $s['trigger_mode'] ); ?> /> <?php esc_html_e( 'Only auto-detected spam (e.g. Akismet)', 'dp-cloudflare-spam-block' ); ?></label>
						</td>
					</tr>

					<tr>
						<th scope="row"><label for="dpcsb_retention"><?php esc_html_e( 'Auto-expire blocks after', 'dp-cloudflare-spam-block' ); ?></label></th>
						<td>
							<input type="number" min="0" step="1" id="dpcsb_retention" class="small-text" name="<?php echo esc_attr( DPCSB_OPTION ); ?>[retention_days]" value="<?php echo esc_attr( (string) $s['retention_days'] ); ?>" />
							<?php esc_html_e( 'days', 'dp-cloudflare-spam-block' ); ?>
							<p class="description"><?php esc_html_e( 'A daily task removes older blocks from Cloudflare. Set to 0 to keep blocks forever.', 'dp-cloudflare-spam-block' ); ?></p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<hr />

			<h2><?php esc_html_e( 'Test connection', 'dp-cloudflare-spam-block' ); ?></h2>
			<p><?php esc_html_e( 'Verifies the token, that the Zone ID is readable, and that block rules can be created. It briefly creates and then removes a rule for a reserved test IP (192.0.2.1); no real visitor is affected.', 'dp-cloudflare-spam-block' ); ?></p>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="dpcsb_test" />
				<?php wp_nonce_field( 'dpcsb_test' ); ?>
				<?php submit_button( __( 'Test Cloudflare connection', 'dp-cloudflare-spam-block' ), 'secondary', 'submit', false ); ?>
			</form>

			<p style="margin-top:1em;">
				<a href="<?php echo esc_url( admin_url( 'tools.php?page=dp-cloudflare-blocked-ips' ) ); ?>">
					<?php esc_html_e( 'View blocked IPs →', 'dp-cloudflare-spam-block' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Handle the "Test connection" button.
	 */
	public function handle_test(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'dp-cloudflare-spam-block' ) );
		}
		check_admin_referer( 'dpcsb_test' );

		$result  = self::client()->verify();
		$is_err  = is_wp_error( $result );
		$message = $is_err ? $result->get_error_message() : (string) $result;

		set_transient(
			'dpcsb_test_notice_' . get_current_user_id(),
			array(
				'type' => $is_err ? 'error' : 'success',
				'text' => $message,
			),
			60
		);

		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * Show the transient result of a connection test.
	 */
	public function maybe_show_test_notice(): void {
		$key    = 'dpcsb_test_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) ) {
			return;
		}
		delete_transient( $key );
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( 'error' === $notice['type'] ? 'error' : 'success' ),
			esc_html( $notice['text'] )
		);
	}
}
