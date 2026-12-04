<?php

defined('ABSPATH') || exit;

$hub_state = PPCart_Welcome_Plugins::hub_state();
$hub_pills = [
    'active' => ['ppcart-welcome__pill--ok', __('Active', 'publishpress-cart')],
    'installed' => ['ppcart-welcome__pill--off', __('Installed', 'publishpress-cart')],
    'missing' => ['ppcart-welcome__pill--off', __('Not installed', 'publishpress-cart')],
];
[$hub_pill_class, $hub_pill_label] = $hub_pills[$hub_state];
?>
<h1 id="ppcart-welcome-title"><?php esc_html_e('Manage PublishPress in one place.', 'publishpress-cart'); ?></h1>
<p class="ppcart-welcome__lead"><?php esc_html_e('PublishPress Hub is optional. It shows every PublishPress plugin, license and update on one screen.', 'publishpress-cart'); ?></p>
<ul class="ppcart-welcome__rows">
    <li class="ppcart-welcome__row ppcart-welcome__row--lit">
        <span class="ppcart-welcome__icon dashicons dashicons-admin-site-alt3" aria-hidden="true"></span>
        <span>
            <strong><?php esc_html_e('PublishPress Hub', 'publishpress-cart'); ?></strong>
            <span class="ppcart-welcome__pill <?php echo esc_attr($hub_pill_class); ?>"><?php echo esc_html($hub_pill_label); ?></span>
            <small><?php esc_html_e('Install, update and license your PublishPress plugins from one dashboard.', 'publishpress-cart'); ?></small>
        </span>
        <?php if ('missing' === $hub_state) : ?>
            <a class="ppcart-welcome__ghost" href="<?php echo esc_url(PPCart_Welcome_Plugins::HUB_URL); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Get the Hub', 'publishpress-cart'); ?></a>
        <?php elseif ('installed' === $hub_state && current_user_can('activate_plugins')) : ?>
            <a class="ppcart-welcome__ghost" href="<?php echo esc_url(admin_url('plugins.php')); ?>"><?php esc_html_e('Open Plugins', 'publishpress-cart'); ?></a>
        <?php endif; ?>
    </li>
</ul>
