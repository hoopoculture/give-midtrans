<?php
/**
 * Midtrans Gateway Processor - WITH SDK SAFETY CHECKS
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

class Give_Midtrans_Gateway {
    
    private static $instance;
    public $id = 'midtrans';

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
            self::$instance->setup();
        }
        return self::$instance;
    }

    private function setup() {
        $this->init_hooks();
    }

    /**
     * Initialize hooks - WITH SDK VERIFICATION
     */
    private function init_hooks() {
        // Verify SDK is loaded before proceeding
        if (!$this->verify_sdk_loaded()) {
            error_log('Give Midtrans: SDK not loaded, hooks not initialized');
            return;
        }
        
        // Core payment processing
        add_action("give_gateway_{$this->id}", array($this, 'process_payment'));
        
        // Remove CC form
        add_action("give_{$this->id}_cc_form", array($this, 'remove_cc_form'));
        
        // Handle form display for both types
        add_action('give_donation_form', array($this, 'handle_form_display'), 10, 2);
        
        // Add hidden fields for compatibility
        add_action('give_donation_form_top', array($this, 'add_compatibility_fields'), 5, 2);
        
        // Handle returns and webhooks
        add_action('init', array($this, 'handle_midtrans_return'));
        add_action('init', array($this, 'handle_webhook'));
        
        // Visual Form Builder specific hook
        add_action('give_view_donation_form', array($this, 'handle_visual_builder'), 10, 1);
        
        error_log('Give Midtrans: Gateway hooks initialized successfully');
    }

    /**
     * Verify SDK is loaded - NEW SAFETY METHOD
     */
    private function verify_sdk_loaded() {
        if (!class_exists('Midtrans\Config')) {
            error_log('Give Midtrans: Midtrans\Config class not found');
            
            // Try to load SDK again
            if (function_exists('give_midtrans_load_sdk')) {
                give_midtrans_load_sdk();
            }
            
            // Check again
            if (!class_exists('Midtrans\Config')) {
                error_log('Give Midtrans: SDK still not available after retry');
                return false;
            }
        }
        
        return true;
    }

    /**
     * Process payment - WITH SDK CHECK
     */
    public function process_payment($payment_data) {
        // Verify SDK is available
        if (!class_exists('Midtrans\Config')) {
            give_record_gateway_error(
                __('SDK Not Loaded', 'give-midtrans'),
                __('Midtrans PHP SDK is not available.', 'give-midtrans')
            );
            give_set_error('sdk_missing', __('Payment gateway error. Please contact administrator.', 'give-midtrans'));
            give_send_back_to_checkout('?payment-mode=midtrans');
            return;
        }

        // Enhanced nonce verification
        if (!wp_verify_nonce($payment_data['gateway_nonce'], 'give-gateway')) {
            give_record_gateway_error(__('Nonce verification failed.', 'give-midtrans'));
            give_set_error('nonce_failed', __('Payment error. Please try again.', 'give-midtrans'));
            give_send_back_to_checkout('?payment-mode=midtrans');
            return;
        }

        // Get form ID with enhanced detection
        $form_id = $this->get_form_id_enhanced($payment_data);
        
        if (empty($form_id)) {
            give_record_gateway_error(__('Form ID not found.', 'give-midtrans'));
            give_set_error('form_id_missing', __('Unable to process donation.', 'give-midtrans'));
            give_send_back_to_checkout('?payment-mode=midtrans');
            return;
        }

        // Create payment
        $payment_id = $this->create_payment($payment_data, $form_id);

        if (!$payment_id) {
            give_send_back_to_checkout('?payment-mode=midtrans');
            return;
        }

        // Redirect to Midtrans
        $this->redirect_to_midtrans($payment_id, $payment_data, $form_id);
    }

    /**
     * Enhanced form ID detection
     */
    private function get_form_id_enhanced($payment_data) {
        $form_id = 0;

        // Check all possible sources
        $sources = [
            $payment_data['post_data']['give_form_id'] ?? null,
            $payment_data['post_data']['form-id'] ?? null,
            $_POST['give_form_id'] ?? null,
            $_POST['form-id'] ?? null,
            $payment_data['give_form_id'] ?? null,
            $this->detect_form_id_from_context()
        ];

        foreach ($sources as $source) {
            if (!empty($source)) {
                $form_id = absint($source);
                break;
            }
        }

        return $form_id;
    }

    /**
     * Detect form ID from context
     */
    private function detect_form_id_from_context() {
        if (!empty($_POST['give_form_id'])) {
            return $_POST['give_form_id'];
        }
        
        global $post;
        if ($post && $post->post_type === 'give_forms') {
            return $post->ID;
        }
        
        return 0;
    }

    /**
     * Create payment
     */
    private function create_payment($payment_data, $form_id) {
        $payment_args = array(
            'price' => $payment_data['price'],
            'give_form_title' => $payment_data['post_data']['give-form-title'] ?? __('Donation', 'give-midtrans'),
            'give_form_id' => $form_id,
            'give_price_id' => $payment_data['post_data']['give-price-id'] ?? '',
            'date' => $payment_data['date'],
            'user_email' => $payment_data['user_email'],
            'purchase_key' => $payment_data['purchase_key'],
            'currency' => give_get_currency(),
            'user_info' => $payment_data['user_info'],
            'status' => 'pending',
            'gateway' => $this->id
        );

        $payment_id = give_insert_payment($payment_args);

        if ($payment_id) {
            give_update_payment_meta($payment_id, '_give_payment_gateway', $this->id);
            give_update_payment_meta($payment_id, '_give_midtrans_form_id', $form_id);
        }

        return $payment_id;
    }

    /**
     * Redirect to Midtrans - WITH COMPREHENSIVE ERROR HANDLING
     */
    private function redirect_to_midtrans($payment_id, $payment_data, $form_id) {
        // Validate configuration first
        $server_key = give_get_option('midtrans_server_key');
        $environment = give_get_option('midtrans_environment', 'sandbox');
        
        if (empty($server_key)) {
            $this->handle_payment_error(
                $payment_id,
                __('Midtrans Server Key is not configured.', 'give-midtrans'),
                __('Payment gateway configuration error.', 'give-midtrans')
            );
            return;
        }

        // Verify SDK is available
        if (!class_exists('Midtrans\Config')) {
            $this->handle_payment_error(
                $payment_id,
                __('Midtrans PHP SDK is not loaded.', 'give-midtrans'),
                __('Payment processor error.', 'give-midtrans')
            );
            return;
        }

        try {
            // Setup Midtrans configuration
            $this->setup_midtrans_config();

            $transaction_details = array(
                'order_id' => $payment_id . '-' . time(),
                'gross_amount' => (int) $payment_data['price'],
            );

            $customer_details = array(
                'first_name' => $payment_data['user_info']['first_name'] ?? '',
                'last_name'  => $payment_data['user_info']['last_name'] ?? '',
                'email'      => $payment_data['user_email'],
            );

            $item_details = array(
                array(
                    'id'       => $form_id,
                    'price'    => (int) $payment_data['price'],
                    'quantity' => 1,
                    'name'     => $payment_data['post_data']['give-form-title'] ?? __('Donation', 'give-midtrans')
                )
            );

            $transaction_data = array(
                'transaction_details' => $transaction_details,
                'customer_details'    => $customer_details,
                'item_details'        => $item_details,
                'callbacks'           => array(
                    'finish' => $this->get_return_url($payment_id)
                )
            );

            // Get Snap token
            $snapToken = \Midtrans\Snap::getSnapToken($transaction_data);
            
            if (empty($snapToken)) {
                throw new Exception(__('Failed to get payment token from Midtrans.', 'give-midtrans'));
            }

            give_update_payment_meta($payment_id, '_midtrans_snap_token', $snapToken);

            $redirect_url = $environment === 'production' 
                ? "https://app.midtrans.com/snap/v2/vtweb/{$snapToken}"
                : "https://app.sandbox.midtrans.com/snap/v2/vtweb/{$snapToken}";

            wp_redirect($redirect_url);
            exit;

        } catch (Exception $e) {
            $this->handle_payment_error(
                $payment_id,
                sprintf(__('Midtrans Error: %s', 'give-midtrans'), $e->getMessage()),
                __('Unable to connect to payment processor. Please try again.', 'give-midtrans')
            );
        }
    }

    /**
     * Handle payment errors - NEW METHOD
     */
    private function handle_payment_error($payment_id, $log_message, $user_message) {
        give_record_gateway_error(__('Midtrans Error', 'give-midtrans'), $log_message);
        give_update_payment_status($payment_id, 'failed');
        give_set_error('midtrans_error', $user_message);
        give_send_back_to_checkout('?payment-mode=midtrans');
    }

    /**
     * Setup Midtrans configuration - WITH VALIDATION
     */
    private function setup_midtrans_config() {
        if (!class_exists('Midtrans\Config')) {
            throw new Exception('Midtrans SDK not loaded');
        }
        
        $server_key = give_get_option('midtrans_server_key');
        $client_key = give_get_option('midtrans_client_key');
        $environment = give_get_option('midtrans_environment', 'sandbox');
        
        if (empty($server_key)) {
            throw new Exception('Server Key is empty');
        }
        
        \Midtrans\Config::$serverKey = $server_key;
        \Midtrans\Config::$clientKey = $client_key;
        \Midtrans\Config::$isProduction = $environment === 'production';
        \Midtrans\Config::$isSanitized = true;
        \Midtrans\Config::$is3ds = true;
    }

    /**
     * Get return URL
     */
    private function get_return_url($payment_id) {
        return add_query_arg(array(
            'give-listener' => 'midtrans',
            'payment_id' => $payment_id,
            'return' => '1'
        ), home_url('index.php'));
    }

    // ... (sisanya handle_midtrans_return, handle_webhook, dan methods lainnya tetap sama)

    public function handle_midtrans_return() {
        if (!isset($_GET['give-listener']) || $_GET['give-listener'] !== 'midtrans') return;
        if (isset($_GET['payment_id'])) {
            wp_redirect(give_get_success_page_uri());
            exit;
        }
    }

    public function handle_webhook() {
        if (!isset($_GET['give-listener']) || $_GET['give-listener'] !== 'midtrans-webhook') return;
        // Webhook handling code
    }

    public function remove_cc_form($form_id) {
        return;
    }

    public function handle_form_display($form_id, $args) {
        echo '<div class="give-midtrans-container" data-form-id="' . esc_attr($form_id) . '"></div>';
    }

    public function add_compatibility_fields($form_id, $args) {
        echo '<input type="hidden" name="give_form_id" value="' . esc_attr($form_id) . '" />';
        echo '<input type="hidden" name="form-id" value="' . esc_attr($form_id) . '" />';
    }

    public function handle_visual_builder($form_id) {
        $form_template = give_get_meta($form_id, '_give_form_template', true);
        
        if ($form_template === 'visual') {
            add_filter('give_donation_form_required_fields', array($this, 'visual_builder_required_fields'), 10, 2);
        }
    }

    public function visual_builder_required_fields($required_fields, $form_id) {
        if (!isset($_POST['give_form_id'])) {
            $_POST['give_form_id'] = $form_id;
        }
        return $required_fields;
    }
}