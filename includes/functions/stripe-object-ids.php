<?php

if (! defined('ABSPATH')) {
    exit;
}

/*
 * Stripe product and price IDs for each Stripe mode.
 *
 * Test and Live mode are separate Stripe accounts, so a product saved in one
 * mode needs its own Stripe product and prices in the other. The IDs for each
 * mode are kept in one product meta (`_ppcart_stripe_object_ids`):
 *
 *     [
 *         'test' => [
 *             'product' => 'prod_…',
 *             'prices'  => ['<option_id>' => 'price_…', '<option_id>_sale' => 'price_…'],
 *             'terms'   => ['<option_id>' => '10.0000|month|1', ...],
 *         ],
 *         'live' => [...],
 *     ]
 *
 * "terms" records the plan terms each price was saved for. When a plan changes
 * in one mode, the other mode's price no longer matches and is not used until
 * the product is saved in that mode. Checkout then fails instead of charging
 * an old price.
 *
 * The older fields (`_ppcart_stripe_prod_id` and each plan's `stripe_plan_id` /
 * `sale_stripe_plan_id`) still hold the IDs from the last save, for code that
 * reads them directly. They are a fallback only for products saved before the
 * map existed: the old product ID when the map has no product for the mode and
 * the value isn't the other mode's, and an old price ID when neither mode has
 * that price in the map.
 */

/**
 * Return the Stripe mode that new Stripe objects belong to.
 *
 * @param string $mode Optional mode to normalize.
 * @return string 'test' or 'live'.
 */
function ppcart_stripe_object_mode($mode = '')
{
    if (in_array($mode, ['test', 'live'], true)) {
        return $mode;
    }

    global $ppcart_stripe;
    if (is_array($ppcart_stripe) && isset($ppcart_stripe['mode']) && in_array($ppcart_stripe['mode'], ['test', 'live'], true)) {
        return $ppcart_stripe['mode'];
    }

    return ppcart_normalize_stripe_mode();
}

/**
 * Return the other Stripe mode.
 *
 * @param string $mode 'test' or 'live'.
 * @return string
 */
function ppcart_stripe_object_other_mode($mode)
{
    return 'live' === $mode ? 'test' : 'live';
}

/**
 * Return the per-mode Stripe ID map for a product.
 *
 * @param int $post_id Product post ID.
 * @return array<string, array{product: string, prices: array<string, string>, terms: array<string, string>}>
 */
function ppcart_get_stripe_object_ids($post_id)
{
    $map = ppcart_get_post_meta($post_id, 'stripe_object_ids', true);
    $map = is_array($map) ? $map : [];

    foreach (['test', 'live'] as $mode) {
        $entry = isset($map[ $mode ]) && is_array($map[ $mode ]) ? $map[ $mode ] : [];
        $map[ $mode ] = [
            'product' => isset($entry['product']) ? (string) $entry['product'] : '',
            'prices'  => isset($entry['prices']) && is_array($entry['prices']) ? array_map('strval', $entry['prices']) : [],
            'terms'   => isset($entry['terms']) && is_array($entry['terms']) ? array_map('strval', $entry['terms']) : [],
        ];
    }

    return $map;
}

/**
 * Save the per-mode Stripe ID map for a product.
 *
 * @param int   $post_id Product post ID.
 * @param array $map     Map from ppcart_get_stripe_object_ids().
 * @return void
 */
function ppcart_save_stripe_object_ids($post_id, array $map)
{
    ppcart_update_post_meta($post_id, 'stripe_object_ids', $map);
}

/**
 * Return the map key for a plan's price.
 *
 * @param string $option_id Plan option ID.
 * @param bool   $is_sale   Whether this is the sale price.
 * @return string
 */
function ppcart_stripe_price_key($option_id, $is_sale = false)
{
    return (string) $option_id . ($is_sale ? '_sale' : '');
}

/**
 * Return the terms a plan's Stripe price must have: amount, interval and
 * frequency.
 *
 * @param array $option  Plan row from the product's pay_options.
 * @param bool  $is_sale Whether this is the sale price.
 * @return string
 */
