<?php

namespace unit\Checkout;

use Codeception\Test\Unit;
use PublishPress\Stripe\ApiRequestor;
use PublishPress\Stripe\HttpClient\ClientInterface;
use Tests\Support\WordPressStubContext;
use UnitTester;

$autoload = PPCART_PLUGIN_ROOT . 'lib/vendor/publishpress/stripe-php/lib/autoload.php';
if (! class_exists(\PublishPress\Stripe\StripeClient::class, false) && is_readable($autoload)) {
    require_once $autoload;
}

if (! class_exists('PPCart_Currencies', false)) {
    require_once PPCART_PLUGIN_ROOT . 'includes/functions/class-ppcart-currencies.php';
}
if (! function_exists('ppcart_get_zero_decimal_currencies')) {
    require_once PPCART_PLUGIN_ROOT . 'includes/functions/currencies.php';
}
if (! function_exists('ppcart_price_in_cents')) {
    require_once PPCART_PLUGIN_ROOT . 'includes/functions/prices-and-marketing.php';
}
require_once PPCART_PLUGIN_ROOT . 'includes/class-ppcart-feature-support.php';
require_once PPCART_PLUGIN_ROOT . 'public/controllers/order/traits/trait-ppcart-public-order-stripe.php';

class StripeOrderStatusProofHarness
{
    use \PPCart_Public_Order_Stripe_Trait;

    private $stripe_save_helper;

    public function proves($order, $intent_id)
    {
        return $this->stripe_payment_proves_order($order, $intent_id);
    }

    public function state($order, $intent_id)
    {
        return $this->stripe_payment_state_for_order($order, $intent_id);
    }
}

/**
 * The Stripe order-status handler settles an order, and returns its receipt token,
 * only when Stripe confirms that the PaymentIntent the browser names paid that order.
 */
class StripeOrderStatusProofTest extends Unit
{
    /** @var UnitTester */
    protected $tester;

    /** @var array<string, array<string, mixed>> PaymentIntents that Stripe knows, by ID. */
    private $intents = [];

    /** @var array<int, string> Stored transaction ID of every local order, by order ID. */
    private $orders = [];

    /** @var mixed */
    private $previousStripe;

