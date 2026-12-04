<?php

defined('ABSPATH') || exit;

final class PPCart_Welcome_Pages
{
    public static function rows(): array
    {
        $roles = [
            'shop' => ['dashicons-store', __('Customers browse your products.', 'publishpress-cart')],
            'cart' => ['dashicons-cart', __('Customers review what they selected.', 'publishpress-cart')],
            'checkout' => ['dashicons-money-alt', __('Customers enter their details and pay.', 'publishpress-cart')],
            'account' => ['dashicons-admin-users', __('Customers find their orders and downloads.', 'publishpress-cart')],
            'confirmation' => ['dashicons-yes-alt', __('Customers see this page after they pay.', 'publishpress-cart')],
        ];
        $rows = [];
        foreach ((new PPCart_Shopping_Cart_Settings())->page_options() as $option => $page) {
            if (! isset($roles[$page['role']])) {
                continue;
            }
            [$icon, $purpose] = $roles[$page['role']];
            $id = absint(get_option($option, 0));
            $usable = $id && 'page' === get_post_type($id) && 'publish' === get_post_status($id);
            $rows[] = [
                'label' => $page['title'],
                'icon' => $icon,
                'purpose' => $purpose,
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
