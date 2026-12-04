<?php

defined('ABSPATH') || exit;

$migration_action = PPCart_Welcome_Migration::action();
?>
<h1 id="ppcart-welcome-title"><?php esc_html_e('Bring your store with you', 'publishpress-cart'); ?></h1>
<p class="ppcart-welcome__lead"><?php esc_html_e('Move your StudioCart orders, products, and subscriptions with the PublishPress Cart Compatibility plugin.', 'publishpress-cart'); ?></p>
<div class="ppcart-welcome__note">
    <p><?php esc_html_e('The migration tool guides you through moving existing store data. You can return to it after setup.', 'publishpress-cart'); ?></p>
    <?php if ($migration_action) : ?>
        <a class="ppcart-welcome__secondary" href="<?php echo esc_url($migration_action['url']); ?>" target="<?php echo esc_attr($migration_action['external'] ? '_blank' : '_self'); ?>" rel="noopener noreferrer"><?php echo esc_html($migration_action['label']); ?></a>
    <?php else : ?>
        <p><?php esc_html_e('Ask an administrator to activate the Compatibility plugin.', 'publishpress-cart'); ?></p>
    <?php endif; ?>
</div>
