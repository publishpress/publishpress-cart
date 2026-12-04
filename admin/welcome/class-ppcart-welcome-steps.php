<?php

defined('ABSPATH') || exit;

final class PPCart_Welcome_Steps
{
    public static function visible(): array
    {
        $steps = [
            'store' => [
                'label' => __('Store', 'publishpress-cart'),
                'visible' => true,
                'render' => static function () {
                    require __DIR__ . '/store.php';
                },
                'save' => [self::class, 'save_store'],
                'primary' => __('Save and continue', 'publishpress-cart'),
            ],
            'pages' => [
                'label' => __('Pages', 'publishpress-cart'),
                'visible' => true,
                'render' => static function () {
                    require __DIR__ . '/pages.php';
                },
                'save' => [PPCart_Welcome_Pages::class, 'save'],
                'primary' => PPCart_Welcome_Pages::missing() ? __('Create pages', 'publishpress-cart') : __('Continue', 'publishpress-cart'),
            ],
            'migration' => [
                'label' => __('Migration', 'publishpress-cart'),
                'visible' => PPCart_Welcome_Migration::visible(),
                'render' => static function () {
                    require __DIR__ . '/migration.php';
                },
                'primary' => __('Continue', 'publishpress-cart'),
            ],
            'plugins' => [
                'label' => __('Plugins', 'publishpress-cart'),
                'visible' => (bool) apply_filters('ppcart_show_admin_branding', true),
                'render' => static function () {
                    require __DIR__ . '/plugins.php';
                },
                'primary' => __('Continue', 'publishpress-cart'),
            ],
            'finish' => [
                'label' => __('Finish', 'publishpress-cart'),
                'visible' => true,
                'render' => static function () {
                    require __DIR__ . '/finish.php';
                },
                'primary' => '',
            ],
        ];
        return array_filter($steps, static fn ($step) => $step['visible']);
    }

    public static function save_store(array $input): true|WP_Error
    {
        if ('' === $input['store_name']) {
            return new WP_Error('ppcart_store_name', __('Enter a store name to continue.', 'publishpress-cart'));
        }
        update_option('_ppcart_company_name', $input['store_name']);
        return true;
    }
}
