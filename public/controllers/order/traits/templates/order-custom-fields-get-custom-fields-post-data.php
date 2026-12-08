<?php

if (! defined('ABSPATH')) {
    exit;
}


$custom_fields = false;
$product = ppcart_setup_product($pid);
$persisted_fields = $product ? PPCart_Public_Order_Controller::get_custom_fields_from_post($product) : [];

if (! empty($persisted_fields)) {
    $custom_fields['ppcart_custom_fields'] = $persisted_fields;
    $custom_fields['ppcart_product_id'] = $pid;
}
return $custom_fields;
