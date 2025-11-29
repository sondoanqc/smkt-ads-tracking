<?php
/**
 * Event deduplication
 */

if (!defined('ABSPATH')) {
    exit;
}

class SMKT_Deduplicate {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        // Clean up expired entries periodically
        add_action('wp_scheduled_delete', array($this, 'cleanup_expired'));
        
        // Run cleanup on init occasionally
        if (mt_rand(1, 100) === 1) {
            $this->cleanup_expired();
        }
    }
    
    /**
     * Check if event is duplicate
     * 
     * @param string $event_id The unique event ID
     * @param string $event_name The event name
     * @param string $source_type Source: 'pixel' or 'capi' (default: 'capi')
     * @return bool
     */
    public function is_duplicate($event_id, $event_name, $source_type = 'capi') {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'smkt_meta_dedupe';
        
        // Create hash from event_id + source_type để phân biệt Pixel vs CAPI
        $event_hash = hash('sha256', $event_id . $event_name . $source_type);
        
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table_name WHERE event_hash = %s AND expires_at > NOW()",
            $event_hash
        ));
        
        return (int)$exists > 0;
    }
    
    /**
     * Mark event as sent (add to dedupe table)
     * 
     * @param string $event_id The unique event ID
     * @param string $event_name The event name
     * @param string $source_type Source: 'pixel' or 'capi' (default: 'capi')
     * @return bool
     */
    public function mark_sent($event_id, $event_name, $source_type = 'capi') {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'smkt_meta_dedupe';
        $dedupe_window = (int)get_option('smkt_meta_dedupe_window', 3600);
        
        // Hash bao gồm source_type để phân biệt
        $event_hash = hash('sha256', $event_id . $event_name . $source_type);
        $expires_at = date('Y-m-d H:i:s', time() + $dedupe_window);
        
        // Use INSERT IGNORE to handle duplicates gracefully
        $result = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO $table_name (event_hash, event_name, expires_at) VALUES (%s, %s, %s)",
            $event_hash,
            $event_name,
            $expires_at
        ));
        
        return $result !== false;
    }
    
    /**
     * Generate a deduplication hash based on user and event data
     * This is used for deduplicating events based on content rather than event_id
     * 
     * @param string $event_name The event name
     * @param array $user_data User identification data
     * @param array $custom_data Event custom data
     * @return string
     */
    public function generate_content_hash($event_name, $user_data = array(), $custom_data = array()) {
        $data_to_hash = array(
            'event_name' => $event_name,
        );
        
        // Add user identifiers
        if (!empty($user_data['em'])) {
            $data_to_hash['em'] = $user_data['em'];
        }
        if (!empty($user_data['ph'])) {
            $data_to_hash['ph'] = $user_data['ph'];
        }
        if (!empty($user_data['fbp'])) {
            $data_to_hash['fbp'] = $user_data['fbp'];
        }
        if (!empty($user_data['client_ip_address'])) {
            $data_to_hash['ip'] = $user_data['client_ip_address'];
        }
        
        // Add content identifiers
        if (!empty($custom_data['content_ids'])) {
            $data_to_hash['content_ids'] = implode(',', (array)$custom_data['content_ids']);
        }
        if (!empty($custom_data['value'])) {
            $data_to_hash['value'] = $custom_data['value'];
        }
        if (!empty($custom_data['order_id'])) {
            $data_to_hash['order_id'] = $custom_data['order_id'];
        }
        
        return hash('sha256', wp_json_encode($data_to_hash));
    }
    
    /**
     * Check if content-based duplicate exists
     * 
     * @param string $content_hash The content hash
     * @return bool
     */
    public function is_content_duplicate($content_hash) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'smkt_meta_dedupe';
        
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table_name WHERE event_hash = %s AND expires_at > NOW()",
            $content_hash
        ));
        
        return (int)$exists > 0;
    }
    
    /**
     * Mark content hash as sent
     * 
     * @param string $content_hash The content hash
     * @param string $event_name The event name
     * @return bool
     */
    public function mark_content_sent($content_hash, $event_name) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'smkt_meta_dedupe';
        $dedupe_window = (int)get_option('smkt_meta_dedupe_window', 3600);
        
        $expires_at = date('Y-m-d H:i:s', time() + $dedupe_window);
        
        $result = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO $table_name (event_hash, event_name, expires_at) VALUES (%s, %s, %s)",
            $content_hash,
            $event_name,
            $expires_at
        ));
        
        return $result !== false;
    }
    
    /**
     * Clean up expired deduplication entries
     */
    public function cleanup_expired() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'smkt_meta_dedupe';
        
        $wpdb->query("DELETE FROM $table_name WHERE expires_at < NOW()");
        
        SMKT_Helper::log('Dedupe cleanup completed');
    }
    
    /**
     * Get deduplication statistics
     * 
     * @return array
     */
    public function get_stats() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'smkt_meta_dedupe';
        
        $total = $wpdb->get_var("SELECT COUNT(*) FROM $table_name");
        $active = $wpdb->get_var("SELECT COUNT(*) FROM $table_name WHERE expires_at > NOW()");
        $expired = $total - $active;
        
        $by_event = $wpdb->get_results(
            "SELECT event_name, COUNT(*) as count FROM $table_name WHERE expires_at > NOW() GROUP BY event_name",
            ARRAY_A
        );
        
        return array(
            'total' => (int)$total,
            'active' => (int)$active,
            'expired' => (int)$expired,
            'by_event' => $by_event,
        );
    }
}
