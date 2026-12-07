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

        if (! function_exists('ppcart_get_stripe_product_id')) {
            require_once PPCART_PLUGIN_ROOT . 'includes/functions/stripe-object-ids.php';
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
        ];
    }

    /**
     * @test-id UT-378
     */
    public function test_UT_378_product_id_is_kept_per_mode(): void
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
     * @test-id UT-378
     */
    public function test_UT_378_legacy_product_id_is_used_when_mode_is_unknown(): void
    {
        $this->meta[10]['_ppcart_stripe_prod_id'] = 'prod_legacy';

        $this->assertSame('prod_legacy', ppcart_get_stripe_product_id(10));
        $this->useMode('live');
        $this->assertSame('prod_legacy', ppcart_get_stripe_product_id(10));
    }

    /**
     * @test-id UT-378
     */
    public function test_UT_378_legacy_product_id_from_other_mode_is_not_used(): void
    {
        $this->useMode('live');
        ppcart_set_stripe_product_id(10, 'prod_live');

        $this->useMode('test');
        $this->assertSame('', ppcart_get_stripe_product_id(10));
    }

    /**
     * @test-id UT-378
     */
    public function test_UT_378_price_ids_are_kept_per_mode(): void
    {
        ppcart_set_stripe_price_id(10, 'monthly', false, 'price_test');
        ppcart_set_stripe_price_id(10, 'monthly', true, 'price_test_sale');
        $this->useMode('live');
        ppcart_set_stripe_price_id(10, 'monthly', false, 'price_live');

        $plan = $this->recurringPlan('price_live');
        $this->assertSame('price_live', ppcart_get_stripe_price_id(10, $plan));
        $this->useMode('test');
        $this->assertSame('price_test', ppcart_get_stripe_price_id(10, $plan));
        $this->assertSame('price_test_sale', ppcart_get_stripe_price_id(10, $plan, true));
        $this->assertSame(
            ['price_test', 'price_test_sale', 'price_live'],
            ppcart_get_stripe_price_ids_for_plan(10, 'monthly')
        );
    }

    /**
     * @test-id UT-378
     */
    public function test_UT_378_legacy_price_id_rules(): void
    {
        $this->assertSame('price_legacy', ppcart_get_stripe_price_id(10, $this->recurringPlan('price_legacy')));

        $this->useMode('live');
        ppcart_set_stripe_price_id(10, 'monthly', false, 'price_live');
        $this->useMode('test');
        $this->assertSame('', ppcart_get_stripe_price_id(10, $this->recurringPlan('price_live')));
    }

    /**
     * @test-id UT-378
     */
    public function test_UT_378_one_time_plan_keeps_its_stored_value(): void
    {
        ppcart_set_stripe_price_id(10, 'single', false, 'price_old_recurring');

        $plan = [
            'option_id'      => 'single',
            'product_type'   => '',
            'stripe_plan_id' => 'single',
        ];
        $this->assertSame('single', ppcart_get_stripe_price_id(10, $plan));
    }
}
