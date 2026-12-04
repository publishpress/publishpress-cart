<?php

defined('ABSPATH') || exit;

final class PPCart_Welcome_Plugins
{
    private const HUB_BASENAME = 'publishpress-hub/publishpress-hub.php';

    public const HUB_URL = 'https://github.com/publishpress/publishpress-hub/releases/latest';

    public static function hub_state(): string
    {
        if (is_plugin_active(self::HUB_BASENAME)) {
            return 'active';
        }
        return isset(get_plugins()[self::HUB_BASENAME]) ? 'installed' : 'missing';
    }
}