function ppcart_stripe_price_terms($option, $is_sale = false)
{
    $option   = is_array($option) ? $option : [];
    $prefix   = $is_sale ? 'sale_' : '';
    $interval = isset($option[ $prefix . 'interval' ]) ? (string) $option[ $prefix . 'interval' ] : '';
    $count    = isset($option[ $prefix . 'frequency' ]) ? absint($option[ $prefix . 'frequency' ]) : 0;

    return implode('|', [
        sprintf('%.4F', (float) ($option[ $prefix . 'price' ] ?? 0)),
        $interval,
        (string) max(1, $count),
    ]);
}

/**
 * Return the Stripe product ID for a product in a mode.
 *
 * @param int    $post_id Product post ID.
 * @param string $mode    Stripe mode. Default: the current mode.
 * @return string Empty when the product has no Stripe product in that mode.
 */
function ppcart_get_stripe_product_id($post_id, $mode = '')
{
    $mode = ppcart_stripe_object_mode($mode);
    $map  = ppcart_get_stripe_object_ids($post_id);

    if ('' !== $map[ $mode ]['product']) {
        return $map[ $mode ]['product'];
    }

    $legacy = (string) ppcart_get_post_meta($post_id, 'stripe_prod_id', true);
    if ('' === $legacy || $legacy === $map[ ppcart_stripe_object_other_mode($mode) ]['product']) {
        return '';
    }

    return $legacy;
}

/**
 * Save the Stripe product ID for a product in a mode.
 *
 * @param int    $post_id    Product post ID.
 * @param string $product_id Stripe product ID.
 * @param string $mode       Stripe mode. Default: the current mode.
 * @return void
 */
function ppcart_set_stripe_product_id($post_id, $product_id, $mode = '')
{
    $mode = ppcart_stripe_object_mode($mode);
    $map  = ppcart_get_stripe_object_ids($post_id);

    $map[ $mode ]['product'] = (string) $product_id;
    ppcart_save_stripe_object_ids($post_id, $map);
    ppcart_update_post_meta($post_id, 'stripe_prod_id', (string) $product_id);
}

/**
 * Return the Stripe price ID for a plan in a mode.
 *
 * Only recurring plans have Stripe prices. For other plans this returns the
 * plan's stored value, which is its option ID.
 *
 * @param int    $post_id Product post ID.
 * @param array  $option  Plan row from the product's pay_options.
 * @param bool   $is_sale Whether to return the sale price.
 * @param string $mode    Stripe mode. Default: the current mode.
 * @return string
 */
function ppcart_get_stripe_price_id($post_id, $option, $is_sale = false, $mode = '')
{
    $option = is_array($option) ? $option : [];
    $field  = ($is_sale ? 'sale_' : '') . 'stripe_plan_id';
    $legacy = isset($option[ $field ]) ? (string) $option[ $field ] : '';

    if (($option['product_type'] ?? '') !== 'recurring' || ! isset($option['option_id'])) {
        return $legacy;
    }

    $mode = ppcart_stripe_object_mode($mode);
    $map  = ppcart_get_stripe_object_ids($post_id);
    $key  = ppcart_stripe_price_key($option['option_id'], $is_sale);

    if (! empty($map[ $mode ]['prices'][ $key ])) {
        $saved_terms = $map[ $mode ]['terms'][ $key ] ?? '';
        if ('' === $saved_terms || ppcart_stripe_price_terms($option, $is_sale) !== $saved_terms) {
            // Unknown terms, or the plan changed after this price was saved in this mode.
            return '';
        }

        return $map[ $mode ]['prices'][ $key ];
    }

    // The old field is only for products saved before the map existed. Once
    // either mode has a price in the map, the old field may hold a stale ID
    // (for example, rewritten by another plugin), so it isn't used.
    $other = $map[ ppcart_stripe_object_other_mode($mode) ]['prices'][ $key ] ?? '';
    if ('' === $legacy || '' !== $other) {
        return '';
    }

    return $legacy;
}

