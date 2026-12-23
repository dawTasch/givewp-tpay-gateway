<?php

namespace OstojaTpayGiveWP;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Donor lockdown: donors only fill in the form, pay and get an email. Everything else in GiveWP is for administrators.
 *
 * Always on while this plugin is active; there is deliberately no switch.
 *
 *  - no WordPress accounts for donors, no login/registration/password change through GiveWP,
 *  - no Donor Dashboard, donation history or email access links,
 *  - GiveWP capabilities (statistics, donors, donations, settings) and GiveWP REST API only for administrators.
 *
 * Uses hooks only: it writes nothing to the database, so deactivating the plugin restores GiveWP's behaviour.
 * Checked against GiveWP 4.21.1.1.
 */
final class DonorLockdown
{
    /** GiveWP shortcodes that give donors a page or show donor data. */
    const SHORTCODES = [
        'give_login',
        'give_register',
        'give_profile_editor',
        'give_donor_dashboard',
        'donation_history',
        'give_donor_wall',
        'givewp_campaign_donors',
        'givewp_campaign_donations',
        'givewp_campaign_comments',
        'givewp_campaign_stats',
    ];

    const BLOCKS = [
        'give/donor-dashboard',
        'give/donor-wall',
        'givewp/campaign-donors',
        'givewp/campaign-donations',
        'givewp/campaign-comments-block',
        'givewp/campaign-stats-block',
    ];

    /** GiveWP AJAX actions: donor login, email access, donor list, amounts raised. */
    const AJAX_ACTIONS = [
        'give_checkout_login',
        'give_process_donation_login',
        'give_confirm_email_for_donations_access',
        'give_get_donor_comments',
        'givewp_get_form_async_data_for_list_view',
    ];

    public static function register(): void
    {
        // Before give_get_actions()/give_post_actions(), which run on init with priority 10.
        add_action('init', [__CLASS__, 'removeAccountActions'], 0);
        // GiveWP registers some shortcodes on init, so replace them afterwards.
        add_action('init', [__CLASS__, 'disableShortcodes'], 999);

        // Fallback: an empty login makes wp_insert_user() return an error, so no account is created.
        add_filter('givewp_create_donor_new_user', [__CLASS__, 'preventUserCreation'], PHP_INT_MAX);
        add_filter('give_insert_user_args', [__CLASS__, 'preventUserCreation'], PHP_INT_MAX);
        add_filter('give_log_user_in_on_register', '__return_false', PHP_INT_MAX);
        add_filter('give_show_register_form', [__CLASS__, 'noRegisterForm'], PHP_INT_MAX);

        add_action('parse_request', [__CLASS__, 'blockPublicEndpoints'], 0);
        add_action('template_redirect', [__CLASS__, 'blockDonorPages'], 0);
        add_filter('pre_render_block', [__CLASS__, 'hideBlocks'], PHP_INT_MAX, 2);

        // Links sent by email.
        add_filter('give_is_email_access_on_page', '__return_false', PHP_INT_MAX);
        add_filter('give_get_option_email_access', [__CLASS__, 'disabledOnFrontend'], PHP_INT_MAX);
        add_filter('give_email_tag_email_access_link', '__return_empty_string', PHP_INT_MAX);
        add_filter('give_email_tag_receipt_link', '__return_empty_string', PHP_INT_MAX);
        add_filter('give_email_tag_receipt_link_url', '__return_empty_string', PHP_INT_MAX);

        // GiveWP always prints "Go to my Donor Dashboard" on the thank-you page and has no setting for it.
        add_action('wp_print_styles', [__CLASS__, 'hideDashboardLink']);

        // Also first: GiveWP grants page capabilities (priority 10) to users who have edit_give_forms.
        add_filter('user_has_cap', [__CLASS__, 'restrictCapabilities'], PHP_INT_MIN);
        add_filter('user_has_cap', [__CLASS__, 'restrictCapabilities'], PHP_INT_MAX);
        add_filter('rest_pre_dispatch', [__CLASS__, 'restrictRest'], PHP_INT_MAX, 3);
    }

    public static function removeAccountActions(): void
    {
        self::removeAccountCreationListener();

        // Option-Based (v2) forms can log in or register a user while processing a donation; treat everyone as a guest.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- only drops fields.
        unset($_POST['give-purchase-var'], $_POST['give_login_submit'], $_POST['give_create_account']);

        // ?give_action=user_login | user_register | edit_user_profile | email_access_form_login
        remove_all_actions('give_user_login');
        remove_all_actions('give_user_register');
        remove_all_actions('give_edit_user_profile');
        remove_all_actions('give_email_access_form_login');

        if (!current_user_can('manage_options')) {
            foreach (self::AJAX_ACTIONS as $action) {
                remove_all_actions('wp_ajax_' . $action);
                remove_all_actions('wp_ajax_nopriv_' . $action);
            }
        }
    }

