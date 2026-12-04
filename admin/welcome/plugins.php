<?php

defined('ABSPATH') || exit;
?>
<h1 id="ppcart-welcome-title"><?php esc_html_e('Add more PublishPress tools', 'publishpress-cart'); ?></h1>
<p class="ppcart-welcome__lead"><?php esc_html_e('Optional tools to help you manage your store site.', 'publishpress-cart'); ?></p>
<ul class="ppcart-welcome__rows">
    <?php foreach (PPCart_Welcome_Plugins::recommendations() as $recommendation) : ?>
        <li class="ppcart-welcome__row">
            <div><strong><?php echo esc_html($recommendation['name']); ?></strong><p><?php echo esc_html($recommendation['description']); ?></p></div>
            <a href="<?php echo esc_url($recommendation['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($recommendation['action']); ?></a>
        </li>
    <?php endforeach; ?>
</ul>
