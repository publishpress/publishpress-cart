<?php

defined('ABSPATH') || exit;

final class PPCart_Welcome_Steps
{
    public static function visible(): array
    {
        $branded = (bool) apply_filters('ppcart_show_admin_branding', true);
        $steps = [
            'store' => [
                'label' => __('Store name', 'publishpress-cart'),
                'visible' => true,
                'template' => 'store.php',
                'art' => $branded,
                'save' => [self::class, 'save_store'],
                'primary' => __('Save and continue', 'publishpress-cart'),
            ],
            'pages' => [
                'label' => __('Pages', 'publishpress-cart'),
                'visible' => true,
                'template' => 'pages.php',
                'art' => false,
                'save' => [PPCart_Welcome_Pages::class, 'save'],
                'primary' => PPCart_Welcome_Pages::missing() ? __('Create pages', 'publishpress-cart') : __('Continue', 'publishpress-cart'),
            ],
            'plugins' => [
                'label' => __('Plugins', 'publishpress-cart'),
                'visible' => $branded,
                'template' => 'plugins.php',
                'art' => false,
                'primary' => __('Continue', 'publishpress-cart'),
            ],
            'finish' => [
                'label' => __('Finish', 'publishpress-cart'),
                'visible' => true,
                'template' => 'finish.php',
                'art' => $branded,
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
