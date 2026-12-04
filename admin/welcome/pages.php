<?php

defined('ABSPATH') || exit;

$rows = PPCart_Welcome_Pages::rows();
?>
<h1 id="ppcart-welcome-title"><?php esc_html_e('Create your store pages', 'publishpress-cart'); ?></h1>
<p class="ppcart-welcome__lead"><?php esc_html_e('Give customers a place to shop, pay, and manage their purchases.', 'publishpress-cart'); ?></p>
<ul class="ppcart-welcome__rows">
    <?php foreach ($rows as $row) : ?>
        <li class="ppcart-welcome__row">
            <div><strong><?php echo esc_html($row['label']); ?></strong><p><?php echo esc_html($row['purpose']); ?></p></div>
            <div class="ppcart-welcome__page-state">
                <?php if ($row['ready']) : ?>
                    <span class="ppcart-welcome__badge"><?php echo esc_html($row['title']); ?></span>
                    <a href="<?php echo esc_url($row['url']); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('View', 'publishpress-cart'); ?><span class="screen-reader-text"> <?php echo esc_html($row['label']); ?></span></a>
                <?php else : ?>
                    <span class="ppcart-welcome__muted"><?php esc_html_e('Will be created', 'publishpress-cart'); ?></span>
                <?php endif; ?>
            </div>
        </li>
    <?php endforeach; ?>
</ul>
<p class="ppcart-welcome__help"><?php esc_html_e('Existing pages are kept. An order confirmation page is also created if needed.', 'publishpress-cart'); ?></p>
