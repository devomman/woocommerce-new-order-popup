<?php
/*
Plugin Name: WooCommerce New Order Popup
Description: Displays a full-screen popup with sound and a dynamic dashboard widget for recent WooCommerce orders. Supports HPOS.
Version: 1.1.5
Author: Muhammad Omman
Text Domain: woocommerce-new-order-popup
*/

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('WC_NEW_ORDER_POPUP_VERSION')) {
    define('WC_NEW_ORDER_POPUP_VERSION', '1.1.5');
}

/**
 * Declare WooCommerce HPOS compatibility at file scope.
 *
 * before_woocommerce_init runs while WooCommerce boots. Registering here, outside
 * the active-plugin check, keeps the custom order tables declaration reliable.
 */
function wc_new_order_popup_declare_hpos_compatibility() {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
}
add_action('before_woocommerce_init', 'wc_new_order_popup_declare_hpos_compatibility');

/**
 * Check whether WooCommerce is active before registering admin order notifications.
 */
function wc_new_order_popup_is_woocommerce_active() {
    $active_plugins = (array) apply_filters('active_plugins', get_option('active_plugins', array()));
    $network_plugins = is_multisite() ? (array) get_site_option('active_sitewide_plugins', array()) : array();

    return class_exists('WooCommerce') || in_array('woocommerce/woocommerce.php', $active_plugins, true) || isset($network_plugins['woocommerce/woocommerce.php']);
}

