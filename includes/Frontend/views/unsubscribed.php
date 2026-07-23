<?php
/**
 * Unsubscribe confirmation page. Override at yourtheme/cart-rescue/unsubscribed.php.
 *
 * @var bool   $success  Whether unsubscribe succeeded.
 * @var string $email    The email address.
 * @var bool   $undone   Whether this confirms an undo.
 * @var string $undo_url Undo URL (may be empty).
 *
 * @package CartRescue
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<div class="cr-unsub-wrap" style="max-width:560px;margin:60px auto;padding:0 20px;text-align:center;">
	<?php if ( ! empty( $undone ) ) : ?>
		<h1><?php esc_html_e( 'Welcome back!', 'cart-rescue' ); ?></h1>
		<p><?php esc_html_e( 'You have been re-subscribed. We will keep saving your cart for you.', 'cart-rescue' ); ?></p>
	<?php elseif ( ! empty( $success ) ) : ?>
		<h1><?php esc_html_e( 'You are unsubscribed', 'cart-rescue' ); ?></h1>
		<p><?php esc_html_e( 'You will no longer receive cart reminder emails from us.', 'cart-rescue' ); ?></p>
		<?php if ( ! empty( $undo_url ) ) : ?>
			<p><a href="<?php echo esc_url( $undo_url ); ?>"><?php esc_html_e( 'Changed your mind? Undo (valid for 10 minutes).', 'cart-rescue' ); ?></a></p>
		<?php endif; ?>
	<?php else : ?>
		<h1><?php esc_html_e( 'Link not valid', 'cart-rescue' ); ?></h1>
		<p><?php esc_html_e( 'This unsubscribe link is invalid or has expired.', 'cart-rescue' ); ?></p>
	<?php endif; ?>
	<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Return to the store', 'cart-rescue' ); ?></a></p>
</div>
<?php
get_footer();