    protected function _before(): void
    {
        WordPressStubContext::clear();

        $this->previousStripe      = $GLOBALS['ppcart_stripe'] ?? null;
        $GLOBALS['ppcart_stripe']  = [ 'sk' => 'sk_test_proof', 'mode' => 'test' ];
        $GLOBALS['ppcart_currency'] = 'USD';

        $this->orders  = [ 10 => 'pi_victim', 20 => 'pi_attacker' ];
        $this->intents = [
            'pi_victim'   => [ 'status' => 'requires_payment_method', 'amount' => 4900, 'currency' => 'usd' ],
            'pi_attacker' => [ 'status' => 'succeeded', 'amount' => 4900, 'currency' => 'usd' ],
        ];

        WordPressStubContext::set('get_option', static function ($key, $default = false) {
            return $default;
        });
        WordPressStubContext::set('apply_filters', static function ($hook, $value) {
            return $value;
        });
        WordPressStubContext::set('get_posts', function ($args) {
            $wanted  = (array) $args['meta_query'][0]['value'];
            $exclude = array_map('intval', (array) $args['post__not_in']);

            return array_keys(array_filter(
                $this->orders,
                static function ($transaction_id, $order_id) use ($wanted, $exclude) {
                    return ! in_array((int) $order_id, $exclude, true) && in_array($transaction_id, $wanted, true);
                },
                ARRAY_FILTER_USE_BOTH
            ));
        });

        $intents = &$this->intents;
        ApiRequestor::setHttpClient(new class ($intents) implements ClientInterface {
            /** @var array<string, array<string, mixed>> */
            private $intents;

            public function __construct(array &$intents)
            {
                $this->intents = &$intents;
            }

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $id = basename((string) parse_url($absUrl, PHP_URL_PATH));

                if ('get' !== strtolower($method) || ! isset($this->intents[ $id ])) {
                    return [ '{"error":{"message":"No such payment_intent"}}', 404, [] ];
                }

                $intent = $this->intents[$id];
                $intent += [
                    'livemode' => false,
                    'amount_received' => 'succeeded' === $intent['status'] ? $intent['amount'] : 0,
                ];

                return [json_encode(['id' => $id, 'object' => 'payment_intent'] + $intent), 200, []];
            }
        });
    }

    protected function _after(): void
    {
        ApiRequestor::setHttpClient(null);
        $GLOBALS['ppcart_stripe'] = $this->previousStripe;
        WordPressStubContext::clear();
    }

    private function order(int $id, array $overrides = [])
    {
        return (object) array_merge(
            [
                'id'             => $id,
                'pay_method'     => 'stripe',
                'transaction_id' => $this->orders[ $id ],
                'amount'         => '49.00',
                'currency'       => 'USD',
            ],
            $overrides
        );
    }

    private function proves($order, $intent_id): bool
    {
        return (new StripeOrderStatusProofHarness())->proves($order, $intent_id);
    }

    public function test_another_orders_id_is_not_proven_by_the_callers_own_paid_intent(): void
    {
        $this->assertFalse($this->proves($this->order(10), 'pi_attacker'));
    }

    public function test_an_order_is_not_proven_without_a_payment_intent(): void
    {
        $this->assertFalse($this->proves($this->order(10), ''));
        $this->assertFalse($this->proves($this->order(10), 'pi_unknown'));
    }

    public function test_the_orders_own_intent_does_not_prove_payment_until_stripe_reports_it_succeeded(): void
    {
        $this->assertFalse($this->proves($this->order(10), 'pi_victim'));

        $this->intents['pi_victim']['status'] = 'succeeded';

        $this->assertTrue($this->proves($this->order(10), 'pi_victim'));
    }

    public function test_a_paid_intent_for_another_amount_or_currency_does_not_prove_the_order(): void
    {
        $this->intents['pi_victim']['status'] = 'succeeded';

        $this->assertFalse($this->proves($this->order(10, [ 'amount' => '490.00' ]), 'pi_victim'));
        $this->assertFalse($this->proves($this->order(10, [ 'currency' => 'EUR' ]), 'pi_victim'));
    }

    public function test_a_succeeded_intent_must_match_received_amount_and_mode(): void
    {
        $this->intents['pi_victim']['status'] = 'succeeded';
        $this->intents['pi_victim']['amount_received'] = 2500;

        $this->assertFalse($this->proves($this->order(10), 'pi_victim'));

        $this->intents['pi_victim']['amount_received'] = 4900;
        $this->intents['pi_victim']['livemode'] = true;

        $this->assertFalse($this->proves($this->order(10), 'pi_victim'));
    }

    public function test_an_order_the_charge_webhook_settled_first_is_still_proven_by_its_intent(): void
    {
        $this->intents['pi_victim'] = [ 'status' => 'succeeded', 'amount' => 4900, 'currency' => 'usd', 'latest_charge' => 'ch_victim' ];
        $this->orders[10]           = 'ch_victim';

        $this->assertTrue($this->proves($this->order(10), 'pi_victim'));
        $this->assertFalse($this->proves($this->order(20), 'pi_victim'));
    }

    public function test_one_paid_intent_does_not_prove_a_second_order(): void
    {
        $this->orders[30] = 'pi_attacker';

        $this->assertFalse($this->proves($this->order(30), 'pi_attacker'));
    }

    public function test_a_payment_that_stripe_still_processes_is_pending_and_not_paid(): void
    {
        $harness = new StripeOrderStatusProofHarness();

        $this->assertSame('', $harness->state($this->order(10), 'pi_victim'));

        $this->intents['pi_victim']['status'] = 'processing';

        $this->assertSame('pending', $harness->state($this->order(10), 'pi_victim'));
        $this->assertFalse($this->proves($this->order(10), 'pi_victim'));
        $this->assertSame('', $harness->state($this->order(10, [ 'amount' => '490.00' ]), 'pi_victim'));
        $this->assertSame('', $harness->state($this->order(20), 'pi_victim'));
    }

    public function test_payment_must_match_the_checkout_product_and_plan(): void
    {
        $this->intents['pi_attacker']['metadata'] = [
            'ppcart_product_id' => '19',
            'ppcart_plan_id' => 'standard',
        ];
        $order = $this->order(20, ['product_id' => 19, 'option_id' => 'standard']);

        $this->assertTrue($this->proves($order, 'pi_attacker'));
        $order->option_id = 'premium';
        $this->assertFalse($this->proves($order, 'pi_attacker'));
        $order->option_id = 'standard';
        $order->product_id = 20;
        $this->assertFalse($this->proves($order, 'pi_attacker'));
    }

    public function test_a_non_stripe_order_is_never_proven(): void
    {
        $this->assertFalse($this->proves($this->order(20, [ 'pay_method' => 'paypal' ]), 'pi_attacker'));
    }
}
