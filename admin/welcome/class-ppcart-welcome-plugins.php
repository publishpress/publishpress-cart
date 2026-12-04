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
}
