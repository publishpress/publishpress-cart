<?php

if (! defined('ABSPATH')) {
    exit;
}


if ('checkout.session' !== self::get($session, 'object', '')) {
    return false;
}

$session_id = self::get($session, 'id', '');
if ('' === $session_id) {
    return false;
}

$origin = self::path($session, [ 'metadata', 'origin' ], '');
if ($origin && $origin !== get_site_url()) {
    self::record_webhook_log(
        $event,
        'skipped',
        'Checkout session does not belong to this site.',
        [
            'session_id' => $session_id,
            'origin'     => $origin,
        ]
    );
    return false;
}

$cart_order = self::find_checkout_session_order($session);

if (! $cart_order || ! $cart_order->id) {
    self::record_webhook_log(
        $event,
        'not_matched',
        'Failed checkout session could not be matched to a local order.',
        [ 'session_id' => $session_id ]
    );
    return false;
}

// A paid order stays paid: only an order that still waits for this payment can fail.
if (PPCart_Order::$pending_str !== $cart_order->status) {
    self::record_webhook_log(
        $event,
        'ignored',
        'Checkout session payment failed, but the order is no longer pending.',
        [
            'session_id' => $session_id,
            'order_id'   => (int) $cart_order->id,
            'status'     => (string) $cart_order->status,
        ]
    );
    return $cart_order;
}

return PPCart_Stripe_Sync_Context::run(
    function () use ($cart_order, $session_id, $event) {
        $cart_order->status = PPCart_Order::$failed_str;
        $cart_order->payment_status = PPCart_Order::$failed_str;
        $cart_order->store();

        delete_transient('ppcart_hosted_session_' . sanitize_key($session_id));
        self::mark_resource_event($cart_order->id, $event);

        self::record_webhook_log(
            $event,
            'applied',
            'Checkout session payment failed and the order was marked failed.',
            [
                'session_id' => $session_id,
                'order_id'   => (int) $cart_order->id,
            ]
        );

        return $cart_order;
    }
);
