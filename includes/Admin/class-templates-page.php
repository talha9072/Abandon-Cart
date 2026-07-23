<?php
/**
 * Email templates list page + save handling.
 *
 * @package CartRescue
 */

namespace CartRescue\Admin;

use CartRescue\Data\TemplateRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Lists templates and routes to the editor.
 */
class TemplatesPage {

	/**
	 * Render list or editor.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( Menu::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'cart-rescue' ) );
		}

		$this->handle_actions();

		$action = isset( $_GET['edit'] ) || isset( $_GET['new'] ) ? 'edit' : 'list'; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'edit' === $action ) {
			$id = isset( $_GET['edit'] ) ? absint( wp_unslash( $_GET['edit'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
			( new TemplateEditor() )->render( $id );
			return;
		}

		$this->render_list();
	}

	/**
	 * Render the template list.
	 *
	 * @return void
	 */
	private function render_list() {
		$repo      = new TemplateRepository();
		$templates = $repo->all();
		$new_url   = add_query_arg(
			array(
				'page' => 'cart-rescue-templates',
				'new'  => 1,
			),
			admin_url( 'admin.php' )
		);
		?>
		<div class="wrap">
			<h1>
				<?php esc_html_e( 'Email Templates', 'cart-rescue' ); ?>
				<a href="<?php echo esc_url( $new_url ); ?>" class="page-title-action"><?php esc_html_e( 'Add New', 'cart-rescue' ); ?></a>
			</h1>

			<table class="widefat striped cr-templates-table" data-nonce="<?php echo esc_attr( wp_create_nonce( 'cr_admin' ) ); ?>">
				<thead>
					<tr>
						<th style="width:30px;"></th>
						<th><?php esc_html_e( 'Name', 'cart-rescue' ); ?></th>
						<th><?php esc_html_e( 'Delay', 'cart-rescue' ); ?></th>
						<th><?php esc_html_e( 'Coupon', 'cart-rescue' ); ?></th>
						<th><?php esc_html_e( 'Active', 'cart-rescue' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'cart-rescue' ); ?></th>
					</tr>
				</thead>
				<tbody id="cr-template-rows">
					<?php if ( empty( $templates ) ) : ?>
						<tr><td colspan="6"><?php esc_html_e( 'No templates yet.', 'cart-rescue' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $templates as $t ) : ?>
							<?php
							$edit_url = add_query_arg(
								array(
									'page' => 'cart-rescue-templates',
									'edit' => (int) $t->id,
								),
								admin_url( 'admin.php' )
							);
							$dup_url = wp_nonce_url(
								add_query_arg(
									array(
										'page'      => 'cart-rescue-templates',
										'cr_action' => 'duplicate',
										'template'  => (int) $t->id,
									),
									admin_url( 'admin.php' )
								),
								'cr_template_action'
							);
							$del_url = wp_nonce_url(
								add_query_arg(
									array(
										'page'      => 'cart-rescue-templates',
										'cr_action' => 'delete',
										'template'  => (int) $t->id,
									),
									admin_url( 'admin.php' )
								),
								'cr_template_action'
							);
							?>
							<tr data-id="<?php echo (int) $t->id; ?>">
								<td class="cr-drag-handle" style="cursor:move;">&#9776;</td>
								<td><strong><a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $t->name ); ?></a></strong></td>
								<td><?php echo esc_html( $t->delay_value . ' ' . $t->delay_unit ); ?></td>
								<td><?php echo 'none' === $t->coupon_mode ? '—' : esc_html( ucfirst( $t->coupon_mode ) ); ?></td>
								<td><?php echo $t->is_active ? '✓' : '—'; ?></td>
								<td>
									<a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'cart-rescue' ); ?></a> |
									<a href="<?php echo esc_url( $dup_url ); ?>"><?php esc_html_e( 'Duplicate', 'cart-rescue' ); ?></a> |
									<a href="<?php echo esc_url( $del_url ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this template?', 'cart-rescue' ) ); ?>')"><?php esc_html_e( 'Delete', 'cart-rescue' ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Handle save + single actions.
	 *
	 * @return void
	 */
	private function handle_actions() {
		// Save from editor.
		if ( isset( $_POST['cr_save_template'] ) ) {
			check_admin_referer( 'cr_save_template' );
			if ( current_user_can( Menu::CAP ) ) {
				( new TemplateEditor() )->save();
			}
		}

		// Single actions.
		if ( isset( $_GET['cr_action'], $_GET['template'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			check_admin_referer( 'cr_template_action' );
			if ( ! current_user_can( Menu::CAP ) ) {
				return;
			}
			$repo   = new TemplateRepository();
			$action = sanitize_key( wp_unslash( $_GET['cr_action'] ) );
			$id     = absint( wp_unslash( $_GET['template'] ) );

			if ( 'delete' === $action ) {
				$repo->delete( $id );
			} elseif ( 'duplicate' === $action ) {
				$orig = $repo->get( $id );
				if ( $orig ) {
					$data         = (array) $orig;
					unset( $data['id'], $data['created_at'], $data['updated_at'] );
					$data['name'] = $data['name'] . ' ' . __( '(copy)', 'cart-rescue' );
					$repo->create( $data );
				}
			}
			wp_safe_redirect( remove_query_arg( array( 'cr_action', 'template', '_wpnonce' ) ) );
			exit;
		}
	}
}
