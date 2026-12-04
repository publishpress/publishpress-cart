<?php

defined('ABSPATH') || exit;

$name = (string) get_option('_ppcart_company_name', '');
if ('' === $name) {
    $name = get_bloginfo('name');
}
?>
<h1 id="ppcart-welcome-title"><?php esc_html_e('Let’s set up your store.', 'publishpress-cart'); ?></h1>
<p class="ppcart-welcome__lead"><?php esc_html_e('A few short steps and you are ready for your first customer. Start with your store name.', 'publishpress-cart'); ?></p>
<label class="ppcart-welcome__label" for="ppcart-store-name"><?php esc_html_e('Store name', 'publishpress-cart'); ?></label>
<input id="ppcart-store-name" class="ppcart-welcome__input" name="store_name" type="text" value="<?php echo esc_attr($name); ?>" aria-describedby="ppcart-store-name-help" required>
<p id="ppcart-store-name-help" class="ppcart-welcome__help"><?php esc_html_e('Shown on invoices and emails. You can change it later in Settings.', 'publishpress-cart'); ?></p>
