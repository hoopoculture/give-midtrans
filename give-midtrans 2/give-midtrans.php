<?php
/**
 * Plugin Name: Give - Midtrans Gateway
 * Plugin URI: https://yourwebsite.com
 * Description: Midtrans payment gateway for GiveWP with Snap integration
 * Version: 1.4.0
 * Author: Your Name
 * Text Domain: give-midtrans
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

// Plugin constants.
define('GIVE_MIDTRANS_VERSION', '1.4.0');
define('GIVE_MIDTRANS_MIN_GIVE_VERSION', '2.8.0');
define('GIVE_MIDTRANS_PLUGIN_FILE', __FILE__);
define('GIVE_MIDTRANS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('GIVE_MIDTRANS_PLUGIN_URL', plugin_dir_url(__FILE__));
define('GIVE_MIDTRANS_BASENAME', plugin_basename(__FILE__));

/**
 * Load Midtrans SDK - IMPROVED AUTO-LOADER
 */
function give_midtrans_load_sdk() {
    // Check if Midtrans class already exists
    if (class_exists('Midtrans\Config')) {
        return true;
    }
    
    // Method 1: Composer autoloader
    $composer_autoload = GIVE_MIDTRANS_PLUGIN_DIR . 'vendor/autoload.php';
    if (file_exists($composer_autoload)) {
        require_once $composer_autoload;
        if (class_exists('Midtrans\Config')) {
            error_log('Give Midtrans: SDK loaded via Composer');
            return true;
        }
    }
    
    // Method 2: Manual Midtrans SDK
    $midtrans_file = GIVE_MIDTRANS_PLUGIN_DIR . 'vendor/midtrans/midtrans-php/Midtrans.php';
    if (file_exists($midtrans_file)) {
        require_once $midtrans_file;
        if (class_exists('Midtrans\Config')) {
            error_log('Give Midtrans: SDK loaded via vendor file');
            return true;
        }
    }
    
    // Method 3: Our custom library (YOUR FILE)
    $custom_midtrans = GIVE_MIDTRANS_PLUGIN_DIR . 'includes/libraries/Midtrans.php';
    if (file_exists($custom_midtrans)) {
        require_once $custom_midtrans;
        if (class_exists('Midtrans\Config')) {
            error_log('Give Midtrans: SDK loaded via custom library');
            return true;
        } else {
            error_log('Give Midtrans: Custom library loaded but Midtrans\Config class not found');
        }
    } else {
        error_log('Give Midtrans: Custom library file not found at: ' . $custom_midtrans);
    }
    
    // SDK not found
    if (is_admin() && !defined('DOING_AJAX')) {
        add_action('admin_notices', 'give_midtrans_sdk_missing_notice');
    }
    
    return false;
}

/**
 * Admin notice for missing SDK
 */
function give_midtrans_sdk_missing_notice() {
    if (!current_user_can('activate_plugins')) return;
    
    $message = sprintf(
        __('<strong>Give Midtrans Error:</strong> Midtrans PHP SDK is missing. Please install it via Composer or ensure the custom library file exists. %sInstructions%s', 'give-midtrans'),
        '<a href="https://github.com/Midtrans/midtrans-php" target="_blank">',
        '</a>'
    );
    
    echo '<div class="error"><p>' . $message . '</p></div>';
}

/**
 * Check environment compatibility
 */
function give_midtrans_check_environment() {
    if (!class_exists('Give')) {
        add_action('admin_notices', 'give_midtrans_give_missing_notice');
        return false;
    }
    
    if (defined('GIVE_VERSION') && version_compare(GIVE_VERSION, GIVE_MIDTRANS_MIN_GIVE_VERSION, '<')) {
        add_action('admin_notices', 'give_midtrans_give_version_notice');
        return false;
    }
    
    return true;
}

function give_midtrans_give_missing_notice() {
    echo '<div class="error"><p>' . 
         sprintf(__('Give Midtrans Gateway requires GiveWP. <a href="%s">Install GiveWP</a>.', 'give-midtrans'),
         admin_url('plugin-install.php?s=give&tab=search&type=term')) . 
         '</p></div>';
}

function give_midtrans_give_version_notice() {
    echo '<div class="error"><p>' . 
         sprintf(__('Give Midtrans requires GiveWP version %s+. Please update GiveWP.', 'give-midtrans'),
         GIVE_MIDTRANS_MIN_GIVE_VERSION) . 
         '</p></div>';
}

/**
 * Initialize - WITH ENHANCED SDK LOADING
 */
function give_midtrans_init() {
    // Load SDK FIRST - this is critical
    $sdk_loaded = give_midtrans_load_sdk();
    
    if (!$sdk_loaded) {
        error_log('Give Midtrans: SDK failed to load, plugin initialization aborted');
        return;
    }
    
    if (!give_midtrans_check_environment()) {
        return;
    }

    // Load plugin files
    require_once GIVE_MIDTRANS_PLUGIN_DIR . 'includes/class-give-midtrans.php';
    require_once GIVE_MIDTRANS_PLUGIN_DIR . 'includes/admin/class-give-midtrans-admin.php';
    require_once GIVE_MIDTRANS_PLUGIN_DIR . 'includes/gateways/class-give-midtrans-gateway.php';
    
    // Initialize
    Give_Midtrans::get_instance();
    
    error_log('Give Midtrans: Plugin initialized successfully');
}

