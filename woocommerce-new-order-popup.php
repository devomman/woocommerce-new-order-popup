<?php
/**
 * Plugin Name: WooCommerce New Order Popup
 * Description: Displays a full-screen popup with sound for new WooCommerce orders. Supports HPOS.
 * Version: 1.0
 * Author: Muhammad Omman
 * Requires at least: 5.0
 * Requires PHP: 7.0
 * Tested up to: 7.2
 * Requires Plugins: woocommerce
 * WC requires at least: 6.0
 * WC tested up to: 11.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wc-new-order-popup
 */


if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Whether WooCommerce is active for this site, including network activation.
 *
 * Network-activated plugins are listed in active_sitewide_plugins, not active_plugins.
 *
 * @return bool
 */
function wc_new_order_popup_is_woocommerce_active() {
    $active_plugins = apply_filters( 'active_plugins', get_option( 'active_plugins', array() ) );
    if ( ! is_array( $active_plugins ) ) {
        $active_plugins = array();
    }

    if ( in_array( 'woocommerce/woocommerce.php', $active_plugins, true ) ) {
        return true;
    }

    if ( ! is_multisite() ) {
        return false;
    }

    $network_plugins = get_site_option( 'active_sitewide_plugins', array() );
    if ( ! is_array( $network_plugins ) ) {
        return false;
    }

    return isset( $network_plugins['woocommerce/woocommerce.php'] );
}