/**
 * Save the Stripe price ID for a plan in a mode.
 *
 * The plan row's own field is saved by the caller with the rest of the row.
 *
 * @param int    $post_id   Product post ID.
 * @param string $option_id Plan option ID.
 * @param bool   $is_sale   Whether this is the sale price.
 * @param string $price_id  Stripe price ID.
 * @param string $mode      Stripe mode. Default: the current mode.
 * @param string $terms     Plan terms from ppcart_stripe_price_terms(), or empty when unknown.
 * @return void
 */
function ppcart_set_stripe_price_id($post_id, $option_id, $is_sale, $price_id, $mode = '', $terms = '')
{
    $mode = ppcart_stripe_object_mode($mode);
    $map  = ppcart_get_stripe_object_ids($post_id);
    $key  = ppcart_stripe_price_key($option_id, $is_sale);

    $map[ $mode ]['prices'][ $key ] = (string) $price_id;
    if ('' !== (string) $terms) {
        $map[ $mode ]['terms'][ $key ] = (string) $terms;
    } else {
        unset($map[ $mode ]['terms'][ $key ]);
    }
    ppcart_save_stripe_object_ids($post_id, $map);
}

/**
 * Whether a Stripe error means the object doesn't exist with this API key.
 *
 * @param Throwable $e Error from the Stripe client.
 * @return bool
 */
function ppcart_stripe_error_is_missing($e)
{
    return is_object($e) && method_exists($e, 'getStripeCode') && 'resource_missing' === $e->getStripeCode();
}

/**
 * Keep an old-field product ID that Stripe can't find in this mode as the
 * other mode's product ID.
 *
 * Products saved before the per-mode map have their IDs only in the old
 * fields. On the first save in the other mode, those IDs are missing there.
 * Keeping the product ID lets a later save in the first mode reuse its Stripe
 * product. Prices are not kept: their plan terms are unknown, so the first
 * mode needs a save before checkout, which creates a price for the current
 * terms.
 *
 * @param int    $post_id Product post ID.
 * @param string $id      Stripe product ID that is missing in this mode.
 * @return void
 */
function ppcart_keep_stripe_id_for_other_mode($post_id, $id)
{
    $id = (string) $id;
    if ('' === $id) {
        return;
    }

    $mode  = ppcart_stripe_object_mode();
    $other = ppcart_stripe_object_other_mode($mode);
    $map   = ppcart_get_stripe_object_ids($post_id);

    if ('' !== $map[ $mode ]['product'] || '' !== $map[ $other ]['product']) {
        return;
    }

    $map[ $other ]['product'] = $id;
    ppcart_save_stripe_object_ids($post_id, $map);
}

/**
 * Return every Stripe price ID stored for a plan, in both modes.
 *
 * Used to find a plan from a Stripe price ID, for example a subscription
 * created in the mode the product was not last saved in.
 *
 * @param int        $post_id   Product post ID.
 * @param string     $option_id Plan option ID.
 * @param array|null $map       Map from ppcart_get_stripe_object_ids(), to skip reading it again.
 * @return string[]
 */
function ppcart_get_stripe_price_ids_for_plan($post_id, $option_id, $map = null)
{
    $map = is_array($map) ? $map : ppcart_get_stripe_object_ids($post_id);
    $ids = [];

    foreach (['test', 'live'] as $mode) {
        foreach ([false, true] as $is_sale) {
            $key = ppcart_stripe_price_key($option_id, $is_sale);
            if (! empty($map[ $mode ]['prices'][ $key ])) {
                $ids[] = $map[ $mode ]['prices'][ $key ];
            }
        }
    }

    return $ids;
}

/**
 * Forget a product's Stripe product and prices in every mode.
 *
 * @param int $post_id Product post ID.
 * @return void
 */
function ppcart_clear_stripe_object_ids($post_id)
{
    ppcart_delete_post_meta($post_id, 'stripe_object_ids');
    ppcart_update_post_meta($post_id, 'stripe_prod_id', '');
}
