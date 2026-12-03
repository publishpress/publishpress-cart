<?php

declare(strict_types=1);

namespace Tests\Integration\Checkout;

use lucatume\WPBrowser\TestCase\WPTestCase;
use PublishPress\Stripe\ApiRequestor;
use PublishPress\Stripe\HttpClient\ClientInterface;

/**
 * The Stripe order-status handler requires order access and independent payment verification.
 */
class StripeOrderStatusProofTest extends WPTestCase
{
    /**
     * @var \IntegrationTester
     */
    protected $tester;

    /**
     * @var mixed
     */
    private $previousStripeSettings;

    /**
     * @var int
     */
    private $victimOrderId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        global $ppcart_stripe;
        $this->previousStripeSettings = $ppcart_stripe;
        $ppcart_stripe = [ 'sk' => 'sk_test_status', 'mode' => 'test' ];

        // Stripe knows two intents: the victim's is unpaid, the attacker's own is paid.
        ApiRequestor::setHttpClient(new class implements ClientInterface {
            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $intents = [
                    'pi_victimunpaid' => 'requires_payment_method',
                    'pi_victimpaid'   => 'succeeded',
                    'pi_attackerpaid' => 'succeeded',
                    'pi_partial'      => 'succeeded',
                    'pi_wrongmode'    => 'succeeded',
                    'pi_wrongamount'  => 'succeeded',
                    'pi_wrongcurrency' => 'succeeded',
                    'pi_wrongmerchant' => 'succeeded',
                    'pi_processing'   => 'processing',
                ];
                $id = basename((string) parse_url($absUrl, PHP_URL_PATH));

                if ('get' !== strtolower($method) || ! isset($intents[ $id ])) {
                    return [ '{"error":{"message":"No such payment_intent"}}', 404, [] ];
                }

                return [
                    (string) wp_json_encode([
                        'id'       => $id,
                        'object'   => 'payment_intent',
                        'status'   => $intents[ $id ],
                        'amount'   => 'pi_wrongamount' === $id ? 5000 : 4900,
                        'amount_received' => 'pi_partial' === $id ? 2500 : 4900,
                        'currency' => 'pi_wrongcurrency' === $id ? 'eur' : 'usd',
                        'livemode' => 'pi_wrongmode' === $id,
                        'transfer_data' => 'pi_wrongmerchant' === $id ? ['destination' => 'acct_other'] : null,
                    ]),
                    200,
                    [],
                ];
            }
        });

        $this->victimOrderId = $this->createOrder('pi_victimunpaid');
    }

    protected function tearDown(): void
    {
        global $ppcart_stripe;
        $ppcart_stripe = $this->previousStripeSettings;

        ApiRequestor::setHttpClient(null);

        $_POST    = [];
        $_REQUEST = [];

        parent::tearDown();
    }

    public function test_another_orders_id_with_a_forged_succeeded_status_is_rejected(): void
    {
        $this->createOrder('pi_attackerpaid');

        foreach ([ 'pi_attackerpaid', 'pi_victimunpaid', '' ] as $intentId) {
            $response = $this->updateOrderStatus($this->victimOrderId, $intentId);

            $this->assertSame([ 'success' => false, 'data' => [ 'error' => 'Invalid Request' ] ], $response);
            $this->assertSame('pending-payment', (new \PPCart_Order($this->victimOrderId))->status);
        }
    }

    public function test_checkout_status_requires_order_access_even_for_a_paid_order(): void
    {
        $orderId = $this->createOrder('pi_victimpaid');
        $error = ['success' => false, 'data' => ['error' => 'Invalid Request']];

        $this->assertSame($error, $this->updateOrderStatus($orderId, 'pi_victimpaid'));
        $this->assertEmpty(ppcart_get_post_meta($orderId, \PPCart_Order::INVOICE_TOKEN_META_KEY, true));

        $access = \PPCart_Order::ensure_invoice_access_token($orderId);
        $response = $this->updateOrderStatus($orderId, 'pi_victimpaid', $access);

        $this->assertSame('paid', (new \PPCart_Order($orderId))->status);
        $this->assertSame($orderId, (int) $response['order_id']);
        $this->assertArrayNotHasKey('ppcart_access', $response);

        $retry = $this->updateOrderStatus($orderId, 'pi_victimpaid', $access, true);
        $this->assertSame($orderId, (int) $retry['order_id']);
        $this->assertArrayNotHasKey('ppcart_access', $retry);
        $this->assertSame($error, $this->updateOrderStatus($orderId, 'pi_victimpaid'));
        $this->assertSame($error, $this->updateOrderStatus($orderId, 'pi_attackerpaid', $access));
    }

    public function test_authorized_checkout_waits_for_matching_settled_funds(): void
    {
        foreach (['pi_victimunpaid', 'pi_partial', 'pi_wrongmode', 'pi_wrongamount', 'pi_wrongcurrency', 'pi_wrongmerchant'] as $intentId) {
            // Reuse the unpaid order created by setUp so the test isolates each payment check.
            $orderId = 'pi_victimunpaid' === $intentId ? $this->victimOrderId : $this->createOrder($intentId);
            $access = \PPCart_Order::ensure_invoice_access_token($orderId);
            $response = $this->updateOrderStatus($orderId, $intentId, $access);

            $this->assertFalse($response['success'], $intentId);
            $this->assertSame('pending-payment', (new \PPCart_Order($orderId))->status, $intentId);
        }

        $orderId = $this->createOrder('pi_processing');
        $access = \PPCart_Order::ensure_invoice_access_token($orderId);
        $this->assertSame($orderId, (int) $this->updateOrderStatus($orderId, 'pi_processing', $access)['order_id']);
        $this->assertSame('pending-payment', (new \PPCart_Order($orderId))->status);
    }

    private function createOrder(string $intentId): int
    {
        $orderId = (int) wp_insert_post(
            [
                'post_type'   => ppcart_live_post_type('order'),
                'post_status' => 'publish',
                'post_title'  => 'Order for ' . $intentId,
            ]
        );
        ppcart_update_post_meta($orderId, 'pay_method', 'stripe');
        ppcart_update_post_meta($orderId, 'gateway_mode', 'test');
        ppcart_update_post_meta($orderId, 'status', 'pending-payment');
        ppcart_update_post_meta($orderId, 'transaction_id', $intentId);
        ppcart_update_post_meta($orderId, 'amount', '49.00');
        ppcart_update_post_meta($orderId, 'currency', 'USD');

        return $orderId;
    }

    /**
     * Runs the handler registered on the public `ppcart_update_stripe_order_status` AJAX route.
     *
     * @return mixed Decoded JSON response.
     */
    private function updateOrderStatus(int $orderId, string $intentId, string $access = '', bool $nested = false)
    {
        wp_set_current_user(0);

        $post = [
            'ppcart-nonce'  => wp_create_nonce('ppcart_purchase_nonce'),
            'response'      => [ 'order_id' => (string) $orderId ],
            'paymentIntent' => [ 'id' => $intentId, 'status' => 'succeeded' ],
            'intent_id'     => $intentId,
        ];
        if ($nested) {
            $post['response']['ppcart_access'] = $access;
        } else {
            $post['token'] = $access;
        }
        $_POST    = $post;
        $_REQUEST = $post;

        $die = static function (): \Closure {
            return static function (): void {
                throw new \WPDieException('');
            };
        };
        add_filter('wp_die_ajax_handler', $die, 999);
        add_filter('wp_die_handler', $die, 999);
        add_filter('wp_doing_ajax', '__return_true');
        ob_start();
        try {
            (new \PPCart_Public_Order_Controller())->update_stripe_order_status();
        } catch (\WPDieException $e) {
            unset($e);
        } finally {
            $output = (string) ob_get_clean();
            remove_filter('wp_die_ajax_handler', $die, 999);
            remove_filter('wp_die_handler', $die, 999);
            remove_filter('wp_doing_ajax', '__return_true');
        }

        return json_decode($output, true);
    }
}
