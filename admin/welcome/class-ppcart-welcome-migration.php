<?php

defined('ABSPATH') || exit;

final class PPCart_Welcome_Migration
{
    public static function visible(): bool
    {
        $plugins = get_plugins();
        if (isset($plugins[PPCart_Companion_Loader::PLUGIN_BASENAME])) {
            return true;
        }
        foreach (array_keys($plugins) as $basename) {
            if (PPCart_Studiocart_Conflict::is_studiocart_basename($basename)) {
                return true;
            }
        }
        return false;
    }

    public static function action(): array
    {
        $basename = PPCart_Companion_Loader::PLUGIN_BASENAME;
        if (is_plugin_active($basename)) {
            return [
                'label' => __('Open the migration tool', 'publishpress-cart'),
                'url' => admin_url('admin.php?page=ppcart-studiocart'),
                'external' => false,
            ];
        }
        if (isset(get_plugins()[$basename])) {
            return current_user_can('activate_plugins') && current_user_can('activate_plugin', $basename) ? [
                'label' => __('Activate', 'publishpress-cart'),
                'url' => wp_nonce_url(add_query_arg(['action' => 'activate', 'plugin' => $basename], admin_url('plugins.php')), 'activate-plugin_' . $basename),
                'external' => false,
            ] : [];
        }
        return [
            'label' => __('Get the Compatibility plugin', 'publishpress-cart'),
            'url' => 'https://github.com/publishpress/publishpress-cart-compat',
            'external' => true,
        ];
    }
}
