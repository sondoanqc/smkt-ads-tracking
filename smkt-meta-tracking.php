<?php
/**
 * Plugin Name: SMKT Ads Tracking
 * Plugin URI: https://sonmarketing.vn/smkt-ads-tracking
 * Description: Tracking chuyển đổi chuyên sâu cho Meta Pixel, CAPI với cơ chế deduplicate. Tương lai hỗ trợ Google Ads, TikTok Ads.
 * Version: 1.0.0
 * Author: Sơn Marketing
 * Author URI: https://sonmarketing.vn
 * Text Domain: smkt-ads-tracking
 * Domain Path: /languages
 * Requires at least: 5.0
 * Requires PHP: 7.4
 * WC requires at least: 5.0
 * WC tested up to: 8.0
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

// Plugin constants
define('SMKT_META_VERSION', '1.0.0');
define('SMKT_META_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SMKT_META_PLUGIN_URL', plugin_dir_url(__FILE__));
define('SMKT_META_PLUGIN_BASENAME', plugin_basename(__FILE__));

// Add settings link to plugins page
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'smkt_ads_add_settings_link');
function smkt_ads_add_settings_link($links) {
    $settings_link = '<a href="' . admin_url('admin.php?page=smkt-meta-tracking') . '">Cài đặt</a>';
    array_unshift($links, $settings_link);
    return $links;
}

/**
 * Main Plugin Class
 */
