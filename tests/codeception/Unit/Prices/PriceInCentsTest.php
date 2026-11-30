<?php

namespace unit\Prices;

use Codeception\Test\Unit;
use Tests\Support\WordPressStubContext;
use UnitTester;

class PriceInCentsTest extends Unit
{
    /**
     * @var UnitTester
     */
    protected $tester;

    protected function _before(): void
    {
        WordPressStubContext::clear();
        WordPressStubContext::set(
            'add_action',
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

        if (! function_exists('ppcart_get_zero_decimal_currencies')) {
            require_once PPCART_PLUGIN_ROOT . 'includes/functions/currencies.php';
        }

        if (! function_exists('ppcart_price_in_cents')) {
            require_once PPCART_PLUGIN_ROOT . 'includes/functions/prices-and-marketing.php';
        }

        $GLOBALS['ppcart_currency'] = 'USD';
    }

    protected function _after(): void
    {
        unset($GLOBALS['ppcart_currency']);
        WordPressStubContext::clear();
        parent::_after();
    }

    /**
     * @dataProvider priceProvider
     */
    public function test_UT_379_price_is_rounded_to_the_smallest_currency_unit($amount, $currency, int $expected): void
    {
        $this->assertSame($expected, ppcart_price_in_cents($amount, $currency));
    }

    public function priceProvider(): array
    {
        return [
            '19.99 is not truncated to 1998' => [19.99, 'USD', 1999],
            '0.29 is not truncated to 28'    => [0.29, 'USD', 29],
            '4.35 is not truncated to 434'   => [4.35, 'USD', 435],
            '9.95 is not truncated to 994'   => [9.95, 'USD', 995],
            '1.15 is not truncated to 114'   => [1.15, 'USD', 115],
            'numeric string price'           => ['19.99', 'USD', 1999],
            'whole number'                   => [20, 'USD', 2000],
            'whole number as float'          => [100.00, 'USD', 10000],
            'zero'                           => [0, 'USD', 0],
            'empty string'                   => ['', 'USD', 0],
            'zero-decimal currency'          => [500, 'JPY', 500],
            'zero-decimal currency string'   => ['500', 'JPY', 500],
            'store currency by default'      => [19.99, false, 1999],
        ];
    }
}
