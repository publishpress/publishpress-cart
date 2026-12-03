<?php

defined('ABSPATH') || exit;

$ppcart_request_method = isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : '';
if ('POST' !== strtoupper($ppcart_request_method)) {
    http_response_code(405);
    exit();
}

$ppcart_paypal_headers = [];
$ppcart_paypal_header_names = [
    'HTTP_PAYPAL_AUTH_ALGO',
    'HTTP_PAYPAL_CERT_URL',
    'HTTP_PAYPAL_TRANSMISSION_ID',
    'HTTP_PAYPAL_TRANSMISSION_SIG',
    'HTTP_PAYPAL_TRANSMISSION_TIME',
];
foreach ($ppcart_paypal_header_names as $ppcart_header_name) {
    $ppcart_header_value = filter_input(INPUT_SERVER, $ppcart_header_name, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    $ppcart_paypal_headers[$ppcart_header_name] = is_string($ppcart_header_value) ? $ppcart_header_value : '';
}

// phpcs:ignore WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsRemoteFile -- The signature requires the raw request body.
$ppcart_paypal_body = file_get_contents('php://input', false, null, 0, PPCart_Paypal_Webhook::MAX_BODY_BYTES + 1);
$ppcart_paypal_status = PPCart_Paypal_Webhook::receive((string) $ppcart_paypal_body, $ppcart_paypal_headers);

http_response_code($ppcart_paypal_status);
header('Content-Type: application/json; charset=utf-8');
echo '{}';
exit();
