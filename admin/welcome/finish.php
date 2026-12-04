<?php

defined('ABSPATH') || exit;

$new_product = add_query_arg('post_type', ppcart_live_post_type('product'), admin_url('post-new.php'));
$links = [
    ['dashicons-money-alt', __('Set up payments', 'publishpress-cart'), __('Choose how customers pay at checkout.', 'publishpress-cart'), admin_url('admin.php?page=' . PPCart_Admin_Screens::PAGE_SETTINGS . '#payment_methods')],
    ['dashicons-book-alt', __('Getting started guide', 'publishpress-cart'), __('Learn how to publish and share a checkout page.', 'publishpress-cart'), PPCART_DOCS_URL],
    ['dashicons-chart-bar', __('Dashboard', 'publishpress-cart'), __('See your orders and sales.', 'publishpress-cart'), PPCart_Welcome::dashboard_url()],
];
?>
<h1 id="ppcart-welcome-title"><?php esc_html_e('Your store is ready.', 'publishpress-cart'); ?></h1>
<p class="ppcart-welcome__lead"><?php esc_html_e('Add a product and set its price. Then share its checkout page with your customers.', 'publishpress-cart'); ?></p>
<a class="ppcart-welcome__primary" href="<?php echo esc_url($new_product); ?>"><?php esc_html_e('Create your first product', 'publishpress-cart'); ?></a>
<nav class="ppcart-welcome__rows ppcart-welcome__rows--links" aria-label="<?php esc_attr_e('Next steps', 'publishpress-cart'); ?>">
    <?php foreach ($links as [$icon, $label, $description, $url]) : ?>
        <a class="ppcart-welcome__row" href="<?php echo esc_url($url); ?>">
            <span class="ppcart-welcome__icon dashicons <?php echo esc_attr($icon); ?>" aria-hidden="true"></span>
            <span><strong><?php echo esc_html($label); ?></strong><small><?php echo esc_html($description); ?></small></span>
            <span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>
        </a>
    <?php endforeach; ?>
</nav>
