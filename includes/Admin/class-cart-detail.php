<?php
/**
 * Single cart detail view.
 *
 * @package CartRescue
 */

namespace CartRescue\Admin;

use CartRescue\Emails\MergeTags;
use CartRescue\Data\TemplateRepository;
use CartRescue\Data\EmailLogRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Renders full detail for one cart including the email timeline.
 */
class CartDetail {

	/**
	 * Render the detail screen.
	 *
	 * @param int $cart_id Cart ID.
	 * @return void
	 */
	public function render( $cart_id ) {
		$cart = cr_carts()->get( $cart_id );
		if ( ! $cart ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Cart not found.', 'cart-rescue' ) . '</p></div>';
			return;
		}

		$items    = json_decode( (string) $cart->cart_contents, true );
		$items    = is_array( $items ) ? $items : array();
		$logs     = ( new EmailLogRepository() )->for_cart( $cart_id );
		$tpl_repo = new TemplateRepository();
		$templates = $tpl_repo->all();
		$recover_url = ( new MergeTags() )->recovery_url( $cart, null );
		$back_url  = remove_query_arg( 'cart_id' );
		?>
		<div class="wrap cr-cart-detail">
			<h1>
				<a href="<?php echo esc_url( $back_url ); ?>" class="page-title-action">&larr; <?php esc_html_e( 'Back', 'cart-rescue' ); ?></a>
				<?php esc_html_e( 'Cart', 'cart-rescue' ); ?> #<?php echo (int) $cart->id; ?>
			</h1>

			<div class="cr-columns">
				<div class="cr-panel">
					<h2><?php esc_html_e( 'Customer', 'cart-rescue' ); ?></h2>
					<table class="widefat striped">
						<tr><th><?php esc_html_e( 'Name', 'cart-rescue' ); ?></th><td><?php echo esc_html( trim( $cart->first_name . ' ' . $cart->last_name ) ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Email', 'cart-rescue' ); ?></th><td><?php echo esc_html( $cart->email ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Phone', 'cart-rescue' ); ?></th><td><?php echo esc_html( $cart->phone ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Status', 'cart-rescue' ); ?></th><td><?php echo esc_html( ucfirst( $cart->status ) ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Source', 'cart-rescue' ); ?></th><td><?php echo esc_html( $cart->source ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Bot score', 'cart-rescue' ); ?></th><td><?php echo (int) $cart->bot_score; ?> <?php echo esc_html( $cart->bot_reasons ); ?></td></tr>
						<tr><th><?php esc_html_e( 'Recovery link', 'cart-rescue' ); ?></th><td><input type="text" readonly value="<?php echo esc_attr( $recover_url ); ?>" class="widefat" onclick="this.select()" /></td></tr>
					</table>
				</div>

				<div class="cr-panel">
					<h2><?php esc_html_e( 'Cart contents', 'cart-rescue' ); ?></h2>
					<table class="widefat striped">
						<thead><tr><th><?php esc_html_e( 'Product', 'cart-rescue' ); ?></th><th><?php esc_html_e( 'Qty', 'cart-rescue' ); ?></th><th><?php esc_html_e( 'Total', 'cart-rescue' ); ?></th></tr></thead>
						<tbody>
							<?php foreach ( $items as $it ) : ?>
								<tr>
									<td><?php echo esc_html( $it['name'] ?? '' ); ?></td>
									<td><?php echo (int) ( $it['quantity'] ?? 1 ); ?></td>
									<td><?php echo wp_kses_post( cr_price( $it['line_total'] ?? 0, $cart->currency ) ); ?></td>
								</tr>
							<?php endforeach; ?>
							<tr><td colspan="2"><strong><?php esc_html_e( 'Cart total', 'cart-rescue' ); ?></strong></td><td><strong><?php echo wp_kses_post( cr_price( $cart->cart_total, $cart->currency ) ); ?></strong></td></tr>
						</tbody>
					</table>
				</div>
			</div>

			<div class="cr-panel">
				<h2><?php esc_html_e( 'Email timeline', 'cart-rescue' ); ?></h2>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Subject', 'cart-rescue' ); ?></th><th><?php esc_html_e( 'Status', 'cart-rescue' ); ?></th><th><?php esc_html_e( 'Scheduled', 'cart-rescue' ); ?></th><th><?php esc_html_e( 'Sent', 'cart-rescue' ); ?></th><th><?php esc_html_e( 'Opened', 'cart-rescue' ); ?></th><th><?php esc_html_e( 'Clicked', 'cart-rescue' ); ?></th></tr></thead>
					<tbody>
						<?php if ( empty( $logs ) ) : ?>
							<tr><td colspan="6"><?php esc_html_e( 'No emails scheduled yet.', 'cart-rescue' ); ?></td></tr>
						<?php else : ?>
							<?php foreach ( $logs as $log ) : ?>
								<tr>
									<td><?php echo esc_html( $log->subject ); ?></td>
									<td><?php echo esc_html( ucfirst( $log->status ) ); ?><?php echo $log->error_message ? ' <span style="color:#999;">(' . esc_html( $log->error_message ) . ')</span>' : ''; ?></td>
									<td><?php echo esc_html( $log->scheduled_at ); ?></td>
									<td><?php echo esc_html( $log->sent_at ?: '—' ); ?></td>
									<td><?php echo esc_html( $log->opened_at ? ( (int) $log->open_count ) : '—' ); ?></td>
									<td><?php echo esc_html( $log->clicked_at ? ( (int) $log->click_count ) : '—' ); ?></td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>

			<div class="cr-panel">
				<h2><?php esc_html_e( 'Send a template now', 'cart-rescue' ); ?></h2>
				<div class="cr-send-now" data-cart="<?php echo (int) $cart->id; ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'cr_admin' ) ); ?>">
					<select class="cr-send-template">
						<?php foreach ( $templates as $t ) : ?>
							<option value="<?php echo (int) $t->id; ?>"><?php echo esc_html( $t->name ); ?></option>
						<?php endforeach; ?>
					</select>
					<button type="button" class="button button-primary cr-send-now-btn"><?php esc_html_e( 'Send now', 'cart-rescue' ); ?></button>
					<span class="cr-send-now-msg"></span>
				</div>
			</div>
		</div>
		<?php
	}
}
