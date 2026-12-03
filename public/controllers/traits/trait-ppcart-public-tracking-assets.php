<?php

defined('ABSPATH') || exit;

trait PPCart_Public_Tracking_Assets_Trait
{
    public function register_checkout_script()
    {
        if (is_admin()) {
            return;
        }

        $script_version = filemtime(PPCART_BASE_DIR . 'public/js/ppcart-public.js');

        wp_register_script(
            'ppcart',
            PPCART_BASE_URL . 'public/js/ppcart-public.js',
            [ 'jquery' ],
            $script_version ? (string) $script_version : $this->version,
            true
        );
    }

    public function enqueue_scripts()
    {
        include __DIR__ . '/../templates/enqueue-tracking-scripts.php';
    }

    public function js_order_tracking()
    {
        include __DIR__ . '/../templates/order-tracking-script.php';
    }

    public function ga_purchase_tracking($order)
    {
        include __DIR__ . '/../templates/ga-purchase-tracking.php';
    }
}
