<?php
/**
 * Midtrans Admin Settings - DUAL SYSTEM SUPPORT
 *
 * @package     Give_Midtrans
 * @since       1.3.2
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Class Give_Midtrans_Admin
 */
class Give_Midtrans_Admin {
    
    private static $instance;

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

    private function init_hooks() {
        add_filter('give_get_sections_gateways', array($this, 'add_section'));
        add_filter('give_get_settings_gateways', array($this, 'add_settings'));
        add_action('give_admin_field_midtrans_help', array($this, 'help_documentation'));
        add_action('give_admin_field_midtrans_status', array($this, 'gateway_status_field'));
        add_action('give_admin_field_midtrans_tools', array($this, 'tools_field'));
        
        // Sync settings when saving
        add_filter('give_admin_settings_sanitize_option', array($this, 'sync_gateway_settings'), 10, 2);
        
        // AJAX handler for fixing V3
        add_action('wp_ajax_give_midtrans_force_v3', array($this, 'ajax_force_v3'));
    }

    public function add_section($sections) {
        $sections['midtrans'] = __('Midtrans', 'give-midtrans');
        return $sections;
    }

    public function add_settings($settings) {
        $current_section = give_get_current_setting_section();
        if ('midtrans' !== $current_section) return $settings;

        $midtrans_settings = array(
            array(
                'name' => __('Midtrans Settings', 'give-midtrans'),
                'id'   => 'give_title_midtrans',
                'type' => 'title',
                'desc' => sprintf(
                    __('%sMidtrans%s provides a complete payment platform in Indonesia that enables you to accept online payments via Credit Card, Bank Transfer, E-Wallet, etc.', 'give-midtrans'),
                    '<a href="https://midtrans.com" target="_blank">',
                    '</a>'
                ),
            ),
            array(
                'name' => __('Enable Midtrans', 'give-midtrans'),
                'desc' => __('Enable Midtrans payment gateway for ALL form types', 'give-midtrans'),
                'id'   => 'midtrans_enabled',
                'type' => 'checkbox',
                'default' => 'on',
            ),
            array(
                'name' => __('Checkout Label', 'give-midtrans'),
                'desc' => __('Payment method label that donors will see during checkout', 'give-midtrans'),
                'id'   => 'midtrans_checkout_label',
                'type' => 'text',
                'default' => __('Credit Card, Bank Transfer, E-Wallet', 'give-midtrans'),
            ),
            array(
                'name' => __('Server Key', 'give-midtrans'),
                'desc' => __('Enter your Midtrans Server Key', 'give-midtrans'),
                'id'   => 'midtrans_server_key',
                'type' => 'text',
            ),
            array(
                'name' => __('Client Key', 'give-midtrans'),
                'desc' => __('Enter your Midtrans Client Key', 'give-midtrans'),
                'id'   => 'midtrans_client_key',
                'type' => 'text',
            ),
            array(
                'name' => __('Environment', 'give-midtrans'),
                'desc' => __('Select the Midtrans environment', 'give-midtrans'),
                'id'   => 'midtrans_environment',
                'type' => 'select',
                'options' => array(
                    'sandbox' => __('Sandbox', 'give-midtrans'),
                    'production' => __('Production', 'give-midtrans'),
                ),
                'default' => 'sandbox',
            ),
            array(
                'name' => __('Gateway Status', 'give-midtrans'),
                'desc' => __('Current registration status in GiveWP systems', 'give-midtrans'),
                'id'   => 'midtrans_status',
                'type' => 'midtrans_status',
            ),
            array(
                'name' => __('Webhook URL', 'give-midtrans'),
                'desc' => sprintf(
                    __('Add this URL to your Midtrans dashboard in the Settings → Configuration → Payment Notification URL. %sLearn more%s', 'give-midtrans'),
                    '<a href="https://docs.midtrans.com/en/after-payment/http-notification" target="_blank">',
                    '</a>'
                ),
                'id'   => 'midtrans_webhook_url',
                'type' => 'midtrans_help',
                'default' => add_query_arg(
                    array('give-listener' => 'midtrans-webhook'),
                    home_url('index.php')
                ),
            ),
            array(
                'name' => __('Troubleshooting Tools', 'give-midtrans'),
                'desc' => __('Use these tools if Midtrans is not appearing in Visual Form Builder.', 'give-midtrans'),
                'id'   => 'midtrans_tools',
                'type' => 'midtrans_tools',
            ),
            array(
                'id'   => 'give_title_midtrans',
                'type' => 'sectionend',
            ),
        );

        return array_merge($settings, $midtrans_settings);
    }

    /**
     * Sync gateway settings between Legacy and V3
     */
    public function sync_gateway_settings($value, $option) {
        if ($option['id'] === 'midtrans_enabled') {
            $settings = get_option('give_settings', array());
            
            if ($value === 'on') {
                // Enable in both systems
                $settings['gateways']['midtrans'] = 1;
                $settings['gateways_v3']['midtrans'] = 1;
            } else {
                // Disable in both systems
                unset($settings['gateways']['midtrans']);
                unset($settings['gateways_v3']['midtrans']);
            }
            
            update_option('give_settings', $settings);
        }
        
        return $value;
    }

