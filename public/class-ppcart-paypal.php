<?php

if (! defined('ABSPATH')) {
    exit;
}


require_once __DIR__ . '/paypal/traits/trait-ppcart-paypal-requests.php';

require_once __DIR__ . '/paypal/traits/trait-ppcart-paypal-subscriptions.php';

require_once __DIR__ . '/paypal/traits/trait-ppcart-paypal-settings.php';

/**
 * The public-facing functionality of the plugin.
 *
 * @link https://publishpress.com/
 * @since 1.0.0
 *
 * @package PPCart
 * @subpackage PPCart/public
 */

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @package PPCart
 * @subpackage PPCart/public
 * @author PublishPress <help@publishpress.com>
 */
class PPCart_Paypal extends PPCart_Public
{
    use PPCart_Paypal_Requests_Trait;
    use PPCart_Paypal_Subscriptions_Trait;
    use PPCart_Paypal_Settings_Trait;

    /**
     * The ID of this plugin.
     *
     * @since 1.0.0
     * @access private
     * @var string    $plugin_name    The ID of this plugin.
     */
    private $plugin_name;

    /**
     * The version of this plugin.
     *
     * @since 1.0.0
     * @access private
     * @var string    $version    The current version of this plugin.
     */
    private $version;
    private $api_url;

    public static $api_sandbox = 'https://api.sandbox.paypal.com/v1';
    public static $api_production = 'https://api.paypal.com/v1';
    public const SSL_VERIFY_OPTION = '_ppcart_paypal_ssl_verify';
    public const SSL_VERIFY_CONSTANT = 'PPCART_PAYPAL_SSL_VERIFY';


    /**
     * Initialize the class and set its properties.
     *
     * @since 1.0.0
     * @param string    $plugin_name       The name of the plugin.
     * @param string    $version    The version of this plugin.
     * @param bool      $register_hooks Register storefront hooks. Cart checkout uses the shared helpers without registering a second handler.
     */
    public function __construct($plugin_name, $version, $register_hooks = true)
    {
        $this->plugin_name = $plugin_name;
        $this->version = $version;

        $paypal_enabled = $this->paypal_configured();
        if (empty($paypal_enabled) || ! $register_hooks) {
            return;
        }

        $this->api_url = $this->sandbox_enabled() ? self::$api_sandbox : self::$api_production;

        add_action('template_redirect', [$this, 'paypal_process_payment'], 9999);
        add_action('ppcart_order_refund_paypal', [$this, 'paypal_refund'], 10, 2);
        add_filter('ppcart_cancel_subscription', [$this, 'paypal_cancel_subscription'], 10, 4);
        add_filter('ppcart_subscription_pause_restart', [$this, 'paypal_pause_restart_subscription'], 10, 3);
        add_filter('ppcart_enabled_payment_gateways', [$this, 'maybe_add_paypal_enabled']);
        add_filter('ppcart_payment_methods', [$this, 'maybe_add_paypal_pay_method'], 10, 2);

        add_action('wp_ajax_ppcart_paypal_request', [$this, 'paypal_request']);
        add_action('wp_ajax_nopriv_ppcart_paypal_request', [$this, 'paypal_request']);
    }

    public function shopping_cart_checkout(PPCart_Order $order): array|WP_Error
    {
        [$order, $sub, $product_id] = $this->paypal_build_checkout_order($order);
        $this->paypal_store_checkout_order($order, $sub, $product_id, '');
        if (PPCart_Paypal_Onpage::is_active()) {
            return PPCart_Paypal_Onpage::shopping_cart_checkout($order);
        }
        return [
            'status' => 'redirect',
            'url' => apply_filters('ppcart_paypal_checkout_url', $this->build_paypal_url($order, ''), $order, ''),
        ];
    }