if (wc_new_order_popup_is_woocommerce_active()) {

    /**
     * Load plugin translations when language files are available.
     */
    function wc_new_order_popup_load_textdomain() {
        load_plugin_textdomain('woocommerce-new-order-popup', false, dirname(plugin_basename(__FILE__)) . '/languages');
    }
    add_action('plugins_loaded', 'wc_new_order_popup_load_textdomain');

    /**
     * Return the default order statuses used by popup and dashboard notifications.
     */
    function wc_new_order_popup_default_statuses() {
        return array('processing', 'on-hold');
    }

    /**
     * Normalize WooCommerce order status keys for wc_get_orders compatibility.
     */
    function wc_new_order_popup_normalize_status($status) {
        $status = sanitize_key($status);

        if (0 === strpos($status, 'wc-')) {
            $status = substr($status, 3);
        }

        return $status;
    }

    /**
     * Return configured statuses for notification queries.
     */
    function wc_new_order_popup_get_statuses() {
        $statuses = get_option('wc_new_order_popup_statuses', wc_new_order_popup_default_statuses());
        $statuses = is_array($statuses) ? $statuses : wc_new_order_popup_default_statuses();
        $statuses = array_values(array_filter(array_map('wc_new_order_popup_normalize_status', $statuses)));

        return !empty($statuses) ? $statuses : wc_new_order_popup_default_statuses();
    }

    /**
     * Return the configured recent order limit.
     */
    function wc_new_order_popup_get_order_limit() {
        return max(1, min(50, absint(get_option('wc_new_order_popup_order_limit', 10))));
    }

    /**
     * Return the configured admin refresh interval in seconds.
     */
    function wc_new_order_popup_get_refresh_interval() {
        return max(5, min(60, absint(get_option('wc_new_order_popup_refresh_interval', 5))));
    }

    /**
     * Return the built-in base64 WAV alert for stores without a custom sound.
     */
    function wc_new_order_popup_get_default_sound_base64() {
        $sample_rate = 8000;
        $duration = 0.22;
        $frequency = 930;
        $sample_count = (int) ($sample_rate * $duration);
        $frames = '';

        for ($sample_index = 0; $sample_index < $sample_count; $sample_index++) {
            $envelope = 1.0;

            if ($sample_index < $sample_rate * 0.015) {
                $envelope = $sample_index / ($sample_rate * 0.015);
            } elseif ($sample_index > $sample_count - $sample_rate * 0.04) {
                $envelope = max(0, ($sample_count - $sample_index) / ($sample_rate * 0.04));
            }

            $phase = 2 * pi() * $frequency * $sample_index / $sample_rate;
            $value = max(0, min(255, (int) round(128 + 68 * $envelope * sin($phase))));
            $frames .= pack('C', $value);
        }

        $data_size = strlen($frames);
        $header = 'RIFF' . pack('V', 36 + $data_size) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, $sample_rate, $sample_rate, 1, 8) . 'data' . pack('V', $data_size);

        return 'data:audio/wav;base64,' . base64_encode($header . $frames);
    }

    /**
     * Return custom base64 sound when set, otherwise the built-in alert.
     */
    function wc_new_order_popup_get_sound_base64() {
        $custom_sound = trim((string) get_option('wc_new_order_popup_sound_base64', ''));

        if ('' !== $custom_sound && 0 === stripos($custom_sound, 'data:audio/')) {
            return $custom_sound;
        }

        return wc_new_order_popup_get_default_sound_base64();
    }

    /**
     * Whether a role may be selected to receive order alerts.
     *
     * The popup shows order details, so only roles that can already manage orders qualify.
     *
     * @param string $role_slug Role slug.
     * @return bool
     */
    function wc_new_order_popup_role_can_view_orders($role_slug) {
        $role = get_role($role_slug);

        if (!$role) {
            return false;
        }

        return $role->has_cap('manage_woocommerce') || $role->has_cap('edit_shop_orders');
    }

    /**
     * Keep only real roles that can manage WooCommerce orders.
     *
     * @param mixed $roles Posted role list.
     * @return string[]
     */
    function wc_new_order_popup_sanitize_roles($roles) {
        $clean = array();

        if (!is_array($roles)) {
            return $clean;
        }

        foreach ($roles as $role_slug) {
            if (!is_scalar($role_slug)) {
                continue;
            }

            $role_slug = sanitize_key((string) $role_slug);

            if ('' === $role_slug || isset($clean[$role_slug])) {
                continue;
            }

            if (!wc_new_order_popup_role_can_view_orders($role_slug)) {
                continue;
            }

            $clean[$role_slug] = $role_slug;
        }

        return array_values($clean);
    }

    /**
     * Accept only an audio data URI. Anything else is rejected so the browser
     * is not told to fetch an arbitrary URL.
     *
     * @param mixed $sound Posted sound value.
     * @return string Empty when the value is blank or invalid.
     */
    function wc_new_order_popup_sanitize_sound($sound) {
        if (!is_string($sound)) {
            return '';
        }

        $sound = trim($sound);

        if ('' === $sound) {
            return '';
        }

        $sound = preg_replace('/\s+/', '', $sound);

        // 1.5 MB including the data URI prefix.
        if (!is_string($sound) || strlen($sound) > 1500000) {
            return '';
        }

        if (!preg_match('#^data:audio/[a-z0-9.+-]+(?:;[a-z0-9.+-]+=[a-z0-9.+-]+)*;base64,#i', $sound)) {
            return '';
        }

        $comma = strpos($sound, ',');

        if (false === $comma) {
            return '';
        }

        $meta = substr($sound, 0, $comma);
        $payload = substr($sound, $comma + 1);

        if ('' === $payload || !preg_match('#^[A-Za-z0-9+/]+={0,2}$#', $payload)) {
            return '';
        }

        $decoded = base64_decode($payload, true);

        if (false === $decoded || '' === $decoded) {
            return '';
        }

        return $meta . ',' . $payload;
    }

    /**
     * Return whether the dashboard widget should be registered.
     */
    function wc_new_order_popup_is_dashboard_enabled() {
        return (int) get_option('wc_new_order_popup_dashboard_enabled', 1);
    }

    /**
     * Check whether the current admin user may see order notifications.
     */
    function wc_new_order_popup_user_can_receive_notifications() {
        if (!is_user_logged_in() || (!current_user_can('manage_woocommerce') && !current_user_can('edit_shop_orders'))) {
            return false;
        }

        $stored_roles = get_option('wc_new_order_popup_roles', array('administrator', 'shop_manager'));
        $stored_roles = is_array($stored_roles) ? array_values(array_filter(array_map('sanitize_key', $stored_roles))) : array();

        if (empty($stored_roles)) {
            return true;
        }

        $allowed_roles = wc_new_order_popup_sanitize_roles($stored_roles);

        if (empty($allowed_roles)) {
            return false;
        }

        $user = wp_get_current_user();

        return !empty(array_intersect($allowed_roles, (array) $user->roles));
    }

    /**
     * Return the WooCommerce orders screen URL with HPOS awareness.
     */
    function wc_new_order_popup_get_orders_url() {
        if (class_exists('\\Automattic\\WooCommerce\\Utilities\\OrderUtil') && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            return admin_url('admin.php?page=wc-orders');
        }

        return admin_url('edit.php?post_type=shop_order');
    }

    /**
     * Return the edit URL for an order with HPOS-safe fallbacks.
     */
    function wc_new_order_popup_get_order_edit_url($order) {
        if (is_callable(array($order, 'get_edit_order_url'))) {
            return $order->get_edit_order_url();
        }

        return admin_url('post.php?post=' . absint($order->get_id()) . '&action=edit');
    }

    /**
     * Return per-user viewed order IDs, including legacy dashboard snippet meta if present.
     */
    function wc_new_order_popup_get_viewed_order_ids($user_id = 0) {
        $user_id = $user_id ? absint($user_id) : get_current_user_id();
        $viewed_orders = get_user_meta($user_id, '_wc_new_order_popup_viewed_orders', true);

        if (!is_array($viewed_orders) || empty($viewed_orders)) {
            $legacy_viewed_orders = get_user_meta($user_id, '_viewed_orders', true);
            $viewed_orders = is_array($legacy_viewed_orders) ? $legacy_viewed_orders : array();
        }

        return array_values(array_unique(array_filter(array_map('absint', $viewed_orders))));
    }

    /**
     * Mark one or more orders as viewed for the current admin user.
     */
    function wc_new_order_popup_mark_orders_viewed($order_ids, $user_id = 0) {
        $user_id = $user_id ? absint($user_id) : get_current_user_id();
        $order_ids = array_values(array_unique(array_filter(array_map('absint', (array) $order_ids))));

        if (!$user_id || empty($order_ids)) {
            return array();
        }

        $viewed_orders = wc_new_order_popup_get_viewed_order_ids($user_id);
        $viewed_orders = array_slice(array_values(array_unique(array_merge($viewed_orders, $order_ids))), -200);

        update_user_meta($user_id, '_wc_new_order_popup_viewed_orders', $viewed_orders);

        return $viewed_orders;
    }

    /**
     * Query recent orders used by both the popup and dashboard widget.
     */
    function wc_new_order_popup_get_recent_orders() {
        if (!function_exists('wc_get_orders')) {
            return array();
        }

        return wc_get_orders(array(
            'status' => wc_new_order_popup_get_statuses(),
            'limit' => wc_new_order_popup_get_order_limit(),
            'orderby' => 'date',
            'order' => 'DESC',
        ));
    }

    /**
     * Return recent orders that have not been marked viewed by the current admin user.
     */
    function wc_new_order_popup_get_unviewed_orders() {
        $viewed_orders = wc_new_order_popup_get_viewed_order_ids();

        return array_values(array_filter(wc_new_order_popup_get_recent_orders(), function($order) use ($viewed_orders) {
            return $order && !in_array($order->get_id(), $viewed_orders, true);
        }));
    }

    /**
     * Prepare order data for AJAX responses and dashboard rendering.
     */
    function wc_new_order_popup_prepare_order_data($order, $viewed_orders = array()) {
        $created = is_callable(array($order, 'get_date_created')) ? $order->get_date_created() : null;
        $created_timestamp = ($created instanceof DateTimeInterface) ? $created->getTimestamp() : current_time('timestamp');
        $customer_name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());

        if ('' === $customer_name) {
            $customer_name = $order->get_billing_email() ? $order->get_billing_email() : __('Guest', 'woocommerce-new-order-popup');
        }

        $formatted_total = is_callable(array($order, 'get_formatted_order_total')) ? $order->get_formatted_order_total() : (string) $order->get_total();
        $total_text = trim(html_entity_decode(wp_strip_all_tags((string) $formatted_total), ENT_QUOTES, 'UTF-8'));

        return array(
            'id' => $order->get_id(),
            'number' => $order->get_order_number(),
            'title' => sprintf(__('Order #%s', 'woocommerce-new-order-popup'), $order->get_order_number()),
            'customer' => $customer_name,
            'total' => $total_text,
            'total_html' => $formatted_total,
            'status' => function_exists('wc_get_order_status_name') ? wc_get_order_status_name($order->get_status()) : $order->get_status(),
            'time' => sprintf(__('%s ago', 'woocommerce-new-order-popup'), human_time_diff($created_timestamp, current_time('timestamp'))),
            'edit_url' => esc_url_raw(wc_new_order_popup_get_order_edit_url($order)),
            'viewed' => in_array($order->get_id(), $viewed_orders, true),
        );
    }

    /**
     * Cache-bust admin assets from the file modification time.
     *
     * The version constant stays in the query string so a release bump still
     * changes the URL, and filemtime covers edits that do not bump the constant.
     *
     * @param string $relative_path Path relative to the plugin root.
     * @return string
     */
    function wc_new_order_popup_asset_version($relative_path) {
        $path = plugin_dir_path(__FILE__) . ltrim((string) $relative_path, '/');

        if (is_readable($path)) {
            $mtime = filemtime($path);

            if ($mtime) {
                return WC_NEW_ORDER_POPUP_VERSION . '.' . $mtime;
            }
        }

        return WC_NEW_ORDER_POPUP_VERSION;
    }

    /**
     * Enqueue popup and dashboard assets in wp-admin.
     */
    function wc_new_order_popup_enqueue_scripts($hook_suffix) {
        $is_settings_page = 'toplevel_page_wc-new-order-popup' === $hook_suffix;

        if (!$is_settings_page && !wc_new_order_popup_user_can_receive_notifications()) {
            return;
        }

        wp_enqueue_script('wc-new-order-popup-js', plugin_dir_url(__FILE__) . 'assets/js/script.js', array('jquery'), wc_new_order_popup_asset_version('assets/js/script.js'), true);
        wp_enqueue_style('wc-new-order-popup-css', plugin_dir_url(__FILE__) . 'assets/css/style.css', array(), wc_new_order_popup_asset_version('assets/css/style.css'));
        wp_localize_script('wc-new-order-popup-js', 'wc_new_order_popup_params', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('wc-new-order-popup-nonce'),
            'check_action' => 'wc_new_order_popup_check_orders',
            'mark_action' => 'wc_new_order_popup_mark_orders_viewed',
            'dashboard_action' => 'wc_new_order_popup_refresh_dashboard',
            'poll_interval' => wc_new_order_popup_get_refresh_interval() * 1000,
            'orders_url' => wc_new_order_popup_get_orders_url(),
            'admin_url' => admin_url(),
            'enabled' => (int) get_option('wc_new_order_popup_enabled', 1),
            'sound_base64' => wc_new_order_popup_get_sound_base64(),
            'default_sound_base64' => wc_new_order_popup_get_default_sound_base64(),
            'preview_playing_text' => __('Playing preview...', 'woocommerce-new-order-popup'),
            'preview_finished_text' => __('Preview finished.', 'woocommerce-new-order-popup'),
            'preview_error_text' => __('Sound could not play. Check the base64 format.', 'woocommerce-new-order-popup'),
            'preview_unavailable_text' => __('Sound preview is unavailable in this browser.', 'woocommerce-new-order-popup'),
        ));
    }
    add_action('admin_enqueue_scripts', 'wc_new_order_popup_enqueue_scripts');

    /**
     * Add the plugin settings page to wp-admin.
     */
    function wc_new_order_popup_settings_page() {
        add_menu_page(
            __('New Order Popup Settings', 'woocommerce-new-order-popup'),
            __('Order Popup', 'woocommerce-new-order-popup'),
            'manage_options',
            'wc-new-order-popup',
            'wc_new_order_popup_settings_page_html',
            'dashicons-bell',
            100
        );
    }
    add_action('admin_menu', 'wc_new_order_popup_settings_page');

    /**
     * Save settings on load-{page} before admin output starts, then redirect.
     */
    function wc_new_order_popup_handle_settings_post() {
        if (!isset($_POST['wc_new_order_popup_settings_nonce'])) {
            return;
        }

        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__('You do not have permission to manage these settings.', 'woocommerce-new-order-popup'),
                esc_html__('Forbidden', 'woocommerce-new-order-popup'),
                array('response' => 403)
            );
        }

        $nonce = wp_unslash($_POST['wc_new_order_popup_settings_nonce']);

        if (!is_string($nonce) || !wp_verify_nonce($nonce, 'wc_new_order_popup_settings')) {
            wp_die(
                esc_html__('The security check failed. Please go back and try again.', 'woocommerce-new-order-popup'),
                esc_html__('Forbidden', 'woocommerce-new-order-popup'),
                array(
                    'response' => 403,
                    'back_link' => true,
                )
            );
        }

        $notices = array();

        update_option('wc_new_order_popup_enabled', isset($_POST['wc_new_order_popup_enabled']) ? 1 : 0);
        update_option('wc_new_order_popup_dashboard_enabled', isset($_POST['wc_new_order_popup_dashboard_enabled']) ? 1 : 0);

        $posted_roles = array();

        if (isset($_POST['wc_new_order_popup_roles'])) {
            $raw_roles = wp_unslash($_POST['wc_new_order_popup_roles']);

            if (is_array($raw_roles)) {
                $posted_roles = $raw_roles;
            }
        }

        update_option('wc_new_order_popup_roles', wc_new_order_popup_sanitize_roles($posted_roles));

        $posted_statuses = isset($_POST['wc_new_order_popup_statuses']) && is_array($_POST['wc_new_order_popup_statuses']) ? wp_unslash($_POST['wc_new_order_popup_statuses']) : array();
        $posted_statuses = array_values(array_filter(array_map('wc_new_order_popup_normalize_status', $posted_statuses)));
        update_option('wc_new_order_popup_statuses', !empty($posted_statuses) ? $posted_statuses : wc_new_order_popup_default_statuses());

        $order_limit = isset($_POST['wc_new_order_popup_order_limit']) ? absint($_POST['wc_new_order_popup_order_limit']) : 10;
        update_option('wc_new_order_popup_order_limit', max(1, min(50, $order_limit)));

        $refresh_interval = isset($_POST['wc_new_order_popup_refresh_interval']) ? absint($_POST['wc_new_order_popup_refresh_interval']) : 5;
        update_option('wc_new_order_popup_refresh_interval', max(5, min(60, $refresh_interval)));

        $posted_sound = '';

        if (isset($_POST['wc_new_order_popup_sound_base64'])) {
            $raw_sound = wp_unslash($_POST['wc_new_order_popup_sound_base64']);

            if (is_string($raw_sound)) {
                $posted_sound = $raw_sound;
            }
        }

        $sanitized_sound = wc_new_order_popup_sanitize_sound($posted_sound);

        if ('' !== trim($posted_sound) && '' === $sanitized_sound) {
            $notices[] = array(
                'type' => 'error',
                'message' => __('The custom sound was not saved. Paste a data:audio/...;base64,... URI no larger than 1.5 MB. The previously saved sound was kept.', 'woocommerce-new-order-popup'),
            );
        } else {
            update_option('wc_new_order_popup_sound_base64', $sanitized_sound);
        }

        $notices[] = array(
            'type' => 'success',
            'message' => __('Settings saved.', 'woocommerce-new-order-popup'),
        );

        set_transient('wc_new_order_popup_notices_' . get_current_user_id(), $notices, MINUTE_IN_SECONDS);
        wp_safe_redirect(admin_url('admin.php?page=wc-new-order-popup'));
        exit;
    }
    add_action('load-toplevel_page_wc-new-order-popup', 'wc_new_order_popup_handle_settings_post');

    /**
     * Render the plugin settings page.
     */
    function wc_new_order_popup_settings_page_html() {
        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__('You do not have permission to manage these settings.', 'woocommerce-new-order-popup'),
                esc_html__('Forbidden', 'woocommerce-new-order-popup'),
                array('response' => 403)
            );
        }

        $enabled = get_option('wc_new_order_popup_enabled', 1);
        $dashboard_enabled = wc_new_order_popup_is_dashboard_enabled();
        $selected_roles = get_option('wc_new_order_popup_roles', array('administrator', 'shop_manager'));
        $selected_roles = wc_new_order_popup_sanitize_roles(is_array($selected_roles) ? $selected_roles : array());
        $selected_statuses = wc_new_order_popup_get_statuses();
        $order_limit = wc_new_order_popup_get_order_limit();
        $refresh_interval = wc_new_order_popup_get_refresh_interval();
        $sound_base64 = get_option('wc_new_order_popup_sound_base64', '');
        $sound_base64 = is_string($sound_base64) ? $sound_base64 : '';
        $order_statuses = function_exists('wc_get_order_statuses') ? wc_get_order_statuses() : array('wc-processing' => 'Processing', 'wc-on-hold' => 'On hold');
        $roles = array();

        foreach (wp_roles()->roles as $role_slug => $role_data) {
            if (!wc_new_order_popup_role_can_view_orders($role_slug)) {
                continue;
            }

            $roles[$role_slug] = (isset($role_data['name']) && is_string($role_data['name'])) ? translate_user_role($role_data['name']) : $role_slug;
        }

        $notice_key = 'wc_new_order_popup_notices_' . get_current_user_id();
        $notices = get_transient($notice_key);

        if (false !== $notices) {
            delete_transient($notice_key);
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('New Order Popup Settings', 'woocommerce-new-order-popup'); ?></h1>
            <?php
            if (is_array($notices)) {
                foreach ($notices as $notice) {
                    if (!is_array($notice) || empty($notice['message']) || !is_string($notice['message'])) {
                        continue;
                    }

                    $type = (isset($notice['type']) && 'error' === $notice['type']) ? 'error' : 'success';
                    echo '<div class="notice notice-' . esc_attr($type) . ' is-dismissible"><p>' . esc_html($notice['message']) . '</p></div>';
                }
            }
            ?>
            <div class="notice notice-info inline">
                <p><strong><?php esc_html_e('How it works:', 'woocommerce-new-order-popup'); ?></strong> <?php esc_html_e('The popup and Dashboard widget are built into this plugin, so no extra functions.php snippet is needed. The plugin checks selected WooCommerce order statuses with secure AJAX, marks viewed orders per cashier, and opens HPOS-compatible order links.', 'woocommerce-new-order-popup'); ?></p>
                <p><strong><?php esc_html_e('Sound:', 'woocommerce-new-order-popup'); ?></strong> <?php esc_html_e('Leave Custom Sound empty to use the built-in WAV alert, or paste a base64 sound to override it. Cashiers should click Enable order sound once after opening wp-admin because browsers block automatic audio until user interaction.', 'woocommerce-new-order-popup'); ?></p>
            </div>
            <form method="post" action="">
                <?php wp_nonce_field('wc_new_order_popup_settings', 'wc_new_order_popup_settings_nonce'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><?php esc_html_e('Enable Popup and Sound', 'woocommerce-new-order-popup'); ?></th>
                        <td>
                            <label for="wc_new_order_popup_enabled">
                                <input type="checkbox" name="wc_new_order_popup_enabled" id="wc_new_order_popup_enabled" value="1" <?php checked($enabled, 1); ?>>
                                <?php esc_html_e('Enable notifications', 'woocommerce-new-order-popup'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Dashboard Widget', 'woocommerce-new-order-popup'); ?></th>
                        <td>
                            <label for="wc_new_order_popup_dashboard_enabled">
                                <input type="checkbox" name="wc_new_order_popup_dashboard_enabled" id="wc_new_order_popup_dashboard_enabled" value="1" <?php checked($dashboard_enabled, 1); ?>>
                                <?php esc_html_e('Show the WooCommerce order notification widget on the WordPress Dashboard', 'woocommerce-new-order-popup'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('User Roles', 'woocommerce-new-order-popup'); ?></th>
                        <td>
                            <?php foreach ($roles as $role_slug => $role_name) : ?>
                                <label>
                                    <input type="checkbox" name="wc_new_order_popup_roles[]" value="<?php echo esc_attr($role_slug); ?>" <?php checked(in_array($role_slug, $selected_roles, true)); ?>>
                                    <?php echo esc_html($role_name); ?>
                                </label><br>
                            <?php endforeach; ?>
                            <p class="description"><?php esc_html_e('Only roles that can manage WooCommerce orders are listed. Selected roles can see order details in the popup and dashboard widget.', 'woocommerce-new-order-popup'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Order Statuses', 'woocommerce-new-order-popup'); ?></th>
                        <td>
                            <?php foreach ($order_statuses as $status_slug => $status_label) : ?>
                                <?php $normalized_status = wc_new_order_popup_normalize_status($status_slug); ?>
                                <label>
                                    <input type="checkbox" name="wc_new_order_popup_statuses[]" value="<?php echo esc_attr($normalized_status); ?>" <?php checked(in_array($normalized_status, $selected_statuses, true)); ?>>
                                    <?php echo esc_html($status_label); ?>
                                </label><br>
                            <?php endforeach; ?>
                            <p class="description"><?php esc_html_e('These statuses power both the popup and dashboard widget.', 'woocommerce-new-order-popup'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="wc_new_order_popup_order_limit"><?php esc_html_e('Recent Order Limit', 'woocommerce-new-order-popup'); ?></label></th>
                        <td>
                            <input type="number" min="1" max="50" name="wc_new_order_popup_order_limit" id="wc_new_order_popup_order_limit" value="<?php echo esc_attr($order_limit); ?>" class="small-text">
                            <p class="description"><?php esc_html_e('Controls how many recent matching orders are checked and displayed.', 'woocommerce-new-order-popup'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="wc_new_order_popup_refresh_interval"><?php esc_html_e('Refresh Interval', 'woocommerce-new-order-popup'); ?></label></th>
                        <td>
                            <input type="number" min="5" max="60" name="wc_new_order_popup_refresh_interval" id="wc_new_order_popup_refresh_interval" value="<?php echo esc_attr($refresh_interval); ?>" class="small-text"> <?php esc_html_e('seconds', 'woocommerce-new-order-popup'); ?>
                            <p class="description"><?php esc_html_e('Controls how often the popup and dashboard widget refresh in wp-admin.', 'woocommerce-new-order-popup'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="wc_new_order_popup_sound_base64"><?php esc_html_e('Custom Sound (Base64)', 'woocommerce-new-order-popup'); ?></label></th>
                        <td>
                            <textarea name="wc_new_order_popup_sound_base64" id="wc_new_order_popup_sound_base64" rows="5" cols="50" spellcheck="false"><?php echo esc_textarea($sound_base64); ?></textarea>
                            <p>
                                <button type="button" class="button" id="wc-new-order-popup-preview-sound"><?php esc_html_e('Play current sound', 'woocommerce-new-order-popup'); ?></button>
                                <span id="wc-new-order-popup-preview-status" class="description" role="status" aria-live="polite"></span>
                            </p>
                            <p class="description"><?php esc_html_e('Optional. Paste a data:audio/...;base64,... URI up to 1.5 MB. Leave it empty to use the built-in WAV alert. Invalid values are rejected and the previously saved sound is kept. Cashiers should click Enable order sound once after opening wp-admin because browsers block automatic sound until user interaction.', 'woocommerce-new-order-popup'); ?></p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(__('Save Settings', 'woocommerce-new-order-popup')); ?>
            </form>
        </div>
        <?php
    }

    /**
     * Register the WordPress Dashboard order notification widget.
     */
    function wc_new_order_popup_register_dashboard_widget() {
        if (!wc_new_order_popup_is_dashboard_enabled() || !wc_new_order_popup_user_can_receive_notifications()) {
            return;
        }

        wp_add_dashboard_widget(
            'wc_new_order_popup_dashboard_orders',
            __('WooCommerce Order Notifications', 'woocommerce-new-order-popup'),
            'wc_new_order_popup_render_dashboard_widget'
        );
    }
    add_action('wp_dashboard_setup', 'wc_new_order_popup_register_dashboard_widget');

    /**
     * Render the Dashboard widget shell.
     */
    function wc_new_order_popup_render_dashboard_widget() {
        echo '<div id="wc-new-order-popup-dashboard" class="wc-new-order-popup-dashboard">';
        wc_new_order_popup_render_dashboard_widget_contents();
        echo '</div>';
    }

    /**
     * Render the refreshable Dashboard widget content.
     */
    function wc_new_order_popup_render_dashboard_widget_contents() {
        $orders = wc_new_order_popup_get_recent_orders();
        $viewed_orders = wc_new_order_popup_get_viewed_order_ids();
        $order_ids = array();
        $unviewed_count = 0;

        foreach ($orders as $order) {
            if (!$order) {
                continue;
            }

            $order_ids[] = $order->get_id();

            if (!in_array($order->get_id(), $viewed_orders, true)) {
                $unviewed_count++;
            }
        }
        ?>
        <div class="wc-new-order-popup-dashboard-header">
            <div>
                <h3><?php esc_html_e('New Orders', 'woocommerce-new-order-popup'); ?> <span class="wc-new-order-popup-count" data-count="<?php echo esc_attr($unviewed_count); ?>"><?php echo esc_html($unviewed_count); ?></span></h3>
                <p><?php esc_html_e('Recent WooCommerce orders matching your notification settings.', 'woocommerce-new-order-popup'); ?></p>
            </div>
            <div class="wc-new-order-popup-dashboard-actions">
                <button type="button" class="button-link wc-new-order-popup-mark-all" data-order-ids="<?php echo esc_attr(implode(',', array_map('absint', $order_ids))); ?>" <?php disabled(empty($order_ids)); ?>><?php esc_html_e('Mark viewed', 'woocommerce-new-order-popup'); ?></button>
                <a href="<?php echo esc_url(wc_new_order_popup_get_orders_url()); ?>"><?php esc_html_e('View all', 'woocommerce-new-order-popup'); ?></a>
            </div>
        </div>
        <?php if (!empty($orders)) : ?>
            <ul class="wc-new-order-popup-dashboard-list">
                <?php foreach ($orders as $order) : ?>
                    <?php
                    if (!$order) {
                        continue;
                    }

                    $order_data = wc_new_order_popup_prepare_order_data($order, $viewed_orders);
                    ?>
                    <li class="wc-new-order-popup-dashboard-item<?php echo $order_data['viewed'] ? ' is-viewed' : ''; ?>" data-order-id="<?php echo esc_attr($order_data['id']); ?>">
                        <a class="wc-new-order-popup-order-link" href="<?php echo esc_url($order_data['edit_url']); ?>" data-order-id="<?php echo esc_attr($order_data['id']); ?>">
                            <strong><?php echo esc_html($order_data['title']); ?></strong>
                            <span><?php echo esc_html($order_data['customer']); ?></span>
                        </a>
                        <div class="wc-new-order-popup-order-meta">
                            <span class="wc-new-order-popup-order-status"><?php echo esc_html($order_data['status']); ?></span>
                            <span class="wc-new-order-popup-order-total"><?php echo wp_kses_post($order_data['total_html']); ?></span>
                            <span class="wc-new-order-popup-order-time"><?php echo esc_html($order_data['time']); ?></span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else : ?>
            <div class="wc-new-order-popup-empty"><?php esc_html_e('No matching orders right now.', 'woocommerce-new-order-popup'); ?></div>
        <?php endif; ?>
        <?php
    }

    /**
     * Refresh the Dashboard widget through AJAX.
     */
    function wc_new_order_popup_refresh_dashboard_ajax() {
        check_ajax_referer('wc-new-order-popup-nonce', 'security');

        if (!wc_new_order_popup_user_can_receive_notifications()) {
            wp_send_json_error(__('Unauthorized', 'woocommerce-new-order-popup'), 403);
        }

        ob_start();
        wc_new_order_popup_render_dashboard_widget_contents();
        $html = ob_get_clean();

        wp_send_json_success(array('html' => $html));
    }
    add_action('wp_ajax_wc_new_order_popup_refresh_dashboard', 'wc_new_order_popup_refresh_dashboard_ajax');

    /**
     * Mark selected orders viewed through AJAX.
     */
    function wc_new_order_popup_mark_orders_viewed_ajax() {
        check_ajax_referer('wc-new-order-popup-nonce', 'security');

        if (!wc_new_order_popup_user_can_receive_notifications()) {
            wp_send_json_error(__('Unauthorized', 'woocommerce-new-order-popup'), 403);
        }

        $order_ids = array();

        if (isset($_POST['order_ids'])) {
            $order_ids = is_array($_POST['order_ids']) ? wp_unslash($_POST['order_ids']) : explode(',', sanitize_text_field(wp_unslash($_POST['order_ids'])));
        } elseif (isset($_POST['order_id'])) {
            $order_ids = array(absint($_POST['order_id']));
        }

        $valid_order_ids = array();

        foreach (array_filter(array_map('absint', (array) $order_ids)) as $order_id) {
            if (function_exists('wc_get_order') && wc_get_order($order_id)) {
                $valid_order_ids[] = $order_id;
            }
        }

        if (empty($valid_order_ids)) {
            wp_send_json_error(__('No valid orders were selected.', 'woocommerce-new-order-popup'), 400);
        }

        wc_new_order_popup_mark_orders_viewed($valid_order_ids);

        wp_send_json_success(array(
            'order_ids' => $valid_order_ids,
            'count' => count(wc_new_order_popup_get_unviewed_orders()),
        ));
    }
    add_action('wp_ajax_wc_new_order_popup_mark_orders_viewed', 'wc_new_order_popup_mark_orders_viewed_ajax');

    /**
     * Check for unviewed recent orders through AJAX.
     */
    function wc_new_order_popup_check_orders() {
        check_ajax_referer('wc-new-order-popup-nonce', 'security');

        // Options are stored as strings. Compare the integer so only an explicit 1 is enabled.
        $enabled = get_option('wc_new_order_popup_enabled', 1);

        if ((int) $enabled !== 1) {
            wp_send_json_error(__('Notifications are disabled.', 'woocommerce-new-order-popup'));
        }

        if (!wc_new_order_popup_user_can_receive_notifications()) {
            wp_send_json_error(__('Unauthorized', 'woocommerce-new-order-popup'), 403);
        }

        $new_orders = array();
        $viewed_orders = wc_new_order_popup_get_viewed_order_ids();

        foreach (wc_new_order_popup_get_unviewed_orders() as $order) {
            if (!is_object($order) || !is_callable(array($order, 'get_date_created'))) {
                continue;
            }

            $created = $order->get_date_created();

            if (!($created instanceof DateTimeInterface)) {
                continue;
            }

            $new_orders[] = wc_new_order_popup_prepare_order_data($order, $viewed_orders);
        }

        wp_send_json_success(array(
            'orders' => $new_orders,
            'count' => count($new_orders),
            'orders_url' => wc_new_order_popup_get_orders_url(),
        ));
    }
    add_action('wp_ajax_wc_new_order_popup_check_orders', 'wc_new_order_popup_check_orders');

    /**
     * Add the popup HTML to the admin footer.
     */
    function wc_new_order_popup_html() {
        if (!wc_new_order_popup_user_can_receive_notifications() || (int) get_option('wc_new_order_popup_enabled', 1) !== 1) {
            return;
        }
        ?>
        <button id="wc-new-order-popup-sound-unlock" type="button" class="button button-primary wc-new-order-popup-sound-unlock is-visible">
            <span class="dashicons dashicons-controls-volumeon" aria-hidden="true"></span>
            <?php esc_html_e('Enable order sound', 'woocommerce-new-order-popup'); ?>
        </button>
        <div id="wc-new-order-popup" class="wc-new-order-popup" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="wc-new-order-popup-title">
            <div class="wc-new-order-popup-content">
                <div class="wc-new-order-popup-header">
                    <span class="dashicons dashicons-bell"></span>
                    <div>
                        <h2 id="wc-new-order-popup-title"><?php esc_html_e('New Order Received', 'woocommerce-new-order-popup'); ?></h2>
                        <p><?php esc_html_e('Review the latest unviewed WooCommerce orders.', 'woocommerce-new-order-popup'); ?></p>
                    </div>
                </div>
                <ul id="wc-new-order-list"></ul>
                <div class="wc-new-order-popup-footer">
                    <button id="wc-new-order-mark-viewed" type="button" class="button"><?php esc_html_e('Mark viewed', 'woocommerce-new-order-popup'); ?></button>
                    <button id="wc-new-order-close" type="button" class="button button-primary"><?php esc_html_e('View orders', 'woocommerce-new-order-popup'); ?></button>
                </div>
            </div>
        </div>
        <?php
    }
    add_action('admin_footer', 'wc_new_order_popup_html');

}
