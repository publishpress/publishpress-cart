<?php

namespace unit\Prices;

use Codeception\Test\Unit;
use Tests\Support\WordPressStubContext;
use UnitTester;

class StripeObjectIdsTest extends Unit
{
    /**
     * @var UnitTester
     */
    protected $tester;

    /**
     * In-memory post meta: [post_id][meta_key] => value.
     *
     * @var array<int, array<string, mixed>>
     */
    private $meta = [];

    protected function _before(): void
    {
        WordPressStubContext::clear();
        $this->meta = [];

        WordPressStubContext::set(
            'get_post_meta',
            function ($post_id, $key = '', $single = false) {
                return $this->meta[ $post_id ][ $key ] ?? '';
            }
        );
        WordPressStubContext::set(
            'update_post_meta',
            function ($post_id, $key, $value) {
                $this->meta[ $post_id ][ $key ] = $value;
                return true;
            }
        );
        WordPressStubContext::set(
            'get_option',
            static function ($option, $default = false) {
                return $default;
            }
        );

        WordPressStubContext::set(
            'add_filter',
            static function () {
                return true;
            }
        );
        WordPressStubContext::set(
            'apply_filters',
            static function ($hook, $value) {
                return $value;
            }
        );

        if (! function_exists('ppcart_plan')) {
            require_once PPCART_PLUGIN_ROOT . 'includes/functions/plans-and-subscriptions.php';
        }
        if (! function_exists('ppcart_format_price')) {
            require_once PPCART_PLUGIN_ROOT . 'includes/functions/orders-products-and-formatting.php';
        }

        $GLOBALS['ppcart_stripe'] = ['mode' => 'test'];
    }

    protected function _after(): void
    {
        unset($GLOBALS['ppcart_stripe']);
        WordPressStubContext::clear();
        parent::_after();
    }

    private function useMode(string $mode): void
    {
        $GLOBALS['ppcart_stripe'] = ['mode' => $mode];
    }

    private function recurringPlan(string $legacy_price = ''): array
    {
        return [
            'option_id'      => 'monthly',
            'product_type'   => 'recurring',
            'stripe_plan_id' => $legacy_price,
            'price'          => '10',
            'interval'       => 'month',
            'frequency'      => '1',
            'installments'   => '-1',
        ];
    }

    /**
     * @test-id UT-390
     */
    public function test_UT_390_product_id_is_kept_per_mode(): void
    {
        ppcart_set_stripe_product_id(10, 'prod_test');
        $this->useMode('live');
        ppcart_set_stripe_product_id(10, 'prod_live');

        $this->assertSame('prod_live', ppcart_get_stripe_product_id(10));
        $this->useMode('test');
        $this->assertSame('prod_test', ppcart_get_stripe_product_id(10));
        $this->assertSame('prod_live', $this->meta[10]['_ppcart_stripe_prod_id'], 'The old field holds the last saved ID.');
    }

    /**
     * @test-id UT-391
     */
    public function test_UT_391_legacy_product_id_is_used_when_mode_is_unknown(): void
    {
        $this->meta[10]['_ppcart_stripe_prod_id'] = 'prod_legacy';

        $this->assertSame('prod_legacy', ppcart_get_stripe_product_id(10));
        $this->useMode('live');
        $this->assertSame('prod_legacy', ppcart_get_stripe_product_id(10));
    }

    /**
     * @test-id UT-392
     */
    public function test_UT_392_legacy_product_id_from_other_mode_is_not_used(): void
    {
        $this->useMode('live');
        ppcart_set_stripe_product_id(10, 'prod_live');

        $this->useMode('test');
        $this->assertSame('', ppcart_get_stripe_product_id(10));
    }

    /**
     * @test-id UT-393
     */
    public function test_UT_393_price_ids_are_kept_per_mode(): void
    {
        $plan = $this->recurringPlan('price_live');
        $sale = ['sale_price' => '8', 'sale_interval' => 'month', 'sale_frequency' => '1'] + $plan;
        ppcart_set_stripe_price_id(10, 'monthly', false, 'price_test', '', ppcart_stripe_price_terms($plan));
        ppcart_set_stripe_price_id(10, 'monthly', true, 'price_test_sale', '', ppcart_stripe_price_terms($sale, true));
        $this->useMode('live');
        ppcart_set_stripe_price_id(10, 'monthly', false, 'price_live', '', ppcart_stripe_price_terms($plan));

        $this->assertSame('price_live', ppcart_get_stripe_price_id(10, $plan));
        $this->useMode('test');
        $this->assertSame('price_test', ppcart_get_stripe_price_id(10, $plan));
        $this->assertSame('price_test_sale', ppcart_get_stripe_price_id(10, $sale, true));
        $this->assertSame(
            ['price_test', 'price_test_sale', 'price_live'],
            ppcart_get_stripe_price_ids_for_plan(10, 'monthly')
        );
    }

