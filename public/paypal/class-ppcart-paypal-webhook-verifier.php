<?php

defined('ABSPATH') || exit;

/**
 * Verify PayPal's signature against this site's registered webhook ID.
 */
final class PPCart_Paypal_Webhook_Verifier
{
    private const CERTIFICATE_TTL = DAY_IN_SECONDS;
    private const CERTIFICATE_FETCH_INTERVAL = 30;

    /**
     * Return 200 for valid signatures, 401 for invalid ones and 503 for a temporary failure.
     */
    public static function verify(string $body, array $headers, string $mode): int
    {
        $webhook_id = (string) get_option('_ppcart_paypal_' . $mode . '_webhook_id', '');
        $transmission_id = $headers['HTTP_PAYPAL_TRANSMISSION_ID'] ?? '';
        $timestamp = $headers['HTTP_PAYPAL_TRANSMISSION_TIME'] ?? '';
        $cert_url = $headers['HTTP_PAYPAL_CERT_URL'] ?? '';
        $signature_header = $headers['HTTP_PAYPAL_TRANSMISSION_SIG'] ?? '';
        $algorithm = $headers['HTTP_PAYPAL_AUTH_ALGO'] ?? '';

        if ('' === $webhook_id || ! function_exists('openssl_verify')) {
            return 503;
        }

        $valid_cert_url = 1 === preg_match(
            '~\Ahttps://api(?:-m)?(?:\.sandbox)?\.paypal\.com/v1/notifications/certs/CERT-[A-Za-z0-9-]{1,100}\z~',
            $cert_url
        );
        $transmitted_at = strlen($timestamp) <= 40 ? strtotime($timestamp) : false;
        $signature = strlen($signature_header) <= 1024 ? base64_decode($signature_header, true) : false;
        if (
            'SHA256withRSA' !== $algorithm
            || ! $valid_cert_url
            || 1 !== preg_match('/\A[A-Za-z0-9-]{1,128}\z/', $transmission_id)
            || false === $transmitted_at
            || $transmitted_at > time() + 5 * MINUTE_IN_SECONDS
            || $transmitted_at < time() - 3 * DAY_IN_SECONDS
            || ! $signature
        ) {
            return 401;
        }

        $certificate = self::certificate($cert_url, $mode);
        if ('' === $certificate) {
            return 503;
        }

        $message = implode('|', [$transmission_id, $timestamp, $webhook_id, sprintf('%u', crc32($body))]);

        return 1 === openssl_verify($message, $signature, $certificate, OPENSSL_ALGO_SHA256) ? 200 : 401;
    }

    private static function certificate(string $url, string $mode): string
    {
        $cache_key = 'ppcart_pp_wh_certs_' . $mode;
        $certificates = (array) get_transient($cache_key);
        if (isset($certificates[$url]) && is_string($certificates[$url])) {
            return $certificates[$url];
        }

        // One fixed bucket per mode bounds cache misses before authentication.
        $fetch_key = 'ppcart_pp_wh_cert_fetch_' . $mode;
        if (get_transient($fetch_key)) {
            return '';
        }
        set_transient($fetch_key, 1, self::CERTIFICATE_FETCH_INTERVAL);

        $response = wp_safe_remote_get($url, [
            'timeout' => 3,
            'redirection' => 0,
            'limit_response_size' => 16384,
        ]);

        if (is_wp_error($response) || 200 !== wp_remote_retrieve_response_code($response)) {
            return '';
        }

        $certificate = wp_remote_retrieve_body($response);
        if (! openssl_pkey_get_public($certificate)) {
            return '';
        }

        $certificates[$url] = $certificate;
        set_transient($cache_key, array_slice($certificates, -3, null, true), self::CERTIFICATE_TTL);

        return $certificate;
    }
}
