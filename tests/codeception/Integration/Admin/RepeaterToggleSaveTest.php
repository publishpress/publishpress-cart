<?php

declare(strict_types=1);

namespace Tests\Integration\Admin;

use lucatume\WPBrowser\TestCase\WPTestCase;
use PPCart_Product_Metaboxes;
use ReflectionMethod;

/**
 * Turning off the switch in a repeater row header must stick, also for the
 * last row. The hidden template row posts its switch as name[], which PHP
 * stores at the next free index.
 */
class RepeaterToggleSaveTest extends WPTestCase
{
    /**
     * @var \IntegrationTester
     */
    protected $tester;

    /** @var array<int, int> */
    private $postIds = [];

    protected function tearDown(): void
    {
        foreach ($this->postIds as $postId) {
            wp_delete_post($postId, true);
        }
        $_POST = [];
        remove_filter('ppcart_process_stripe_products', '__return_false');

        parent::tearDown();
    }

    /**
     * @test-id IT-504
     */
    public function test_IT_504_a_saved_row_posts_its_switch_as_0_when_it_is_off(): void
    {
        $html = $this->renderNotifications(
            [
                [ 'notification_name' => 'Admin', 'enabled' => 1 ],
                [ 'notification_name' => 'Customer', 'enabled' => 1 ],
            ]
        );

        // What a browser posts after the last row's switch is turned off.
        $posted = $this->browserPost($html, [ '_ppcart_notifications[enabled][1]' ]);
        parse_str($posted, $parsed);

        $this->assertSame('1', $parsed['_ppcart_notifications']['enabled'][0]);
        $this->assertSame('0', $parsed['_ppcart_notifications']['enabled'][1], 'The template row must not fill the last row.');
        $this->assertSame('1', $parsed['_ppcart_notifications']['enabled'][2], 'The template row lands after the saved rows.');
    }

    /**
     * @test-id IT-505
     */
    public function test_IT_505_turning_off_the_last_notification_is_saved(): void
    {
        $productId = $this->createProduct(
            [
                [ 'notification_name' => 'Admin', 'enabled' => 1, 'send_to' => 'admin' ],
                [ 'notification_name' => 'Customer', 'enabled' => 1, 'send_to' => 'purchaser' ],
            ]
        );
        $html = $this->renderNotifications(get_post_meta($productId, '_ppcart_notifications', true));

        $this->save($productId, $this->browserPost($html, [ '_ppcart_notifications[enabled][1]' ]));

        $rows = get_post_meta($productId, '_ppcart_notifications', true);
        $this->assertCount(2, $rows);
        $this->assertSame(1, (int) $rows[0]['enabled']);
        $this->assertSame(0, (int) $rows[1]['enabled']);
        $this->assertSame('Customer', $rows[1]['notification_name']);
    }

    /**
     * @test-id IT-506
     */
    public function test_IT_506_turning_a_row_back_on_and_another_off_is_saved(): void
    {
        $productId = $this->createProduct(
            [
                [ 'notification_name' => 'Admin', 'enabled' => 1, 'send_to' => 'admin' ],
                [ 'notification_name' => 'Customer', 'enabled' => 0, 'send_to' => 'purchaser' ],
            ]
        );
        $html = $this->renderNotifications(get_post_meta($productId, '_ppcart_notifications', true));

        // The page shows row 1 off. Turn it on and turn row 0 off.
        $html = str_replace(
            'name="_ppcart_notifications[enabled][1]"',
            'checked="checked" name="_ppcart_notifications[enabled][1]"',
            $html
        );
        $this->save($productId, $this->browserPost($html, [ '_ppcart_notifications[enabled][0]' ]));

        $rows = get_post_meta($productId, '_ppcart_notifications', true);
        $this->assertSame(0, (int) $rows[0]['enabled']);
        $this->assertSame(1, (int) $rows[1]['enabled']);
    }

    /**
     * Render the product notifications repeater with the given saved rows.
     *
     * @param array<int, array<string, mixed>> $rows
     */
    private function renderNotifications(array $rows): string
    {
        $metaboxes = new PPCart_Product_Metaboxes('ppcart', '1.0', 'ppcart_');
        $property = new \ReflectionProperty(PPCart_Product_Metaboxes::class, 'meta');
        $property->setAccessible(true);
        $property->setValue($metaboxes, [ '_ppcart_notifications' => [ serialize($rows) ] ]);

        $render = new ReflectionMethod(PPCart_Product_Metaboxes::class, 'metabox_fields');
        $render->setAccessible(true);

        ob_start();
        $render->invoke($metaboxes, [ $this->notificationsRepeater() ]);

        return (string) ob_get_clean();
    }

    /**
     * @return array<string, mixed>
     */
    private function notificationsRepeater(): array
    {
        return [
            'class'        => 'ppcart-repeater',
            'id'           => '_ppcart_notifications',
            'label-add'    => 'Add',
            'label-edit'   => 'Edit',
            'label-header' => 'Notification',
            'label-remove' => 'Remove',
            'title-field'  => 'notification_name',
            'type'         => 'repeater',
            'value'        => '',
            'class_size'   => '',
            'fields'       => [
                [ 'text' => [ 'class' => 'widefat required repeater-title', 'id' => 'notification_name', 'label' => 'Name', 'type' => 'text', 'value' => '' ] ],
                [ 'checkbox' => [ 'class' => 'ppcart-repeater-enable-input', 'id' => 'enabled', 'label' => 'Enable', 'type' => 'checkbox', 'value' => 1, 'class_size' => 'ppcart-repeater-enable', 'header_toggle' => true ] ],
                [ 'text' => [ 'class' => '', 'id' => 'send_to', 'label' => 'Send to', 'type' => 'text', 'value' => '' ] ],
            ],
        ];
    }

    /**
     * Build the body a browser posts for the repeater inputs: text and hidden
     * inputs always, checkboxes only when checked, in page order.
     *
     * @param array<int, string> $uncheck Checkbox names the user turned off.
     */
    private function browserPost(string $html, array $uncheck): string
    {
        $doc = new \DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>');
        libxml_clear_errors();

        $pairs = [];
        foreach ((new \DOMXPath($doc))->query('//input[starts-with(@name, "_ppcart_notifications[")]') as $input) {
            $name = $input->getAttribute('name');
            $type = strtolower($input->getAttribute('type') ?: 'text');
            if ('checkbox' === $type && (! $input->hasAttribute('checked') || in_array($name, $uncheck, true))) {
                continue;
            }
            $pairs[] = rawurlencode($name) . '=' . rawurlencode($input->getAttribute('value'));
        }

        return implode('&', $pairs);
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    private function createProduct(array $rows): int
    {
        $productId = (int) wp_insert_post(
            [
                'post_type'   => ppcart_live_post_type('product'),
                'post_status' => 'publish',
                'post_title'  => 'Repeater toggle product',
            ]
        );
        $this->postIds[] = $productId;
        update_post_meta($productId, '_ppcart_notifications', $rows);

        return $productId;
    }

    private function save(int $productId, string $body): void
    {
        $userId = self::factory()->user->create([ 'role' => 'administrator' ]);
        wp_set_current_user($userId);
        add_filter('ppcart_process_stripe_products', '__return_false');

        parse_str($body, $posted);
        $_POST = $posted;
        $_POST['ppcart_fields_nonce'] = wp_create_nonce('ppcart');

        (new PPCart_Product_Metaboxes('ppcart', '1.0', 'ppcart_'))->validate_meta($productId, get_post($productId));
    }
}
