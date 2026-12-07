<?php

defined('ABSPATH') || exit;

trait PPCart_Public_Order_Stripe_Trait
{
    public function get_stripe_save_helper()
    {
        if (null === $this->stripe_save_helper) {
            $this->stripe_save_helper = new PPCart_Stripe_Save_Helper();
        }

        return $this->stripe_save_helper;
    }

    public function update_stripe_order_status()
    {
        $__ppcart_template_result = include __DIR__ . '/templates/order-stripe-update-stripe-order-status.php';
        return 1 === $__ppcart_template_result ? null : $__ppcart_template_result;
    }

    private function clear_temp_order_meta($order_id)
    {
        ppcart_delete_post_meta($order_id, 'temp_order_token');
        ppcart_delete_post_meta($order_id, 'preloaded_intent');
        ppcart_delete_post_meta($order_id, 'preloaded_intent_created');
        ppcart_delete_post_meta($order_id, 'preloaded_intent_cleanup_attempts');
    }

    /**
     * Prove with Stripe that the caller paid for this order.
     *
     * The browser that ran the checkout holds the PaymentIntent ID; the order stores
     * that ID (or, after the charge webhook, the charge of that intent). The status,
     * amount and currency are read from Stripe and never from the request.
     *
     * @param PPCart_Order $cart_order Order named by the request.
     * @param string       $intent_id  PaymentIntent ID posted by the browser.
     * @return bool
     */
    private function stripe_payment_proves_order($cart_order, $intent_id)
    {
        return 'paid' === $this->stripe_payment_state_for_order($cart_order, $intent_id);
    }

    /**
     * What Stripe says about the caller's payment for this order.
     *
     * @param PPCart_Order $cart_order Order named by the request.
     * @param string       $intent_id  PaymentIntent ID posted by the browser.
     * @return string 'paid' when the payment succeeded for the order's amount; 'pending' when
     *                the order's own payment is confirmed but not settled yet (a bank debit,
     *                or a charge that waits for capture); '' when the request proves nothing.
     */
    private function stripe_payment_state_for_order($cart_order, $intent_id)
    {
        global $ppcart_stripe, $ppcart_currency;

        $stored_payment_id = is_string($cart_order->transaction_id) ? $cart_order->transaction_id : '';
        $mode = ppcart_normalize_stripe_mode($ppcart_stripe['mode'] ?? '');

        if (
            ! $cart_order->id
            || 'stripe' !== $cart_order->pay_method
            || ! is_string($intent_id)
            || 1 !== preg_match('/^pi_[A-Za-z0-9]+$/', $intent_id)
            || '' === $stored_payment_id
            || (! empty($cart_order->gateway_mode) && $mode !== $cart_order->gateway_mode)
            || empty($ppcart_stripe['sk'])
        ) {
            return '';
        }

        try {
            $intent = ppcart_stripe_client($ppcart_stripe['sk'])->paymentIntents->retrieve($intent_id);
        } catch (Exception $e) {
            return '';
        }

        if (
            ! is_object($intent)
            || ! isset($intent->id, $intent->livemode)
            || $intent->id !== $intent_id
            || $intent->livemode !== ('live' === $mode)
        ) {
            return '';
        }

        $intent_product_id = (int) ($intent->metadata->ppcart_product_id ?? 0);
        $intent_plan_id = (string) ($intent->metadata->ppcart_plan_id ?? '');
        if (
            (! empty($cart_order->product_id) && (int) $cart_order->product_id !== $intent_product_id)
            || ('' !== $intent_plan_id && $intent_plan_id !== (string) ($cart_order->option_id ?? ''))
        ) {
            return '';
        }

        $connect = ppcart_get_stripe_connect_config();
        $destination = $connect['enabled'] && ! $connect['is_oauth_access_token_key']
            ? $connect['destination']
            : '';
        if ($destination !== ($intent->transfer_data->destination ?? '')) {
            return '';
        }

        $charge_id   = isset($intent->latest_charge) ? $intent->latest_charge : '';
        $charge_id   = is_object($charge_id) && isset($charge_id->id) ? $charge_id->id : $charge_id;
        $payment_ids = array_values(array_filter([ $intent_id, is_string($charge_id) ? $charge_id : '' ]));

        if (! in_array($stored_payment_id, $payment_ids, true)) {
            return '';
        }

        // One payment settles one order.
        $other_orders = get_posts([
            'post_type'      => ppcart_query_post_types('order'),
            'post_status'    => 'any',
            'posts_per_page' => 1,
            'fields'         => 'ids',
            // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Exclude this order when checking for another order with the same transaction.
            'post__not_in'   => [ (int) $cart_order->id ],
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Querying by transaction meta key.
            'meta_query'     => [
                [
                    'key'     => ppcart_meta_key('transaction_id'),
                    'value'   => $payment_ids,
                    'compare' => 'IN',
                ],
            ],
        ]);
        if (! empty($other_orders)) {
            return '';
        }

        $currency = is_string($cart_order->currency) && '' !== $cart_order->currency ? $cart_order->currency : (string) $ppcart_currency;

        $expected_amount = ppcart_price_in_cents($cart_order->amount, $currency);
        if (
            ! isset($intent->status, $intent->amount, $intent->currency)
            || strtolower((string) $intent->currency) !== strtolower($currency)
            || (int) $intent->amount !== $expected_amount
        ) {
            return '';
        }

        if ('succeeded' === $intent->status) {
            return isset($intent->amount_received) && (int) $intent->amount_received === $expected_amount ? 'paid' : '';
        }

        return in_array($intent->status, [ 'processing', 'requires_capture' ], true) ? 'pending' : '';
    }

