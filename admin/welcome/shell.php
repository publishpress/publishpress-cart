<?php

defined('ABSPATH') || exit;

$ids = array_keys($steps);
$position = array_search($current, $ids, true);
$step = $steps[$current];
$previous = $ids[$position - 1] ?? '';
$next = $ids[$position + 1] ?? '';
$setup_error_key = 'ppcart_welcome_error_' . get_current_user_id();
$setup_error = get_transient($setup_error_key);
delete_transient($setup_error_key);
$show_brand = apply_filters('ppcart_show_admin_branding', true);
$plugin_title = apply_filters('ppcart_plugin_title', $show_brand ? __('Cart', 'publishpress-cart') : __('PublishPress Cart', 'publishpress-cart'));
?>
<div class="wrap ppcart-welcome">
    <header class="ppcart-welcome__header">
        <div class="ppcart-welcome__brand">
            <?php if ($show_brand) : ?>
                <img src="<?php echo esc_url(plugins_url('../assets/publishpress-logo.png', __FILE__)); ?>" alt="<?php esc_attr_e('PublishPress', 'publishpress-cart'); ?>">
            <?php endif; ?>
            <span><?php echo esc_html($plugin_title); ?></span>
        </div>
        <?php if ($show_brand) : ?>
            <a class="ppcart-welcome__ghost" href="https://publishpress.com/publishpress-support/" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-editor-help" aria-hidden="true"></span><?php esc_html_e('Get Support', 'publishpress-cart'); ?></a>
        <?php endif; ?>
    </header>
    <div class="ppcart-welcome__container">
        <nav class="ppcart-welcome__steps" aria-label="<?php esc_attr_e('Setup steps', 'publishpress-cart'); ?>">
            <ol>
                <?php foreach ($ids as $index => $step_id) : ?>
                    <?php $state = $index < $position ? 'done' : ($index === $position ? 'current' : 'todo'); ?>
                    <li>
                        <a class="ppcart-welcome__step ppcart-welcome__step--<?php echo esc_attr($state); ?>" href="<?php echo esc_url(PPCart_Welcome::step_url($step_id)); ?>"<?php echo 'current' === $state ? ' aria-current="step"' : ''; ?>>
                            <span class="ppcart-welcome__step-mark" aria-hidden="true"><?php echo 'done' === $state ? '<span class="dashicons dashicons-yes"></span>' : (int) $index + 1; ?></span>
                            <?php echo esc_html($steps[$step_id]['label']); ?>
                            <?php if ('done' === $state) : ?>
                                <span class="screen-reader-text"><?php esc_html_e('(completed)', 'publishpress-cart'); ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ol>
            <a class="ppcart-welcome__exit" href="<?php echo esc_url(PPCart_Welcome::dashboard_url()); ?>"><?php esc_html_e('Exit setup', 'publishpress-cart'); ?></a>
        </nav>
        <section class="ppcart-welcome__hero<?php echo $step['art'] ? ' ppcart-welcome__hero--art' : ''; ?>" aria-labelledby="ppcart-welcome-title">
            <form class="ppcart-welcome__copy" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="ppcart_welcome_save">
                <input type="hidden" name="step" value="<?php echo esc_attr($current); ?>">
                <?php wp_nonce_field('ppcart_welcome_save', '_ppcart_welcome_nonce', false); ?>
                <span class="ppcart-welcome__eyebrow">
                    <?php
                    if (0 === $position) {
                        /* translators: %s: plugin name. */
                        printf(esc_html__('Welcome to %s', 'publishpress-cart'), esc_html(apply_filters('ppcart_plugin_title', __('PublishPress Cart', 'publishpress-cart'))));
                    } else {
                        /* translators: 1: current step number, 2: number of steps. */
                        printf(esc_html__('Step %1$d of %2$d', 'publishpress-cart'), (int) $position + 1, count($steps));
                    }
                    ?>
                </span>
                <?php if ($setup_error) : ?>
                    <p class="ppcart-welcome__error" role="alert"><?php echo esc_html($setup_error); ?></p>
                <?php endif; ?>
                <?php require __DIR__ . '/' . $step['template']; ?>
                <?php if ($next) : ?>
                    <div class="ppcart-welcome__actions">
                        <?php if ($previous) : ?>
                            <a class="ppcart-welcome__back" href="<?php echo esc_url(PPCart_Welcome::step_url($previous)); ?>"><?php esc_html_e('Back', 'publishpress-cart'); ?></a>
                        <?php endif; ?>
                        <?php if (isset($step['save'])) : ?>
                            <a class="ppcart-welcome__skip" href="<?php echo esc_url(PPCart_Welcome::step_url($next)); ?>"><?php esc_html_e('Skip this step', 'publishpress-cart'); ?></a>
                            <button class="ppcart-welcome__primary" type="submit"><?php echo esc_html($step['primary']); ?></button>
                        <?php else : ?>
                            <a class="ppcart-welcome__primary" href="<?php echo esc_url(PPCart_Welcome::step_url($next)); ?>"><?php echo esc_html($step['primary']); ?></a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </form>
            <?php if ($step['art']) : ?>
                <div class="ppcart-welcome__art"><img src="<?php echo esc_url(plugins_url('../assets/welcome-penguins.webp', __FILE__)); ?>" alt="" width="960" height="502"></div>
            <?php endif; ?>
        </section>
    </div>
</div>