add_action('plugins_loaded', 'give_midtrans_init', 11);

/**
 * Register gateway for BOTH form types
 */
function give_midtrans_register_gateway_legacy($gateways) {
    $gateways['midtrans'] = array(
        'admin_label'    => __('Midtrans', 'give-midtrans'),
        'checkout_label' => __('Credit Card, Bank Transfer, E-Wallet', 'give-midtrans'),
        'supports'       => array('one-time', 'recurring')
    );
    return $gateways;
}

function give_midtrans_register_gateway_v3($gateways) {
    $gateways['midtrans'] = array(
        'admin_label'    => __('Midtrans', 'give-midtrans'),
        'checkout_label' => __('Credit Card, Bank Transfer, E-Wallet', 'give-midtrans'),
        'supports'       => array('one-time', 'recurring'),
        'checkoutFields' => false
    );
    return $gateways;
}

add_filter('give_payment_gateways', 'give_midtrans_register_gateway_legacy');
add_filter('give_payment_gateways_v3', 'give_midtrans_register_gateway_v3');

/**
 * Force enable Midtrans in Visual Form Builder settings - FIXED VERSION
 */
function give_midtrans_force_enable_v3($value) {
    if (!is_array($value)) {
        return $value;
    }
    
    // Force Midtrans to be enabled in V3 if it's enabled in Legacy
    $settings = get_option('give_settings', array());
    
    if (isset($settings['gateways']['midtrans']) && $settings['gateways']['midtrans'] == 1) {
        $settings['gateways_v3']['midtrans'] = 1;
        update_option('give_settings', $settings);
    }
    
    return $value;
}

add_filter('pre_option_give_settings', 'give_midtrans_force_enable_v3');

/**
 * Activation hook
 */
function give_midtrans_activate() {
    $settings = get_option('give_settings', array());
    
    // Enable for BOTH systems
    $settings['gateways']['midtrans'] = 1;
    $settings['gateways_v3']['midtrans'] = 1;
    
    // Default settings
    $settings['midtrans_enabled'] = 'on';
    $settings['midtrans_checkout_label'] = __('Credit Card, Bank Transfer, E-Wallet', 'give-midtrans');
    $settings['midtrans_environment'] = 'sandbox';
    $settings['midtrans_server_key'] = '';
    $settings['midtrans_client_key'] = '';
    
    update_option('give_settings', $settings);
    flush_rewrite_rules();
}

register_activation_hook(__FILE__, 'give_midtrans_activate');

/**
 * Debug Visual Form Builder registration - FIXED VERSION
 */
function give_midtrans_debug_v3_registration() {
    if (!current_user_can('manage_options')) {
        return;
    }
    
    // Only show if debug parameter exists
    if (isset($_GET['debug_v3_gateways'])) {
        echo '<div class="notice notice-info" style="padding: 15px; background: #f0f9ff; border-left: 4px solid #00a0d2; margin: 20px 0;">';
        echo '<h3>Give Midtrans - Visual Form Builder Debug</h3>';
        
        // Get V3 gateways
        $v3_gateways = give_get_payment_gateways(3);
        $enabled_v3 = give_get_option('gateways_v3', []);
        
        echo '<h4>Registered V3 Gateways:</h4>';
        echo '<pre style="background: #fff; padding: 10px; border: 1px solid #ddd;">';
        foreach ($v3_gateways as $key => $gateway) {
            $status = isset($enabled_v3[$key]) && $enabled_v3[$key] == 1 ? '✅ ENABLED' : '❌ DISABLED';
            echo "- {$key}: {$gateway['admin_label']} - {$status}\n";
        }
        echo '</pre>';
        
        // Check current form
        if (isset($_GET['post']) && get_post_type($_GET['post']) === 'give_forms') {
            $form_id = intval($_GET['post']);
            $form_template = give_get_meta($form_id, '_give_form_template', true);
            
            echo '<h4>Current Form Info:</h4>';
            echo '<ul>';
            echo '<li>Form ID: ' . $form_id . '</li>';
            echo '<li>Form Template: ' . $form_template . '</li>';
            
            // Check form-level gateway settings
            $form_gateways = give_get_meta($form_id, '_give_payment_display', true);
            echo '<li>Form Gateways: ' . (is_array($form_gateways) ? implode(', ', $form_gateways) : 'Not Set') . '</li>';
            echo '</ul>';
        }
        
        echo '</div>';
    }
}
add_action('admin_notices', 'give_midtrans_debug_v3_registration');

/**
 * Force Midtrans to appear in Visual Form Builder - FIXED VERSION
 */
