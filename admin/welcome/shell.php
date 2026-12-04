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
?>
<div class="wrap ppcart-welcome">
    <section class="ppcart-welcome__stage" aria-labelledby="ppcart-welcome-title">
        <header class="ppcart-welcome__header">
            <div class="ppcart-welcome__topline">
                <div class="ppcart-welcome__brand">
                    <?php if ($show_brand) : ?>
                        <img src="<?php echo esc_url(plugins_url('../assets/publishpress-logo.png', __FILE__)); ?>" alt="<?php esc_attr_e('PublishPress', 'publishpress-cart'); ?>">
                    <?php endif; ?>
                    <strong><?php echo esc_html(apply_filters('ppcart_plugin_title', __('PublishPress Cart', 'publishpress-cart'))); ?></strong>
                </div>
                <a class="ppcart-welcome__exit" href="<?php echo esc_url(PPCart_Welcome::dashboard_url()); ?>"><?php esc_html_e('Exit setup', 'publishpress-cart'); ?></a>
            </div>
            <div class="ppcart-welcome__progress-label">
                <span><?php printf(esc_html__('Step %1$d of %2$d', 'publishpress-cart'), (int) $position + 1, count($steps)); ?></span>
                <span><?php echo esc_html($step['label']); ?></span>
            </div>
            <progress class="ppcart-welcome__progress" value="<?php echo esc_attr($position + 1); ?>" max="<?php echo esc_attr(count($steps)); ?>" aria-label="<?php esc_attr_e('Setup progress', 'publishpress-cart'); ?>"></progress>
        </header>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="ppcart_welcome_save">
            <input type="hidden" name="step" value="<?php echo esc_attr($current); ?>">
            <?php wp_nonce_field('ppcart_welcome_save', '_ppcart_welcome_nonce', false); ?>
            <div class="ppcart-welcome__content">
                <?php if ($setup_error) : ?>
                    <p class="ppcart-welcome__error" role="alert"><?php echo esc_html($setup_error); ?></p>
                <?php endif; ?>
                <?php call_user_func($step['render']); ?>
            </div>
            <footer class="ppcart-welcome__footer">
                <div>
                    <?php if ($previous) : ?>
                        <a href="<?php echo esc_url(PPCart_Welcome::step_url($previous)); ?>"><?php esc_html_e('Back', 'publishpress-cart'); ?></a>
                    <?php endif; ?>
                </div>
                <?php if ($next) : ?>
                    <div class="ppcart-welcome__forward">
                        <a href="<?php echo esc_url(PPCart_Welcome::step_url($next)); ?>"><?php esc_html_e('Skip', 'publishpress-cart'); ?></a>
                        <?php if (isset($step['save'])) : ?>
                            <button class="ppcart-welcome__primary" type="submit"><?php echo esc_html($step['primary']); ?></button>
                        <?php else : ?>
                            <a class="ppcart-welcome__primary" href="<?php echo esc_url(PPCart_Welcome::step_url($next)); ?>"><?php echo esc_html($step['primary']); ?></a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </footer>
        </form>
    </section>
</div>
