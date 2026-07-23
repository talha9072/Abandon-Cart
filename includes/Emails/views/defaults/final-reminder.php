<?php defined( 'ABSPATH' ) || exit; ?>
<p>Hi {{customer.first_name}},</p>

<p><strong>Last chance!</strong> Your cart is about to expire and your discount along with it. Use code <strong>{{coupon.code}}</strong> for <strong>{{coupon.amount}} off</strong> &mdash; it expires {{coupon.expiry}}.</p>

{{cart.items}}

<p style="text-align:center;margin:32px 0;">{{checkout.button}}</p>

<p>Don't miss out on <strong>{{cart.first_product_name}}</strong> and the rest of your {{cart.item_count}} item(s). Complete your order now for <strong>{{cart.total}}</strong>.</p>

<p>The {{site.name}} team</p>