    /**
     * Visual Form Builder (v3): GiveWP creates a WordPress account for a new donor in an anonymous listener.
     * Only that listener is removed, so other integrations may still use the hook.
     */
    private static function removeAccountCreationListener(): void
    {
        global $wp_filter;
        $hook = 'givewp_donate_controller_donor_created';
        if (empty($wp_filter[$hook])) {
            return;
        }
        foreach ($wp_filter[$hook]->callbacks as $priority => $callbacks) {
            foreach ($callbacks as $callback) {
                $function = $callback['function'];
                if (!$function instanceof \Closure) {
                    continue;
                }
                $file = wp_normalize_path((string) (new \ReflectionFunction($function))->getFileName());
                if (substr($file, -strlen('/src/Donors/ServiceProvider.php')) === '/src/Donors/ServiceProvider.php') {
                    remove_action($hook, $function, $priority);
                }
            }
        }
    }

    public static function disableShortcodes(): void
    {
        foreach (self::SHORTCODES as $tag) {
            remove_shortcode($tag);
            add_shortcode($tag, '__return_empty_string');
        }
    }

    public static function preventUserCreation($args): array
    {
        $args = (array) $args;
        $args['user_login'] = '';

        return $args;
    }

    public static function noRegisterForm(): string
    {
        return 'none';
    }

    /**
     * - /?give-embed=donor-dashboard shows the dashboard even when no page contains it,
     * - /give-api/ is GiveWP's old API (not WordPress REST): "forms" is public, the rest works with API keys.
     */
    public static function blockPublicEndpoints($wp): void
    {
        $embed = $wp->query_vars['give-embed'] ?? '';
        if ($embed === 'donor-dashboard' || !empty($wp->query_vars['give-api'])) {
            self::notFound();
        }
    }

    public static function blockDonorPages(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only refuses a public route.
        if (isset($_GET['givewp-route']) && $_GET['givewp-route'] === 'authenticate') {
            self::notFound();
        }

        // Page that GiveWP generates on installation.
        if (is_singular()) {
            $post = get_queried_object();
            $content = isset($post->post_content) ? (string) $post->post_content : '';
            if (has_block('give/donor-dashboard', $content)
                || preg_match('/\[(give_donor_dashboard|donation_history|give_profile_editor)[\s\]\/]/', $content)
            ) {
                self::notFound();
            }
        }
    }

    public static function hideBlocks($content, $block)
    {
        return in_array($block['blockName'] ?? '', self::BLOCKS, true) ? '' : $content;
    }

    /**
     * The settings screen keeps showing the value really stored in the database.
     */
    public static function disabledOnFrontend($value)
    {
        return is_admin() && !wp_doing_ajax() ? $value : 'disabled';
    }

    public static function hideDashboardLink(): void
    {
        echo '<style>.donor-dashboard-link,.dashboard-link-container .dashboard-link{display:none!important}</style>';
    }

    /**
     * Removes every GiveWP capability (view_give_reports, manage_give_settings, edit_give_payments…) from non-administrators.
     */
    public static function restrictCapabilities($allcaps)
    {
        if (!is_array($allcaps) || !empty($allcaps['manage_options'])) {
            return $allcaps;
        }
        foreach (array_keys($allcaps) as $cap) {
            if (strpos((string) $cap, '_give_') !== false) {
                unset($allcaps[$cap]);
            }
        }

        return $allcaps;
    }

    /**
     * GiveWP publishes donor names, totals and comments in its REST API. Donation forms and Tpay notifications do not use it.
     */
    public static function restrictRest($result, $server, $request)
    {
        $route = (string) $request->get_route();
        if (preg_match('#^/?(givewp|give-api|give)(/|$)#i', $route)) {
            $allowed = current_user_can('manage_options');
        } elseif (preg_match('#^/?wp/v2/give_forms(/|$)#i', $route)) {
            // List of forms: the block editor needs it, visitors do not.
            $allowed = current_user_can('edit_posts');
        } else {
            return $result;
        }
        if ($allowed) {
            return $result;
        }

        // A response, not a WP_Error: WordPress does not convert errors from this filter in batch requests.
        return rest_convert_error_to_response(new \WP_Error(
            'rest_forbidden',
            __('Dostęp tylko dla administratora.', 'ostoja-tpay-givewp'),
            ['status' => rest_authorization_required_code()]
        ));
    }

    private static function notFound(): void
    {
        nocache_headers();
        wp_die(
            esc_html__('Nie znaleziono strony.', 'ostoja-tpay-givewp'),
            '',
            ['response' => 404]
        );
    }
}