function give_midtrans_force_v3_appearance($gateways) {
    // Only modify for V3 gateways - check current filter
    $current_filter = current_filter();
    
    if ($current_filter === 'give_payment_gateways_v3') {
        // Ensure Midtrans is always included
        if (!isset($gateways['midtrans'])) {
            $gateways['midtrans'] = array(
                'admin_label'    => __('Midtrans', 'give-midtrans'),
                'checkout_label' => __('Credit Card, Bank Transfer, E-Wallet', 'give-midtrans'),
                'supports'       => array('one-time', 'recurring'),
                'checkoutFields' => false
            );
            
            error_log('Give Midtrans: Forced registration in V3 gateways');
        }
        
        // Debug log
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('Give Midtrans V3 Gateways: ' . implode(', ', array_keys($gateways)));
        }
    }
    
    return $gateways;
}
add_filter('give_payment_gateways_v3', 'give_midtrans_force_v3_appearance', 999);

/**
 * Auto-enable Midtrans in new Visual Form Builder forms
 */
function give_midtrans_auto_enable_new_form($form_id) {
    // Check if this is a Visual Form Builder form
    $form_template = give_get_meta($form_id, '_give_form_template', true);
    
    if ($form_template === 'visual') {
        // Get current form gateway settings
        $form_gateways = give_get_meta($form_id, '_give_payment_display', true);
        
        // If no gateways set or empty, set default
        if (empty($form_gateways) || !is_array($form_gateways)) {
            $global_gateways = give_get_option('gateways_v3', []);
            $enabled_gateways = array();
            
            foreach ($global_gateways as $gateway => $enabled) {
                if ($enabled == 1) {
                    $enabled_gateways[] = $gateway;
                }
            }
            
            // Add Midtrans if not already included
            if (!in_array('midtrans', $enabled_gateways) && isset($global_gateways['midtrans']) && $global_gateways['midtrans'] == 1) {
                $enabled_gateways[] = 'midtrans';
            }
            
            if (!empty($enabled_gateways)) {
                give_update_meta($form_id, '_give_payment_display', $enabled_gateways);
                error_log("Give Midtrans: Auto-enabled for new V3 form {$form_id}");
            }
        }
    }
}
add_action('give_post_add_form', 'give_midtrans_auto_enable_new_form');

/**
 * AJAX handler for forcing V3 enable - FIXED VERSION
 */
function give_midtrans_ajax_force_v3() {
    // Check nonce
    if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'give_midtrans_force_v3')) {
        wp_die('Security check failed');
    }
    
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    
    $settings = get_option('give_settings', array());
    
    // Force enable in V3 settings
    $settings['gateways_v3']['midtrans'] = 1;
    
    // Also update all Visual Form Builder forms
    $v3_forms = get_posts([
        'post_type' => 'give_forms',
        'posts_per_page' => -1,
        'meta_key' => '_give_form_template',
        'meta_value' => 'visual',
        'fields' => 'ids'
    ]);
    
    $updated_forms = 0;
    foreach ($v3_forms as $form_id) {
        $form_gateways = give_get_meta($form_id, '_give_payment_display', true);
        
        if (is_array($form_gateways)) {
            if (!in_array('midtrans', $form_gateways)) {
                $form_gateways[] = 'midtrans';
                give_update_meta($form_id, '_give_payment_display', $form_gateways);
                $updated_forms++;
            }
        } else {
            // If no gateways set, set default
            give_update_meta($form_id, '_give_payment_display', ['midtrans']);
            $updated_forms++;
        }
    }
    
    update_option('give_settings', $settings);
    
    wp_send_json_success([
        'message' => sprintf(
            __('Midtrans has been force enabled in Visual Form Builder. Updated %d forms.', 'give-midtrans'),
            $updated_forms
        )
    ]);
}
add_action('wp_ajax_give_midtrans_force_v3', 'give_midtrans_ajax_force_v3');

/**
 * Clear gateway cache handler
 */
function give_midtrans_clear_cache_handler() {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }
    
    // Clear GiveWP cache
    if (function_exists('give_cache_donation_forms')) {
        give_cache_donation_forms(true);
    }
    
    // Clear gateway cache
    delete_transient('give_payment_gateways');
    delete_transient('give_payment_gateways_v3');
    
    wp_redirect(admin_url('edit.php?post_type=give_forms&page=give-settings&tab=gateways&section=midtrans&cache_cleared=1'));
    exit;
}
add_action('admin_post_give_midtrans_clear_cache', 'give_midtrans_clear_cache_handler');

/**
 * Display cache cleared notice
 */
function give_midtrans_cache_cleared_notice() {
    if (isset($_GET['cache_cleared'])) {
        echo '<div class="notice notice-success is-dismissible"><p>' . 
             __('Gateway cache has been cleared successfully.', 'give-midtrans') . 
             '</p></div>';
    }
}
add_action('admin_notices', 'give_midtrans_cache_cleared_notice');