    private function sanitize_order_status_response()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce is verified before this helper reads the nested response payload.
        if (! isset($_POST['response']) || ! is_array($_POST['response'])) {
            return [];
        }

        $response = [];

        foreach ([ 'formAction', 'redirect' ] as $field) {
            if (isset($_POST['response'][ $field ]) && is_scalar($_POST['response'][ $field ])) {
                $response[ $field ] = esc_url_raw(wp_unslash($_POST['response'][ $field ]));
            }
        }

        foreach ([ 'order_id', 'ppcart_order_id', 'ppcart_temp_order_id', 'prod_id' ] as $field) {
            if (isset($_POST['response'][ $field ]) && is_scalar($_POST['response'][ $field ])) {
                $response[ $field ] = absint(wp_unslash($_POST['response'][ $field ]));
            }
        }

        $text_fields = [
            'ppcart_temp_order_token',
            'ppcart_access',
            'intent_id',
            'customer_id',
            'clientSecret',
            'paymentMethodId',
            'preloadedIntent',
            'directConfirmation',
            'amount',
            'error',
            'vat_error',
            'is_vat',
        ];
        foreach ($text_fields as $field) {
            if (isset($_POST['response'][ $field ]) && is_scalar($_POST['response'][ $field ])) {
                $response[ $field ] = sanitize_text_field(wp_unslash($_POST['response'][ $field ]));
            }
        }

        $core_fields = array_merge([ 'formAction', 'redirect', 'order_id', 'ppcart_order_id', 'ppcart_temp_order_id', 'prod_id' ], $text_fields);
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Extension-field container traversal; every key and scalar leaf is unslashed and sanitized below.
        foreach ($_POST['response'] as $field => $value) {
            $field = sanitize_text_field(wp_unslash((string) $field));
            if (in_array($field, $core_fields, true) || '' === $field) {
                continue;
            }

            if (! is_array($value)) {
                if (is_scalar($value)) {
                    $response[ $field ] = wp_kses_post(wp_unslash((string) $value));
                }
                continue;
            }

            $response[ $field ] = [];
            foreach ($value as $member_key => $member) {
                $member_key = sanitize_text_field(wp_unslash((string) $member_key));
                if ('' === $member_key) {
                    continue;
                }

                if (! is_array($member)) {
                    if (is_scalar($member)) {
                        $response[ $field ][ $member_key ] = wp_kses_post(wp_unslash((string) $member));
                    }
                    continue;
                }

                $response[ $field ][ $member_key ] = [];
                foreach ($member as $entry) {
                    if (is_scalar($entry)) {
                        $response[ $field ][ $member_key ][] = wp_kses_post(wp_unslash((string) $entry));
                    }
                }
            }
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        return ppcart_parse_stripe_status_response($response, false);
    }

    public function update_stripe_card()
    {
        $__ppcart_template_result = include __DIR__ . '/templates/order-stripe-ppcart-update-stripe-card.php';
        return 1 === $__ppcart_template_result ? null : $__ppcart_template_result;
    }

    public function show_stripe_payment_method($order)
    {
        if (!empty($order->customer_id)) {
            $instance = PPCart_Stripe::instance();

            if (! $instance->stripe()) {
                return;
            }

            $cards = $instance->getPaymentMethods($order->customer_id);
            if (!empty($cards)) {
                $order->card = current($cards['data']);
                ppcart_helper()->renderTemplate('my-account/card-details', $order);
            }
        }
    }
}
