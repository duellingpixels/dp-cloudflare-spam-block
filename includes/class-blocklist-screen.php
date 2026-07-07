<?php
/**
 * "Blocked IPs" admin screen with per-row unblock.
 *
 * @package DP\CommentSpamCloudflare
 */

declare( strict_types=1 );

namespace DP\CommentSpamCloudflare;

defined( 'ABSPATH' ) || exit;

/**
 * A simple, paginated list of currently-blocked IPs.
 */
class Blocklist_Screen {

	private const PAGE     = 'dp-cloudflare-blocked-ips';
	private const PER_PAGE = 50;

	/**
	 * Wire up hooks.
	 */
	public function hooks(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_dpcsb_unblock', array( $this, 'handle_unblock' ) );
	}

	/**
	 * Register the Tools submenu.
	 */
	public function menu(): void {
		add_management_page(
			__( 'Blocked IPs (Cloudflare)', 'dp-cloudflare-spam-block' ),
			__( 'Blocked IPs', 'dp-cloudflare-spam-block' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render' )
		);
	}

	/**
	 * Render the table.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$total    = Store::count();
		$paged    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$offset   = ( $paged - 1 ) * self::PER_PAGE;
		$rows     = Store::page( self::PER_PAGE, $offset );
		$max_page = (int) ceil( $total / self::PER_PAGE );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Blocked IPs (Cloudflare)', 'dp-cloudflare-spam-block' ); ?></h1>
			<p class="description">
				<?php
				printf(
					/* translators: %d: number of blocked IPs. */
					esc_html__( '%d IP(s) currently blocked at Cloudflare by this plugin.', 'dp-cloudflare-spam-block' ),
					(int) $total
				);
				?>
			</p>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'IP address', 'dp-cloudflare-spam-block' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Blocked (UTC)', 'dp-cloudflare-spam-block' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Source', 'dp-cloudflare-spam-block' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Comment', 'dp-cloudflare-spam-block' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Action', 'dp-cloudflare-spam-block' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr><td colspan="5"><?php esc_html_e( 'No IPs blocked yet.', 'dp-cloudflare-spam-block' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $rows as $row ) : ?>
							<?php
							$unblock_url = wp_nonce_url(
								admin_url( 'admin-post.php?action=dpcsb_unblock&id=' . (int) $row['id'] ),
								'dpcsb_unblock_' . (int) $row['id']
							);
							$comment_id  = (int) $row['comment_id'];
							?>
							<tr>
								<td><code><?php echo esc_html( $row['ip_text'] ); ?></code></td>
								<td><?php echo esc_html( $row['created_at'] ); ?></td>
								<td><?php echo esc_html( 'manual' === $row['source'] ? __( 'Manual', 'dp-cloudflare-spam-block' ) : __( 'Auto', 'dp-cloudflare-spam-block' ) ); ?></td>
								<td>
									<?php if ( $comment_id > 0 ) : ?>
										<a href="<?php echo esc_url( admin_url( 'comment.php?action=editcomment&c=' . $comment_id ) ); ?>">#<?php echo (int) $comment_id; ?></a>
									<?php else : ?>
										&mdash;
									<?php endif; ?>
								</td>
								<td>
									<a class="button button-small" href="<?php echo esc_url( $unblock_url ); ?>"
										onclick="return confirm('<?php echo esc_js( __( 'Unblock this IP at Cloudflare?', 'dp-cloudflare-spam-block' ) ); ?>');">
										<?php esc_html_e( 'Unblock', 'dp-cloudflare-spam-block' ); ?>
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<?php if ( $max_page > 1 ) : ?>
				<div class="tablenav bottom">
					<div class="tablenav-pages">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'      => add_query_arg( 'paged', '%#%' ),
									'format'    => '',
									'current'   => $paged,
									'total'     => $max_page,
									'prev_text' => '‹',
									'next_text' => '›',
								)
							)
						);
						?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Handle an unblock request: remove at Cloudflare, then locally.
	 */
	public function handle_unblock(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'dp-cloudflare-spam-block' ) );
		}
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'dpcsb_unblock_' . $id );

		$row = $id ? Store::get( $id ) : null;
		if ( null === $row ) {
			$this->redirect_with( 'error', __( 'That block no longer exists.', 'dp-cloudflare-spam-block' ) );
		}

		$result = Settings::client()->unblock_rule( (string) $row['cf_rule_id'] );
		if ( is_wp_error( $result ) ) {
			$this->redirect_with(
				'error',
				sprintf(
					/* translators: %s: error message. */
					__( 'Cloudflare unblock failed: %s', 'dp-cloudflare-spam-block' ),
					$result->get_error_message()
				)
			);
		}

		Store::delete( $id );
		$this->redirect_with(
			'success',
			sprintf(
				/* translators: %s: IP address. */
				__( 'Unblocked %s.', 'dp-cloudflare-spam-block' ),
				$row['ip_text']
			)
		);
	}

	/**
	 * Redirect back to the list with a transient notice.
	 */
	private function redirect_with( string $type, string $text ): void {
		set_transient(
			'dpcsb_list_notice_' . get_current_user_id(),
			array(
				'type' => $type,
				'text' => $text,
			),
			60
		);
		wp_safe_redirect( admin_url( 'tools.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * Show any pending list notice.
	 */
	public function maybe_show_notice(): void {
		$key    = 'dpcsb_list_notice_' . get_current_user_id();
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
