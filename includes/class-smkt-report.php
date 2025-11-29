<?php
/**
 * Report and analytics
 */

if (!defined('ABSPATH')) {
    exit;
}

class SMKT_Report {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        // Schedule daily cleanup of old events
        if (!wp_next_scheduled('smkt_meta_cleanup_events')) {
            wp_schedule_event(time(), 'daily', 'smkt_meta_cleanup_events');
        }
        
        add_action('smkt_meta_cleanup_events', array($this, 'cleanup_old_events'));
    }
    
    /**
     * Get event statistics for a date range
     * 
     * @param string $date_from Start date (Y-m-d)
     * @param string $date_to End date (Y-m-d)
     * @return array
     */
    public function get_statistics($date_from, $date_to) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'smkt_meta_events';
        
        // Summary by event type
        $summary = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                event_name,
                COUNT(*) as total,
                SUM(pixel_sent) as pixel_sent,
                SUM(capi_sent) as capi_sent,
                SUM(CASE WHEN pixel_sent = 1 AND capi_sent = 1 THEN 1 ELSE 0 END) as matched
             FROM $table_name 
             WHERE DATE(event_time) BETWEEN %s AND %s
             GROUP BY event_name
             ORDER BY total DESC",
            $date_from, $date_to
        ), ARRAY_A);
        
        // Daily breakdown
        $daily = $wpdb->get_results($wpdb->prepare(
            "SELECT 
                DATE(event_time) as date,
                event_name,
                COUNT(*) as total
             FROM $table_name 
             WHERE DATE(event_time) BETWEEN %s AND %s
             GROUP BY DATE(event_time), event_name
             ORDER BY date DESC",
            $date_from, $date_to
        ), ARRAY_A);
        
        // Totals
        $totals = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total,
                SUM(pixel_sent) as pixel_sent,
                SUM(capi_sent) as capi_sent
             FROM $table_name 
             WHERE DATE(event_time) BETWEEN %s AND %s",
            $date_from, $date_to
        ), ARRAY_A);
        
        return array(
            'summary' => $summary,
            'daily' => $daily,
            'totals' => $totals,
        );
    }
    
    /**
     * Get recent events
     * 
     * @param int $limit Number of events to return
     * @param string $event_name Optional event name filter
     * @return array
     */
    public function get_recent_events($limit = 50, $event_name = '') {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'smkt_meta_events';
        
        $where = '';
        if (!empty($event_name)) {
            $where = $wpdb->prepare(" WHERE event_name = %s", $event_name);
        }
        
        $events = $wpdb->get_results(
            "SELECT * FROM $table_name $where ORDER BY event_time DESC LIMIT " . (int)$limit,
            ARRAY_A
        );
        
        return $events;
    }
    
    /**
     * Get event by ID
     * 
     * @param string $event_id The event ID
     * @return array|null
     */
    public function get_event($event_id) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'smkt_meta_events';
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_name WHERE event_id = %s",
            $event_id
        ), ARRAY_A);
    }
    
    /**
     * Get failed events
     * 
     * @param int $limit Number of events to return
     * @return array
     */
    public function get_failed_events($limit = 50) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'smkt_meta_events';
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_name WHERE capi_sent = 0 ORDER BY event_time DESC LIMIT %d",
            $limit
        ), ARRAY_A);
    }
    
    /**
     * Get hourly distribution
     * 
     * @param string $date Date (Y-m-d)
     * @return array
     */
    public function get_hourly_distribution($date) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'smkt_meta_events';
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT 
                HOUR(event_time) as hour,
                COUNT(*) as total
             FROM $table_name 
             WHERE DATE(event_time) = %s
             GROUP BY HOUR(event_time)
             ORDER BY hour",
            $date
        ), ARRAY_A);
    }
    
    /**
     * Clean up old events (based on settings)
     */
    public function cleanup_old_events() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'smkt_meta_events';
        $days_to_keep = absint(get_option('smkt_meta_log_retention_days', 30));
        
        // Đảm bảo ít nhất 7 ngày
        if ($days_to_keep < 7) {
            $days_to_keep = 7;
        }
        
        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM $table_name WHERE event_time < DATE_SUB(NOW(), INTERVAL %d DAY)",
            $days_to_keep
        ));
        
        // Cũng xóa dedupe và queue cũ
        $dedupe_table = $wpdb->prefix . 'smkt_meta_dedupe';
        $wpdb->query($wpdb->prepare(
            "DELETE FROM $dedupe_table WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)",
            $days_to_keep
        ));
        
        $queue_table = $wpdb->prefix . 'smkt_meta_queue';
        $wpdb->query($wpdb->prepare(
            "DELETE FROM $queue_table WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY) AND status IN ('sent', 'failed')",
            $days_to_keep
        ));
        
        SMKT_Helper::log('Cleaned up old data', array(
            'events_deleted' => $deleted,
            'retention_days' => $days_to_keep
        ));
    }
    
    /**
     * Export events to CSV
     * 
     * @param string $date_from Start date
     * @param string $date_to End date
     * @return string CSV content
     */
    public function export_to_csv($date_from, $date_to) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'smkt_meta_events';
        
        $events = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_name WHERE DATE(event_time) BETWEEN %s AND %s ORDER BY event_time DESC",
            $date_from, $date_to
        ), ARRAY_A);
        
        if (empty($events)) {
            return '';
        }
        
        $output = fopen('php://temp', 'w');
        
        // BOM for UTF-8
        fwrite($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        
        // Headers
        fputcsv($output, array_keys($events[0]));
        
        // Data
        foreach ($events as $event) {
            fputcsv($output, $event);
        }
        
        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);
        
        return $csv;
    }
    
    /**
     * Get match rate statistics
     * 
     * @param string $date_from Start date
     * @param string $date_to End date
     * @return array
     */
    public function get_match_rate($date_from, $date_to) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'smkt_meta_events';
        
        $result = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN pixel_sent = 1 AND capi_sent = 1 THEN 1 ELSE 0 END) as both_sent,
                SUM(CASE WHEN pixel_sent = 1 AND capi_sent = 0 THEN 1 ELSE 0 END) as pixel_only,
                SUM(CASE WHEN pixel_sent = 0 AND capi_sent = 1 THEN 1 ELSE 0 END) as capi_only,
                SUM(CASE WHEN pixel_sent = 0 AND capi_sent = 0 THEN 1 ELSE 0 END) as neither
             FROM $table_name 
             WHERE DATE(event_time) BETWEEN %s AND %s",
            $date_from, $date_to
        ), ARRAY_A);
        
        if ($result && $result['total'] > 0) {
            $result['match_rate'] = round(($result['both_sent'] / $result['total']) * 100, 2);
        } else {
            $result['match_rate'] = 0;
        }
        
        return $result;
    }
}