class SMKT_Meta_Tracking {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        $this->includes();
        $this->init_hooks();
    }
    
    private function includes() {
        // Core classes
        require_once SMKT_META_PLUGIN_DIR . 'includes/class-smkt-helper.php';
        require_once SMKT_META_PLUGIN_DIR . 'includes/class-smkt-bot-detector.php';
        require_once SMKT_META_PLUGIN_DIR . 'includes/class-smkt-pixel.php';
        require_once SMKT_META_PLUGIN_DIR . 'includes/class-smkt-capi.php';
        require_once SMKT_META_PLUGIN_DIR . 'includes/class-smkt-queue.php';
        require_once SMKT_META_PLUGIN_DIR . 'includes/class-smkt-events.php';
        require_once SMKT_META_PLUGIN_DIR . 'includes/class-smkt-deduplicate.php';
        require_once SMKT_META_PLUGIN_DIR . 'includes/class-smkt-report.php';
        require_once SMKT_META_PLUGIN_DIR . 'includes/class-smkt-dashboard-widget.php';
        
        // Admin classes
        if (is_admin()) {
            require_once SMKT_META_PLUGIN_DIR . 'admin/class-smkt-admin.php';
            require_once SMKT_META_PLUGIN_DIR . 'admin/class-smkt-admin-ajax.php';
        }
    }
    
    private function init_hooks() {
        // Activation/Deactivation hooks
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
        
        // Init
        add_action('init', array($this, 'init'));
        add_action('plugins_loaded', array($this, 'load_textdomain'));
        
        // HPOS compatibility
        add_action('before_woocommerce_init', array($this, 'declare_hpos_compatibility'));
    }
    
    public function init() {
        // Ensure tables exist (fallback if activation hook didn't run)
        $this->maybe_create_tables();
        
        // Initialize components
        SMKT_Bot_Detector::get_instance();
        SMKT_Pixel::get_instance();
        SMKT_CAPI::get_instance();
        SMKT_Queue::get_instance();
        SMKT_Events::get_instance();
        SMKT_Deduplicate::get_instance();
        SMKT_Report::get_instance();
        
        if (is_admin()) {
            SMKT_Admin::get_instance();
            SMKT_Admin_Ajax::get_instance();
            SMKT_Dashboard_Widget::get_instance();
        }
    }
    
    /**
     * Check and create tables if they don't exist
     */
    private function maybe_create_tables() {
        global $wpdb;
        
        $table_events = $wpdb->prefix . 'smkt_meta_events';
        
        // Check if table exists
        $table_exists = $wpdb->get_var("SHOW TABLES LIKE '$table_events'");
        
        if (!$table_exists) {
            $this->create_tables();
            $this->set_default_options();
        }
        
        // Always check for upgrades
        $this->maybe_upgrade_database();
    }
    
    public function load_textdomain() {
        load_plugin_textdomain('smkt-meta-tracking', false, dirname(SMKT_META_PLUGIN_BASENAME) . '/languages');
    }
    
    public function activate() {
        // Create database tables
        $this->create_tables();
        
        // Upgrade database if needed
        $this->maybe_upgrade_database();
        
        // Set default options
        $this->set_default_options();
        
        // Set flag to redirect to settings page after activation
        set_transient('smkt_meta_activation_redirect', true, 60);
        
        // Flush rewrite rules
        flush_rewrite_rules();
    }
    
    public function deactivate() {
        // Clear scheduled cron jobs
        SMKT_Queue::unschedule_cron();
        flush_rewrite_rules();
    }
    
    /**
     * Upgrade database schema if needed
     */
    private function maybe_upgrade_database() {
        global $wpdb;
        
        $table_events = $wpdb->prefix . 'smkt_meta_events';
        $db_version = get_option('smkt_meta_db_version', '1.0');
        
        // Version 1.1: Add product_id, category_id, session_id columns
        if (version_compare($db_version, '1.1', '<')) {
            // Check if columns exist
            $columns = $wpdb->get_col("DESCRIBE $table_events", 0);
            
            if (!in_array('product_id', $columns)) {
                $wpdb->query("ALTER TABLE $table_events ADD COLUMN product_id bigint(20) DEFAULT NULL AFTER user_agent");
                $wpdb->query("ALTER TABLE $table_events ADD INDEX product_id (product_id)");
            }
            
            if (!in_array('category_id', $columns)) {
                $wpdb->query("ALTER TABLE $table_events ADD COLUMN category_id bigint(20) DEFAULT NULL AFTER product_id");
                $wpdb->query("ALTER TABLE $table_events ADD INDEX category_id (category_id)");
            }
            
            if (!in_array('session_id', $columns)) {
                $wpdb->query("ALTER TABLE $table_events ADD COLUMN session_id varchar(64) DEFAULT NULL AFTER category_id");
                $wpdb->query("ALTER TABLE $table_events ADD INDEX session_id (session_id)");
            }
            
            update_option('smkt_meta_db_version', '1.1');
        }
    }
        private function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        // Events log table
        $table_events = $wpdb->prefix . 'smkt_meta_events';
        $sql_events = "CREATE TABLE IF NOT EXISTS $table_events (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            event_id varchar(50) NOT NULL,
            event_name varchar(50) NOT NULL,
            event_time datetime NOT NULL,
            pixel_sent tinyint(1) DEFAULT 0,
            capi_sent tinyint(1) DEFAULT 0,
            capi_response text,
            user_data text,
            custom_data text,
            source_url varchar(500),
            ip_address varchar(45),
            user_agent text,
            product_id bigint(20) DEFAULT NULL,
            category_id bigint(20) DEFAULT NULL,
            session_id varchar(64) DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY event_id (event_id),
            KEY event_name (event_name),
            KEY event_time (event_time),
            KEY product_id (product_id),
            KEY category_id (category_id),
            KEY session_id (session_id)
        ) $charset_collate;";
        
        // Deduplicate table
        $table_dedupe = $wpdb->prefix . 'smkt_meta_dedupe';
        $sql_dedupe = "CREATE TABLE IF NOT EXISTS $table_dedupe (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            event_hash varchar(64) NOT NULL,
            event_name varchar(50) NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            expires_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY event_hash (event_hash),
            KEY expires_at (expires_at)
        ) $charset_collate;";
        
        // Queue table for async CAPI sending
        $table_queue = $wpdb->prefix . 'smkt_meta_queue';
        $sql_queue = "CREATE TABLE IF NOT EXISTS $table_queue (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            event_id varchar(50) NOT NULL,
            event_name varchar(50) NOT NULL,
            custom_data text,
            user_data text,
            source_url varchar(500),
            ip_address varchar(45),
            user_agent text,
            status varchar(20) DEFAULT 'pending',
            retry_count int(11) DEFAULT 0,
            last_error text,
            next_retry_at datetime,
            response text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            processed_at datetime,
            PRIMARY KEY (id),
            KEY event_id (event_id),
            KEY status (status),
            KEY next_retry_at (next_retry_at)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql_events);
        dbDelta($sql_dedupe);
        dbDelta($sql_queue);
    }
    
    private function set_default_options() {
        $defaults = array(
            'pixel_id' => '',
            'access_token' => '',
            'test_event_code' => '',
            'enable_pixel' => 1,
            'enable_capi' => 1,
            'enable_pageview' => 1,
            'enable_viewcontent' => 1,
            'enable_addtocart' => 1,
            'enable_initiatecheckout' => 1,
            'enable_purchase' => 1,
            'order_complete_as_initiate' => 0,
            'viewcontent_scroll_percent' => 50,
            'viewcontent_time_seconds' => 10,
            'dedupe_window' => 3600,
            'currency' => '', // Empty = follow WooCommerce setting
            'debug_mode' => 0,
            // Queue settings
            'enable_queue' => 1,
            'queue_batch_size' => 10,
            'max_retries' => 3,
            // Bot detection settings
            'exclude_bots' => 1,
            'check_bot_ip' => 0,
            'allow_no_cookies' => 1,
            'allow_no_accept_lang' => 1,
        );
        
        foreach ($defaults as $key => $value) {
            if (get_option('smkt_meta_' . $key) === false) {
                add_option('smkt_meta_' . $key, $value);
            }
        }
    }
    
    public function declare_hpos_compatibility() {
        if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        }
    }
}

// Initialize plugin
function smkt_meta_tracking() {
    return SMKT_Meta_Tracking::get_instance();
}

// Start the plugin
add_action('plugins_loaded', 'smkt_meta_tracking', 0);
