<?php

defined('ABSPATH') || exit;

/**
 * @return array<string, string> Checkout experiences and their labels.
 */
function ppcart_stripe_checkout_experience_labels(): array
{
    return [
        'element' => __('Payment Element', 'publishpress-cart'),
        'classic' => __('Classic card form', 'publishpress-cart'),
        'hosted' => __('Stripe-hosted page', 'publishpress-cart'),
    ];
}

/**
 * Resolve a product override, falling back to the store checkout experience.
 *
 * @param int $product_id Product post ID, or zero for the store default.
 * @return string
 */
function ppcart_get_product_stripe_checkout_experience(int $product_id): string
{
    $experience = $product_id ? get_post_meta($product_id, '_ppcart_stripe_experience', true) : '';

    return is_string($experience) && isset(ppcart_stripe_checkout_experience_labels()[$experience])
        ? $experience : ppcart_get_stripe_checkout_experience();
}

/**
 * @param int $product_id Product post ID.
 * @return bool Whether classic checkout has express payment enabled.
 */
function ppcart_product_stripe_express_payment(int $product_id): bool
{
    return 'classic' === ppcart_get_product_stripe_checkout_experience($product_id)
        && get_option('_ppcart_stripe_express_payment_enable');
}

add_filter('ppcart_show_orderbump', 'ppcart_stripe_checkout_show_order_bumps', 999, 2);
add_filter('ppcart_show_orderbumps', 'ppcart_stripe_checkout_show_order_bumps', 999, 2);

/**
 * @param mixed $show Whether to show order bumps.
 * @param int $product_id Product post ID.
 * @return mixed
 */
function ppcart_stripe_checkout_show_order_bumps($show, $product_id)
{
    return 'hosted' === ppcart_get_product_stripe_checkout_experience((int) $product_id) ? false : $show;
}

add_filter('ppcart_checkout_block_sections', 'ppcart_stripe_checkout_block_sections', 20, 3);

/**
 * @param array $sections Checkout block section availability.
 * @param int $product_id Product post ID.
 * @param object|null $product Checkout product.
 * @return array
 */
function ppcart_stripe_checkout_block_sections($sections, $product_id, $product = null)
{
    if ('hosted' === ppcart_get_product_stripe_checkout_experience((int) $product_id)) {
        $sections['order_bumps'] = false;
    }

    return $sections;
}

/**
 * @return string Limitations of Stripe-hosted checkout.
 */
function ppcart_stripe_hosted_checkout_warning(): string
{
    return __('Offers during checkout and one-click upsells/downsells are not available in this mode. Coupons continue to work.', 'publishpress-cart');
}
