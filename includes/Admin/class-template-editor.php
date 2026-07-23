<?php
/**
 * Template editor form + save.
 *
 * @package CartRescue
 */

namespace CartRescue\Admin;

use CartRescue\Emails\MergeTags;
use CartRescue\Data\TemplateRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Renders and persists a single template.
 */
class TemplateEditor {

	/**
	 * Whether a save just happened this request (for the success notice).
	 *
	 * @var bool
	 */
	private static $just_saved = false;

	/**
	 * Render the editor form.
	 *
	 * @param int $id Template ID (0 = new).
	 * @return void
	 */
	public function render( $id ) {
		$repo = new TemplateRepository();
		$t    = $id ? $repo->get( $id ) : null;

		if ( self::$just_saved ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Template saved.', 'cart-rescue' ) . '</p></div>';
		}

		$defaults = array(
			'id'                 => 0,
			'name'               => '',
			'subject'            => '',
			'preheader'          => '',
			'body'               => '',
			'delay_value'        => 1,
			'delay_unit'         => 'hours',
			'is_active'          => 1,
			'coupon_mode'        => 'none',
			'coupon_code'        => '',
			'discount_type'      => 'percent',
			'discount_amount'    => 10,
			'coupon_expiry_days' => 7,
			'free_shipping'      => 0,
			'min_cart_total'     => 0,
			'max_cart_total'     => 0,
		);
		$t = $t ? array_merge( $defaults, (array) $t ) : $defaults;

		$list_url = add_query_arg( 'page', 'cart-rescue-templates', admin_url( 'admin.php' ) );
		?>
		<div class="wrap cr-template-editor">
			<h1><?php echo $id ? esc_html__( 'Edit Template', 'cart-rescue' ) : esc_html__( 'New Template', 'cart-rescue' ); ?></h1>
			<form method="post" action="<?php echo esc_url( $list_url ); ?>" id="cr-template-form">
				<?php wp_nonce_field( 'cr_save_template' ); ?>
				<input type="hidden" name="cr_save_template" value="1" />
				<input type="hidden" name="template_id" value="<?php echo (int) $t['id']; ?>" />

				<table class="form-table">
					<tr>
						<th><label for="cr-name"><?php esc_html_e( 'Name', 'cart-rescue' ); ?></label></th>
						<td><input name="name" id="cr-name" type="text" class="regular-text" value="<?php echo esc_attr( $t['name'] ); ?>" required /></td>
					</tr>
					<tr>
						<th><label for="cr-subject"><?php esc_html_e( 'Subject', 'cart-rescue' ); ?></label></th>
						<td><input name="subject" id="cr-subject" type="text" class="large-text" value="<?php echo esc_attr( $t['subject'] ); ?>" required /></td>
					</tr>
					<tr>
						<th><label for="cr-preheader"><?php esc_html_e( 'Preheader', 'cart-rescue' ); ?></label></th>
						<td><input name="preheader" id="cr-preheader" type="text" class="large-text" value="<?php echo esc_attr( $t['preheader'] ); ?>" /></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Delay', 'cart-rescue' ); ?></th>
						<td>
							<input name="delay_value" type="number" min="0" value="<?php echo esc_attr( $t['delay_value'] ); ?>" style="width:80px;" />
							<select name="delay_unit">
								<?php foreach ( array( 'minutes', 'hours', 'days' ) as $u ) : ?>
									<option value="<?php echo esc_attr( $u ); ?>" <?php selected( $t['delay_unit'], $u ); ?>><?php echo esc_html( $u ); ?></option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Time after the cart is marked abandoned.', 'cart-rescue' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Active', 'cart-rescue' ); ?></th>
						<td><label><input type="checkbox" name="is_active" value="1" <?php checked( $t['is_active'], 1 ); ?> /> <?php esc_html_e( 'Send this email', 'cart-rescue' ); ?></label></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Body', 'cart-rescue' ); ?></h2>
				<div class="cr-editor-layout">
					<div class="cr-editor-main">
						<?php
						wp_editor(
							$t['body'],
							'cr_body',
							array(
								'textarea_name' => 'body',
								'textarea_rows' => 16,
								'media_buttons' => true,
							)
						);
						?>
					</div>
					<div class="cr-merge-panel">
						<h3><?php esc_html_e( 'Merge tags', 'cart-rescue' ); ?></h3>
						<p class="description"><?php esc_html_e( 'Click to insert.', 'cart-rescue' ); ?></p>
						<ul class="cr-merge-list">
							<?php foreach ( MergeTags::catalogue() as $tag => $label ) : ?>
								<li><button type="button" class="button-link cr-merge-insert" data-tag="<?php echo esc_attr( $tag ); ?>"><?php echo esc_html( $tag ); ?></button><br><span class="description"><?php echo esc_html( $label ); ?></span></li>
							<?php endforeach; ?>
						</ul>
					</div>
				</div>

