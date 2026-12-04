<?php

defined('ABSPATH') || exit;

final class PPCart_Welcome_Plugins
{
    public static function recommendations(): array
    {
        return [
            'simple-tags' => ['taxonomies', 'simple-tags.php', 'taxopress-pro/taxopress-pro.php', __('PublishPress Taxonomies', 'publishpress-cart'), __('Create and manage tags, categories, and taxonomy terms.', 'publishpress-cart')],
            'tag-groups' => ['tag-groups', 'tag-groups.php', 'tag-groups-pro/tag-groups-pro.php', __('PublishPress Tag Groups', 'publishpress-cart'), __('Organize taxonomy terms into groups and display them in clouds, tabs, and lists.', 'publishpress-cart')],
            'publishpress-checklists' => ['checklists', 'publishpress-checklists.php', 'publishpress-checklists-pro/publishpress-checklists-pro.php', __('PublishPress Checklists', 'publishpress-cart'), __('Define tasks that authors must complete before publishing.', 'publishpress-cart')],
            'press-permit-core' => ['permissions', 'press-permit-core.php', 'presspermit-pro/presspermit-pro.php', __('PublishPress Permissions', 'publishpress-cart'), __('Control who can edit and view your content.', 'publishpress-cart')],
            'publishpress-authors' => ['authors', 'publishpress-authors.php', 'publishpress-authors-pro/publishpress-authors-pro.php', __('PublishPress Authors', 'publishpress-cart'), __('Create, manage and display authors for your content.', 'publishpress-cart')],
            'advanced-gutenberg' => ['blocks', 'advanced-gutenberg.php', 'advanced-gutenberg-pro/advanced-gutenberg-pro.php', __('PublishPress Blocks', 'publishpress-cart'), __('All the tools you need to improve the block editor.', 'publishpress-cart')],
            'capability-manager-enhanced' => ['capabilities', 'capsman-enhanced.php', 'capabilities-pro/capabilities-pro.php', __('PublishPress Capabilities', 'publishpress-cart'), __('Control your admin area and user roles.', 'publishpress-cart')],
            'post-expirator' => ['future', 'post-expirator.php', 'publishpress-future-pro/publishpress-future-pro.php', __('PublishPress Future', 'publishpress-cart'), __('Schedule changes to your posts.', 'publishpress-cart')],
            'publishpress' => ['planner', 'publishpress.php', 'publishpress-pro/publishpress-pro.php', __('PublishPress Planner', 'publishpress-cart'), __('Organize, schedule, and plan your publishing.', 'publishpress-cart')],
            'revisionary' => ['revisions', 'revisionary.php', 'revisionary-pro/revisionary-pro.php', __('PublishPress Revisions', 'publishpress-cart'), __('Approve and schedule new versions of your published posts.', 'publishpress-cart')],
            'organize-series' => ['series', 'orgSeries.php', 'publishpress-series-pro/publishpress-series-pro.php', __('PublishPress Series', 'publishpress-cart'), __('Organize your posts into issues or series.', 'publishpress-cart')],
            'tinypress' => ['shortlinks', 'tinypress.php', 'publishpress-shortlinks-pro/publishpress-shortlinks-pro.php', __('PublishPress Shortlinks', 'publishpress-cart'), __('Create custom URLs for your posts and external links.', 'publishpress-cart')],
            'publishpress-statuses' => ['statuses', 'publishpress-statuses.php', 'publishpress-statuses-pro/publishpress-statuses-pro.php', __('PublishPress Statuses', 'publishpress-cart'), __('Create custom statuses and publishing workflows.', 'publishpress-cart')],
        ];
    }

    public static function can_install(): bool
    {
        return current_user_can('install_plugins') && current_user_can('activate_plugins');
    }

    public static function cards(): array
    {
        $installed = get_plugins();
        $cards = [];
        foreach (self::recommendations() as $slug => [$icon, $file, $pro, $name, $description]) {
            $state = 'available';
            foreach ([$slug . '/' . $file, $pro] as $basename) {
                if (is_plugin_active($basename)) {
                    $state = 'active';
                    break;
                }
                if (isset($installed[$basename])) {
                    $state = 'installed';
                }
            }
            $cards[$slug] = [
                'name' => $name,
                'description' => $description,
                'icon' => plugins_url('../assets/welcome-plugins/' . $icon . '.png', __FILE__),
                'url' => 'https://wordpress.org/plugins/' . $slug . '/',
                'state' => $state,
            ];
        }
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