    public static function standard_payment_matches(PPCart_Order $order, array $payment): bool
    {
        $terms = get_post_meta($order->id, '_ppcart_paypal_standard_terms', true);
        $terms = is_array($terms) ? $terms : [];
        $mode = $terms['mode'] ?? $order->gateway_mode;
        $merchant = $terms['merchant'] ?? get_option('live' === $mode ? '_ppcart_paypal_email' : '_ppcart_paypal_sandbox_email');
        $receiver = urldecode((string) ($payment['receiver_email'] ?? $payment['business'] ?? ''));
        $custom = urldecode((string) ($payment['custom'] ?? ''));
        $identity = json_decode($custom, true);
        if (! is_array($identity) && preg_match('/^([0-9]+)(?:=([0-9]+))?$/D', $custom, $matches)) {
            $identity = ['order_id' => $matches[1], 'subscription_id' => $matches[2] ?? 0];
        }
        if (
            ! $order->id || 'paypal' !== $order->pay_method
            || ! in_array($mode, ['live', 'test'], true)
            || ('test' === $mode) !== ('disable' !== get_option('_ppcart_paypal_enable_sandbox'))
            || (isset($payment['test_ipn']) && ('1' === (string) $payment['test_ipn']) !== ('test' === $mode))
            || ! $merchant || 0 !== strcasecmp($receiver, (string) $merchant)
            || (int) ($identity['order_id'] ?? 0) !== (int) $order->id
            || (int) ($identity['subscription_id'] ?? 0) !== (int) $order->subscription_id
        ) {
            return false;
        }

        $status = strtolower((string) ($payment['payment_status'] ?? ''));
        $type = (string) ($payment['txn_type'] ?? '');
        $amount = $terms['amount'] ?? $order->amount;
        if ($order->subscription_id) {
            $subscription = new PPCart_Subscription($order->subscription_id);
            $profile = (string) ($subscription->subscription_id ?? '');
            $incoming_profile = (string) ($payment['subscr_id'] ?? '');
            if (! $subscription->id || 'paypal' !== $subscription->pay_method) {
                return false;
            }
            if ('' !== $profile && '' !== $incoming_profile && $profile !== $incoming_profile) {
                return false;
            }
            if (in_array($type, ['subscr_cancel', 'subscr_eot', 'subscr_failed'], true)) {
                return '' !== $profile && $profile === $incoming_profile;
            }
            if ('subscr_signup' === $type) {
                return '' !== $incoming_profile
                    && 0.0 === (float) $amount
                    && isset($payment['amount1'], $payment['amount3'])
                    && is_numeric($payment['amount1']) && 0.0 === (float) $payment['amount1']
                    && PPCart_Paypal_Billing_Shape::money($payment['amount3']) === PPCart_Paypal_Billing_Shape::money($terms['renewal_amount'] ?? $subscription->sub_amount)
                    && strtoupper((string) ($payment['mc_currency'] ?? '')) === strtoupper((string) ($terms['currency'] ?? PPCart_Paypal_Sync::record_currency($order)));
            }
            if ('subscr_payment' === $type && $order->transaction_id && $order->transaction_id !== ($payment['txn_id'] ?? '')) {
                if ('' === $profile || $profile !== $incoming_profile) {
                    return false;
                }
                $amount = $terms['renewal_amount'] ?? $subscription->sub_amount;
            }
        }
        if (strtoupper((string) ($payment['mc_currency'] ?? '')) !== strtoupper((string) ($terms['currency'] ?? PPCart_Paypal_Sync::record_currency($order)))) {
            return false;
        }
        if (in_array($status, ['refunded', 'reversed', 'canceled_reversal'], true)) {
            return ! empty($order->transaction_id)
                && $order->transaction_id === ($payment['parent_txn_id'] ?? '')
                && is_numeric($payment['mc_gross'] ?? null)
                && abs((float) $payment['mc_gross']) <= (float) $order->amount;
        }
        return ! empty($payment['txn_id'])
            && is_numeric($payment['mc_gross'] ?? null)
            && PPCart_Paypal_Billing_Shape::money($payment['mc_gross']) === PPCart_Paypal_Billing_Shape::money($amount);
    }

    public static function shopping_cart_standard_matches(PPCart_Order $order, array $payment): bool
    {
        $custom = json_decode(urldecode((string) ($payment['custom'] ?? '')), true);
        $business = 'live' === $order->gateway_mode ? get_option('_ppcart_paypal_email') : get_option('_ppcart_paypal_sandbox_email');
        $amount_matches = PPCart_Paypal_Billing_Shape::money($payment['mc_gross'] ?? -1) === PPCart_Paypal_Billing_Shape::money($order->amount);
        if ('Refunded' === ($payment['payment_status'] ?? '') && ! empty($order->transaction_id)) {
            $amount_matches = ($payment['parent_txn_id'] ?? '') === $order->transaction_id
                && (float) ($payment['mc_gross'] ?? 0) < 0
                && abs((float) $payment['mc_gross']) <= (float) $order->amount;
        }
        return $order->id && 'paypal' === $order->pay_method
            && ! PPCart_Paypal_Sync::is_onpage_order($order->id)
            && (string) ($custom['order_id'] ?? '') === (string) $order->id
            && strtoupper((string) ($payment['mc_currency'] ?? '')) === PPCart_Paypal_Sync::record_currency($order)
            && $amount_matches
            && strtolower(urldecode((string) ($payment['receiver_email'] ?? $payment['business'] ?? ''))) === strtolower((string) $business);
    }
}
