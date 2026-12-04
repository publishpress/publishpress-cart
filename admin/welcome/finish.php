<?php

defined('ABSPATH') || exit;

$actions = [
    [__('Create your first product', 'publishpress-cart'), add_query_arg('post_type', ppcart_live_post_type('product'), admin_url('post-new.php')), 'ppcart-welcome__primary'],
    [__('Set up payments', 'publishpress-cart'), admin_url('admin.php?page=' . PPCart_Admin_Screens::PAGE_SETTINGS . '#payment_methods'), 'ppcart-welcome__secondary'],
    [__('Read the getting started guide', 'publishpress-cart'), PPCART_DOCS_URL, ''],
];
?>
<span class="ppcart-welcome__finish-icon dashicons dashicons-yes-alt" aria-hidden="true"></span>
<h1 id="ppcart-welcome-title"><?php esc_html_e('Your store is ready', 'publishpress-cart'); ?></h1>
<p class="ppcart-welcome__lead"><?php esc_html_e('Take the next step toward your first sale.', 'publishpress-cart'); ?></p>
<div class="ppcart-welcome__next-actions">
    <?php foreach ($actions as [$label, $url, $class]) : ?>
        <a class="<?php echo esc_attr($class); ?>" href="<?php echo esc_url($url); ?>"><?php echo esc_html($label); ?></a>
    <?php endforeach; ?>
</div>
<p class="ppcart-welcome__dashboard"><a href="<?php echo esc_url(PPCart_Welcome::dashboard_url()); ?>"><?php esc_html_e('Go to the dashboard', 'publishpress-cart'); ?></a></p>
