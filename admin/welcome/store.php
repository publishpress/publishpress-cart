<?php

defined('ABSPATH') || exit;

$name = (string) get_option('_ppcart_company_name', '');
if ('' === $name) {
    $name = get_bloginfo('name');
}
$plugin_title = apply_filters('ppcart_plugin_title', __('PublishPress Cart', 'publishpress-cart'));
?>
<h1 id="ppcart-welcome-title"><?php printf(esc_html__('Welcome to %s', 'publishpress-cart'), esc_html($plugin_title)); ?></h1>
<p class="ppcart-welcome__lead"><?php esc_html_e('Let’s get your store ready for its first customer.', 'publishpress-cart'); ?></p>
<label class="ppcart-welcome__label" for="ppcart-store-name"><?php esc_html_e('Store name', 'publishpress-cart'); ?></label>
<input id="ppcart-store-name" class="ppcart-welcome__input" name="store_name" type="text" value="<?php echo esc_attr($name); ?>" aria-describedby="ppcart-store-name-help" required>
<p id="ppcart-store-name-help" class="ppcart-welcome__help"><?php esc_html_e('This name appears on invoices and emails. You can change it later in Settings.', 'publishpress-cart'); ?></p>
