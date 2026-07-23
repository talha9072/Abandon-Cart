<?php defined( 'ABSPATH' ) || exit; ?>
<p>Hi {{customer.first_name}},</p>

<p>Still thinking it over? Here's a little nudge: use code <strong>{{coupon.code}}</strong> for <strong>{{coupon.amount}} off</strong> your order. But hurry &mdash; it expires {{coupon.expiry}}.</p>

{{cart.items}}

<p style="text-align:center;margin:32px 0;">{{checkout.button}}</p>

<p>Your cart total is <strong>{{cart.total}}</strong>. Your discount is applied automatically when you check out through the link above.</p>

<p>See you soon,<br>The {{site.name}} team</p>
