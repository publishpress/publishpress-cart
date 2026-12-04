<?php

defined('ABSPATH') || exit;

$can_install = PPCart_Welcome_Plugins::can_install();
$plugin_pills = [
    'active' => ['ppcart-welcome__pill--ok', __('Active', 'publishpress-cart')],
    'installed' => ['ppcart-welcome__pill--off', __('Installed', 'publishpress-cart')],
    'available' => ['ppcart-welcome__pill--off', __('Not installed', 'publishpress-cart')],
];
?>
<h1 id="ppcart-welcome-title"><?php esc_html_e('Add more PublishPress tools.', 'publishpress-cart'); ?></h1>
<p class="ppcart-welcome__lead"><?php esc_html_e('These plugins are optional. Nothing is installed until you click Install.', 'publishpress-cart'); ?></p>
<ul class="ppcart-welcome__rows ppcart-welcome__rows--grid" data-ppcart-plugin-installer>
    <?php foreach (PPCart_Welcome_Plugins::cards() as $slug => $card) : ?>
        <?php [$pill_class, $pill_label] = $plugin_pills[$card['state']]; ?>
        <li class="ppcart-welcome__row ppcart-welcome__row--lit" data-ppcart-plugin="<?php echo esc_attr($slug); ?>" data-plugin-name="<?php echo esc_attr($card['name']); ?>">
            <img class="ppcart-welcome__icon" src="<?php echo esc_url($card['icon']); ?>" alt="" width="38" height="38">
            <span>
                <strong><?php echo esc_html($card['name']); ?></strong>
                <span class="ppcart-welcome__pill <?php echo esc_attr($pill_class); ?>" data-ppcart-plugin-pill><?php echo esc_html($pill_label); ?></span>
                <small><?php echo esc_html($card['description']); ?></small>
                <small class="ppcart-welcome__plugin-status" data-ppcart-plugin-status aria-live="polite"></small>
            </span>
            <?php if ('available' === $card['state'] && $can_install) : ?>
                <button type="button" class="ppcart-welcome__ghost" data-ppcart-install>
                    <span class="dashicons dashicons-download" aria-hidden="true"></span><?php esc_html_e('Install', 'publishpress-cart'); ?><span class="screen-reader-text"> <?php echo esc_html($card['name']); ?></span>
                </button>
            <?php elseif ('available' === $card['state']) : ?>
                <a href="<?php echo esc_url($card['url']); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('View plugin', 'publishpress-cart'); ?><span class="screen-reader-text"> <?php echo esc_html($card['name']); ?></span></a>
            <?php endif; ?>
        </li>
    <?php endforeach; ?>
</ul>
