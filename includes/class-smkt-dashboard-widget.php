<?php
/**
 * Dashboard Widget
 */

if (!defined('ABSPATH')) {
    exit;
}

class SMKT_Dashboard_Widget {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('wp_dashboard_setup', array($this, 'add_dashboard_widget'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_widget_styles'));
    }
    
    /**
     * Add dashboard widget
     */
    public function add_dashboard_widget() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        wp_add_dashboard_widget(
            'smkt_meta_dashboard_widget',
            '📊 Meta Tracking - Báo cáo nhanh',
            array($this, 'render_widget')
        );
    }
    
    /**
     * Enqueue widget styles
     */
    public function enqueue_widget_styles($hook) {
        if ($hook !== 'index.php') {
            return;
        }
        
        wp_add_inline_style('dashboard', $this->get_widget_styles());
    }
    
    /**
     * Render widget content
     */
    public function render_widget() {
        global $wpdb;
        
        $table_events = $wpdb->prefix . 'smkt_meta_events';
        
        // Get today's stats
        $today = date('Y-m-d');
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $last_7_days = date('Y-m-d', strtotime('-7 days'));
        
        // Today's events
        $today_stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN event_name = 'PageView' THEN 1 ELSE 0 END) as pageview,
                SUM(CASE WHEN event_name = 'ViewContent' THEN 1 ELSE 0 END) as viewcontent,
                SUM(CASE WHEN event_name = 'AddToCart' THEN 1 ELSE 0 END) as addtocart,
                SUM(CASE WHEN event_name = 'InitiateCheckout' THEN 1 ELSE 0 END) as checkout,
                SUM(capi_sent) as capi_sent
             FROM $table_events 
             WHERE DATE(event_time) = %s",
            $today
        ));
        
        // Yesterday's total for comparison
        $yesterday_total = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table_events WHERE DATE(event_time) = %s",
            $yesterday
        ));
        
        // Last 7 days total
        $week_total = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table_events WHERE DATE(event_time) >= %s",
            $last_7_days
        ));
        
        // Calculate change percentage
        $change = 0;
        if ($yesterday_total > 0) {
            $change = round((($today_stats->total - $yesterday_total) / $yesterday_total) * 100, 1);
        }
        
        // Queue stats (if enabled)
        $queue_stats = null;
        if (class_exists('SMKT_Queue')) {
            $queue = SMKT_Queue::get_instance();
            $queue_stats = $queue->get_stats();
        }
        
        // Bot blocked stats
        $bot_stats = null;
        if (class_exists('SMKT_Bot_Detector')) {
            $bot = SMKT_Bot_Detector::get_instance();
            $bot_stats = $bot->get_blocked_stats();
        }
        
        // CAPI match rate
        $match_rate = 0;
        if ($today_stats->total > 0) {
            $match_rate = round(($today_stats->capi_sent / $today_stats->total) * 100, 1);
        }
        
        ?>
        <div class="smkt-widget">
            <!-- Today Stats -->
            <div class="smkt-widget-section">
                <h4>📅 Hôm nay</h4>
                <div class="smkt-widget-stats-grid">
                    <div class="smkt-widget-stat">
                        <span class="stat-value"><?php echo number_format($today_stats->total); ?></span>
                        <span class="stat-label">Tổng Events</span>
                        <?php if ($change != 0): ?>
                            <span class="stat-change <?php echo $change > 0 ? 'up' : 'down'; ?>">
                                <?php echo $change > 0 ? '↑' : '↓'; ?> <?php echo abs($change); ?>%
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="smkt-widget-stat">
                        <span class="stat-value"><?php echo number_format($today_stats->pageview); ?></span>
                        <span class="stat-label">PageView</span>
                    </div>
                    <div class="smkt-widget-stat">
                        <span class="stat-value"><?php echo number_format($today_stats->viewcontent); ?></span>
                        <span class="stat-label">ViewContent</span>
                    </div>
                    <div class="smkt-widget-stat">
                        <span class="stat-value"><?php echo number_format($today_stats->addtocart); ?></span>
                        <span class="stat-label">AddToCart</span>
                    </div>
                </div>
            </div>
            
            <!-- Conversion Funnel -->
            <div class="smkt-widget-section">
                <h4>🔄 Funnel</h4>
                <div class="smkt-widget-funnel">
                    <?php
                    $funnel_data = array(
                        'PageView' => $today_stats->pageview,
                        'ViewContent' => $today_stats->viewcontent,
                        'AddToCart' => $today_stats->addtocart,
                        'Checkout' => $today_stats->checkout,
                    );
                    
                    $max_value = max(array_values($funnel_data));
                    if ($max_value == 0) $max_value = 1;
                    
                    foreach ($funnel_data as $label => $value):
                        $width = ($value / $max_value) * 100;
                    ?>
                        <div class="funnel-item">
                            <span class="funnel-label"><?php echo $label; ?></span>
                            <div class="funnel-bar">
                                <div class="funnel-fill" style="width: <?php echo $width; ?>%"></div>
                            </div>
                            <span class="funnel-value"><?php echo number_format($value); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <!-- CAPI Status -->
            <div class="smkt-widget-section">
                <h4>📡 CAPI Status</h4>
                <div class="smkt-widget-inline-stats">
                    <div class="inline-stat">
                        <span class="label">Match Rate:</span>
                        <span class="value <?php echo $match_rate >= 80 ? 'good' : ($match_rate >= 50 ? 'warning' : 'bad'); ?>">
                            <?php echo $match_rate; ?>%
                        </span>
                    </div>
                    <?php if ($queue_stats): ?>
                        <div class="inline-stat">
                            <span class="label">Queue:</span>
                            <span class="value"><?php echo $queue_stats['pending']; ?> đang chờ</span>
                        </div>
                        <?php if ($queue_stats['failed'] > 0): ?>
                            <div class="inline-stat">
                                <span class="label">Thất bại:</span>
                                <span class="value bad"><?php echo $queue_stats['failed']; ?></span>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
            
            <?php if ($bot_stats && $bot_stats['total'] > 0): ?>
            <!-- Bot Blocked -->
            <div class="smkt-widget-section">
                <h4>🤖 Bot Blocked</h4>
                <div class="smkt-widget-inline-stats">
                    <div class="inline-stat">
                        <span class="label">Tổng chặn:</span>
                        <span class="value"><?php echo number_format($bot_stats['total']); ?></span>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Quick Links -->
            <div class="smkt-widget-section smkt-widget-links">
                <a href="<?php echo admin_url('admin.php?page=smkt-meta-tracking'); ?>" class="button button-small">
                    ⚙️ Cài đặt
                </a>
                <a href="<?php echo admin_url('admin.php?page=smkt-meta-report'); ?>" class="button button-small">
                    📊 Báo cáo chi tiết
                </a>
                <a href="<?php echo admin_url('admin.php?page=smkt-meta-test'); ?>" class="button button-small">
                    🧪 Test Event
                </a>
            </div>
            
            <!-- 7 Days Summary -->
            <div class="smkt-widget-footer">
                <span>7 ngày qua: <strong><?php echo number_format($week_total); ?></strong> events</span>
            </div>
        </div>
        <?php
    }
    
    /**
     * Get widget inline styles
     */
    private function get_widget_styles() {
        return '
            .smkt-widget {
                margin: -12px;
            }
            .smkt-widget-section {
                padding: 12px;
                border-bottom: 1px solid #f0f0f1;
            }
            .smkt-widget-section:last-child {
                border-bottom: none;
            }
            .smkt-widget-section h4 {
                margin: 0 0 10px 0;
                font-size: 13px;
                font-weight: 600;
            }
            .smkt-widget-stats-grid {
                display: grid;
                grid-template-columns: repeat(4, 1fr);
                gap: 10px;
            }
            .smkt-widget-stat {
                text-align: center;
                padding: 8px;
                background: #f9f9f9;
                border-radius: 4px;
            }
            .smkt-widget-stat .stat-value {
                display: block;
                font-size: 20px;
                font-weight: 600;
                color: #1d2327;
            }
            .smkt-widget-stat .stat-label {
                display: block;
                font-size: 11px;
                color: #757575;
            }
            .smkt-widget-stat .stat-change {
                display: block;
                font-size: 11px;
                margin-top: 3px;
            }
            .smkt-widget-stat .stat-change.up {
                color: #46b450;
            }
            .smkt-widget-stat .stat-change.down {
                color: #dc3232;
            }
            .smkt-widget-funnel {
                display: flex;
                flex-direction: column;
                gap: 6px;
            }
            .funnel-item {
                display: flex;
                align-items: center;
                gap: 8px;
            }
            .funnel-label {
                width: 80px;
                font-size: 11px;
                color: #757575;
            }
            .funnel-bar {
                flex: 1;
                height: 16px;
                background: #f0f0f1;
                border-radius: 3px;
                overflow: hidden;
            }
            .funnel-fill {
                height: 100%;
                background: linear-gradient(90deg, #2271b1, #0a4b78);
                border-radius: 3px;
                transition: width 0.3s ease;
            }
            .funnel-value {
                width: 50px;
                text-align: right;
                font-size: 12px;
                font-weight: 500;
            }
            .smkt-widget-inline-stats {
                display: flex;
                flex-wrap: wrap;
                gap: 15px;
            }
            .inline-stat {
                display: flex;
                gap: 5px;
                font-size: 12px;
            }
            .inline-stat .label {
                color: #757575;
            }
            .inline-stat .value {
                font-weight: 600;
            }
            .inline-stat .value.good {
                color: #46b450;
            }
            .inline-stat .value.warning {
                color: #ffb900;
            }
            .inline-stat .value.bad {
                color: #dc3232;
            }
            .smkt-widget-links {
                display: flex;
                gap: 8px;
            }
            .smkt-widget-links .button {
                font-size: 11px;
            }
            .smkt-widget-footer {
                padding: 10px 12px;
                background: #f9f9f9;
                font-size: 12px;
                color: #757575;
                text-align: center;
            }
            @media (max-width: 600px) {
                .smkt-widget-stats-grid {
                    grid-template-columns: repeat(2, 1fr);
                }
            }
        ';
    }
}
