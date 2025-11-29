<?php
/**
 * Bot Detection and Exclusion
 */

if (!defined('ABSPATH')) {
    exit;
}

class SMKT_Bot_Detector {
    
    private static $instance = null;
    
    // Known bot user agent patterns
    private $bot_patterns = array(
        // Search engine bots
        'googlebot',
        'bingbot',
        'slurp',
        'duckduckbot',
        'baiduspider',
        'yandexbot',
        'sogou',
        'exabot',
        'facebot',
        'facebookexternalhit',
        
        // SEO/Analytics tools
        'semrushbot',
        'ahrefsbot',
        'mj12bot',
        'dotbot',
        'rogerbot',
        'screaming frog',
        'seokicks',
        'sistrix',
        
        // Monitoring/Uptime bots
        'uptimerobot',
        'pingdom',
        'site24x7',
        'statuscake',
        'newrelicpinger',
        'gtmetrix',
        
        // Social media bots
        'twitterbot',
        'linkedinbot',
        'pinterestbot',
        'whatsapp',
        'telegrambot',
        'slackbot',
        'discordbot',
        
        // Common crawlers
        'crawler',
        'spider',
        'bot',
        'scraper',
        'headless',
        'phantom',
        'selenium',
        'puppeteer',
        'playwright',
        
        // Feed readers
        'feedly',
        'feedfetcher',
        
        // Other
        'curl',
        'wget',
        'python-requests',
        'python-urllib',
        'java/',
        'libwww',
        'httpunit',
        'nutch',
        'biglotron',
        'teoma',
        'convera',
        'gigablast',
        'ia_archiver',
        'webmon',
        'httrack',
        'grub.org',
        'netresearchserver',
        'speedy',
        'fluffy',
        'findlink',
        'panscient',
        'ips-agent',
        'yanga',
        'cyberpatrol',
        'postrank',
        'turnitinbot',
    );
    
    // Known bot IPs (data centers, cloud providers often used by bots)
    private $bot_ip_ranges = array(
        // Google
        '66.249.',
        '64.233.',
        '72.14.',
        '209.85.',
        '216.239.',
        
        // Bing
        '157.55.',
        '207.46.',
        '40.77.',
        '65.52.',
        '65.55.',
        
        // Common data centers
        '104.154.',  // Google Cloud
        '35.192.',   // Google Cloud
        '35.184.',   // Google Cloud
        '13.', // AWS
        '52.', // AWS  
        '54.', // AWS
        '18.', // AWS
    );
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        // Allow customization of bot patterns
        $this->bot_patterns = apply_filters('smkt_meta_bot_patterns', $this->bot_patterns);
        $this->bot_ip_ranges = apply_filters('smkt_meta_bot_ip_ranges', $this->bot_ip_ranges);
    }
    
    /**
     * Check if current request is from a bot
     */
    public function is_bot() {
        // Skip bot detection if disabled
        if (!get_option('smkt_meta_exclude_bots', 1)) {
            return false;
        }
        
        // Check user agent
        if ($this->is_bot_user_agent()) {
            return true;
        }
        
        // Check IP (optional, can be resource intensive)
        if (get_option('smkt_meta_check_bot_ip', 0) && $this->is_bot_ip()) {
            return true;
        }
        
        // Check for common bot indicators
        if ($this->has_bot_indicators()) {
            return true;
        }
        
        return false;
    }
    
    /**
     * Check user agent for bot patterns
     */
    public function is_bot_user_agent($user_agent = '') {
        if (empty($user_agent)) {
            $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
        }
        
        if (empty($user_agent)) {
            // Empty user agent is suspicious
            return true;
        }
        
        $user_agent_lower = strtolower($user_agent);
        
        foreach ($this->bot_patterns as $pattern) {
            if (strpos($user_agent_lower, strtolower($pattern)) !== false) {
                SMKT_Helper::log('Bot detected by user agent', array(
                    'pattern' => $pattern,
                    'user_agent' => $user_agent,
                ));
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Check IP for known bot ranges
     */
    public function is_bot_ip($ip = '') {
        if (empty($ip)) {
            $ip = SMKT_Helper::get_client_ip();
        }
        
        if (empty($ip)) {
            return false;
        }
        
        foreach ($this->bot_ip_ranges as $range) {
            if (strpos($ip, $range) === 0) {
                SMKT_Helper::log('Bot detected by IP', array(
                    'range' => $range,
                    'ip' => $ip,
                ));
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Check for common bot indicators
     */
    private function has_bot_indicators() {
        // No cookies (most bots don't send cookies)
        if (empty($_COOKIE) && !get_option('smkt_meta_allow_no_cookies', 1)) {
            return true;
        }
        
        // Check for headless browser indicators
        if (isset($_SERVER['HTTP_X_HEADLESS_CHROME'])) {
            return true;
        }
        
        // Check Accept-Language header (most bots don't send this)
        if (!isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) && !get_option('smkt_meta_allow_no_accept_lang', 1)) {
            return true;
        }
        
        return false;
    }
    
    /**
     * Get detected bot info for debugging
     */
    public function get_bot_info() {
        return array(
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '',
            'ip' => SMKT_Helper::get_client_ip(),
            'is_bot_ua' => $this->is_bot_user_agent(),
            'is_bot_ip' => $this->is_bot_ip(),
            'has_cookies' => !empty($_COOKIE),
            'has_accept_lang' => isset($_SERVER['HTTP_ACCEPT_LANGUAGE']),
        );
    }
    
    /**
     * Add custom bot pattern
     */
    public function add_bot_pattern($pattern) {
        if (!in_array($pattern, $this->bot_patterns)) {
            $this->bot_patterns[] = $pattern;
        }
    }
    
    /**
     * Add custom bot IP range
     */
    public function add_bot_ip_range($range) {
        if (!in_array($range, $this->bot_ip_ranges)) {
            $this->bot_ip_ranges[] = $range;
        }
    }
    
    /**
     * Get all bot patterns (for admin display)
     */
    public function get_bot_patterns() {
        return $this->bot_patterns;
    }
    
    /**
     * Get blocked bot statistics
     */
    public function get_blocked_stats() {
        $stats = get_option('smkt_meta_blocked_bots_stats', array(
            'total' => 0,
            'by_ua' => 0,
            'by_ip' => 0,
            'last_blocked' => '',
        ));
        
        return $stats;
    }
    
    /**
     * Increment blocked bot counter
     */
    public function increment_blocked_count($type = 'ua') {
        $stats = $this->get_blocked_stats();
        
        $stats['total']++;
        
        if ($type === 'ua') {
            $stats['by_ua']++;
        } elseif ($type === 'ip') {
            $stats['by_ip']++;
        }
        
        $stats['last_blocked'] = current_time('mysql');
        
        update_option('smkt_meta_blocked_bots_stats', $stats);
    }
}
