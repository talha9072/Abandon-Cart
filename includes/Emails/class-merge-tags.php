<?php
/**
 * Merge-tag substitution for email templates.
 *
 * @package CartRescue
 */

namespace CartRescue\Emails;

use CartRescue\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves {{namespace.key}} tags against a cart + log context.
 */
class MergeTags {

	/**
	 * Aliases for the benchmark plugin's merge-code syntax.
	 *
	 * @var array
	 */
	private static $aliases = array(
		'customer.firstname'  => 'customer.first_name',
		'customer.lastname'   => 'customer.last_name',
		'customer.fullname'   => 'customer.full_name',
		'customer.email'      => 'customer.email',
		'cart.abandoned_date' => 'cart.abandoned_date',
		'cart.cart_detail'    => 'cart.items',
		'cart.unsubscribe'    => 'unsubscribe.url',
	);

	/**
	 * The catalogue of tags for the click-to-insert UI.
	 *
	 * @return array label => tag
	 */
	public static function catalogue() {
		return array(
			'{{customer.first_name}}'        => __( 'Customer first name', 'cart-rescue' ),
			'{{customer.last_name}}'         => __( 'Customer last name', 'cart-rescue' ),
			'{{customer.full_name}}'         => __( 'Customer full name', 'cart-rescue' ),
			'{{customer.email}}'             => __( 'Customer email', 'cart-rescue' ),
			'{{cart.items}}'                 => __( 'Cart items (HTML table)', 'cart-rescue' ),
			'{{cart.items_text}}'            => __( 'Cart items (plain text)', 'cart-rescue' ),
			'{{cart.item_count}}'            => __( 'Item count', 'cart-rescue' ),
			'{{cart.total}}'                 => __( 'Cart total', 'cart-rescue' ),
			'{{cart.first_product_name}}'    => __( 'First product name', 'cart-rescue' ),
			'{{cart.first_product_image}}'   => __( 'First product image', 'cart-rescue' ),
			'{{cart.abandoned_date}}'        => __( 'Abandoned date', 'cart-rescue' ),
			'{{checkout.url}}'               => __( 'Recovery link URL', 'cart-rescue' ),
			'{{checkout.button}}'            => __( 'Recovery button', 'cart-rescue' ),
			'{{coupon.code}}'                => __( 'Coupon code', 'cart-rescue' ),
			'{{coupon.amount}}'              => __( 'Coupon amount', 'cart-rescue' ),
			'{{coupon.expiry}}'              => __( 'Coupon expiry date', 'cart-rescue' ),
			'{{site.name}}'                  => __( 'Site name', 'cart-rescue' ),
			'{{site.url}}'                   => __( 'Site URL', 'cart-rescue' ),
			'{{site.logo}}'                  => __( 'Site logo', 'cart-rescue' ),
			'{{unsubscribe.url}}'            => __( 'Unsubscribe URL', 'cart-rescue' ),
			'{{unsubscribe.link}}'           => __( 'Unsubscribe link', 'cart-rescue' ),
		);
	}

	/**
	 * Replace all merge tags in a string.
	 *
	 * @param string      $content Content with tags.
	 * @param object      $cart    Cart row.
	 * @param object|null $log     Email log row (for coupon + tracking).
	 * @return string
	 */
	public function replace( $content, $cart, $log = null ) {
		$tags = $this->build( $cart, $log );

		/**
		 * Filter the resolved merge-tag map.
		 *
		 * @param array  $tags Map of tag => value.
		 * @param object $cart Cart row.
		 * @param object $log  Log row.
		 */
		$tags = apply_filters( 'cr_merge_tags', $tags, $cart, $log );

		// Normalize aliases first.
		$content = preg_replace_callback(
			'/\{\{\s*([a-z0-9_.]+)\s*\}\}/i',
			function ( $m ) use ( $tags ) {
				$key = strtolower( trim( $m[1] ) );
				if ( isset( self::$aliases[ $key ] ) ) {
					$key = self::$aliases[ $key ];
				}
				return isset( $tags[ $key ] ) ? $tags[ $key ] : '';
			},
			(string) $content
		);

		return $content;
	}

