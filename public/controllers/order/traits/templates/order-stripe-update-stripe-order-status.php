<?php

defined('ABSPATH') || exit;


$nonce = isset($_POST['ppcart-nonce']) && is_string($_POST['ppcart-nonce']) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Reading the nonce field for immediate verification.
    ? sanitize_text_field(wp_unslash($_POST['ppcart-nonce'])) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The value is verified immediately below.
    : '';

if (! ppcart_verify_nonce($nonce, 'ppcart_purchase_nonce')) {
    wp_send_json_error([ 'error' => __('Invalid Request', 'publishpress-cart') ]);
}

$post_data = ppcart_filter_input_array(
    INPUT_POST,
    [
        'paymentIntent' => [
            'filter' => FILTER_SANITIZE_FULL_SPECIAL_CHARS,
            'flags'  => FILTER_REQUIRE_ARRAY,
        ],
        'ppcart_temp_order_id'    => FILTER_VALIDATE_INT,
        'ppcart_temp_order_token' => FILTER_SANITIZE_FULL_SPECIAL_CHARS,
    ]
);
$payment_intent = isset($post_data['paymentIntent']) ? ppcart_parse_stripe_payment_intent($post_data['paymentIntent'], false) : [];
$temp_order_id  = isset($post_data['ppcart_temp_order_id']) && false !== $post_data['ppcart_temp_order_id'] && null !== $post_data['ppcart_temp_order_id'] ? absint($post_data['ppcart_temp_order_id']) : 0;
$temp_token     = isset($post_data['ppcart_temp_order_token']) && is_string($post_data['ppcart_temp_order_token']) ? sanitize_text_field($post_data['ppcart_temp_order_token']) : '';

$response = $this->sanitize_order_status_response();

$response_order_id = isset($response['order_id']) ? absint($response['order_id']) : 0;
$checkout_access = $response['ppcart_access'] ?? '';
unset($response['ppcart_access']);

if ($temp_order_id && $temp_order_id !== $response_order_id) {
    wp_send_json_error(['error' => __('Invalid Request', 'publishpress-cart')]);
}

if (! $response_order_id) {
    wp_send_json($response);
}

$stored_temp_token = ppcart_get_post_meta($response_order_id, 'temp_order_token', true);
$has_temp_order_access = $temp_order_id === $response_order_id
    && is_string($stored_temp_token)
    && '' !== $stored_temp_token
    && hash_equals($stored_temp_token, $temp_token);

$cart_order = new PPCart_Order($response_order_id);
if (
    ! $cart_order->id
    || ppcart_order_is_shopping_cart($cart_order)
    || (
        ! $has_temp_order_access
        && ! PPCart_Order::visitor_can_view($response_order_id)
        && ! PPCart_Order::token_matches($response_order_id, $checkout_access)
    )
) {
    wp_send_json_error(['error' => __('Invalid Request', 'publishpress-cart')]);
}

// Order access and payment verification are separate checks.
$intent_id = isset($_POST['intent_id']) && is_string($_POST['intent_id']) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified at the top of this handler.
    ? sanitize_text_field(wp_unslash($_POST['intent_id'])) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified at the top of this handler.
    : '';
if ('' === $intent_id && isset($payment_intent['id']) && is_string($payment_intent['id'])) {
    $intent_id = $payment_intent['id'];
}

$payment_state = $this->stripe_payment_state_for_order($cart_order, $intent_id);

if ('' === $payment_state) {
    wp_send_json_error([ 'error' => __('Invalid Request', 'publishpress-cart') ]);
}

// Do integrations once Stripe confirms the charge. A settled or refunded order keeps its status,
// and a payment that Stripe still processes stays unpaid until its webhook arrives.
if ('paid' === $payment_state && ! in_array($cart_order->status, [ 'paid', 'completed', 'refunded' ], true)) {
    $cart_order->status = 'paid';
    $cart_order->payment_status = 'succeeded';
    ppcart_store_stripe_owned_record($cart_order);
}
$this->clear_temp_order_meta($response_order_id);

wp_send_json($response);
