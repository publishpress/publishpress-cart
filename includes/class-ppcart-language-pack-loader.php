<?php

defined('ABSPATH') || exit;

if (class_exists('PPCart_Language_Pack_Loader', false)) {
    return;
}

/** Shared by Cart Free and Pro so either distribution can load Hub's cached catalogs. */
class PPCart_Language_Pack_Loader
{
    private $domain;
    private $version_constant;

    public function __construct($domain, $version_constant)
    {
        $this->domain = $domain;
        $this->version_constant = $version_constant;
    }

    public function register()
    {
        // Run after bundled-translations, retaining its fallback and Loco behavior.
        add_filter('load_translation_file', [$this, 'translation_file'], 20, 3);
        add_filter('load_script_translation_file', [$this, 'script_translation_file'], 20, 3);
        add_filter('lang_dir_for_domain', [$this, 'language_directory'], 20, 3);
        $uploads = wp_upload_dir(null, false);
        if (
            class_exists('PublishPress\\BundledTranslations\\HubTranslationNotice')
            && is_array($uploads)
            && empty($uploads['error'])
            && ! empty($uploads['basedir'])
        ) {
            $notice = new PublishPress\BundledTranslations\HubTranslationNotice(
                $this->domain,
                rtrim($uploads['basedir'], '/\\') . '/publishpress/language-packs'
            );
            $notice->register();
        }
    }

    /** Let WordPress discover a downloaded pack even when the ZIP contains no catalogs. */
    public function language_directory($path, $domain, $locale)
    {
        foreach (['mo', 'l10n.php'] as $extension) {
            $catalog = $this->cached_file($path, $domain, $locale, $extension);
            if ($catalog !== $path) {
                return dirname($catalog) . '/';
            }
        }
        return $path;
    }

    public function translation_file($file, $domain, $locale)
    {
        if (! is_string($file) || ! preg_match('/\.(mo|l10n\.php)$/', $file, $matches)) {
            return $file;
        }
        return $this->cached_file($file, $domain, $locale, $matches[1]);
    }

    public function script_translation_file($file, $handle, $domain)
    {
        return $this->cached_file($file, $domain, determine_locale(), 'json');
    }

    private function cached_file($file, $domain, $locale, $extension)
    {
        if ($domain !== $this->domain || ! defined($this->version_constant)) {
            return $file;
        }
        if (is_string($file) && strpos(wp_normalize_path($file), '/loco/plugins/') !== false) {
            return $file;
        }
        if (! is_string($locale) || ! preg_match('/^[A-Za-z0-9_-]+$/', $locale)) {
            return $file;
        }
        $uploads = wp_upload_dir(null, false);
        if (! is_array($uploads) || ! empty($uploads['error']) || empty($uploads['basedir'])) {
            return $file;
        }
        $base = rtrim($uploads['basedir'], '/\\') . '/publishpress/language-packs/'
            . $this->domain . '-' . $locale;
        $marker = $base . '.release';
        // phpcs:ignore WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown -- Read only Hub's local release marker, never a remote URL.
        if (! is_readable($marker) || trim((string) file_get_contents($marker)) !== constant($this->version_constant)) {
            return $file;
        }
        $catalog = $base . '.' . $extension;
        return is_readable($catalog) ? $catalog : $file;
    }
}
