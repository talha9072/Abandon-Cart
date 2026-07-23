<?php defined( 'ABSPATH' ) || exit; ?>
<p>Hi {{customer.first_name}},</p>

<p>We noticed you left a few things in your cart at {{site.name}}. No worries &mdash; we saved them for you.</p>

{{cart.items}}

<p style="text-align:center;margin:32px 0;">{{checkout.button}}</p>

<p>Your cart total is <strong>{{cart.total}}</strong>. Just click the button above and you'll pick up right where you left off &mdash; your items and details are already filled in.</p>

<p>Happy shopping,<br>The {{site.name}} team</p>