	/**
	 * Build the tag => value map.
	 *
	 * @param object      $cart Cart row.
	 * @param object|null $log  Log row.
	 * @return array
	 */
	private function build( $cart, $log ) {
		$first = $cart->first_name ? $cart->first_name : Settings::get( 'default_first_name', 'there' );
		$full  = trim( $cart->first_name . ' ' . $cart->last_name );
		$items = json_decode( (string) $cart->cart_contents, true );
		$items = is_array( $items ) ? $items : array();

		$recovery_url = $this->recovery_url( $cart, $log );
		$unsub_url    = add_query_arg( 'cr_unsub', $cart->recovery_token, home_url( '/' ) );

		$first_product = isset( $items[0] ) ? $items[0] : array();

		$coupon_code   = $log && ! empty( $log->coupon_code ) ? $log->coupon_code : '';
		$coupon_amount = '';
		$coupon_expiry = '';
		if ( $coupon_code && $log ) {
			$coupon_amount = $this->coupon_amount_display( $coupon_code );
			$coupon_expiry = $this->coupon_expiry_display( $coupon_code );
		}

		$button = sprintf(
			'<a href="%s" style="display:inline-block;background:%s;color:#ffffff;text-decoration:none;padding:14px 28px;border-radius:6px;font-weight:600;">%s</a>',
			esc_url( $recovery_url ),
			esc_attr( Settings::get( 'brand_color', '#2563eb' ) ),
			esc_html__( 'Complete your order', 'cart-rescue' )
		);

		$logo = '';
		if ( Settings::get( 'logo_url' ) ) {
			$logo = '<img src="' . esc_url( Settings::get( 'logo_url' ) ) . '" alt="' . esc_attr( get_bloginfo( 'name' ) ) . '" style="max-height:60px;" />';
		}

		return array(
			'customer.first_name'      => esc_html( $first ),
			'customer.last_name'       => esc_html( $cart->last_name ),
			'customer.full_name'       => esc_html( $full ? $full : $first ),
			'customer.email'           => esc_html( $cart->email ),
			'cart.items'               => $this->render_items_html( $items, $cart ),
			'cart.items_text'          => $this->render_items_text( $items, $cart ),
			'cart.item_count'          => (int) $cart->cart_item_count,
			'cart.total'               => wp_kses_post( cr_price( $cart->cart_total, $cart->currency ) ),
			'cart.first_product_name'  => esc_html( $first_product['name'] ?? '' ),
			'cart.first_product_image' => $this->product_image( $first_product ),
			'cart.abandoned_date'      => $cart->abandoned_at ? esc_html( wp_date( get_option( 'date_format' ), strtotime( $cart->abandoned_at . ' UTC' ) ) ) : '',
			'checkout.url'             => esc_url( $recovery_url ),
			'checkout.button'          => $button,
			'coupon.code'              => esc_html( $coupon_code ),
			'coupon.amount'            => esc_html( $coupon_amount ),
			'coupon.expiry'            => esc_html( $coupon_expiry ),
			'site.name'                => esc_html( get_bloginfo( 'name' ) ),
			'site.url'                 => esc_url( home_url( '/' ) ),
			'site.logo'                => $logo,
			'unsubscribe.url'          => esc_url( $unsub_url ),
			'unsubscribe.link'         => '<a href="' . esc_url( $unsub_url ) . '">' . esc_html__( 'Unsubscribe', 'cart-rescue' ) . '</a>',
		);
	}

	/**
	 * Compose the recovery URL (with tracking token when a log exists).
	 *
	 * @param object      $cart Cart row.
	 * @param object|null $log  Log row.
	 * @return string
	 */
	public function recovery_url( $cart, $log ) {
		$args = array( 'cr_recover' => $cart->recovery_token );
		if ( $log && ! empty( $log->tracking_token ) ) {
			$args['cr_e'] = $log->tracking_token;
		}
		$base = 'cart' === Settings::get( 'restore_redirect' ) ? wc_get_cart_url() : wc_get_checkout_url();
		return add_query_arg( $args, $base );
	}

	/**
	 * Render the HTML product table via the view.
	 *
	 * @param array  $items Items.
	 * @param object $cart  Cart row.
	 * @return string Trusted plugin HTML.
	 */
	private function render_items_html( $items, $cart ) {
		ob_start();
		$currency = $cart->currency;
		include CR_PATH . 'includes/Emails/views/cart-table.php';
		return ob_get_clean();
	}

	/**
	 * Plain-text item list.
	 *
	 * @param array  $items Items.
	 * @param object $cart  Cart row.
	 * @return string
	 */
	private function render_items_text( $items, $cart ) {
		$lines = array();
		foreach ( $items as $item ) {
			$lines[] = sprintf(
				'- %s x%d — %s',
				$item['name'] ?? '',
				(int) ( $item['quantity'] ?? 1 ),
				wp_strip_all_tags( cr_price( $item['line_total'] ?? 0, $cart->currency ) )
			);
		}
		return implode( "\n", $lines );
	}

	/**
	 * Product image HTML for the first product.
	 *
	 * @param array $product Item.
	 * @return string
	 */
	private function product_image( $product ) {
		$image_id = (int) ( $product['image_id'] ?? 0 );
		if ( $image_id ) {
			$src = wp_get_attachment_image_url( $image_id, 'thumbnail' );
			if ( $src ) {
				return '<img src="' . esc_url( $src ) . '" alt="' . esc_attr( $product['name'] ?? '' ) . '" style="max-width:120px;height:auto;" />';
			}
		}
		return '';
	}

	/**
	 * Human-readable coupon amount.
	 *
	 * @param string $code Coupon code.
	 * @return string
	 */
	private function coupon_amount_display( $code ) {
		$coupon = new \WC_Coupon( $code );
		if ( ! $coupon->get_id() ) {
			return '';
		}
		if ( 'percent' === $coupon->get_discount_type() ) {
			return $coupon->get_amount() . '%';
		}
		return wp_strip_all_tags( cr_price( $coupon->get_amount() ) );
	}

	/**
	 * Human-readable coupon expiry date.
	 *
	 * @param string $code Coupon code.
	 * @return string
	 */
	private function coupon_expiry_display( $code ) {
		$coupon = new \WC_Coupon( $code );
		$expiry = $coupon->get_date_expires();
		if ( $expiry ) {
			return wp_date( get_option( 'date_format' ), $expiry->getTimestamp() );
		}
		return '';
	}
}
