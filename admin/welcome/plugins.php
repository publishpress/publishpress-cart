<?php

defined('ABSPATH') || exit;

$can_install = PPCart_Welcome_Plugins::can_install();
?>
<h1 id="ppcart-welcome-title"><?php esc_html_e('Add more PublishPress tools', 'publishpress-cart'); ?></h1>
<p class="ppcart-welcome__lead"><?php esc_html_e('Optional tools to help you manage your store site.', 'publishpress-cart'); ?></p>
<div data-ppcart-plugin-installer>
    <ul class="ppcart-welcome__rows">
        <?php foreach (PPCart_Welcome_Plugins::cards() as $slug => $recommendation) : ?>
            <li class="ppcart-welcome__row" data-ppcart-plugin="<?php echo esc_attr($slug); ?>" data-plugin-name="<?php echo esc_attr($recommendation['name']); ?>">
                <div>
                    <div class="ppcart-welcome__plugin-heading">
                        <?php if ('available' === $recommendation['state'] && $can_install) : ?>
                            <input id="ppcart-plugin-<?php echo esc_attr($slug); ?>" type="checkbox" name="ppcart_plugins[]" value="<?php echo esc_attr($slug); ?>">
                            <label for="ppcart-plugin-<?php echo esc_attr($slug); ?>"><strong><?php echo esc_html($recommendation['name']); ?></strong></label>
                        <?php else : ?>
                            <strong><?php echo esc_html($recommendation['name']); ?></strong>
                        <?php endif; ?>
                    </div>
                    <p><?php echo esc_html($recommendation['description']); ?></p>
                    <p class="ppcart-welcome__plugin-status" data-ppcart-plugin-status aria-live="polite" aria-atomic="true"></p>
                </div>
                <div class="ppcart-welcome__plugin-state" data-ppcart-plugin-state>
                    <?php if (in_array($recommendation['state'], ['active', 'installed'], true)) : ?>
                        <span class="ppcart-welcome__badge"><?php echo 'active' === $recommendation['state'] ? esc_html__('Active', 'publishpress-cart') : esc_html__('Installed', 'publishpress-cart'); ?></span>
                    <?php elseif ('external' === $recommendation['state'] || ! $can_install) : ?>
                        <a href="<?php echo esc_url($recommendation['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($recommendation['action']); ?></a>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php if ($can_install) : ?>
        <div class="ppcart-welcome__install">
            <button type="button" class="ppcart-welcome__secondary" data-ppcart-install-selected disabled><?php esc_html_e('Install selected', 'publishpress-cart'); ?></button>
            <p class="ppcart-welcome__help"><?php esc_html_e('Only selected plugins will be installed and activated.', 'publishpress-cart'); ?></p>
        </div>
        <noscript><p><?php esc_html_e('To install these plugins, enable JavaScript or visit Plugins → Add New Plugin.', 'publishpress-cart'); ?></p></noscript>
    <?php endif; ?>
</div>
