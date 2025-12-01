<?php
/**
 * Main Give Midtrans Class
 *
 * @package     Give_Midtrans
 * @since       1.1.0
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Give_Midtrans
 */
final class Give_Midtrans {
    
    private static $instance;
    public $gateway;
    public $admin;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
            self::$instance->setup();
        }

        return self::$instance;
    }

    private function setup() {
        $this->includes();
        $this->init();
    }

    private function includes() {
        // Files already loaded in give_midtrans_init()
    }

    /**
     * Init
     */
    private function init() {
        // Initialize gateway
        $this->gateway = Give_Midtrans_Gateway::get_instance();
        
        // Initialize admin
        if (is_admin()) {
            $this->admin = Give_Midtrans_Admin::get_instance();
        }
        
        // Load text domain
        add_action('init', array($this, 'load_textdomain'));
        
        // Additional gateway registration as backup
        add_action('give_init', array($this, 'backup_gateway_registration'));
    }

    public function load_textdomain() {
        load_plugin_textdomain(
            'give-midtrans',
            false,
            dirname(GIVE_MIDTRANS_BASENAME) . '/languages'
        );
    }

    /**
     * Backup gateway registration
     */
    public function backup_gateway_registration() {
        // Double-check registration
        add_filter('give_payment_gateways', array($this, 'register_gateways_backup'));
        add_filter('give_payment_gateways_v3', array($this, 'register_gateways_backup'));
    }

    public function register_gateways_backup($gateways) {
        // Only add if not already present
        if (!isset($gateways['midtrans'])) {
            $gateways['midtrans'] = array(
                'admin_label'    => __('Midtrans', 'give-midtrans'),
                'checkout_label' => __('Credit/Debit Card, Bank Transfer, E-Wallet', 'give-midtrans'),
                'supports'       => array(
                    'one-time',
                    'recurring'
                )
            );
        }
        return $gateways;
    }

    public function is_test_mode() {
        return give_is_test_mode();
    }

    public function get_option($key = '') {
        $settings = give_get_settings();
        
        if (empty($key)) {
            return $settings;
        }
        
        return isset($settings[$key]) ? $settings[$key] : '';
    }
}