    /**
     * @test-id UT-394
     */
    public function test_UT_394_legacy_price_id_rules(): void
    {
        $this->assertSame('price_legacy', ppcart_get_stripe_price_id(10, $this->recurringPlan('price_legacy')));

        $this->useMode('live');
        ppcart_set_stripe_price_id(10, 'monthly', false, 'price_live', '', ppcart_stripe_price_terms($this->recurringPlan()));
        $this->useMode('test');
        $this->assertSame('', ppcart_get_stripe_price_id(10, $this->recurringPlan('price_live')));
        // Once the map has a price, a different old value is stale, not a fallback.
        $this->assertSame('', ppcart_get_stripe_price_id(10, $this->recurringPlan('price_stale')));

        // A price with no recorded terms is never used.
        ppcart_set_stripe_price_id(10, 'monthly', false, 'price_no_terms');
        $this->assertSame('', ppcart_get_stripe_price_id(10, $this->recurringPlan('price_no_terms')));
    }

    /**
     * @test-id UT-395
     */
    public function test_UT_395_one_time_plan_keeps_its_stored_value(): void
    {
        ppcart_set_stripe_price_id(10, 'single', false, 'price_old_recurring');

        $plan = [
            'option_id'      => 'single',
            'product_type'   => '',
            'stripe_plan_id' => 'single',
        ];
        $this->assertSame('single', ppcart_get_stripe_price_id(10, $plan));
    }

    /**
     * @test-id UT-396
     */
    public function test_UT_396_price_saved_for_other_terms_is_not_used(): void
    {
        $this->useMode('live');
        $plan = $this->recurringPlan();
        ppcart_set_stripe_price_id(10, 'monthly', false, 'price_live_10', '', ppcart_stripe_price_terms($plan));
        $this->assertSame('price_live_10', ppcart_get_stripe_price_id(10, $plan));

        // The plan changes to 50 while the product is saved in Test only.
        $changed = ['price' => '50', 'stripe_plan_id' => 'price_test_50'] + $plan;
        $this->assertSame('', ppcart_get_stripe_price_id(10, $changed), 'Live must not charge the old 10 price.');

        $changed_interval = ['interval' => 'year'] + $plan;
        $this->assertSame('', ppcart_get_stripe_price_id(10, $changed_interval));

        $sale = ['sale_price' => '8', 'sale_interval' => 'month', 'sale_frequency' => '1'] + $plan;
        ppcart_set_stripe_price_id(10, 'monthly', true, 'price_live_sale', '', ppcart_stripe_price_terms($sale, true));
        $this->assertSame('price_live_sale', ppcart_get_stripe_price_id(10, $sale, true));
        $this->assertSame('', ppcart_get_stripe_price_id(10, ['sale_price' => '9'] + $sale, true));
    }

    /**
     * @test-id UT-397
     */
    public function test_UT_397_first_switch_keeps_the_old_product_but_not_the_old_price(): void
    {
        // Saved before the map existed, in Test.
        $this->meta[10]['_ppcart_stripe_prod_id'] = 'prod_test_old';

        // First save in Live: Stripe can't find the old product there.
        $this->useMode('live');
        ppcart_keep_stripe_id_for_other_mode(10, 'prod_test_old');
        ppcart_set_stripe_product_id(10, 'prod_live_new');
        ppcart_set_stripe_price_id(10, 'monthly', false, 'price_live_new', '', ppcart_stripe_price_terms($this->recurringPlan()));

        $this->useMode('test');
        $this->assertSame('prod_test_old', ppcart_get_stripe_product_id(10));
        // The old Test price's terms are unknown, so Test needs a save first.
        $this->assertSame('', ppcart_get_stripe_price_id(10, $this->recurringPlan('price_live_new')));

        // A known product for either mode is never replaced.
        $this->useMode('live');
        ppcart_keep_stripe_id_for_other_mode(10, 'prod_other');
        $this->assertSame('prod_test_old', ppcart_get_stripe_object_ids(10)['test']['product']);
    }

    /**
     * @test-id UT-398
     */
    public function test_UT_398_plan_lookup_uses_the_current_mode_price(): void
    {
        $plan = $this->recurringPlan('price_live');
        $this->meta[10]['_ppcart_pay_options'] = [$plan];
        ppcart_set_stripe_price_id(10, 'monthly', false, 'price_test', '', ppcart_stripe_price_terms($plan));
        $this->useMode('live');
        ppcart_set_stripe_price_id(10, 'monthly', false, 'price_live', '', ppcart_stripe_price_terms($plan));

        $this->useMode('test');
        $this->assertSame('price_test', ppcart_plan('monthly', '', 10)->stripe_id);
        $this->assertSame('monthly', ppcart_plan('price_test', '', 10)->option_id, 'A price from the other mode finds the plan.');
        $this->assertSame('monthly', ppcart_plan('price_live', '', 10)->option_id);
        $this->assertFalse(ppcart_plan('price_unknown', '', 10));
    }
}
