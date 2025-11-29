<?php
/**
 * Event Queue System with WP Cron
 * Non-blocking CAPI event sending
 */

if (!defined('ABSPATH')) {
    exit;
}

class SMKT_Queue {
    
    private static $instance = null;
    private $table_name;
    private $max_retries = 3;
    private $batch_size = 10;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'smkt_meta_queue';
        
        // Schedule cron events
        add_action('init', array($this, 'schedule_cron'));
        
        // Cron hooks
        add_action('smkt_meta_process_queue', array($this, 'process_queue'));
        add_action('smkt_meta_retry_failed', array($this, 'retry_failed_events'));
        
        // Custom cron schedule
        add_filter('cron_schedules', array($this, 'add_cron_schedules'));
        
        // Auto-process queue on shutdown (non-blocking)
        // Đảm bảo queue được xử lý ngay cả khi WP Cron không chạy
        add_action('shutdown', array($this, 'maybe_process_queue_on_shutdown'));
    }
    
    /**
     * Add custom cron schedules
     */
    public function add_cron_schedules($schedules) {
        $schedules['smkt_every_minute'] = array(
            'interval' => 60,
            'display' => __('Mỗi phút', 'smkt-meta-tracking'),
        );
        
        $schedules['smkt_every_5_minutes'] = array(
            'interval' => 300,
            'display' => __('Mỗi 5 phút', 'smkt-meta-tracking'),
        );
        
        return $schedules;
    }
    
    /**
     * Schedule cron jobs
     */
    public function schedule_cron() {
        // Process queue every minute
        if (!wp_next_scheduled('smkt_meta_process_queue')) {
            wp_schedule_event(time(), 'smkt_every_minute', 'smkt_meta_process_queue');
        }
        
        // Retry failed events every 5 minutes
        if (!wp_next_scheduled('smkt_meta_retry_failed')) {
            wp_schedule_event(time(), 'smkt_every_5_minutes', 'smkt_meta_retry_failed');
        }
    }
    
    /**
     * Unschedule cron jobs (for deactivation)
     */
    public static function unschedule_cron() {
        wp_clear_scheduled_hook('smkt_meta_process_queue');
        wp_clear_scheduled_hook('smkt_meta_retry_failed');
    }
    
    /**
     * Add event to queue
     */
    public function add_to_queue($event_name, $custom_data, $event_id, $source_url = '', $user_data = array()) {
        global $wpdb;
        
        // If queue is disabled, send immediately
        if (!get_option('smkt_meta_enable_queue', 1)) {
            $capi = SMKT_CAPI::get_instance();
            return $capi->send_event($event_name, $custom_data, $event_id, false, $source_url);
        }
        
        // Chuẩn bị user data
        $final_user_data = $user_data ? $user_data : SMKT_Helper::get_user_data();
        $final_source_url = $source_url ? $source_url : SMKT_Helper::get_current_url();
        $ip_address = SMKT_Helper::get_client_ip();
        $user_agent = SMKT_Helper::get_user_agent();
        
        // GỬI TRỰC TIẾP thay vì queue (vì WP Cron không đáng tin cậy)
        // Vẫn insert vào queue để tracking
        $wpdb->insert($this->table_name, array(
            'event_id' => $event_id,
            'event_name' => $event_name,
            'custom_data' => wp_json_encode($custom_data),
            'user_data' => wp_json_encode($final_user_data),
            'source_url' => $final_source_url,
            'ip_address' => $ip_address,
            'user_agent' => $user_agent,
            'status' => 'processing',
            'retry_count' => 0,
            'created_at' => current_time('mysql'),
        ));
        
        $queue_id = $wpdb->insert_id;
        
        // Gửi ngay lập tức
        $capi = SMKT_CAPI::get_instance();
        $result = $capi->send_event_direct(
            $event_name,
            $custom_data,
            $event_id,
            $final_source_url,
            $final_user_data,
            $ip_address,
            $user_agent
        );
        
        // Update queue status
        if ($result['success']) {
            $wpdb->update(
                $this->table_name,
                array(
                    'status' => 'completed',
                    'processed_at' => current_time('mysql'),
                    'response' => wp_json_encode($result),
                ),
                array('id' => $queue_id)
            );
            
            // Cập nhật capi_sent trong bảng events
            $events_table = $wpdb->prefix . 'smkt_meta_events';
            $wpdb->update(
                $events_table,
                array('capi_sent' => 1, 'capi_response' => wp_json_encode($result)),
                array('event_id' => $event_id),
                array('%d', '%s'),
                array('%s')
            );
            
            return array(
                'success' => true,
                'message' => 'Event sent',
                'queued' => false,
            );
        } else {
            $wpdb->update(
                $this->table_name,
                array(
                    'status' => 'retry',
                    'last_error' => isset($result['message']) ? $result['message'] : 'Unknown error',
                    'next_retry_at' => $this->calculate_next_retry(1),
                ),
                array('id' => $queue_id)
            );
            
            return array(
                'success' => false,
                'message' => $result['message'],
            );
        }
    }
    
    /**
     * Process queued events
     */
    public function process_queue() {
        global $wpdb;
        
        // Get pending events
        $events = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$this->table_name} 
             WHERE status = 'pending' 
             ORDER BY created_at ASC 
             LIMIT %d",
            $this->batch_size
        ));
        
        if (empty($events)) {
            return;
        }
        
        SMKT_Helper::log('Processing queue', array('count' => count($events)));
        
        $capi = SMKT_CAPI::get_instance();
        
        foreach ($events as $event) {
            // Mark as processing
            $wpdb->update(
                $this->table_name,
                array('status' => 'processing'),
                array('id' => $event->id)
            );
            
            $custom_data = json_decode($event->custom_data, true);
            $user_data = json_decode($event->user_data, true);
            
            // Send event
            $result = $capi->send_event_direct(
                $event->event_name,
                $custom_data,
                $event->event_id,
                $event->source_url,
                $user_data,
                $event->ip_address,
                $event->user_agent
            );
            
            if ($result['success']) {
                // Mark as completed
                $wpdb->update(
                    $this->table_name,
                    array(
                        'status' => 'completed',
                        'processed_at' => current_time('mysql'),
                        'response' => wp_json_encode($result),
                    ),
                    array('id' => $event->id)
                );
                
                // Cập nhật capi_sent trong bảng events
                $events_table = $wpdb->prefix . 'smkt_meta_events';
                $wpdb->update(
                    $events_table,
                    array('capi_sent' => 1, 'capi_response' => wp_json_encode($result)),
                    array('event_id' => $event->event_id),
                    array('%d', '%s'),
                    array('%s')
                );
            } else {
                // Mark as failed for retry
                $retry_count = $event->retry_count + 1;
                $status = $retry_count >= $this->max_retries ? 'failed' : 'retry';
                
                $wpdb->update(
                    $this->table_name,
                    array(
                        'status' => $status,
                        'retry_count' => $retry_count,
                        'last_error' => isset($result['message']) ? $result['message'] : 'Unknown error',
                        'next_retry_at' => $this->calculate_next_retry($retry_count),
                    ),
                    array('id' => $event->id)
                );
            }
        }
    }
    
    /**
     * Retry failed events
     */
    public function retry_failed_events() {
        global $wpdb;
        
        // Get events ready for retry
        $events = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$this->table_name} 
             WHERE status = 'retry' 
             AND next_retry_at <= %s
             ORDER BY created_at ASC 
             LIMIT %d",
            current_time('mysql'),
            $this->batch_size
        ));
        
        if (empty($events)) {
            return;
        }
        
        SMKT_Helper::log('Retrying failed events', array('count' => count($events)));
        
        // Reset to pending for processing
        foreach ($events as $event) {
            $wpdb->update(
                $this->table_name,
                array('status' => 'pending'),
                array('id' => $event->id)
            );
        }
        
        // Process immediately
        $this->process_queue();
    }
    
    /**
     * Calculate next retry time with exponential backoff
     */
    private function calculate_next_retry($retry_count) {
        // Exponential backoff: 1 min, 5 min, 15 min
        $delays = array(60, 300, 900);
        $delay = isset($delays[$retry_count - 1]) ? $delays[$retry_count - 1] : 900;
        
        return date('Y-m-d H:i:s', time() + $delay);
    }
    
    /**
     * Get queue statistics
     */
    public function get_stats() {
        global $wpdb;
        
        $stats = $wpdb->get_results(
            "SELECT status, COUNT(*) as count 
             FROM {$this->table_name} 
             GROUP BY status",
            OBJECT_K
        );
        
        return array(
            'pending' => isset($stats['pending']) ? $stats['pending']->count : 0,
            'processing' => isset($stats['processing']) ? $stats['processing']->count : 0,
            'completed' => isset($stats['completed']) ? $stats['completed']->count : 0,
            'retry' => isset($stats['retry']) ? $stats['retry']->count : 0,
            'failed' => isset($stats['failed']) ? $stats['failed']->count : 0,
        );
    }
    
    /**
     * Get failed events for manual review
     */
    public function get_failed_events($limit = 50) {
        global $wpdb;
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$this->table_name} 
             WHERE status = 'failed' 
             ORDER BY created_at DESC 
             LIMIT %d",
            $limit
        ), ARRAY_A);
    }
    
    /**
     * Retry a specific failed event
     */
    public function retry_event($event_id) {
        global $wpdb;
        
        return $wpdb->update(
            $this->table_name,
            array(
                'status' => 'pending',
                'retry_count' => 0,
            ),
            array('id' => $event_id)
        );
    }
    
    /**
     * Clean up old completed/failed events
     */
    public function cleanup_old_events($days = 7) {
        global $wpdb;
        
        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM {$this->table_name} 
             WHERE (status = 'completed' OR status = 'failed') 
             AND created_at < DATE_SUB(NOW(), INTERVAL %d DAY)",
            $days
        ));
        
        SMKT_Helper::log('Queue cleanup', array('deleted' => $deleted));
        
        return $deleted;
    }
    
    /**
     * Force process queue immediately (for testing)
     */
    public function force_process() {
        $this->process_queue();
    }
    
    /**
     * Process queue on shutdown - đảm bảo events được gửi ngay
     * Chỉ xử lý nếu có pending events và không phải admin page
     */
    public function maybe_process_queue_on_shutdown() {
        // Không xử lý trong admin hoặc AJAX để không làm chậm
        if (is_admin() && !wp_doing_ajax()) {
            return;
        }
        
        // Không xử lý nếu đang trong cron
        if (defined('DOING_CRON') && DOING_CRON) {
            return;
        }
        
        // Kiểm tra xem có pending events không
        global $wpdb;
        $pending_count = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$this->table_name} WHERE status = 'pending'"
        );
        
        if ($pending_count > 0) {
            // Gửi async request để process queue (non-blocking)
            $this->trigger_async_process();
        }
    }
    
    /**
     * Trigger async processing via loopback request
     */
    private function trigger_async_process() {
        $url = admin_url('admin-ajax.php');
        
        // Non-blocking request
        wp_remote_post($url, array(
            'timeout' => 0.01,
            'blocking' => false,
            'sslverify' => false,
            'body' => array(
                'action' => 'smkt_process_queue_async',
                'nonce' => wp_create_nonce('smkt_queue_process'),
            ),
        ));
    }
}