    /**
     * Gateway status field
     */
    public function gateway_status_field($field) {
        $legacy_gateways = give_get_payment_gateways();
        $v3_gateways = give_get_payment_gateways(3);
        $enabled_legacy = give_get_option('gateways', []);
        $enabled_v3 = give_get_option('gateways_v3', []);
        ?>
        <tr valign="top">
            <th scope="row" class="titledesc">
                <label><?php echo esc_html($field['name']); ?></label>
            </th>
            <td class="give-forminp">
                <div style="background: #f9f9f9; padding: 15px; border-left: 4px solid #46b450;">
                    <p><strong>Legacy Forms:</strong> 
                        <?php echo isset($legacy_gateways['midtrans']) ? '✅ Registered' : '❌ Not Registered'; ?> | 
                        <?php echo isset($enabled_legacy['midtrans']) ? '✅ Enabled' : '❌ Disabled'; ?>
                    </p>
                    <p><strong>Visual Form Builder:</strong> 
                        <?php echo isset($v3_gateways['midtrans']) ? '✅ Registered' : '❌ Not Registered'; ?> | 
                        <?php echo isset($enabled_v3['midtrans']) ? '✅ Enabled' : '❌ Disabled'; ?>
                    </p>
                    <?php if (!isset($v3_gateways['midtrans']) || !isset($enabled_v3['midtrans'])): ?>
                    <p style="color: #d63638; margin-top: 10px;">
                        <strong>⚠️ Issue Detected:</strong> Midtrans is not properly configured for Visual Form Builder. 
                        <a href="<?php echo esc_url(admin_url('edit.php?post_type=give_forms&page=give-settings&tab=gateways&section=midtrans&debug_v3_gateways=1')); ?>">Check debug info</a>
                    </p>
                    <?php endif; ?>
                </div>
                <p class="give-field-description"><?php echo $field['desc']; ?></p>
            </td>
        </tr>
        <?php
    }

    /**
     * Tools field for fixing V3 issues
     */
    public function tools_field($field) {
        ?>
        <tr valign="top">
            <th scope="row" class="titledesc">
                <label><?php echo esc_html($field['name']); ?></label>
            </th>
            <td class="give-forminp">
                <div style="background: #f0f8ff; padding: 15px; border: 1px solid #c3d9ec; border-radius: 4px;">
                    <h4 style="margin-top: 0;">Quick Fix Tools</h4>
                    
                    <button type="button" class="button button-primary" id="give-midtrans-force-v3" style="margin-bottom: 10px;">
                        <?php _e('Force Enable in Visual Form Builder', 'give-midtrans'); ?>
                    </button>
                    
                    <p style="margin: 5px 0;">
                        <a href="<?php echo esc_url(admin_url('edit.php?post_type=give_forms&page=give-settings&tab=gateways&section=midtrans&debug_v3_gateways=1')); ?>" class="button button-secondary">
                            <?php _e('View Debug Information', 'give-midtrans'); ?>
                        </a>
                    </p>
                    
                    <p style="margin: 5px 0;">
                        <a href="<?php echo esc_url(admin_url('admin-post.php?action=give_midtrans_clear_cache')); ?>" class="button button-secondary">
                            <?php _e('Clear Gateway Cache', 'give-midtrans'); ?>
                        </a>
                    </p>
                    
                    <p class="description" style="margin-top: 10px;">
                        <?php echo $field['desc']; ?>
                    </p>
                </div>
                
                <script>
                jQuery(document).ready(function($) {
                    $('#give-midtrans-force-v3').on('click', function(e) {
                        e.preventDefault();
                        
                        if (!confirm('<?php _e('This will force enable Midtrans in all Visual Form Builder forms. Continue?', 'give-midtrans'); ?>')) {
                            return;
                        }
                        
                        var $button = $(this);
                        $button.prop('disabled', true).text('<?php _e('Processing...', 'give-midtrans'); ?>');
                        
                        $.ajax({
                            url: ajaxurl,
                            type: 'POST',
                            data: {
                                action: 'give_midtrans_force_v3',
                                nonce: '<?php echo wp_create_nonce('give_midtrans_force_v3'); ?>'
                            },
                            success: function(response) {
                                if (response.success) {
                                    alert(response.data.message);
                                    location.reload();
                                } else {
                                    alert('<?php _e('Error: ', 'give-midtrans'); ?>' + (response.data || 'Unknown error'));
                                }
                            },
                            error: function() {
                                alert('<?php _e('Request failed. Please try again.', 'give-midtrans'); ?>');
                            },
                            complete: function() {
                                $button.prop('disabled', false).text('<?php _e('Force Enable in V3', 'give-midtrans'); ?>');
                            }
                        });
                    });
                });
                </script>
            </td>
        </tr>
        <?php
    }

    /**
     * AJAX handler for forcing V3 enable
     */
    public function ajax_force_v3() {
        check_ajax_referer('give_midtrans_force_v3', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }
        
        $settings = get_option('give_settings', []);
        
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
                // If no gateways set, set default with Midtrans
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

    public function help_documentation($field) {
        ?>
        <tr valign="top">
            <th scope="row" class="titledesc">
                <label><?php echo esc_html($field['name']); ?></label>
            </th>
            <td class="give-forminp">
                <input type="text" value="<?php echo esc_attr($field['default']); ?>" readonly 
                       style="width:100%;background:#f0f0f0; padding: 8px; font-family: monospace;" 
                       onclick="this.select()" />
                <p class="give-field-description" style="margin-top: 8px;"><?php echo $field['desc']; ?></p>
            </td>
        </tr>
        <?php
    }
}