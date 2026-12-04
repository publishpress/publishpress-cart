<?php

defined('ABSPATH') || exit;

require_once __DIR__ . '/welcome/bootstrap.php';

class PPCart_Welcome
{
    private const PAGE = 'ppcart-welcome';

    public static function queue_redirect($network_wide)
    {
        global $pagenow;

        // Core verifies the activation nonce. Only queue for the single-plugin admin flow.
        $action = filter_input(INPUT_GET, 'action', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        if ($network_wide || is_network_admin() || wp_doing_ajax() || 'plugins.php' !== $pagenow || 'activate' !== $action) {
            return;
        }

        set_transient(self::redirect_key(), true, MINUTE_IN_SECONDS);
    }

    public static function maybe_redirect()
    {
        global $pagenow;

        if ('plugins.php' !== $pagenow || is_network_admin() || wp_doing_ajax() || ! ppcart_user_can('manager_option')) {
            return;
        }

        if (get_transient(self::redirect_key())) {
            delete_transient(self::redirect_key());
            if (wp_safe_redirect(admin_url('admin.php?page=' . self::PAGE))) {
                exit;
            }
        }
    }

    private static function redirect_key()
    {
        return 'ppcart_welcome_redirect_' . get_current_user_id();
    }

    public static function register_page()
    {
        $title = __('Welcome to Cart', 'publishpress-cart');
        $hook = add_submenu_page(PPCart_Admin_Screens::menu_slug(), $title, $title, ppcart_live_cap('manager_option'), self::PAGE, [self::class, 'render']);
        if ($hook) {
            add_action('load-' . $hook, [self::class, 'enqueue_styles']);
            // Keep the submenu registered until WordPress has resolved the page.
            add_action('admin_head', static function () {
                remove_submenu_page(PPCart_Admin_Screens::menu_slug(), self::PAGE);
            });
        }
    }

    public static function enqueue_styles()
    {
        add_filter('admin_body_class', [self::class, 'body_class']);
        wp_enqueue_style('ppcart-welcome', plugins_url('css/ppcart-welcome.css', __FILE__), ['dashicons'], PPCART_VERSION);
        PPCart_Welcome_Plugins::enqueue();
    }

    public static function body_class(string $classes): string
    {
        return $classes . ' ppcart-welcome-screen';
    }

    public static function dashboard_url(): string
    {
        return admin_url('admin.php?page=' . PPCart_Admin_Screens::PAGE_DASHBOARD);
    }

    public static function step_url(string $step): string
    {
        return add_query_arg(['page' => self::PAGE, 'step' => $step], admin_url('admin.php'));
    }

    public static function save(): void
    {
        if ('POST' !== sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'] ?? ''))) {
            wp_die(esc_html__('Use the setup form to save this step.', 'publishpress-cart'), '', ['response' => 405]);
        }
        if (! ppcart_user_can('manager_option')) {
            wp_die(esc_html__('You cannot manage store setup.', 'publishpress-cart'), '', ['response' => 403]);
        }
        check_admin_referer('ppcart_welcome_save', '_ppcart_welcome_nonce');
        $current = sanitize_key(filter_input(INPUT_POST, 'step', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?: '');
        $steps = PPCart_Welcome_Steps::visible();
        if (! isset($steps[$current]['save'])) {
            wp_die(esc_html__('This setup step cannot be saved.', 'publishpress-cart'), '', ['response' => 400]);
        }
        $input = ['store_name' => sanitize_text_field((string) filter_input(INPUT_POST, 'store_name'))];
        $result = call_user_func($steps[$current]['save'], $input);
        $ids = array_keys($steps);
        $position = array_search($current, $ids, true);
        $target = $ids[$position + 1] ?? $current;
        if (is_wp_error($result)) {
            set_transient('ppcart_welcome_error_' . get_current_user_id(), $result->get_error_message(), MINUTE_IN_SECONDS);
            $target = $current;
        }
        wp_safe_redirect(self::step_url($target));
        exit;
    }

    public static function render()
    {
        if (! ppcart_user_can('manager_option')) {
            return;
        }
        $steps = PPCart_Welcome_Steps::visible();
        $requested = sanitize_key(filter_input(INPUT_GET, 'step', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?: '');
        $current = isset($steps[$requested]) ? $requested : array_key_first($steps);
        require __DIR__ . '/welcome/shell.php';
    }
}
