<?php

defined('ABSPATH') || exit;


$defaults['aria']        = '';
$defaults['blank']       = '';
$defaults['class']       = '';
$defaults['context']     = '';
$defaults['description'] = '';
$defaults['label']       = '';
$defaults['name']        = $args['id'];
$defaults['selections']  = [];
$defaults['value']       = '';
apply_filters('ppcart-field-select-options-defaults', $defaults);
$atts = wp_parse_args($args, $defaults);

if ('_ppcart_invoice_format' === $atts['id'] && function_exists('ppcart_get_invoice_format')) {
    $atts['value'] = ppcart_get_invoice_format();
} elseif ($option_val = get_option($atts['id'])) {
    $atts['value'] = $option_val;
}

if (empty($atts['aria']) && ! empty($atts['description'])) {
    $atts['aria'] = $atts['description'];
} elseif (empty($atts['aria']) && ! empty($atts['label'])) {
    $atts['aria'] = $atts['label'];
}

$is_page_select = ! empty($atts['page_select']);
if ($is_page_select) {
    $atts['defer_description'] = true;
    $page_url_base = home_url('/');
    $page_id = absint($atts['value']);
    $page_url = $page_id && isset($atts['selections'][$page_id])
        ? add_query_arg('page_id', $page_id, $page_url_base)
        : '';
    printf(
        '<div class="ppcart-settings-page-picker" data-page-url-base="%s">',
        esc_url($page_url_base)
    );
}

include((defined('PPCART_BASE_DIR') ? PPCART_BASE_DIR . 'admin/partials/' : dirname(__DIR__, 3) . '/partials/') . 'ppcart-admin-field-select.php');

if ($is_page_select) {
    ?>
    <a class="button ppcart-settings-page-picker__view" target="_blank" rel="noopener"
        aria-label="<?php esc_attr_e('View page (opens in a new tab)', 'publishpress-cart'); ?>"
        <?php if ($page_url) : ?>
            href="<?php echo esc_url($page_url); ?>"
        <?php else : ?>
            hidden
        <?php endif; ?>>
        <?php esc_html_e('View page', 'publishpress-cart'); ?>
    </a>
    </div>
    <?php if (! empty($atts['description'])) : ?>
        <p class="description ppcart-field-help" id="<?php echo esc_attr($help_id); ?>"><?php echo wp_kses_post(wp_specialchars_decode($atts['description'], ENT_QUOTES)); ?></p>
    <?php endif; ?>
    <?php
}
