<?php
/**
 * Meta Conversions API (Server-side tracking)
 */

if (!defined('ABSPATH')) {
    exit;
}

class SMKT_CAPI {
    
    private static $instance = null;
    private $api_version = 'v18.0';
    private $max_retries = 3;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        $this->max_retries = (int)get_option('smkt_meta_max_retries', 3);
        
        // AJAX handlers for server-side events
        add_action('wp_ajax_smkt_meta_capi_event', array($this, 'handle_capi_event'));
        add_action('wp_ajax_nopriv_smkt_meta_capi_event', array($this, 'handle_capi_event'));
    }
    
    /**
     * Handle CAPI event from AJAX
     */
    public function handle_capi_event() {
        check_ajax_referer('smkt_meta_pixel', 'nonce');
        
        if (!SMKT_Helper::is_option_enabled('smkt_meta_enable_capi', true)) {
            wp_send_json_success(array('message' => 'CAPI disabled'));
            return;
        }
        
        // Check for bots
        $bot_detector = SMKT_Bot_Detector::get_instance();
        if ($bot_detector->is_bot()) {
            $bot_detector->increment_blocked_count('ua');
            wp_send_json_success(array('message' => 'Bot detected, event skipped'));
            return;
        }
        
        $event_name = isset($_POST['event_name']) ? sanitize_text_field($_POST['event_name']) : '';
        $event_id = isset($_POST['event_id']) ? sanitize_text_field($_POST['event_id']) : '';
        $custom_data = isset($_POST['custom_data']) ? $this->sanitize_custom_data($_POST['custom_data']) : array();
        $event_source_url = isset($_POST['event_source_url']) ? esc_url_raw($_POST['event_source_url']) : '';
        
        if (empty($event_name) || empty($event_id)) {
            wp_send_json_error(array('message' => 'Missing event data'));
            return;
        }
        
        // Check deduplicate - chỉ check CAPI duplicate với CAPI
        $dedupe = SMKT_Deduplicate::get_instance();
        if ($dedupe->is_duplicate($event_id, $event_name, 'capi')) {
            wp_send_json_success(array('message' => 'Event deduplicated'));
            return;
        }
        
        // Use queue if enabled
        if (get_option('smkt_meta_enable_queue', 1)) {
            $queue = SMKT_Queue::get_instance();
            $result = $queue->add_to_queue($event_name, $custom_data, $event_id, $event_source_url);
            
            if ($result['success']) {
                $dedupe->mark_sent($event_id, $event_name, 'capi');
                // Update capi_sent trong database nếu row đã tồn tại từ Pixel
                $this->update_capi_status($event_id, 1, 'queued');
            }
            
            wp_send_json_success($result);
            return;
        }
        
        // Send directly if queue disabled
        $result = $this->send_event($event_name, $custom_data, $event_id, false, $event_source_url);
        
        if ($result['success']) {
            // Mark event as sent
            $dedupe->mark_sent($event_id, $event_name, 'capi');
            wp_send_json_success($result);
        } else {
            wp_send_json_error($result);
        }
    }
    
    /**
     * Update CAPI status for existing event row (logged by Pixel)
     */
    private function update_capi_status($event_id, $capi_sent, $capi_response = '') {
        global $wpdb;
        $table_name = $wpdb->prefix . 'smkt_meta_events';
        
        $wpdb->update(
            $table_name,
            array(
                'capi_sent' => $capi_sent,
                'capi_response' => $capi_response,
            ),
            array('event_id' => $event_id),
            array('%d', '%s'),
            array('%s')
        );
    }
    
    /**
     * Send event to Meta CAPI (with retry mechanism)
     */
    /**
     * Send event to Meta CAPI (with retry mechanism)
     * @param string $event_name Event name
     * @param array $custom_data Custom event data
     * @param string $event_id Unique event ID
     * @param bool $is_test Is test event
     * @param string|array $source_url_or_user_data Source URL or User data array
     * @param array $user_data_override Optional user data override
     */
    public function send_event($event_name, $custom_data = array(), $event_id = '', $is_test = false, $source_url_or_user_data = '', $user_data_override = null) {
        // Handle backward compatibility - 5th param can be source_url (string) or user_data (array)
        $source_url = '';
        $user_data = null;
        
        if (is_array($source_url_or_user_data)) {
            // 5th param is user_data
            $user_data = $source_url_or_user_data;
        } else {
            // 5th param is source_url
            $source_url = $source_url_or_user_data;
            $user_data = $user_data_override;
        }
        
        return $this->send_event_with_retry($event_name, $custom_data, $event_id, $is_test, $source_url, $user_data, null, null);
    }
    
    /**
     * Send event directly with custom user data (for queue processing)
     */
    public function send_event_direct($event_name, $custom_data, $event_id, $source_url, $user_data, $ip_address = null, $user_agent = null) {
        return $this->send_event_with_retry($event_name, $custom_data, $event_id, false, $source_url, $user_data, $ip_address, $user_agent);
    }
    
    /**
     * Send event with retry mechanism
     */
    private function send_event_with_retry($event_name, $custom_data, $event_id, $is_test, $source_url, $user_data = null, $ip_address = null, $user_agent = null, $attempt = 1) {
        $pixel_id = get_option('smkt_meta_pixel_id');
        $access_token = get_option('smkt_meta_access_token');
        
        if (empty($pixel_id) || empty($access_token)) {
            return array(
                'success' => false,
                'message' => 'Missing Pixel ID or Access Token',
            );
        }
        
        // Generate event ID if not provided
        if (empty($event_id)) {
            $event_id = SMKT_Helper::generate_event_id();
        }
        
        // Get user data if not provided
        if ($user_data === null) {
            $user_data = SMKT_Helper::get_user_data();
        }
        
        // Override IP and User Agent if provided (from queue)
        if ($ip_address) {
            $user_data['client_ip_address'] = $ip_address;
        }
        if ($user_agent) {
            $user_data['client_user_agent'] = $user_agent;
        }
        
        // Build event payload
        $event = array(
            'event_name' => $event_name,
            'event_time' => time(),
            'event_id' => $event_id,
            'event_source_url' => $source_url ? $source_url : SMKT_Helper::get_current_url(),
            'action_source' => 'website',
            'user_data' => $user_data,
        );
        
        // Add custom data if provided
        if (!empty($custom_data)) {
            $event['custom_data'] = $custom_data;
        }
        
        // Build request data
        $data = array(
            'data' => array($event),
        );
        
        // Add test event code if configured or testing
        $test_code = get_option('smkt_meta_test_event_code');
        if ($is_test || !empty($test_code)) {
            $data['test_event_code'] = $test_code;
        }
        
        // API endpoint
        $url = "https://graph.facebook.com/{$this->api_version}/{$pixel_id}/events?access_token={$access_token}";
        
        // Send request
        $response = wp_remote_post($url, array(
            'timeout' => 30,
            'headers' => array(
                'Content-Type' => 'application/json',
            ),
            'body' => wp_json_encode($data),
        ));
        
        // Log event
        $this->log_event($event_name, $event_id, $user_data, $custom_data, $source_url, $response);
        
        if (is_wp_error($response)) {
            SMKT_Helper::log('CAPI Error', array(
                'error' => $response->get_error_message(),
            ));
            
            return array(
                'success' => false,
                'message' => $response->get_error_message(),
            );
        }
        
        $body = json_decode(wp_remote_retrieve_body($response), true);
        $status_code = wp_remote_retrieve_response_code($response);
        
        if ($status_code !== 200) {
            SMKT_Helper::log('CAPI API Error', array(
                'status' => $status_code,
                'body' => $body,
            ));
            
            return array(
                'success' => false,
                'message' => isset($body['error']['message']) ? $body['error']['message'] : 'API Error',
                'error' => $body,
            );
        }
        
        SMKT_Helper::log('CAPI Success', array(
            'event' => $event_name,
            'event_id' => $event_id,
            'response' => $body,
        ));
        
        return array(
            'success' => true,
            'message' => 'Event sent successfully',
            'events_received' => isset($body['events_received']) ? $body['events_received'] : 1,
            'fbtrace_id' => isset($body['fbtrace_id']) ? $body['fbtrace_id'] : '',
        );
    }
    
    /**
     * Log event to database
     * Cập nhật nếu row đã tồn tại (từ Pixel log), hoặc INSERT mới nếu chưa có
     */
    private function log_event($event_name, $event_id, $user_data, $custom_data, $source_url, $response) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'smkt_meta_events';
        
        $capi_sent = 0;
        $capi_response = '';
        
        if (!is_wp_error($response)) {
            $status_code = wp_remote_retrieve_response_code($response);
            $capi_sent = $status_code === 200 ? 1 : 0;
            $capi_response = wp_remote_retrieve_body($response);
        } else {
            $capi_response = $response->get_error_message();
        }
        
        // Check if event already exists (logged by Pixel)
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table_name WHERE event_id = %s",
            $event_id
        ));
        
        if ($existing) {
            // UPDATE existing row
            $wpdb->update(
                $table_name,
                array(
                    'capi_sent' => $capi_sent,
                    'capi_response' => $capi_response,
                    'user_data' => wp_json_encode($user_data),
                ),
                array('event_id' => $event_id),
                array('%d', '%s', '%s'),
                array('%s')
            );
            return;
        }
        
        // INSERT new row (server-side only events like Purchase)
        // Extract product_id and category_id from custom_data
        $product_id = null;
        $category_id = null;
        
        if (!empty($custom_data['content_ids']) && is_array($custom_data['content_ids'])) {
            $first_id = $custom_data['content_ids'][0];
            if (is_numeric($first_id)) {
                $product_id = absint($first_id);
            } else {
                // Try to find product by SKU
                $product_id = wc_get_product_id_by_sku($first_id);
            }
            
            // Get primary category of product
            if ($product_id > 0) {
                $terms = get_the_terms($product_id, 'product_cat');
                if ($terms && !is_wp_error($terms)) {
                    $category_id = $terms[0]->term_id;
                }
            }
        }
        
        // Get or create session_id
        $session_id = $this->get_session_id();
        
        $wpdb->insert($table_name, array(
            'event_id' => $event_id,
            'event_name' => $event_name,
            'event_time' => current_time('mysql'),
            'pixel_sent' => 0, // Server-side only, no Pixel
            'capi_sent' => $capi_sent,
            'capi_response' => $capi_response,
            'user_data' => wp_json_encode($user_data),
            'custom_data' => wp_json_encode($custom_data),
            'source_url' => $source_url ? $source_url : SMKT_Helper::get_current_url(),
            'ip_address' => SMKT_Helper::get_client_ip(),
            'user_agent' => SMKT_Helper::get_user_agent(),
            'product_id' => $product_id,
            'category_id' => $category_id,
            'session_id' => $session_id,
        ));
    }
    
    /**
     * Get or create session ID for funnel tracking
     */
    private function get_session_id() {
        // Try to get from cookie
        if (isset($_COOKIE['smkt_session_id'])) {
            return sanitize_text_field($_COOKIE['smkt_session_id']);
        }
        
        // Try from FBP (Facebook Pixel cookie)
        $fbp = SMKT_Helper::get_fbp();
        if ($fbp) {
            return md5($fbp);
        }
        
        // Generate from IP + User Agent (fallback)
        $ip = SMKT_Helper::get_client_ip();
        $ua = SMKT_Helper::get_user_agent();
        return md5($ip . $ua . date('Y-m-d'));
    }
    
    /**
     * Sanitize custom data from AJAX
     */
    private function sanitize_custom_data($data) {
        if (is_string($data)) {
            $data = json_decode(stripslashes($data), true);
        }
        
        if (!is_array($data)) {
            return array();
        }
        
        $sanitized = array();
        
        $allowed_keys = array(
            'content_ids', 'contents', 'content_type', 'content_name', 
            'content_category', 'value', 'currency', 'num_items', 'order_id'
        );
        
        foreach ($data as $key => $value) {
            if (!in_array($key, $allowed_keys)) {
                continue;
            }
            
            if ($key === 'content_ids' && is_array($value)) {
                $sanitized[$key] = array_map('sanitize_text_field', $value);
            } elseif ($key === 'contents' && is_array($value)) {
                $sanitized[$key] = $this->sanitize_contents($value);
            } elseif ($key === 'value') {
                $sanitized[$key] = (float)$value;
            } elseif ($key === 'num_items') {
                $sanitized[$key] = (int)$value;
            } else {
                $sanitized[$key] = sanitize_text_field($value);
            }
        }
        
        return $sanitized;
    }
    
    private function sanitize_contents($contents) {
        $sanitized = array();
        
        foreach ($contents as $item) {
            if (!is_array($item)) {
                continue;
            }
            
            $sanitized_item = array();
            
            if (isset($item['id'])) {
                $sanitized_item['id'] = sanitize_text_field($item['id']);
            }
            if (isset($item['quantity'])) {
                $sanitized_item['quantity'] = (int)$item['quantity'];
            }
            if (isset($item['item_price'])) {
                $sanitized_item['item_price'] = (float)$item['item_price'];
            }
            
            if (!empty($sanitized_item)) {
                $sanitized[] = $sanitized_item;
            }
        }
        
        return $sanitized;
    }
}
