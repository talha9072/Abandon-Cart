<?php
/**
 * Cart items table for emails. Values escaped at build time.
 *
 * @var array  $items    Normalized items.
 * @var string $currency Currency code.
 *
 * @package CartRescue
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $items ) || ! is_array( $items ) ) {
	return;
}
?>
<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;margin:16px 0;">
	<?php foreach ( $items as $item ) : ?>
		<?php
		$img_html = '';
		$image_id = (int) ( $item['image_id'] ?? 0 );
		if ( $image_id ) {
			$src = wp_get_attachment_image_url( $image_id, 'thumbnail' );
			if ( $src ) {
				$img_html = '<img src="' . esc_url( $src ) . '" width="64" height="64" style="border-radius:4px;object-fit:cover;" alt="" />';
			}
		}
		?>
		<tr>
			<td style="padding:8px;border-bottom:1px solid #eee;width:72px;vertical-align:top;"><?php echo $img_html; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
			<td style="padding:8px;border-bottom:1px solid #eee;vertical-align:top;">
				<strong><?php echo esc_html( $item['name'] ?? '' ); ?></strong><br>
				<span style="color:#666;font-size:13px;"><?php
					/* translators: %d: quantity. */
					echo esc_html( sprintf( __( 'Qty: %d', 'cart-rescue' ), (int) ( $item['quantity'] ?? 1 ) ) );
				?></span>
			</td>
			<td style="padding:8px;border-bottom:1px solid #eee;text-align:right;vertical-align:top;white-space:nowrap;">
				<?php echo wp_kses_post( cr_price( $item['line_total'] ?? 0, $currency ) ); ?>
			</td>
		</tr>
	<?php endforeach; ?>
</table>
