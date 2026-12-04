<?php

if (! defined('ABSPATH')) {
    exit;
}

return [
    [
        'class' => 'widefat',
        'id' => '_ppcart_stripe_experience',
        'label' => __('Stripe checkout experience', 'publishpress-cart'),
        'type' => 'select',
        'value' => '',
        'selections' => ['' => __('Use store default', 'publishpress-cart')] + ppcart_stripe_checkout_experience_labels(),
        'description' => __('Stripe-hosted page:', 'publishpress-cart') . ' ' . ppcart_stripe_hosted_checkout_warning(),
    ],
];
