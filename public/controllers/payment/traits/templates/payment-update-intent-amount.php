<?php

defined('ABSPATH') || exit;


global $ppcart_stripe, $ppcart_currency, $ppcart_debug_logger, $ppcart_product;

if (! $this->is_connect_destination_configured()) {
    $ppcart_debug_logger->log_debug('Stripe Connect destination is missing or invalid during payment intent update.', 4);
    wp_send_json_error(['error' => $this->get_connect_configuration_error_message()]);
}

$nonce = ppcart_filter_input(INPUT_POST, 'ppcart-nonce', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
$nonce = is_string($nonce) ? sanitize_text_field($nonce) : '';

if (! ppcart_verify_nonce($nonce, 'ppcart_purchase_nonce')) {
    wp_send_json_error(['error' => __('Invalid Request', 'publishpress-cart')]);
}

$echo = ! $pid;
if ($echo) {
    $pid = ppcart_filter_input(INPUT_POST, 'intent_id');
}

$product_id = (int) ppcart_filter_input(INPUT_POST, 'ppcart_product_id', FILTER_VALIDATE_INT);
$order_id = (int) ppcart_filter_input(INPUT_POST, 'ppcart_order_id', FILTER_VALIDATE_INT);
$temp_order_id = (int) ppcart_filter_input(INPUT_POST, 'ppcart_temp_order_id', FILTER_VALIDATE_INT);
$temp_token = ppcart_filter_input(INPUT_POST, 'ppcart_temp_order_token');
$checkout_ref = ppcart_filter_input(INPUT_POST, 'ppcart_checkout_ref');
$gateway_mode = $ppcart_stripe['mode'] ?? '';
$checkout_error = __('This checkout could not be updated. Please refresh and try again.', 'publishpress-cart');

if (
    ! is_string($pid) || 1 !== preg_match('/\Api_[A-Za-z0-9]+\z/', $pid)
    || ! ppcart_checkout_product_is_accessible($product_id)
    || ($order_id && $temp_order_id && $order_id !== $temp_order_id)
) {
    wp_send_json_error(['error' => $checkout_error]);
}

$existing_order = $order_id || $temp_order_id
    ? new PPCart_Order($order_id ?: $temp_order_id)
    : PPCart_Order::get_by_trans_id($pid);
if (
    (($order_id || $temp_order_id) && empty($existing_order->id))
    || ($existing_order && (
        ! ppcart_is_order_post_type(get_post_type($existing_order->id))
        || 'stripe' !== $existing_order->pay_method
        || 'pending-payment' !== $existing_order->status
        || $pid !== $existing_order->transaction_id
        || $product_id !== (int) $existing_order->product_id
        || (! empty($existing_order->gateway_mode) && $gateway_mode !== $existing_order->gateway_mode)
        || ppcart_order_is_shopping_cart($existing_order)
    ))
) {
    wp_send_json_error(['error' => $checkout_error]);
}

$binding = PPCart_Stripe_Checkout_Customer::read_ref($checkout_ref, $gateway_mode);
$stored_token = $existing_order ? ppcart_get_post_meta($existing_order->id, 'temp_order_token', true) : '';
$has_temp_access = is_string($temp_token) && '' !== $temp_token
    && is_string($stored_token) && hash_equals($stored_token, $temp_token);
if (! $has_temp_access && $pid !== ($binding['intent_id'] ?? '')) {
    wp_send_json_error(['error' => $checkout_error]);
}

$ppcart_product = ppcart_setup_product($product_id);
$ppcart_order = new PPCart_Order();
$ppcart_order->load_from_post();
$ppcart_order = apply_filters('ppcart_after_order_load_from_post', $ppcart_order);
$plan_id = (string) $ppcart_order->option_id;

if (
    ! is_object($ppcart_order->plan)
    || '' === $plan_id
    || $product_id !== (int) $ppcart_order->product_id
    || ($existing_order && $plan_id !== (string) $existing_order->option_id)
) {
    wp_send_json_error(['error' => $checkout_error]);
}

$stripe = ppcart_stripe_client($ppcart_stripe['sk']);
$amount = $ppcart_order->amount;
$currency = $existing_order && ! empty($existing_order->currency) ? $existing_order->currency : $ppcart_currency;
$amount_for_stripe = ppcart_price_in_cents($amount, $currency);

$ppcart_debug_logger->log_event(
    'checkout.payment_intent.updating',
    'Updating Stripe PaymentIntent amount before checkout confirmation.',
    [
        'payment_intent_id'   => $pid,
        'amount'              => $amount,
        'amount_stripe_units' => $amount_for_stripe,
        'currency'            => $ppcart_currency,
    ]
);

// Update payment intent amount
try {
    $existing_intent = $stripe->paymentIntents->retrieve($pid);
    if (
        $pid !== ($existing_intent->id ?? '')
        || $product_id !== (int) ($existing_intent->metadata->ppcart_product_id ?? 0)
        || $plan_id !== (string) ($existing_intent->metadata->ppcart_plan_id ?? ($existing_order->option_id ?? ''))
        || strtolower((string) $currency) !== ($existing_intent->currency ?? '')
        || ! in_array($existing_intent->status ?? '', ['requires_payment_method', 'requires_confirmation'], true)
    ) {
        wp_send_json_error(['error' => $checkout_error]);
    }

    $update_args = [
        'amount' => $amount_for_stripe,
    ];
    $update_args = $this->add_connect_args_to_payment_intent($update_args, $amount_for_stripe);

    if (! ppcart_stripe_connect_fee_is_valid($update_args, $amount_for_stripe)) {
        $ppcart_debug_logger->log_event(
            'checkout.payment_intent.invalid_connect_fee',
            'Stripe PaymentIntent Connect fee was missing or invalid during amount update.',
            [
                'payment_intent_id' => $pid,
            ],
            4
        );
        wp_send_json_error([ 'error' => __('This checkout could not be started. Please contact the site administrator.', 'publishpress-cart') ]);
    }

    $intent = $stripe->paymentIntents->update(
        $pid,
        $update_args
    );
} catch (Exception $e) {
    $ppcart_debug_logger->log_event(
        'checkout.payment_intent.failed',
        'Stripe PaymentIntent amount update failed: ' . $e->getMessage(),
        [
            'payment_intent_id' => $pid,
        ],
        4
    );
    echo esc_html($e->getMessage());
    exit();
}

$ppcart_debug_logger->log_event(
    'checkout.payment_intent.updated',
    'Stripe PaymentIntent amount updated successfully.',
    [
        'payment_intent_id'   => $pid,
        'amount'              => $amount,
        'amount_stripe_units' => $amount_for_stripe,
        'currency'            => $ppcart_currency,
    ],
    0
);

if ($existing_order) {
    $current_order = new PPCart_Order($existing_order->id);
    if ('pending-payment' === $current_order->status && $pid === $current_order->transaction_id) {
        ppcart_update_post_meta($current_order->id, 'amount', $amount);
    }
}

// Return early for ajax callers after updating the amount.
if ($echo) {
    echo esc_html($amount);
    exit();
}

return $amount;