				<h2><?php esc_html_e( 'Coupon', 'cart-rescue' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Coupon mode', 'cart-rescue' ); ?></th>
						<td>
							<select name="coupon_mode" id="cr-coupon-mode">
								<option value="none" <?php selected( $t['coupon_mode'], 'none' ); ?>><?php esc_html_e( 'No coupon', 'cart-rescue' ); ?></option>
								<option value="existing" <?php selected( $t['coupon_mode'], 'existing' ); ?>><?php esc_html_e( 'Existing coupon', 'cart-rescue' ); ?></option>
								<option value="generate" <?php selected( $t['coupon_mode'], 'generate' ); ?>><?php esc_html_e( 'Generate unique coupon', 'cart-rescue' ); ?></option>
							</select>
						</td>
					</tr>
					<tr class="cr-coupon-existing">
						<th><?php esc_html_e( 'Coupon code', 'cart-rescue' ); ?></th>
						<td><input name="coupon_code" type="text" value="<?php echo esc_attr( $t['coupon_code'] ); ?>" class="regular-text" /></td>
					</tr>
					<tr class="cr-coupon-generate">
						<th><?php esc_html_e( 'Discount', 'cart-rescue' ); ?></th>
						<td>
							<input name="discount_amount" type="number" step="0.01" min="0" value="<?php echo esc_attr( $t['discount_amount'] ); ?>" style="width:100px;" />
							<select name="discount_type">
								<option value="percent" <?php selected( $t['discount_type'], 'percent' ); ?>><?php esc_html_e( 'Percent', 'cart-rescue' ); ?></option>
								<option value="fixed_cart" <?php selected( $t['discount_type'], 'fixed_cart' ); ?>><?php esc_html_e( 'Fixed cart', 'cart-rescue' ); ?></option>
							</select>
							<label style="margin-left:12px;"><?php esc_html_e( 'Expires in', 'cart-rescue' ); ?> <input name="coupon_expiry_days" type="number" min="1" value="<?php echo esc_attr( $t['coupon_expiry_days'] ); ?>" style="width:70px;" /> <?php esc_html_e( 'days', 'cart-rescue' ); ?></label>
							<label style="margin-left:12px;"><input type="checkbox" name="free_shipping" value="1" <?php checked( $t['free_shipping'], 1 ); ?> /> <?php esc_html_e( 'Free shipping', 'cart-rescue' ); ?></label>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Conditions', 'cart-rescue' ); ?></h2>
				<table class="form-table">
					<tr>
						<th><?php esc_html_e( 'Cart total range', 'cart-rescue' ); ?></th>
						<td>
							<?php esc_html_e( 'Min', 'cart-rescue' ); ?> <input name="min_cart_total" type="number" step="0.01" min="0" value="<?php echo esc_attr( $t['min_cart_total'] ); ?>" style="width:100px;" />
							<?php esc_html_e( 'Max', 'cart-rescue' ); ?> <input name="max_cart_total" type="number" step="0.01" min="0" value="<?php echo esc_attr( $t['max_cart_total'] ); ?>" style="width:100px;" />
							<p class="description"><?php esc_html_e( '0 means no limit.', 'cart-rescue' ); ?></p>
						</td>
					</tr>
				</table>

				<p class="submit">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Template', 'cart-rescue' ); ?></button>
					<button type="button" class="button cr-preview-btn" data-nonce="<?php echo esc_attr( wp_create_nonce( 'cr_admin' ) ); ?>"><?php esc_html_e( 'Preview', 'cart-rescue' ); ?></button>
					<button type="button" class="button cr-test-btn" data-nonce="<?php echo esc_attr( wp_create_nonce( 'cr_admin' ) ); ?>"><?php esc_html_e( 'Send test email', 'cart-rescue' ); ?></button>
					<a href="<?php echo esc_url( $list_url ); ?>" class="button-link"><?php esc_html_e( 'Cancel', 'cart-rescue' ); ?></a>
				</p>
			</form>

			<div id="cr-preview-modal" class="cr-modal" hidden>
				<div class="cr-modal-inner">
					<button type="button" class="cr-modal-close">&times;</button>
					<iframe id="cr-preview-frame" style="width:100%;height:70vh;border:0;"></iframe>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Persist a template from POST.
	 *
	 * @return void
	 */
	public function save() {
		$id = isset( $_POST['template_id'] ) ? absint( wp_unslash( $_POST['template_id'] ) ) : 0;

		$data = array(
			'name'               => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
			'subject'            => isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '',
			'preheader'          => isset( $_POST['preheader'] ) ? sanitize_text_field( wp_unslash( $_POST['preheader'] ) ) : '',
			'body'               => isset( $_POST['body'] ) ? wp_kses_post( wp_unslash( $_POST['body'] ) ) : '',
			'delay_value'        => isset( $_POST['delay_value'] ) ? absint( wp_unslash( $_POST['delay_value'] ) ) : 1,
			'delay_unit'         => isset( $_POST['delay_unit'] ) ? sanitize_key( wp_unslash( $_POST['delay_unit'] ) ) : 'hours',
			'is_active'          => isset( $_POST['is_active'] ) ? 1 : 0,
			'coupon_mode'        => isset( $_POST['coupon_mode'] ) ? sanitize_key( wp_unslash( $_POST['coupon_mode'] ) ) : 'none',
			'coupon_code'        => isset( $_POST['coupon_code'] ) ? sanitize_text_field( wp_unslash( $_POST['coupon_code'] ) ) : '',
			'discount_type'      => isset( $_POST['discount_type'] ) ? sanitize_key( wp_unslash( $_POST['discount_type'] ) ) : 'percent',
			'discount_amount'    => isset( $_POST['discount_amount'] ) ? (float) wp_unslash( $_POST['discount_amount'] ) : 0,
			'coupon_expiry_days' => isset( $_POST['coupon_expiry_days'] ) ? absint( wp_unslash( $_POST['coupon_expiry_days'] ) ) : 7,
			'free_shipping'      => isset( $_POST['free_shipping'] ) ? 1 : 0,
			'min_cart_total'     => isset( $_POST['min_cart_total'] ) ? (float) wp_unslash( $_POST['min_cart_total'] ) : 0,
			'max_cart_total'     => isset( $_POST['max_cart_total'] ) ? (float) wp_unslash( $_POST['max_cart_total'] ) : 0,
		);

		$repo = new TemplateRepository();
		if ( $id ) {
			$repo->update( $id, $data );
		} else {
			$id = $repo->create( $data );
		}

		self::$just_saved = true;

		// Redirect to edit view of saved template.
		$_GET['edit'] = $id;
	}
}
