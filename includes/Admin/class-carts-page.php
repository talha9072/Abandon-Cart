<?php
/**
 * Abandoned carts admin page (list + detail routing + actions).
 *
 * @package CartRescue
 */

namespace CartRescue\Admin;

use CartRescue\Data\EmailLogRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the carts list, single-cart actions, and bulk actions.
 */
class CartsPage {

	/**
	 * Register screen options for the list table.
	 *
	 * @return void
	 */
	public function add_screen_options() {
		add_screen_option(
			'per_page',
			array(
				'label'   => __( 'Carts per page', 'cart-rescue' ),
				'default' => 20,
				'option'  => 'cr_carts_per_page',
			)
		);
	}

	/**
	 * Render the page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( Menu::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'cart-rescue' ) );
		}

		// Single cart detail view.
		$cart_id = isset( $_GET['cart_id'] ) ? absint( wp_unslash( $_GET['cart_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $cart_id ) {
			( new CartDetail() )->render( $cart_id );
			return;
		}

		$this->handle_actions();

		$table = new CartsListTable();
		$table->prepare_items();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Abandoned Carts', 'cart-rescue' ); ?></h1>
			<?php $table->views(); ?>
			<form method="get">
				<input type="hidden" name="page" value="cart-rescue-carts" />
				<?php
				$table->search_box( __( 'Search email or name', 'cart-rescue' ), 'cr-cart-search' );
				$table->display();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Process single + bulk actions with nonce + capability checks.
	 *
	 * @return void
	 */
	private function handle_actions() {
		// Single actions.
		if ( isset( $_GET['cr_action'], $_GET['cart'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			check_admin_referer( 'cr_cart_action' );
			if ( ! current_user_can( Menu::CAP ) ) {
				return;
			}
			$action = sanitize_key( wp_unslash( $_GET['cr_action'] ) );
			$id     = absint( wp_unslash( $_GET['cart'] ) );
			$this->do_single( $action, $id );
			wp_safe_redirect( remove_query_arg( array( 'cr_action', 'cart', '_wpnonce' ) ) );
			exit;
		}

		// Bulk actions.
		$action = '';
		if ( isset( $_POST['action'] ) && '-1' !== $_POST['action'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			$action = sanitize_key( wp_unslash( $_POST['action'] ) );
		} elseif ( isset( $_POST['action2'] ) && '-1' !== $_POST['action2'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			$action = sanitize_key( wp_unslash( $_POST['action2'] ) );
		}
		if ( $action && isset( $_POST['cart'] ) ) {
			check_admin_referer( 'bulk-carts' );
			if ( ! current_user_can( Menu::CAP ) ) {
				return;
			}
			$ids = array_map( 'absint', (array) wp_unslash( $_POST['cart'] ) );
			foreach ( $ids as $id ) {
				$this->do_single( $action, $id );
			}
			wp_safe_redirect( remove_query_arg( array( '_wpnonce' ) ) );
			exit;
		}
	}

	/**
	 * Perform one action on one cart.
	 *
	 * @param string $action Action.
	 * @param int    $id     Cart ID.
	 * @return void
	 */
	private function do_single( $action, $id ) {
		switch ( $action ) {
			case 'delete':
				cr_carts()->delete( $id );
				break;
			case 'mark_lost':
				cr_carts()->set_status( $id, 'lost' );
				( new EmailLogRepository() )->cancel_scheduled_for_cart( $id, 'marked_lost' );
				break;
		}
		// Keep dashboard aggregates in sync after admin changes.
		( new \CartRescue\Data\StatsRepository() )->bust_cache();
	}
}
