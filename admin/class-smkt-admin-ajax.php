<?php
/**
 * Admin AJAX handlers
 */

if (!defined('ABSPATH')) {
    exit;
}

class SMKT_Admin_Ajax {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('wp_ajax_smkt_meta_test_event', array($this, 'test_event'));
        add_action('wp_ajax_smkt_meta_check_connection', array($this, 'check_connection'));
        add_action('wp_ajax_smkt_meta_export', array($this, 'export_data'));
        add_action('wp_ajax_smkt_meta_force_process_queue', array($this, 'force_process_queue'));
        add_action('wp_ajax_smkt_meta_get_queue_stats', array($this, 'get_queue_stats'));
        add_action('wp_ajax_smkt_meta_search_products', array($this, 'search_products'));
        add_action('wp_ajax_smkt_clear_all_logs', array($this, 'clear_all_logs'));
        add_action('wp_ajax_smkt_check_plugin_update', array($this, 'check_plugin_update'));
        
        // Frontend AJAX for logging pixel events
        add_action('wp_ajax_smkt_log_pixel_event', array($this, 'log_pixel_event'));
        add_action('wp_ajax_nopriv_smkt_log_pixel_event', array($this, 'log_pixel_event'));
        
        // Async queue processing (non-admin)
        add_action('wp_ajax_smkt_process_queue_async', array($this, 'process_queue_async'));
        add_action('wp_ajax_nopriv_smkt_process_queue_async', array($this, 'process_queue_async'));
    }
    
    /**
     * Process queue asynchronously (triggered by shutdown hook)
     */
    public function process_queue_async() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'smkt_queue_process')) {
            wp_die();
        }
        
        // Process queue
        $queue = SMKT_Queue::get_instance();
        $queue->process_queue();
        
        wp_die();
    }
    
    /**
     * AJAX search products for Select2
     */
    public function search_products() {
        check_ajax_referer('smkt_meta_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Không có quyền'));
        }
        
        if (!class_exists('WooCommerce')) {
            wp_send_json_error(array('message' => 'WooCommerce chưa được cài đặt'));
        }
        
        $search = isset($_GET['search']) ? sanitize_text_field($_GET['search']) : '';
        $page = isset($_GET['page']) ? absint($_GET['page']) : 1;
        $per_page = 20;
        
        $args = array(
            'post_type' => 'product',
            'post_status' => 'publish',
            'posts_per_page' => $per_page,
            'paged' => $page,
            'orderby' => 'title',
            'order' => 'ASC',
        );
        
        if (!empty($search)) {
            $args['s'] = $search;
        }
        
        $query = new WP_Query($args);
        $products = array();
        
        if ($query->have_posts()) {
            while ($query->have_posts()) {
                $query->the_post();
                $product = wc_get_product(get_the_ID());
                if ($product) {
                    $price = $product->get_price();
                    $products[] = array(
                        'id' => get_the_ID(),
                        'text' => sprintf(
                            '#%d - %s (%s)',
                            get_the_ID(),
                            get_the_title(),
                            $price ? wc_price($price) : 'N/A'
                        ),
                        'title' => get_the_title(),
                        'price' => $price,
                        'image' => get_the_post_thumbnail_url(get_the_ID(), 'thumbnail'),
                    );
                }
            }
            wp_reset_postdata();
        }
        
        wp_send_json(array(
            'results' => $products,
            'pagination' => array(
                'more' => $query->max_num_pages > $page,
            ),
        ));
    }
    
    public function test_event() {
        check_ajax_referer('smkt_meta_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Không có quyền'));
        }
        
        $event_name = isset($_POST['event_name']) ? sanitize_text_field($_POST['event_name']) : 'PageView';
        $send_pixel = isset($_POST['send_pixel']) && $_POST['send_pixel'] === 'true';
        $send_capi = isset($_POST['send_capi']) && $_POST['send_capi'] === 'true';
        $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
        
        $result = array(
            'event_name' => $event_name,
            'event_id' => SMKT_Helper::generate_event_id(),
            'pixel' => null,
            'capi' => null,
        );
        
        // Prepare custom data
        $custom_data = array(
            'currency' => SMKT_Helper::get_currency(),
            'value' => 0,
        );
        
        if ($product_id && class_exists('WooCommerce')) {
            $product_data = SMKT_Helper::get_product_data($product_id);
            $custom_data = array_merge($custom_data, $product_data);
        }
        
        // Send via CAPI
        if ($send_capi) {
            $capi = SMKT_CAPI::get_instance();
            $capi_response = $capi->send_event($event_name, $custom_data, $result['event_id'], true);
            $result['capi'] = $capi_response;
        }
        
        // For Pixel, just return the data - actual send happens client-side
        if ($send_pixel) {
            $result['pixel'] = array(
                'event_name' => $event_name,
                'event_id' => $result['event_id'],
                'custom_data' => $custom_data,
            );
        }
        
        wp_send_json_success($result);
    }
    
    public function check_connection() {
        check_ajax_referer('smkt_meta_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Không có quyền'));
        }
        
        $pixel_id = get_option('smkt_meta_pixel_id');
        $access_token = get_option('smkt_meta_access_token');
        
        if (empty($pixel_id) || empty($access_token)) {
            wp_send_json_error(array(
                'message' => 'Chưa cấu hình Pixel ID hoặc Access Token',
            ));
        }
        
        // Test connection by sending a test event (không dùng GET pixel info vì token CAPI không có quyền đọc)
        $url = "https://graph.facebook.com/v18.0/{$pixel_id}/events";
        
        $event_data = array(
            'data' => array(
                array(
                    'event_name' => 'PageView',
                    'event_time' => time(),
                    'event_id' => 'test_connection_' . uniqid(),
                    'event_source_url' => home_url(),
                    'action_source' => 'website',
                    'user_data' => array(
                        'client_ip_address' => SMKT_Helper::get_client_ip(),
                        'client_user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '',
                    ),
                ),
            ),
            'access_token' => $access_token,
            'test_event_code' => get_option('smkt_meta_test_event_code', ''), // Dùng test code nếu có
        );
        
        // Bỏ test_event_code nếu trống
        if (empty($event_data['test_event_code'])) {
            unset($event_data['test_event_code']);
        }
        
        $response = wp_remote_post($url, array(
            'timeout' => 30,
            'headers' => array(
                'Content-Type' => 'application/json',
            ),
            'body' => json_encode($event_data),
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error(array(
                'message' => 'Lỗi kết nối: ' . $response->get_error_message(),
            ));
        }
        
        $body = json_decode(wp_remote_retrieve_body($response), true);
        $status_code = wp_remote_retrieve_response_code($response);
        
        if ($status_code !== 200) {
            wp_send_json_error(array(
                'message' => 'Lỗi từ Meta API',
                'error' => isset($body['error']) ? $body['error'] : $body,
            ));
        }
        
        $test_code = get_option('smkt_meta_test_event_code', '');
        
        wp_send_json_success(array(
            'message' => 'Kết nối thành công!',
            'events_received' => isset($body['events_received']) ? $body['events_received'] : 0,
            'fbtrace_id' => isset($body['fbtrace_id']) ? $body['fbtrace_id'] : '',
            'has_test_code' => !empty($test_code),
            'is_test_event' => !empty($test_code),
        ));
    }
    
    public function export_data() {
        if (!isset($_POST['smkt_meta_export_nonce']) || !wp_verify_nonce($_POST['smkt_meta_export_nonce'], 'smkt_meta_export')) {
            wp_die('Invalid nonce');
        }
        
        if (!current_user_can('manage_options')) {
            wp_die('Không có quyền');
        }
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'smkt_meta_events';
        
        $date_from = isset($_POST['date_from']) ? sanitize_text_field($_POST['date_from']) : date('Y-m-d', strtotime('-7 days'));
        $date_to = isset($_POST['date_to']) ? sanitize_text_field($_POST['date_to']) : date('Y-m-d');
        $event_filter = isset($_POST['event_filter']) ? sanitize_text_field($_POST['event_filter']) : '';
        
        // Build query with filter
        $where_conditions = array("DATE(event_time) BETWEEN %s AND %s");
        $where_params = array($date_from, $date_to);
        
        if (!empty($event_filter)) {
            $where_conditions[] = "event_name = %s";
            $where_params[] = $event_filter;
        }
        
        $where_clause = implode(' AND ', $where_conditions);
        
        $events = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_name WHERE $where_clause ORDER BY event_time DESC",
            ...$where_params
        ), ARRAY_A);
        
        // Set headers for CSV download
        $filename = 'smkt-meta-events-' . $date_from . '-to-' . $date_to;
        if (!empty($event_filter)) {
            $filename .= '-' . strtolower($event_filter);
        }
        $filename .= '.csv';
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=' . $filename);
        header('Pragma: no-cache');
        header('Expires: 0');
        
        $output = fopen('php://output', 'w');
        
        // BOM for UTF-8
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        
        // Headers
        if (!empty($events)) {
            fputcsv($output, array_keys($events[0]));
            
            foreach ($events as $event) {
                fputcsv($output, $event);
            }
        }
        
        fclose($output);
        exit;
    }
    
    /**
     * Force process queue immediately
     */
    public function force_process_queue() {
        check_ajax_referer('smkt_meta_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Không có quyền'));
        }
        
        if (!class_exists('SMKT_Queue')) {
            wp_send_json_error(array('message' => 'Queue không khả dụng'));
        }
        
        $queue = SMKT_Queue::get_instance();
        
        // Get stats before processing
        $stats_before = $queue->get_stats();
        
        // Force process
        $queue->force_process();
        
        // Also retry failed events
        $queue->retry_failed_events();
        
        // Get stats after processing
        $stats_after = $queue->get_stats();
        
        wp_send_json_success(array(
            'message' => 'Đã xử lý queue!',
            'before' => $stats_before,
            'after' => $stats_after,
            'processed' => max(0, $stats_before['pending'] - $stats_after['pending']),
        ));
    }
    
    /**
     * Get queue statistics
     */
    public function get_queue_stats() {
        check_ajax_referer('smkt_meta_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Không có quyền'));
        }
        
        if (!class_exists('SMKT_Queue')) {
            wp_send_json_error(array('message' => 'Queue không khả dụng'));
        }
        
        $queue = SMKT_Queue::get_instance();
        $stats = $queue->get_stats();
        
        wp_send_json_success($stats);
    }
    
    /**
     * Log pixel event from frontend JavaScript
     */
    public function log_pixel_event() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'smkt_meta_pixel')) {
            wp_send_json_error(array('message' => 'Invalid nonce'));
        }
        
        global $wpdb;
        
        $event_name = isset($_POST['event_name']) ? sanitize_text_field($_POST['event_name']) : '';
        $event_id = isset($_POST['event_id']) ? sanitize_text_field($_POST['event_id']) : '';
        $custom_data = isset($_POST['custom_data']) ? $_POST['custom_data'] : array();
        $source_url = isset($_POST['source_url']) ? esc_url_raw($_POST['source_url']) : '';
        $pixel_sent = isset($_POST['pixel_sent']) ? absint($_POST['pixel_sent']) : 0;
        
        if (empty($event_name) || empty($event_id)) {
            wp_send_json_error(array('message' => 'Missing required fields'));
        }
        
        // Sanitize custom_data
        if (is_string($custom_data)) {
            $custom_data = json_decode(stripslashes($custom_data), true);
        }
        
        // Extract product_id and category_id
        $product_id = null;
        $category_id = null;
        
        if (!empty($custom_data['content_ids']) && is_array($custom_data['content_ids'])) {
            $first_id = $custom_data['content_ids'][0];
            // Check if it's a product ID (numeric)
            if (is_numeric($first_id)) {
                $product_id = absint($first_id);
            } else {
                // Try to find product by SKU
                $product_id = wc_get_product_id_by_sku($first_id);
            }
            
            if ($product_id > 0) {
                $terms = get_the_terms($product_id, 'product_cat');
                if ($terms && !is_wp_error($terms)) {
                    $category_id = $terms[0]->term_id;
                }
            }
        }
        
        // Get or create session_id
        $session_id = isset($_COOKIE['smkt_session_id']) ? sanitize_text_field($_COOKIE['smkt_session_id']) : '';
        if (empty($session_id)) {
            $session_id = md5(SMKT_Helper::get_client_ip() . SMKT_Helper::get_user_agent() . date('Y-m-d'));
        }
        
        $table_name = $wpdb->prefix . 'smkt_meta_events';
        
        // Check nếu event_id đã tồn tại (từ CAPI server-side)
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table_name WHERE event_id = %s",
            $event_id
        ));
        
        if ($existing) {
            // UPDATE - chỉ cập nhật pixel_sent và source_url nếu pixel đã gửi
            $update_data = array('source_url' => $source_url);
            $update_format = array('%s');
            
            // Chỉ cập nhật pixel_sent = 1 nếu thực sự đã gửi Pixel
            if ($pixel_sent) {
                $update_data['pixel_sent'] = 1;
                $update_format[] = '%d';
            }
            
            $result = $wpdb->update(
                $table_name,
                $update_data,
                array('event_id' => $event_id),
                $update_format,
                array('%s')
            );
            
            if ($result !== false) {
                wp_send_json_success(array('message' => 'Event updated', 'id' => $existing));
            } else {
                wp_send_json_error(array('message' => 'Failed to update event', 'error' => $wpdb->last_error));
            }
            return;
        }
        
        // INSERT mới
        $result = $wpdb->insert($table_name, array(
            'event_id' => $event_id,
            'event_name' => $event_name,
            'event_time' => current_time('mysql'),
            'pixel_sent' => $pixel_sent,
            'capi_sent' => 0, // Will be updated when CAPI sends
            'capi_response' => '',
            'user_data' => '',
            'custom_data' => wp_json_encode($custom_data),
            'source_url' => $source_url,
            'ip_address' => SMKT_Helper::get_client_ip(),
            'user_agent' => SMKT_Helper::get_user_agent(),
            'product_id' => $product_id,
            'category_id' => $category_id,
            'session_id' => $session_id,
        ));
        
        if ($result) {
            wp_send_json_success(array('message' => 'Event logged', 'id' => $wpdb->insert_id));
        } else {
            wp_send_json_error(array('message' => 'Failed to log event', 'error' => $wpdb->last_error));
        }
    }
    
    /**
     * Clear all logs (events, dedupe, queue)
     */
    public function clear_all_logs() {
        check_ajax_referer('smkt_meta_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Không có quyền'));
        }
        
        global $wpdb;
        
        $tables = array(
            $wpdb->prefix . 'smkt_meta_events',
            $wpdb->prefix . 'smkt_meta_dedupe',
            $wpdb->prefix . 'smkt_meta_queue'
        );
        
        $total_deleted = 0;
        
        foreach ($tables as $table) {
            $count = $wpdb->get_var("SELECT COUNT(*) FROM $table");
            $wpdb->query("TRUNCATE TABLE $table");
            $total_deleted += intval($count);
        }
        
        // Cũng xóa các order meta liên quan
        $wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '_smkt_%'");
        
        // Xóa order meta trong HPOS (nếu có)
        if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}wc_orders_meta'")) {
            $wpdb->query("DELETE FROM {$wpdb->prefix}wc_orders_meta WHERE meta_key LIKE '_smkt_%'");
        }
        
        wp_send_json_success(array(
            'message' => 'Đã xóa ' . number_format($total_deleted) . ' bản ghi',
            'deleted' => $total_deleted
        ));
    }
    
    /**
     * Check for plugin update notification
     */
    public function check_plugin_update() {
        check_ajax_referer('smkt_meta_admin', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => ''));
        }
        
        // Force refresh nếu có param
        $force = isset($_POST['force']) && $_POST['force'] == '1';
        
        // Cache trong 6 giờ để không gọi liên tục
        $cache_key = 'smkt_update_notice_v2';
        
        if ($force) {
            delete_transient($cache_key);
        }
        
        $cached = get_transient($cache_key);
        
        if ($cached !== false && !$force) {
            wp_send_json_success($cached);
            return;
        }
        
        // Fetch từ server - đổi sang JSON
        $response = wp_remote_get('https://plugin.sonmarketing.vn/smkt_meta_tracking/update.json', array(
            'timeout' => 10,
            'sslverify' => false,
        ));
        
        $result = array(
            'show' => false,
            'message' => '',
            'type' => 'info', // info, warning, critical
        );
        
        if (is_wp_error($response)) {
            $result['debug'] = 'WP Error: ' . $response->get_error_message();
            set_transient($cache_key, $result, 6 * HOUR_IN_SECONDS);
            wp_send_json_success($result);
            return;
        }
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        if (!$data || !isset($data['version'])) {
            $result['debug'] = 'Invalid JSON or no version. Body: ' . substr($body, 0, 200);
            set_transient($cache_key, $result, 6 * HOUR_IN_SECONDS);
            wp_send_json_success($result);
            return;
        }
        
        // So sánh version
        $current_version = defined('SMKT_META_VERSION') ? SMKT_META_VERSION : '1.0.0';
        $new_version = $data['version'];
        
        // Chỉ hiện thông báo nếu có version mới
        if (version_compare($new_version, $current_version, '>')) {
            $message = isset($data['message']) ? $data['message'] : '';
            $url = isset($data['url']) ? $data['url'] : '';
            $type = isset($data['type']) ? $data['type'] : 'info';
            $required = isset($data['required']) ? $data['required'] : false;
            
            // Build message HTML
            $html = '';
            if ($required) {
                $html .= '<strong style="color: #ff6b6b;">⚠️ Bắt buộc cập nhật!</strong> ';
                $type = 'critical';
            }
            
            $html .= sprintf(
                '🆕 Phiên bản <strong>%s</strong> đã có! (Hiện tại: %s)',
                esc_html($new_version),
                esc_html($current_version)
            );
            
            if (!empty($message)) {
                $html .= ' - ' . wp_kses_post($message);
            }
            
            if (!empty($url)) {
                $html .= sprintf(
                    ' <a href="%s" target="_blank" style="color: #fff; text-decoration: underline; font-weight: 600;">Cập nhật ngay →</a>',
                    esc_url($url)
                );
            }
            
            $result = array(
                'show' => true,
                'message' => $html,
                'type' => $type,
                'new_version' => $new_version,
                'current_version' => $current_version,
            );
        } else {
            $result['debug'] = sprintf('No update needed. Current: %s, Server: %s', $current_version, $new_version);
        }
        
        // Cache kết quả
        set_transient($cache_key, $result, 6 * HOUR_IN_SECONDS);
        
        wp_send_json_success($result);
    }
}
