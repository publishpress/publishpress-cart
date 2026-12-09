<?php

if (PHP_SAPI !== 'cli') {
    exit;
}

$root = dirname(__DIR__);
$fixture = sys_get_temp_dir() . '/cart-language-packs-' . bin2hex(random_bytes(8));
$catalogs = $fixture . '/publishpress/language-packs';
$hooks = [];
$uploads_error = false;
$files = [];
mkdir($catalogs, 0700, true);

define('ABSPATH', $fixture . '/');
define('WP_LANG_DIR', $fixture . '/wp-languages');
define('PPCART_VERSION', '1.3.1');
define('PPCART_PRO_VERSION', '1.3.1');

function add_filter($hook, $callback, $priority = 10, $accepted_args = 1)
{
    $GLOBALS['hooks'][$hook][$priority][] = $callback;
}

function add_action($hook, $callback, $priority = 10, $accepted_args = 1)
{
    add_filter($hook, $callback, $priority, $accepted_args);
}

function apply_filters($hook, $value, ...$args)
{
    $priorities = $GLOBALS['hooks'][$hook] ?? [];
    ksort($priorities);
    foreach ($priorities as $callbacks) {
        foreach ($callbacks as $callback) {
            $value = call_user_func($callback, $value, ...$args);
        }
    }
    return $value;
}

function determine_locale()
{
    return 'pt_BR';
}

function wp_normalize_path($path)
{
    return str_replace('\\', '/', $path);
}

function wp_upload_dir($time = null, $create = true)
{
    return ['basedir' => $GLOBALS['fixture'], 'error' => $GLOBALS['uploads_error']];
}

function cart_pack_check($condition, $message)
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
}

function cart_pack_fixture($path, $bytes)
{
    file_put_contents($path, $bytes);
    $GLOBALS['files'][] = $path;
}

require $root . '/lib/vendor/publishpress/bundled-translations/core/HubTranslationNotice.php';
require $root . '/lib/vendor/publishpress/bundled-translations/core/BundledTranslations.php';
require $root . '/includes/class-ppcart-language-pack-loader.php';

try {
    // Neither domain has bundled catalogs here, matching the distributable ZIP.
    foreach (['publishpress-cart' => 'PPCART_VERSION', 'publishpress-cart-pro' => 'PPCART_PRO_VERSION'] as $domain => $constant) {
        $bundled = new PublishPress\BundledTranslations\BundledTranslations($domain, $fixture . '/empty-languages', '/plugin.php');
        $bundled->init();
        $loader = new PPCart_Language_Pack_Loader($domain, $constant);
        $loader->register();
        $base = $catalogs . '/' . $domain . '-pt_BR';
        foreach (['mo', 'l10n.php', 'json'] as $extension) {
            cart_pack_fixture($base . '.' . $extension, 'synthetic catalog');
        }

        $source = WP_LANG_DIR . '/plugins/' . $domain . '-pt_BR.mo';
        cart_pack_check(apply_filters('load_translation_file', $source, $domain, 'pt_BR') === $source, "$domain: missing release marker preserves fallback");
        cart_pack_fixture($base . '.release', '1.3.0');
        cart_pack_check(apply_filters('load_translation_file', $source, $domain, 'pt_BR') === $source, "$domain: stale MO is not loaded");
        cart_pack_check(apply_filters('load_script_translation_file', false, 'fixture', $domain) === false, "$domain: stale JSON is not loaded");
        cart_pack_check(apply_filters('lang_dir_for_domain', false, $domain, 'pt_BR') === false, "$domain: stale pack is not registered for discovery");
        file_put_contents($base . '.release', "1.3.1\n");

        cart_pack_check(apply_filters('lang_dir_for_domain', false, $domain, 'pt_BR') === $catalogs . '/', "$domain: WordPress discovers the matching pack without bundled catalogs");
        $loco_directory = WP_LANG_DIR . '/loco/plugins/';
        cart_pack_check(apply_filters('lang_dir_for_domain', $loco_directory, $domain, 'pt_BR') === $loco_directory, "$domain: Loco directory discovery is preserved");

        foreach (['mo', 'l10n.php'] as $extension) {
            $original = WP_LANG_DIR . '/plugins/' . $domain . '-pt_BR.' . $extension;
            cart_pack_check(apply_filters('load_translation_file', $original, $domain, 'pt_BR') === $base . '.' . $extension, "$domain: matching $extension loads without Hub or bundled catalogs");
            $loco = WP_LANG_DIR . '/loco/plugins/' . $domain . '-pt_BR.' . $extension;
            cart_pack_check(apply_filters('load_translation_file', $loco, $domain, 'pt_BR') === $loco, "$domain: Loco $extension override is preserved");
        }
        cart_pack_check(apply_filters('load_script_translation_file', false, 'fixture', $domain) === $base . '.json', "$domain: matching JSON loads from a false WordPress fallback");
        $loco = WP_LANG_DIR . '/loco/plugins/' . $domain . '-pt_BR.json';
        cart_pack_check(apply_filters('load_script_translation_file', $loco, 'fixture', $domain) === $loco, "$domain: Loco JSON override is preserved");
        $uploads_error = 'unavailable';
        cart_pack_check(apply_filters('load_translation_file', $source, $domain, 'pt_BR') === $source, "$domain: uploads errors preserve fallback");
        $uploads_error = false;
        unlink($base . '.mo');
        cart_pack_check(apply_filters('load_translation_file', $source, $domain, 'pt_BR') === $source, "$domain: missing catalog preserves fallback");
        cart_pack_check($loader->translation_file($source, $domain, '../pt_BR') === $source, "$domain: unsafe locales are rejected");
    }
    cart_pack_check(apply_filters('load_translation_file', '/other.mo', 'other-domain', 'pt_BR') === '/other.mo', 'Unrelated domains are unchanged');
} finally {
    foreach (array_unique($files) as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    rmdir($catalogs);
    rmdir(dirname($catalogs));
    rmdir($fixture);
}