// Check if WooCommerce is active
if ( wc_new_order_popup_is_woocommerce_active() ) {

    /**
     * Whether the current user should load the alert assets.
     *
     * @return bool
     */
    function wc_new_order_popup_current_user_can_receive() {
        if ( ! is_user_logged_in() ) {
            return false;
        }

        // A disabled setting is stored as the string "0", which is truthy in PHP.
        $enabled = get_option( 'wc_new_order_popup_enabled', 1 );
        if ( (int) $enabled !== 1 ) {
            return false;
        }

        // Order number, total, and date are visible in the popup.
        if ( ! current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
            return false;
        }

        $allowed_roles = get_option( 'wc_new_order_popup_roles', array( 'administrator', 'shop_manager' ) );
        if ( ! is_array( $allowed_roles ) ) {
            $allowed_roles = array( 'administrator', 'shop_manager' );
        }

        $user  = wp_get_current_user();
        $roles = ( $user instanceof WP_User && is_array( $user->roles ) ) ? $user->roles : array();
        $allowed = array();
        foreach ( $allowed_roles as $role ) {
            if ( ! is_scalar( $role ) ) {
                continue;
            }
            $role_key = sanitize_key( (string) $role );
            if ( '' !== $role_key ) {
                $allowed[] = $role_key;
            }
        }

        return (bool) array_intersect( $allowed, $roles );
    }

    // Enqueue scripts and styles
    function wc_new_order_popup_enqueue_scripts() {
        if ( ! wc_new_order_popup_current_user_can_receive() ) {
            return;
        }

        $js_path  = plugin_dir_path( __FILE__ ) . 'assets/js/script.js';
        $css_path = plugin_dir_path( __FILE__ ) . 'assets/css/style.css';
        $js_ver   = file_exists( $js_path ) ? (string) filemtime( $js_path ) : '1.0';
        $css_ver  = file_exists( $css_path ) ? (string) filemtime( $css_path ) : '1.0';

        wp_enqueue_script(
            'wc-new-order-popup-js',
            plugin_dir_url( __FILE__ ) . 'assets/js/script.js',
            array( 'jquery' ),
            $js_ver,
            true
        );
        wp_enqueue_style(
            'wc-new-order-popup-css',
            plugin_dir_url( __FILE__ ) . 'assets/css/style.css',
            array(),
            $css_ver
        );

        // Empty or non-audio values fall back to the packaged file so a saved
        // blank setting does not leave the popup silent.
        $sound        = plugins_url( 'assets/audio/new-order.mp3', __FILE__ );
        $custom_sound = get_option( 'wc_new_order_popup_sound_base64', '' );
        if ( is_string( $custom_sound ) && 0 === strpos( $custom_sound, 'data:audio/' ) ) {
            $sound = $custom_sound;
        }

        $orders_url = admin_url( 'edit.php?post_type=shop_order' );
        $order_util = 'Automattic\WooCommerce\Utilities\OrderUtil';
        if ( class_exists( $order_util ) && is_callable( array( $order_util, 'custom_orders_table_usage_is_enabled' ) ) && $order_util::custom_orders_table_usage_is_enabled() ) {
            $orders_url = admin_url( 'admin.php?page=wc-orders' );
        }

        wp_localize_script(
            'wc-new-order-popup-js',
            'wc_new_order_popup_params',
            array(
                'ajax_url'     => admin_url( 'admin-ajax.php' ),
                'sound_base64' => $sound,
                'admin_url'    => admin_url(),
                'orders_url'   => $orders_url,
            )
        );
    }
    add_action('admin_enqueue_scripts', 'wc_new_order_popup_enqueue_scripts');

    // Add a settings page to the WordPress admin
    function wc_new_order_popup_settings_page() {
        add_menu_page(
            'New Order Popup Settings', // Page title
            'Order Popup',              // Menu title
            'manage_options',           // Capability required
            'wc-new-order-popup',       // Menu slug
            'wc_new_order_popup_settings_page_html', // Callback function
            'dashicons-bell',           // Icon
            100                         // Position
        );
    }
    add_action('admin_menu', 'wc_new_order_popup_settings_page');

    // HTML for the settings page
    function wc_new_order_popup_settings_page_html() {
        // Check user capabilities
        if (!current_user_can('manage_options')) {
            return;
        }

        // Save settings if form is submitted
        if (isset($_POST['wc_new_order_popup_settings_nonce'])) {
            if (!wp_verify_nonce($_POST['wc_new_order_popup_settings_nonce'], 'wc_new_order_popup_settings')) {
                return;
            }

            // Save settings
            update_option('wc_new_order_popup_enabled', isset($_POST['wc_new_order_popup_enabled']) ? 1 : 0);
            update_option('wc_new_order_popup_roles', isset($_POST['wc_new_order_popup_roles']) ? $_POST['wc_new_order_popup_roles'] : array());
            update_option('wc_new_order_popup_sound_base64', sanitize_text_field($_POST['wc_new_order_popup_sound_base64']));
        }

        // Get saved settings
        $enabled = get_option('wc_new_order_popup_enabled', 1);
        $selected_roles = get_option('wc_new_order_popup_roles', array('administrator', 'shop_manager'));
        $sound_base64 = get_option('wc_new_order_popup_sound_base64', '');

        // Get all user roles
        global $wp_roles;
        $roles = $wp_roles->get_names();

        ?>
        <div class="wrap">
            <h1>New Order Popup Settings</h1>
            <form method="post" action="">
                <?php wp_nonce_field('wc_new_order_popup_settings', 'wc_new_order_popup_settings_nonce'); ?>
                <table class="form-table">
                    <tr>
                        <th scope="row">Enable Popup and Sound</th>
                        <td>
                            <label for="wc_new_order_popup_enabled">
                                <input type="checkbox" name="wc_new_order_popup_enabled" id="wc_new_order_popup_enabled" value="1" <?php checked($enabled, 1); ?>>
                                Enable notifications
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">User Roles</th>
                        <td>
                            <?php foreach ($roles as $role_slug => $role_name) : ?>
                                <label>
                                    <input type="checkbox" name="wc_new_order_popup_roles[]" value="<?php echo esc_attr($role_slug); ?>" <?php checked(in_array($role_slug, $selected_roles)); ?>>
                                    <?php echo esc_html($role_name); ?>
                                </label><br>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Custom Sound (Base64)</th>
                        <td>
                            <textarea name="wc_new_order_popup_sound_base64" rows="5" cols="50"><?php echo esc_textarea($sound_base64); ?></textarea>
                            <p class="description">Paste a base64-encoded sound (e.g., data:audio/mpeg;base64,...).</p>
                        </td>
                    </tr>
                </table>
                <?php submit_button('Save Settings'); ?>
            </form>
        </div>
        <?php
    }

    // AJAX handler to check for new orders
    function wc_new_order_popup_check_orders() {
        // Check if notifications are enabled
        if (!get_option('wc_new_order_popup_enabled', 1)) {
            wp_send_json_error('Notifications are disabled.');
        }

        // Check user capabilities
        $allowed_roles = get_option('wc_new_order_popup_roles', array('administrator', 'shop_manager'));
        $user = wp_get_current_user();
        $has_access = false;

        foreach ($allowed_roles as $role) {
            if (in_array($role, $user->roles)) {
                $has_access = true;
                break;
            }
        }

        if (!$has_access) {
            wp_send_json_error('Unauthorized');
        }

        // Fetch new orders
        $last_checked = get_option('wc_new_order_popup_last_checked', 0);
        $args = array(
            'limit' => -1,
            'status' => array('processing', 'on-hold'),
            'date_created' => '>' . $last_checked,
        );

        $orders = wc_get_orders($args);
        $new_orders = array();

        foreach ($orders as $order) {
            $new_orders[] = array(
                'id' => $order->get_id(),
                'total' => $order->get_total(),
                'date' => $order->get_date_created()->date('Y-m-d H:i:s'),
            );
        }

        if (!empty($new_orders)) {
            update_option('wc_new_order_popup_last_checked', time());
        }

        wp_send_json_success($new_orders);
    }
    add_action('wp_ajax_wc_new_order_popup_check_orders', 'wc_new_order_popup_check_orders');

    // Add the popup HTML to the admin footer
    function wc_new_order_popup_html() {
        if ( ! wc_new_order_popup_current_user_can_receive() ) {
            return;
        }
        ?>
        <div id="wc-new-order-popup" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="wc-new-order-popup-title">
            <div class="wc-new-order-popup-content">
                <h2 id="wc-new-order-popup-title"><?php echo esc_html__( 'New Order Received!', 'wc-new-order-popup' ); ?></h2>
                <ul id="wc-new-order-list"></ul>
                <button type="button" id="wc-new-order-close"><?php echo esc_html__( 'Accept Orders', 'wc-new-order-popup' ); ?></button>
            </div>
        </div>
        <?php
    }
    add_action('admin_footer', 'wc_new_order_popup_html');

}

/**
 * Declare High-Performance Order Storage compatibility.
 *
 * Registered at file scope so WooCommerce still sees it when this plugin's
 * runtime checks have not loaded the admin features.
 */
function wc_new_order_popup_hpos_support() {
    if ( class_exists( 'Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
}
add_action( 'before_woocommerce_init', 'wc_new_order_popup_hpos_support' );