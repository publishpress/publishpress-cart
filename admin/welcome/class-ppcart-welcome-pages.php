<?php

defined('ABSPATH') || exit;

final class PPCart_Welcome_Pages
{
    public static function rows(): array
    {
        $purposes = [
            'shop' => __('Let customers browse your products.', 'publishpress-cart'),
            'cart' => __('Let customers review their selections.', 'publishpress-cart'),
            'checkout' => __('Collect customer details and payment.', 'publishpress-cart'),
            'account' => __('Give customers access to orders and downloads.', 'publishpress-cart'),
        ];
        $rows = [];
        foreach ((new PPCart_Shopping_Cart_Settings())->page_options() as $option => $page) {
            if (! isset($purposes[$page['role']])) {
                continue;
            }
            $id = absint(get_option($option, 0));
            $usable = $id && 'page' === get_post_type($id) && 'publish' === get_post_status($id);
            $rows[] = [
                'label' => $page['title'],
                'purpose' => $purposes[$page['role']],
                'title' => $usable ? get_the_title($id) : '',
                'url' => $usable ? get_permalink($id) : '',
                'ready' => (bool) $usable,
            ];
        }
        return $rows;
    }

    public static function missing(): bool
    {
        return in_array(false, array_column(self::rows(), 'ready'), true);
    }

    public static function save(): array|WP_Error
    {
        return (new PPCart_Shopping_Cart_Settings())->create_missing_pages();
    }
}
