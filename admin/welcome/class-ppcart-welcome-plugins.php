<?php

defined('ABSPATH') || exit;

final class PPCart_Welcome_Plugins
{
    public static function recommendations(): array
    {
        return [
            'publishpress-hub' => [
                'name' => __('PublishPress Hub', 'publishpress-cart'),
                'description' => __('Manage updates and translations for your PublishPress plugins.', 'publishpress-cart'),
                'url' => 'https://github.com/publishpress/publishpress-hub/releases/latest',
                'action' => __('Get the Hub', 'publishpress-cart'),
                'external' => true,
            ],
            'press-permit-core' => [
                'name' => __('PublishPress Permissions', 'publishpress-cart'),
                'description' => __('Control who can view and edit content on your store site.', 'publishpress-cart'),
                'url' => 'https://wordpress.org/plugins/press-permit-core/',
                'action' => __('View plugin', 'publishpress-cart'),
            ],
            'capability-manager-enhanced' => [
                'name' => __('PublishPress Capabilities', 'publishpress-cart'),
                'description' => __('Choose which admin tools your store team can use.', 'publishpress-cart'),
                'url' => 'https://wordpress.org/plugins/capability-manager-enhanced/',
                'action' => __('View plugin', 'publishpress-cart'),
            ],
            'post-expirator' => [
                'name' => __('PublishPress Future', 'publishpress-cart'),
                'description' => __('Schedule content changes for promotions and seasonal pages.', 'publishpress-cart'),
                'url' => 'https://wordpress.org/plugins/post-expirator/',
                'action' => __('View plugin', 'publishpress-cart'),
            ],
        ];
    }

    public static function can_install(): bool
    {
        return current_user_can('install_plugins') && current_user_can('activate_plugins');
    }

    public static function cards(): array
    {
        $cards = self::recommendations();
        $installed = get_plugins();
        foreach ($cards as $slug => &$card) {
            $card['state'] = ! empty($card['external']) ? 'external' : 'available';
            foreach (array_keys($installed) as $basename) {
                if ($slug === dirname($basename) || $slug . '.php' === $basename) {
                    $card['state'] = is_plugin_active($basename) ? 'active' : 'installed';
                    break;
                }
            }
        }
        unset($card);
        return $cards;
    }

    public static function enqueue(): void
    {
        if (! apply_filters('ppcart_show_admin_branding', true) || ! self::can_install()) {
            return;
        }
        wp_enqueue_script('ppcart-welcome', plugins_url('../js/ppcart-welcome.js', __FILE__), ['updates'], PPCART_VERSION, true);
        wp_localize_script('ppcart-welcome', 'ppcartWelcome', [
            'installing' => __('Installing…', 'publishpress-cart'),
            'activating' => __('Activating…', 'publishpress-cart'),
            'active' => __('Active', 'publishpress-cart'),
            'installed' => __('Installed', 'publishpress-cart'),
            'failed' => __('The plugin could not be installed. Try again from the Plugins screen.', 'publishpress-cart'),
            'activateManually' => __('Installed. Activate this plugin from the Plugins screen.', 'publishpress-cart'),
        ]);
    }
}
