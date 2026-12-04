<?php

defined('ABSPATH') || exit;

?>
<h1 id="ppcart-welcome-title"><?php esc_html_e('Create your store pages.', 'publishpress-cart'); ?></h1>
<p class="ppcart-welcome__lead"><?php esc_html_e('Customers need these pages. We keep the pages you have and create the missing ones.', 'publishpress-cart'); ?></p>
<ul class="ppcart-welcome__rows">
    <?php foreach (PPCart_Welcome_Pages::rows() as $row) : ?>
        <li class="ppcart-welcome__row<?php echo $row['ready'] ? '' : ' ppcart-welcome__row--lit'; ?>">
            <span class="ppcart-welcome__icon dashicons <?php echo esc_attr($row['icon']); ?>" aria-hidden="true"></span>
            <span>
                <strong><?php echo esc_html($row['label']); ?></strong>
                <?php if ($row['ready']) : ?>
                    <span class="ppcart-welcome__pill ppcart-welcome__pill--ok"><?php esc_html_e('Ready', 'publishpress-cart'); ?></span>
                <?php else : ?>
                    <span class="ppcart-welcome__pill ppcart-welcome__pill--new"><?php esc_html_e('Will be created', 'publishpress-cart'); ?></span>
                <?php endif; ?>
                <small><?php echo esc_html($row['purpose']); ?></small>
            </span>
            <?php if ($row['ready']) : ?>
                <a href="<?php echo esc_url($row['url']); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('View page', 'publishpress-cart'); ?><span class="screen-reader-text"> <?php echo esc_html($row['label']); ?></span></a>
            <?php endif; ?>
        </li>
    <?php endforeach; ?>
</ul>
<p class="ppcart-welcome__help"><?php esc_html_e('An order confirmation page is also created if you do not have one.', 'publishpress-cart'); ?></p>
