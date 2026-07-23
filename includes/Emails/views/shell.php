<?php
/**
 * Email HTML shell (header + footer). Inline styles for client compat.
 *
 * @var string $body_html   Rendered body.
 * @var string $preheader   Preheader text.
 * @var string $logo_html   Logo markup.
 * @var string $brand_color Brand colour.
 * @var string $footer_text Footer text.
 * @var string $unsub_url   Unsubscribe URL.
 * @var string $pixel_html  Open-tracking pixel.
 *
 * @package CartRescue
 */

defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<title><?php echo esc_html( get_bloginfo( 'name' ) ); ?></title>
</head>
<body style="margin:0;padding:0;background:#f4f4f7;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#333;">
<span style="display:none;font-size:1px;color:#f4f4f7;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;"><?php echo esc_html( $preheader ); ?></span>
<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="background:#f4f4f7;padding:24px 0;">
	<tr>
		<td align="center">
			<table role="presentation" cellpadding="0" cellspacing="0" width="600" style="max-width:600px;width:100%;background:#ffffff;border-radius:10px;overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,0.06);">
				<?php if ( $logo_html ) : ?>
				<tr>
					<td align="center" style="padding:28px 32px 8px;border-top:4px solid <?php echo esc_attr( $brand_color ); ?>;">
						<?php echo $logo_html; // phpcs:ignore WordPress.Security.EscapeOutput ?>
					</td>
				</tr>
				<?php else : ?>
				<tr><td style="border-top:4px solid <?php echo esc_attr( $brand_color ); ?>;height:4px;"></td></tr>
				<?php endif; ?>
				<tr>
					<td style="padding:24px 32px 8px;font-size:16px;line-height:1.6;">
						<?php echo $body_html; // phpcs:ignore WordPress.Security.EscapeOutput ?>
					</td>
				</tr>
				<tr>
					<td style="padding:24px 32px;border-top:1px solid #eee;font-size:12px;color:#999;text-align:center;">
						<?php if ( $footer_text ) : ?>
							<p style="margin:0 0 8px;"><?php echo esc_html( $footer_text ); ?></p>
						<?php endif; ?>
						<p style="margin:0;">
							<a href="<?php echo esc_url( $unsub_url ); ?>" style="color:#999;"><?php esc_html_e( 'Unsubscribe from these emails', 'cart-rescue' ); ?></a>
						</p>
					</td>
				</tr>
			</table>
		</td>
	</tr>
</table>
<?php echo $pixel_html; // phpcs:ignore WordPress.Security.EscapeOutput ?>
</body>
</html>
