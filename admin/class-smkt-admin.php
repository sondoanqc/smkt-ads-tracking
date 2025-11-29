<?php
/**
 * Admin Settings Page
 */

if (!defined('ABSPATH')) {
    exit;
}

class SMKT_Admin {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_init', array($this, 'maybe_redirect_to_settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        
        // Meta box cho trang chi tiết đơn hàng WooCommerce
        add_action('add_meta_boxes', array($this, 'add_order_meta_box'));
    }
    
    /**
     * Redirect to settings page after plugin activation
     */
    public function maybe_redirect_to_settings() {
        // Check if we should redirect
        if (!get_transient('smkt_meta_activation_redirect')) {
            return;
        }
        
        // Delete the transient so we don't redirect again
        delete_transient('smkt_meta_activation_redirect');
        
        // Don't redirect if activating from network admin
        if (is_network_admin()) {
            return;
        }
        
        // Don't redirect if bulk activating plugins
        if (isset($_GET['activate-multi'])) {
            return;
        }
        
        // Redirect to settings page
        wp_safe_redirect(admin_url('admin.php?page=smkt-meta-tracking&activated=1'));
        exit;
    }
    
    public function add_admin_menu() {
        add_menu_page(
            __('Ads Tracking', 'smkt-ads-tracking'),
            __('Ads Tracking', 'smkt-ads-tracking'),
            'manage_options',
            'smkt-meta-tracking',
            array($this, 'render_settings_page'),
            'dashicons-chart-area',
            56
        );
        
        add_submenu_page(
            'smkt-meta-tracking',
            __('Cài đặt', 'smkt-meta-tracking'),
            __('Cài đặt', 'smkt-meta-tracking'),
            'manage_options',
            'smkt-meta-tracking',
            array($this, 'render_settings_page')
        );
        
        add_submenu_page(
            'smkt-meta-tracking',
            __('Báo cáo', 'smkt-meta-tracking'),
            __('Báo cáo', 'smkt-meta-tracking'),
            'manage_options',
            'smkt-meta-report',
            array($this, 'render_report_page')
        );
        
        add_submenu_page(
            'smkt-meta-tracking',
            __('Phễu chuyển đổi', 'smkt-meta-tracking'),
            __('Phễu chuyển đổi', 'smkt-meta-tracking'),
            'manage_options',
            'smkt-meta-funnel',
            array($this, 'render_funnel_page')
        );
        
        add_submenu_page(
            'smkt-meta-tracking',
            __('Test Event', 'smkt-meta-tracking'),
            __('Test Event', 'smkt-meta-tracking'),
            'manage_options',
            'smkt-meta-test',
            array($this, 'render_test_page')
        );
    }
    
    public function register_settings() {
        // API Settings
        register_setting('smkt_meta_settings', 'smkt_meta_pixel_id', array(
            'sanitize_callback' => 'sanitize_text_field',
        ));
        register_setting('smkt_meta_settings', 'smkt_meta_access_token', array(
            'sanitize_callback' => 'sanitize_text_field',
        ));
        register_setting('smkt_meta_settings', 'smkt_meta_test_event_code', array(
            'sanitize_callback' => 'sanitize_text_field',
        ));
        
        // Enable/Disable
        register_setting('smkt_meta_settings', 'smkt_meta_enable_pixel', array(
            'sanitize_callback' => 'absint',
        ));
        register_setting('smkt_meta_settings', 'smkt_meta_enable_capi', array(
            'sanitize_callback' => 'absint',
        ));
        
        // Events - sử dụng default = 0 cho checkbox
        register_setting('smkt_meta_settings', 'smkt_meta_enable_pageview', array(
            'sanitize_callback' => 'absint',
            'default' => 0,
        ));
        register_setting('smkt_meta_settings', 'smkt_meta_enable_viewcontent', array(
            'sanitize_callback' => 'absint',
            'default' => 0,
        ));
        register_setting('smkt_meta_settings', 'smkt_meta_enable_addtocart', array(
            'sanitize_callback' => 'absint',
            'default' => 0,
        ));
        register_setting('smkt_meta_settings', 'smkt_meta_enable_initiatecheckout', array(
            'sanitize_callback' => 'absint',
            'default' => 0,
        ));
        register_setting('smkt_meta_settings', 'smkt_meta_enable_purchase', array(
            'sanitize_callback' => 'absint',
            'default' => 0,
        ));
        register_setting('smkt_meta_settings', 'smkt_meta_order_complete_as_initiatecheckout', array(
            'sanitize_callback' => 'absint',
            'default' => 0,
        ));
        
        // ViewContent conditions
        register_setting('smkt_meta_settings', 'smkt_meta_viewcontent_scroll_percent', array(
            'sanitize_callback' => 'absint',
        ));
        register_setting('smkt_meta_settings', 'smkt_meta_viewcontent_time_seconds', array(
            'sanitize_callback' => 'absint',
        ));
        
        // Other settings
        register_setting('smkt_meta_settings', 'smkt_meta_dedupe_window', array(
            'sanitize_callback' => 'absint',
        ));
        register_setting('smkt_meta_settings', 'smkt_meta_currency', array(
            'sanitize_callback' => 'sanitize_text_field',
        ));
        register_setting('smkt_meta_settings', 'smkt_meta_debug_mode', array(
            'sanitize_callback' => 'absint',
        ));
        register_setting('smkt_meta_settings', 'smkt_meta_log_retention_days', array(
            'sanitize_callback' => function($value) {
                $value = absint($value);
                if ($value < 7) $value = 7;
                if ($value > 365) $value = 365;
                return $value;
            },
        ));
        
        // Queue settings
        register_setting('smkt_meta_settings', 'smkt_meta_enable_queue', array(
            'sanitize_callback' => 'absint',
        ));
        register_setting('smkt_meta_settings', 'smkt_meta_queue_batch_size', array(
            'sanitize_callback' => 'absint',
        ));
        register_setting('smkt_meta_settings', 'smkt_meta_max_retries', array(
            'sanitize_callback' => 'absint',
        ));
        
        // Bot detection settings
        register_setting('smkt_meta_settings', 'smkt_meta_exclude_bots', array(
            'sanitize_callback' => 'absint',
        ));
        register_setting('smkt_meta_settings', 'smkt_meta_check_bot_ip', array(
            'sanitize_callback' => 'absint',
        ));
    }
    
    public function enqueue_scripts($hook) {
        if (strpos($hook, 'smkt-meta') === false) {
            return;
        }
        
        wp_enqueue_style(
            'smkt-meta-admin',
            SMKT_META_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            SMKT_META_VERSION
        );
        
        // Load Select2 cho product search (trang Test Event và Funnel)
        if (strpos($hook, 'smkt-meta-test') !== false || strpos($hook, 'smkt-meta-funnel') !== false) {
            wp_enqueue_style(
                'select2',
                'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css',
                array(),
                '4.1.0'
            );
            wp_enqueue_script(
                'select2',
                'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js',
                array('jquery'),
                '4.1.0',
                true
            );
        }
        
        // Load Chart.js cho trang Report
        if (strpos($hook, 'smkt-meta-report') !== false) {
            wp_enqueue_script(
                'chartjs',
                'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js',
                array(),
                '4.4.1',
                true
            );
        }
        
        wp_enqueue_script(
            'smkt-meta-admin',
            SMKT_META_PLUGIN_URL . 'assets/js/admin.js',
            array('jquery'),
            SMKT_META_VERSION,
            true
        );
        
        // Load Facebook Pixel SDK trên trang Test Event để có thể test Pixel
        $pixel_id = get_option('smkt_meta_pixel_id');
        $load_pixel_sdk = '';
        if (!empty($pixel_id) && strpos($hook, 'smkt-meta-test') !== false) {
            $load_pixel_sdk = "
                !function(f,b,e,v,n,t,s)
                {if(f.fbq)return;n=f.fbq=function(){n.callMethod?
                n.callMethod.apply(n,arguments):n.queue.push(arguments)};
                if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
                n.queue=[];t=b.createElement(e);t.async=!0;
                t.src=v;s=b.getElementsByTagName(e)[0];
                s.parentNode.insertBefore(t,s)}(window,document,'script',
                'https://connect.facebook.net/en_US/fbevents.js');
                fbq('init', '{$pixel_id}');
            ";
        }
        
        wp_localize_script('smkt-meta-admin', 'smktMetaAdmin', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('smkt_meta_admin'),
            'pixelId' => $pixel_id,
            'loadPixelSdk' => $load_pixel_sdk,
            'pluginVersion' => SMKT_META_VERSION,
            'strings' => array(
                'testing' => __('Đang test...', 'smkt-meta-tracking'),
                'success' => __('Thành công!', 'smkt-meta-tracking'),
                'error' => __('Có lỗi xảy ra', 'smkt-meta-tracking'),
            ),
        ));
    }
    
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Save settings notice
        if (isset($_GET['settings-updated'])) {
            add_settings_error('smkt_meta_messages', 'smkt_meta_message', __('Cài đặt đã được lưu.', 'smkt-ads-tracking'), 'updated');
        }
        
        // Welcome notice after activation
        if (isset($_GET['activated']) && $_GET['activated'] == '1') {
            add_settings_error('smkt_meta_messages', 'smkt_welcome', 
                '🎉 <strong>Chào mừng bạn đến với SMKT Ads Tracking!</strong> Hãy nhập Pixel ID và Access Token để bắt đầu tracking.',
                'success'
            );
        }
        
        settings_errors('smkt_meta_messages');
        ?>
        <div class="wrap smkt-meta-wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <!-- Update Notice -->
            <div class="smkt-update-notice" id="smkt-update-notice" style="display:none;">
                <span class="dashicons dashicons-update"></span>
                <span class="smkt-update-message"></span>
                <button type="button" class="smkt-update-close" title="Đóng">
                    <span class="dashicons dashicons-no-alt"></span>
                </button>
            </div>
            
            <!-- SMKT Intro Banner -->
            <div class="smkt-intro-banner" id="smkt-intro-banner">
                <button type="button" class="smkt-intro-close" id="smkt-intro-close" title="Ẩn thông báo">
                    <span class="dashicons dashicons-no-alt"></span>
                </button>
                <div class="smkt-intro-content">
                    <div class="smkt-intro-logo">
                        <img src="<?php echo esc_url(SMKT_META_PLUGIN_URL . 'assets/img/logo-dark-for-light-background.png'); ?>" alt="SMKT Logo">
                    </div>
                    <div class="smkt-intro-text">
                        <h2>SMKT Ads Tracking - Đo lường chuyển đổi chuyên sâu</h2>
                        <p class="smkt-intro-author">Được xây dựng bởi <a href="https://sonmarketing.vn" target="_blank" style="color: #fff; text-decoration: underline;"><strong>Sơn Marketing</strong></a></p>
                        <p class="smkt-intro-desc">Xem các khóa học về Ads, Online Marketing tại website của chúng tôi</p>
                        <div class="smkt-intro-promo">
                            <span class="smkt-promo-badge">🎁 Ưu đãi</span>
                            <span>Nhập mã </span>
                            <code class="smkt-promo-code" id="smkt-promo-code">PLG25</code>
                            <button type="button" class="smkt-copy-btn" id="smkt-copy-code" title="Copy mã">
                                <span class="dashicons dashicons-clipboard"></span>
                            </button>
                            <span> để được giảm <strong>10%</strong> khi mua khóa học trong tháng này!</span>
                        </div>
                    </div>
                    <div class="smkt-intro-cta">
                        <?php 
                        $site_domain = parse_url(home_url(), PHP_URL_HOST);
                        $cta_url = add_query_arg(array(
                            'utm_source' => 'smkt_plugin',
                            'site' => $site_domain
                        ), 'https://sonmarketing.vn');
                        ?>
                        <a href="<?php echo esc_url($cta_url); ?>" target="_blank" class="smkt-cta-button">
                            <span class="dashicons dashicons-welcome-learn-more"></span>
                            Xem khóa học
                        </a>
                    </div>
                </div>
            </div>
            
            <form method="post" action="options.php">
                <?php settings_fields('smkt_meta_settings'); ?>
                
                <div class="smkt-meta-settings-container">
                    <!-- API Configuration -->
                    <div class="smkt-meta-card">
                        <h2><span class="dashicons dashicons-admin-network"></span> Cấu hình API</h2>
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="smkt_meta_pixel_id">Pixel ID</label>
                                </th>
                                <td>
                                    <input type="text" id="smkt_meta_pixel_id" name="smkt_meta_pixel_id" 
                                           value="<?php echo esc_attr(get_option('smkt_meta_pixel_id')); ?>" 
                                           class="regular-text" placeholder="Ví dụ: 123456789012345">
                                    <p class="description">ID của Meta Pixel (tìm trong Events Manager)</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="smkt_meta_access_token">Access Token</label>
                                </th>
                                <td>
                                    <input type="password" id="smkt_meta_access_token" name="smkt_meta_access_token" 
                                           value="<?php echo esc_attr(get_option('smkt_meta_access_token')); ?>" 
                                           class="large-text" placeholder="EAAxxxxxxxxx...">
                                    <p class="description">Token để gửi CAPI (tạo trong Events Manager > Settings)</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="smkt_meta_test_event_code">Test Event Code</label>
                                </th>
                                <td>
                                    <input type="text" id="smkt_meta_test_event_code" name="smkt_meta_test_event_code" 
                                           value="<?php echo esc_attr(get_option('smkt_meta_test_event_code')); ?>" 
                                           class="regular-text" placeholder="TEST12345">
                                    <p class="description">Mã test event (để trống nếu không cần test)</p>
                                </td>
                            </tr>
                        </table>
                    </div>
                    
                    <!-- Tracking Methods -->
                    <div class="smkt-meta-card">
                        <h2><span class="dashicons dashicons-admin-plugins"></span> Phương thức Tracking</h2>
                        <table class="form-table">
                            <tr>
                                <th scope="row">Kích hoạt</th>
                                <td>
                                    <label>
                                        <input type="hidden" name="smkt_meta_enable_pixel" value="0">
                                        <input type="checkbox" name="smkt_meta_enable_pixel" value="1" 
                                               <?php checked(get_option('smkt_meta_enable_pixel', 1)); ?>>
                                        Pixel (Client-side)
                                    </label>
                                    <br>
                                    <label>
                                        <input type="hidden" name="smkt_meta_enable_capi" value="0">
                                        <input type="checkbox" name="smkt_meta_enable_capi" value="1" 
                                               <?php checked(get_option('smkt_meta_enable_capi', 1)); ?>>
                                        Conversions API (Server-side)
                                    </label>
                                </td>
                            </tr>
                        </table>
                    </div>
                    
                    <!-- Events Configuration -->
                    <div class="smkt-meta-card">
                        <h2><span class="dashicons dashicons-chart-line"></span> Cấu hình Events</h2>
                        <table class="form-table">
                            <tr>
                                <th scope="row">Events</th>
                                <td>
                                    <label>
                                        <input type="hidden" name="smkt_meta_enable_pageview" value="0">
                                        <input type="checkbox" name="smkt_meta_enable_pageview" value="1" 
                                               <?php checked(get_option('smkt_meta_enable_pageview', 1)); ?>>
                                        PageView <span class="description">(mọi trang)</span>
                                    </label>
                                    <br>
                                    <label>
                                        <input type="hidden" name="smkt_meta_enable_viewcontent" value="0">
                                        <input type="checkbox" name="smkt_meta_enable_viewcontent" value="1" 
                                               <?php checked(get_option('smkt_meta_enable_viewcontent', 1)); ?>>
                                        ViewContent <span class="description">(trang sản phẩm)</span>
                                    </label>
                                    <br>
                                    <label>
                                        <input type="hidden" name="smkt_meta_enable_addtocart" value="0">
                                        <input type="checkbox" name="smkt_meta_enable_addtocart" value="1" 
                                               <?php checked(get_option('smkt_meta_enable_addtocart', 1)); ?>>
                                        AddToCart <span class="description">(thêm giỏ hàng / mua ngay)</span>
                                    </label>
                                    <br>
                                    <label>
                                        <input type="hidden" name="smkt_meta_enable_purchase" value="0">
                                        <input type="checkbox" name="smkt_meta_enable_purchase" value="1" 
                                               id="smkt_enable_purchase"
                                               <?php checked(get_option('smkt_meta_enable_purchase', 1)); ?>>
                                        Purchase <span class="description">(hoàn thành đơn hàng - mặc định)</span>
                                    </label>
                                    <br>
                                    <label>
                                        <input type="hidden" name="smkt_meta_enable_initiatecheckout" value="0">
                                        <input type="checkbox" name="smkt_meta_enable_initiatecheckout" value="1" 
                                               id="smkt_enable_initiatecheckout"
                                               <?php checked(get_option('smkt_meta_enable_initiatecheckout', 0)); ?>>
                                        InitiateCheckout <span class="description">(bước thanh toán - tùy chọn)</span>
                                    </label>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">Khi hoàn thành đơn</th>
                                <td>
                                    <label>
                                        <input type="hidden" name="smkt_meta_order_complete_as_initiatecheckout" value="0">
                                        <input type="checkbox" name="smkt_meta_order_complete_as_initiatecheckout" value="1"
                                               id="smkt_order_complete_as_initiatecheckout"
                                               <?php checked(get_option('smkt_meta_order_complete_as_initiatecheckout', 0)); ?>>
                                        <strong>Gửi InitiateCheckout thay vì Purchase</strong>
                                    </label>
                                    <p class="description" style="margin-top: 5px;">
                                        Khi bật: Hoàn thành đơn → <code>InitiateCheckout</code> (tự động tắt Purchase)<br>
                                        Khi tắt: Hoàn thành đơn → <code>Purchase</code> (mặc định, khuyến nghị)
                                    </p>
                                    <p class="description" style="color: #d63638; margin-top: 5px;">
                                        ⚠️ Purchase là event quan trọng nhất cho quảng cáo conversion. Chỉ dùng InitiateCheckout nếu đã gửi Purchase qua kênh khác: POS, Google Sheets, ConversionHub, v.v...
                                    </p>
                                </td>
                            </tr>
                        </table>
                    </div>
                    
                    <!-- ViewContent Conditions -->
                    <div class="smkt-meta-card">
                        <h2><span class="dashicons dashicons-visibility"></span> Điều kiện ViewContent</h2>
                        <p class="description">ViewContent chỉ được gửi khi người dùng đáp ứng cả 2 điều kiện</p>
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="smkt_meta_viewcontent_scroll_percent">Scroll tối thiểu</label>
                                </th>
                                <td>
                                    <input type="number" id="smkt_meta_viewcontent_scroll_percent" 
                                           name="smkt_meta_viewcontent_scroll_percent" 
                                           value="<?php echo esc_attr(get_option('smkt_meta_viewcontent_scroll_percent', 50)); ?>" 
                                           class="small-text" min="0" max="100"> %
                                    <p class="description">Phần trăm trang đã scroll</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="smkt_meta_viewcontent_time_seconds">Thời gian tối thiểu</label>
                                </th>
                                <td>
                                    <input type="number" id="smkt_meta_viewcontent_time_seconds" 
                                           name="smkt_meta_viewcontent_time_seconds" 
                                           value="<?php echo esc_attr(get_option('smkt_meta_viewcontent_time_seconds', 10)); ?>" 
                                           class="small-text" min="0" max="300"> giây
                                    <p class="description">Thời gian ở lại trang</p>
                                </td>
                            </tr>
                        </table>
                    </div>
                    
                    <!-- Advanced Settings -->
                    <div class="smkt-meta-card">
                        <h2><span class="dashicons dashicons-admin-generic"></span> Cài đặt nâng cao</h2>
                        <table class="form-table">
                            <tr>
                                <th scope="row">
                                    <label for="smkt_meta_dedupe_window">Cửa sổ Dedupe</label>
                                </th>
                                <td>
                                    <input type="number" id="smkt_meta_dedupe_window" 
                                           name="smkt_meta_dedupe_window" 
                                           value="<?php echo esc_attr(get_option('smkt_meta_dedupe_window', 3600)); ?>" 
                                           class="small-text" min="60" max="86400"> giây
                                    <p class="description">Thời gian lọc trùng event (mặc định: 3600 giây = 1 giờ)</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="smkt_meta_currency">Đơn vị tiền tệ</label>
                                </th>
                                <td>
                                    <?php 
                                    $current_currency = get_option('smkt_meta_currency', '');
                                    $wc_currency = function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'USD';
                                    $currencies = array(
                                        '' => '-- Theo WooCommerce (' . $wc_currency . ') --',
                                        // Đông Nam Á
                                        'VND' => 'VND - Việt Nam Đồng',
                                        'THB' => 'THB - Thai Baht',
                                        'SGD' => 'SGD - Singapore Dollar',
                                        'MYR' => 'MYR - Malaysian Ringgit',
                                        'IDR' => 'IDR - Indonesian Rupiah',
                                        'PHP' => 'PHP - Philippine Peso',
                                        'MMK' => 'MMK - Myanmar Kyat',
                                        'KHR' => 'KHR - Cambodian Riel',
                                        'LAK' => 'LAK - Lao Kip',
                                        'BND' => 'BND - Brunei Dollar',
                                        // Đông Á
                                        'CNY' => 'CNY - Chinese Yuan',
                                        'JPY' => 'JPY - Japanese Yen',
                                        'KRW' => 'KRW - South Korean Won',
                                        'TWD' => 'TWD - Taiwan Dollar',
                                        'HKD' => 'HKD - Hong Kong Dollar',
                                        // Châu Âu
                                        'EUR' => 'EUR - Euro',
                                        'GBP' => 'GBP - British Pound',
                                        'CHF' => 'CHF - Swiss Franc',
                                        'SEK' => 'SEK - Swedish Krona',
                                        'NOK' => 'NOK - Norwegian Krone',
                                        'DKK' => 'DKK - Danish Krone',
                                        'PLN' => 'PLN - Polish Zloty',
                                        'CZK' => 'CZK - Czech Koruna',
                                        'HUF' => 'HUF - Hungarian Forint',
                                        'RON' => 'RON - Romanian Leu',
                                        'RUB' => 'RUB - Russian Ruble',
                                        'UAH' => 'UAH - Ukrainian Hryvnia',
                                        'TRY' => 'TRY - Turkish Lira',
                                        // Châu Mỹ
                                        'USD' => 'USD - US Dollar',
                                        'CAD' => 'CAD - Canadian Dollar',
                                        'MXN' => 'MXN - Mexican Peso',
                                        'BRL' => 'BRL - Brazilian Real',
                                        'ARS' => 'ARS - Argentine Peso',
                                        'CLP' => 'CLP - Chilean Peso',
                                        'COP' => 'COP - Colombian Peso',
                                        'PEN' => 'PEN - Peruvian Sol',
                                        // Châu Úc
                                        'AUD' => 'AUD - Australian Dollar',
                                        'NZD' => 'NZD - New Zealand Dollar',
                                        // Trung Đông & Nam Á
                                        'AED' => 'AED - UAE Dirham',
                                        'SAR' => 'SAR - Saudi Riyal',
                                        'QAR' => 'QAR - Qatari Riyal',
                                        'KWD' => 'KWD - Kuwaiti Dinar',
                                        'BHD' => 'BHD - Bahraini Dinar',
                                        'OMR' => 'OMR - Omani Rial',
                                        'ILS' => 'ILS - Israeli Shekel',
                                        'INR' => 'INR - Indian Rupee',
                                        'PKR' => 'PKR - Pakistani Rupee',
                                        'BDT' => 'BDT - Bangladeshi Taka',
                                        'LKR' => 'LKR - Sri Lankan Rupee',
                                        'NPR' => 'NPR - Nepalese Rupee',
                                        // Châu Phi
                                        'ZAR' => 'ZAR - South African Rand',
                                        'EGP' => 'EGP - Egyptian Pound',
                                        'NGN' => 'NGN - Nigerian Naira',
                                        'KES' => 'KES - Kenyan Shilling',
                                        'MAD' => 'MAD - Moroccan Dirham',
                                    );
                                    ?>
                                    <select id="smkt_meta_currency" name="smkt_meta_currency">
                                        <?php foreach ($currencies as $code => $label): ?>
                                            <option value="<?php echo esc_attr($code); ?>" <?php selected($current_currency, $code); ?>>
                                                <?php echo esc_html($label); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <p class="description">Mặc định theo cài đặt WooCommerce. Chọn riêng nếu muốn ghi đè.</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">Debug Mode</th>
                                <td>
                                    <label>
                                        <input type="hidden" name="smkt_meta_debug_mode" value="0">
                                        <input type="checkbox" name="smkt_meta_debug_mode" value="1" 
                                               <?php checked(get_option('smkt_meta_debug_mode', 0)); ?>>
                                        Bật chế độ debug (ghi log)
                                    </label>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="smkt_meta_log_retention_days">Thời gian lưu log</label>
                                </th>
                                <td>
                                    <input type="number" id="smkt_meta_log_retention_days" 
                                           name="smkt_meta_log_retention_days" 
                                           value="<?php echo esc_attr(get_option('smkt_meta_log_retention_days', 30)); ?>" 
                                           class="small-text" min="7" max="365"> ngày
                                    <p class="description">Tự động xóa log cũ hơn số ngày này (mặc định: 30 ngày, tối thiểu 7, tối đa 365)</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">Quản lý dữ liệu</th>
                                <td>
                                    <?php
                                    // Tính dung lượng database
                                    global $wpdb;
                                    $tables = array(
                                        $wpdb->prefix . 'smkt_meta_events',
                                        $wpdb->prefix . 'smkt_meta_dedupe', 
                                        $wpdb->prefix . 'smkt_meta_queue'
                                    );
                                    $total_rows = 0;
                                    $total_size = 0;
                                    foreach ($tables as $table) {
                                        $row_count = $wpdb->get_var("SELECT COUNT(*) FROM $table");
                                        $total_rows += intval($row_count);
                                        $size = $wpdb->get_var($wpdb->prepare(
                                            "SELECT ROUND((DATA_LENGTH + INDEX_LENGTH) / 1024, 2) FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s",
                                            DB_NAME, $table
                                        ));
                                        $total_size += floatval($size);
                                    }
                                    ?>
                                    <p class="description" style="margin-bottom: 10px;">
                                        <strong>Dung lượng:</strong> <?php echo number_format($total_size, 2); ?> KB | 
                                        <strong>Số bản ghi:</strong> <?php echo number_format($total_rows); ?>
                                    </p>
                                    <button type="button" class="button button-secondary" id="smkt-clear-logs" style="color: #d63638;">
                                        <span class="dashicons dashicons-trash" style="margin-top: 4px;"></span>
                                        Xóa tất cả log
                                    </button>
                                    <span class="spinner" id="smkt-clear-spinner" style="float: none; margin-left: 5px;"></span>
                                    <span id="smkt-clear-result" style="margin-left: 10px; color: green;"></span>
                                    <p class="description" style="margin-top: 5px; color: #d63638;">⚠️ Hành động này không thể hoàn tác!</p>
                                </td>
                            </tr>
                        </table>
                    </div>
                    
                    <!-- Queue Settings -->
                    <div class="smkt-meta-card">
                        <h2><span class="dashicons dashicons-clock"></span> Cài đặt Queue (Non-blocking)</h2>
                        <p class="description">Queue giúp gửi CAPI không chặn trang web, tăng tốc độ tải</p>
                        <table class="form-table">
                            <tr>
                                <th scope="row">Bật Queue</th>
                                <td>
                                    <label>
                                        <input type="hidden" name="smkt_meta_enable_queue" value="0">
                                        <input type="checkbox" name="smkt_meta_enable_queue" value="1" 
                                               <?php checked(get_option('smkt_meta_enable_queue', 1)); ?>>
                                        Sử dụng WP Cron queue cho CAPI
                                    </label>
                                    <p class="description">Khi bật, events sẽ được lưu vào queue và gửi nền, không chặn page load</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="smkt_meta_queue_batch_size">Batch Size</label>
                                </th>
                                <td>
                                    <input type="number" id="smkt_meta_queue_batch_size" 
                                           name="smkt_meta_queue_batch_size" 
                                           value="<?php echo esc_attr(get_option('smkt_meta_queue_batch_size', 10)); ?>" 
                                           class="small-text" min="1" max="50">
                                    <p class="description">Số events xử lý mỗi lần chạy cron</p>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">
                                    <label for="smkt_meta_max_retries">Số lần retry</label>
                                </th>
                                <td>
                                    <input type="number" id="smkt_meta_max_retries" 
                                           name="smkt_meta_max_retries" 
                                           value="<?php echo esc_attr(get_option('smkt_meta_max_retries', 3)); ?>" 
                                           class="small-text" min="0" max="10">
                                    <p class="description">Số lần thử lại khi gửi thất bại (0 = không retry)</p>
                                </td>
                            </tr>
                            <?php
                            // Show queue status
                            if (class_exists('SMKT_Queue')) {
                                $queue = SMKT_Queue::get_instance();
                                $queue_stats = $queue->get_stats();
                            ?>
                            <tr>
                                <th scope="row">Queue Status</th>
                                <td>
                                    <div class="smkt-queue-status">
                                        <span class="status-item">📋 Chờ: <strong><?php echo $queue_stats['pending']; ?></strong></span>
                                        <span class="status-item">⏳ Đang xử lý: <strong><?php echo $queue_stats['processing']; ?></strong></span>
                                        <span class="status-item">✅ Hoàn thành: <strong><?php echo $queue_stats['completed']; ?></strong></span>
                                        <span class="status-item">🔄 Chờ retry: <strong><?php echo $queue_stats['retry']; ?></strong></span>
                                        <span class="status-item">❌ Thất bại: <strong><?php echo $queue_stats['failed']; ?></strong></span>
                                    </div>
                                    <button type="button" class="button button-small" id="btn-force-process-queue" style="margin-top: 10px;">
                                        ⚡ Xử lý queue ngay
                                    </button>
                                </td>
                            </tr>
                            <?php } ?>
                        </table>
                    </div>
                    
                    <!-- Bot Detection Settings -->
                    <div class="smkt-meta-card">
                        <h2><span class="dashicons dashicons-shield"></span> Lọc Bot/Crawler</h2>
                        <p class="description">Loại trừ bot và crawler để không gửi events rác</p>
                        <table class="form-table">
                            <tr>
                                <th scope="row">Lọc Bot</th>
                                <td>
                                    <label>
                                        <input type="hidden" name="smkt_meta_exclude_bots" value="0">
                                        <input type="checkbox" name="smkt_meta_exclude_bots" value="1" 
                                               <?php checked(get_option('smkt_meta_exclude_bots', 1)); ?>>
                                        Tự động phát hiện và loại trừ bot
                                    </label>
                                </td>
                            </tr>
                            <tr>
                                <th scope="row">Kiểm tra IP</th>
                                <td>
                                    <label>
                                        <input type="hidden" name="smkt_meta_check_bot_ip" value="0">
                                        <input type="checkbox" name="smkt_meta_check_bot_ip" value="1" 
                                               <?php checked(get_option('smkt_meta_check_bot_ip', 0)); ?>>
                                        Kiểm tra IP từ data center/cloud (có thể chặn nhầm)
                                    </label>
                                </td>
                            </tr>
                            <?php
                            // Show bot blocked stats
                            if (class_exists('SMKT_Bot_Detector')) {
                                $bot = SMKT_Bot_Detector::get_instance();
                                $bot_stats = $bot->get_blocked_stats();
                            ?>
                            <tr>
                                <th scope="row">Thống kê chặn</th>
                                <td>
                                    <div class="smkt-bot-stats">
                                        <span>🤖 Tổng đã chặn: <strong><?php echo number_format($bot_stats['total']); ?></strong></span>
                                        <?php if ($bot_stats['last_blocked']): ?>
                                            <br><span class="description">Lần cuối: <?php echo $bot_stats['last_blocked']; ?></span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php } ?>
                        </table>
                    </div>
                </div>
                
                <?php submit_button(__('Lưu cài đặt', 'smkt-meta-tracking')); ?>
            </form>
        </div>
        <?php
    }
    
    public function render_report_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'smkt_meta_events';
        
        // Date range filter
        $date_from = isset($_GET['date_from']) ? sanitize_text_field($_GET['date_from']) : date('Y-m-d', strtotime('-7 days'));
        $date_to = isset($_GET['date_to']) ? sanitize_text_field($_GET['date_to']) : date('Y-m-d');
        $event_filter = isset($_GET['event_filter']) ? sanitize_text_field($_GET['event_filter']) : '';
        
        // Build WHERE clause
        $where_conditions = array("DATE(event_time) BETWEEN %s AND %s");
        $where_params = array($date_from, $date_to);
        
        if (!empty($event_filter)) {
            $where_conditions[] = "event_name = %s";
            $where_params[] = $event_filter;
        }
        
        $where_clause = implode(' AND ', $where_conditions);
        
        // Get statistics
        $stats_query = "SELECT event_name, 
                COUNT(*) as total,
                SUM(pixel_sent) as pixel_sent,
                SUM(capi_sent) as capi_sent
         FROM $table_name 
         WHERE $where_clause
         GROUP BY event_name";
        $stats = $wpdb->get_results($wpdb->prepare($stats_query, ...$where_params));
        
        // Get daily chart data
        $chart_query = "SELECT DATE(event_time) as date, 
                event_name,
                COUNT(*) as total
         FROM $table_name 
         WHERE $where_clause
         GROUP BY DATE(event_time), event_name
         ORDER BY DATE(event_time) ASC";
        $chart_data = $wpdb->get_results($wpdb->prepare($chart_query, ...$where_params));
        
        // Process chart data for JS
        $chart_dates = array();
        $chart_series = array();
        foreach ($chart_data as $row) {
            if (!in_array($row->date, $chart_dates)) {
                $chart_dates[] = $row->date;
            }
            if (!isset($chart_series[$row->event_name])) {
                $chart_series[$row->event_name] = array();
            }
            $chart_series[$row->event_name][$row->date] = (int)$row->total;
        }
        
        // Fill missing dates with 0
        foreach ($chart_series as $event_name => &$data) {
            foreach ($chart_dates as $date) {
                if (!isset($data[$date])) {
                    $data[$date] = 0;
                }
            }
            ksort($data);
            $data = array_values($data);
        }
        
        // Get recent events
        $events_query = "SELECT * FROM $table_name 
             WHERE $where_clause
             ORDER BY event_time DESC 
             LIMIT 50";
        $recent_events = $wpdb->get_results($wpdb->prepare($events_query, ...$where_params));
        
        // Current filter URL for sharing
        $current_filter_url = add_query_arg(array(
            'page' => 'smkt-meta-report',
            'date_from' => $date_from,
            'date_to' => $date_to,
            'event_filter' => $event_filter,
        ), admin_url('admin.php'));
        
        ?>
        <div class="wrap smkt-meta-wrap">
            <h1><span class="dashicons dashicons-chart-bar"></span> Báo cáo Events</h1>
            
            <!-- Date Filter -->
            <div class="smkt-meta-card">
                <h2>Bộ lọc 
                    <button type="button" class="button button-small" id="smkt-copy-filter-url" title="Copy link báo cáo với filter hiện tại" style="margin-left: 10px;">
                        <span class="dashicons dashicons-admin-links" style="margin-top: 3px;"></span> Copy link
                    </button>
                </h2>
                <input type="hidden" id="smkt-filter-url" value="<?php echo esc_url($current_filter_url); ?>">
                
                <!-- Quick Date Buttons -->
                <div class="smkt-date-shortcuts" style="margin-bottom: 15px;">
                    <strong>Chọn nhanh: </strong>
                    <button type="button" class="button smkt-date-btn" data-range="today">Hôm nay</button>
                    <button type="button" class="button smkt-date-btn" data-range="yesterday">Hôm qua</button>
                    <button type="button" class="button smkt-date-btn" data-range="7days">7 ngày</button>
                    <button type="button" class="button smkt-date-btn" data-range="30days">30 ngày</button>
                    <button type="button" class="button smkt-date-btn" data-range="this_month">Tháng này</button>
                    <button type="button" class="button smkt-date-btn" data-range="last_month">Tháng trước</button>
                </div>
                
                <form method="get" id="smkt-report-filter-form">
                    <input type="hidden" name="page" value="smkt-meta-report">
                    
                    <div style="display: flex; gap: 15px; flex-wrap: wrap; align-items: flex-end;">
                        <div>
                            <label><strong>Từ ngày:</strong><br>
                                <input type="date" name="date_from" id="smkt-date-from" value="<?php echo esc_attr($date_from); ?>">
                            </label>
                        </div>
                        <div>
                            <label><strong>Đến ngày:</strong><br>
                                <input type="date" name="date_to" id="smkt-date-to" value="<?php echo esc_attr($date_to); ?>">
                            </label>
                        </div>
                        <div>
                            <label><strong>Loại sự kiện:</strong><br>
                                <select name="event_filter" id="smkt-event-filter">
                                    <option value="">-- Tất cả --</option>
                                    <option value="PageView" <?php selected($event_filter, 'PageView'); ?>>PageView</option>
                                    <option value="ViewContent" <?php selected($event_filter, 'ViewContent'); ?>>ViewContent</option>
                                    <option value="AddToCart" <?php selected($event_filter, 'AddToCart'); ?>>AddToCart</option>
                                    <option value="InitiateCheckout" <?php selected($event_filter, 'InitiateCheckout'); ?>>InitiateCheckout</option>
                                    <option value="Purchase" <?php selected($event_filter, 'Purchase'); ?>>Purchase</option>
                                </select>
                            </label>
                        </div>
                        <div>
                            <button type="submit" class="button button-primary">
                                <span class="dashicons dashicons-filter" style="margin-top: 4px;"></span> Lọc
                            </button>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Statistics -->
            <div class="smkt-meta-card">
                <h2>Thống kê tổng quan 
                    <?php if (!empty($event_filter)): ?>
                        <span style="font-size: 14px; font-weight: normal; color: #666;">
                            (Lọc: <?php echo esc_html($event_filter); ?>)
                        </span>
                    <?php endif; ?>
                </h2>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th>Event</th>
                            <th>Tổng số</th>
                            <th>Pixel đã gửi</th>
                            <th>CAPI đã gửi</th>
                            <th>Tỷ lệ match</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($stats)): ?>
                            <tr><td colspan="5">Chưa có dữ liệu</td></tr>
                        <?php else: ?>
                            <?php foreach ($stats as $stat): ?>
                                <tr>
                                    <td><strong><?php echo esc_html($stat->event_name); ?></strong></td>
                                    <td><?php echo number_format($stat->total); ?></td>
                                    <td><?php echo number_format($stat->pixel_sent); ?></td>
                                    <td><?php echo number_format($stat->capi_sent); ?></td>
                                    <td>
                                        <?php 
                                        $match_rate = $stat->total > 0 ? round(min($stat->pixel_sent, $stat->capi_sent) / $stat->total * 100, 1) : 0;
                                        echo $match_rate . '%';
                                        ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Chart -->
            <div class="smkt-meta-card">
                <h2><span class="dashicons dashicons-chart-line"></span> Biểu đồ theo thời gian</h2>
                <?php if (!empty($chart_dates)): ?>
                    <div style="position: relative; height: 300px;">
                        <canvas id="smkt-events-chart"></canvas>
                    </div>
                    <script>
                    document.addEventListener('DOMContentLoaded', function() {
                        if (typeof Chart === 'undefined') return;
                        
                        var ctx = document.getElementById('smkt-events-chart').getContext('2d');
                        var chartData = {
                            labels: <?php echo json_encode(array_map(function($d) { return date('d/m', strtotime($d)); }, $chart_dates)); ?>,
                            datasets: [
                                <?php 
                                $colors = array(
                                    'PageView' => array('rgb(54, 162, 235)', 'rgba(54, 162, 235, 0.1)'),
                                    'ViewContent' => array('rgb(255, 159, 64)', 'rgba(255, 159, 64, 0.1)'),
                                    'AddToCart' => array('rgb(75, 192, 192)', 'rgba(75, 192, 192, 0.1)'),
                                    'InitiateCheckout' => array('rgb(153, 102, 255)', 'rgba(153, 102, 255, 0.1)'),
                                );
                                $datasets = array();
                                foreach ($chart_series as $event_name => $data) {
                                    $color = isset($colors[$event_name]) ? $colors[$event_name] : array('rgb(201, 203, 207)', 'rgba(201, 203, 207, 0.1)');
                                    $datasets[] = "{
                                        label: '" . esc_js($event_name) . "',
                                        data: " . json_encode($data) . ",
                                        borderColor: '" . $color[0] . "',
                                        backgroundColor: '" . $color[1] . "',
                                        fill: true,
                                        tension: 0.3
                                    }";
                                }
                                echo implode(",\n", $datasets);
                                ?>
                            ]
                        };
                        
                        new Chart(ctx, {
                            type: 'line',
                            data: chartData,
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                interaction: {
                                    intersect: false,
                                    mode: 'index'
                                },
                                plugins: {
                                    legend: {
                                        position: 'top',
                                    },
                                    title: {
                                        display: false
                                    }
                                },
                                scales: {
                                    y: {
                                        beginAtZero: true,
                                        ticks: {
                                            precision: 0
                                        }
                                    }
                                }
                            }
                        });
                    });
                    </script>
                <?php else: ?>
                    <p style="color: #666; text-align: center; padding: 40px;">Chưa có dữ liệu để hiển thị biểu đồ</p>
                <?php endif; ?>
            </div>
            
            <!-- Recent Events -->
            <div class="smkt-meta-card">
                <h2>Events gần đây (50 events mới nhất)</h2>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th>Event ID</th>
                            <th>Event</th>
                            <th>Thời gian</th>
                            <th>Pixel</th>
                            <th>CAPI</th>
                            <th>URL</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recent_events)): ?>
                            <tr><td colspan="6">Chưa có dữ liệu</td></tr>
                        <?php else: ?>
                            <?php foreach ($recent_events as $event): ?>
                                <tr>
                                    <td><code><?php echo esc_html(substr($event->event_id, 0, 15)); ?>...</code></td>
                                    <td><strong><?php echo esc_html($event->event_name); ?></strong></td>
                                    <td><?php echo esc_html($event->event_time); ?></td>
                                    <td>
                                        <?php if ($event->pixel_sent): ?>
                                            <span class="dashicons dashicons-yes-alt" style="color: #46b450;"></span>
                                        <?php else: ?>
                                            <span class="dashicons dashicons-dismiss" style="color: #dc3232;"></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($event->capi_sent): ?>
                                            <span class="dashicons dashicons-yes-alt" style="color: #46b450;"></span>
                                        <?php else: ?>
                                            <span class="dashicons dashicons-dismiss" style="color: #dc3232;"></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a href="<?php echo esc_url($event->source_url); ?>" target="_blank" title="<?php echo esc_attr($event->source_url); ?>">
                                            <?php echo esc_html(wp_trim_words($event->source_url, 5, '...')); ?>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Export Button -->
            <div class="smkt-meta-card">
                <h2><span class="dashicons dashicons-download"></span> Xuất dữ liệu</h2>
                <p class="description">Xuất CSV với các bộ lọc hiện tại (<?php echo esc_html($date_from); ?> → <?php echo esc_html($date_to); ?><?php echo !empty($event_filter) ? ', Event: ' . esc_html($event_filter) : ''; ?>)</p>
                <form method="post" action="<?php echo admin_url('admin-ajax.php'); ?>" style="margin-top: 10px;">
                    <input type="hidden" name="action" value="smkt_meta_export">
                    <?php wp_nonce_field('smkt_meta_export', 'smkt_meta_export_nonce'); ?>
                    <input type="hidden" name="date_from" value="<?php echo esc_attr($date_from); ?>">
                    <input type="hidden" name="date_to" value="<?php echo esc_attr($date_to); ?>">
                    <input type="hidden" name="event_filter" value="<?php echo esc_attr($event_filter); ?>">
                    <button type="submit" class="button button-primary">
                        <span class="dashicons dashicons-download" style="margin-top: 4px;"></span> Xuất CSV
                    </button>
                </form>
            </div>
        </div>
        <?php
    }
    
    public function render_test_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        $pixel_id = get_option('smkt_meta_pixel_id');
        $access_token = get_option('smkt_meta_access_token');
        $test_code = get_option('smkt_meta_test_event_code');
        
        ?>
        <div class="wrap smkt-meta-wrap">
            <h1><span class="dashicons dashicons-clipboard"></span> Test Events</h1>
            
            <?php if (empty($pixel_id) || empty($access_token)): ?>
                <div class="notice notice-error">
                    <p>Vui lòng cấu hình Pixel ID và Access Token trước khi test.</p>
                </div>
            <?php endif; ?>
            
            <div class="smkt-meta-card">
                <h2>Gửi Test Event</h2>
                <p class="description">Gửi event test để kiểm tra kết nối với Meta. Kết quả sẽ hiển thị trong Events Manager của Meta.</p>
                
                <?php if (!empty($test_code)): ?>
                    <div class="notice notice-info inline">
                        <p>Test Event Code: <code><?php echo esc_html($test_code); ?></code></p>
                    </div>
                <?php else: ?>
                    <div class="notice notice-warning inline">
                        <p>Chưa cấu hình Test Event Code. Event sẽ được gửi như real event.</p>
                    </div>
                <?php endif; ?>
                
                <form id="smkt-test-event-form">
                    <table class="form-table">
                        <tr>
                            <th scope="row">Chọn Event</th>
                            <td>
                                <select name="event_name" id="test-event-name">
                                    <option value="PageView">PageView</option>
                                    <option value="ViewContent">ViewContent</option>
                                    <option value="AddToCart">AddToCart</option>
                                    <option value="InitiateCheckout">InitiateCheckout</option>
                                    <option value="Purchase">Purchase</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">Phương thức</th>
                            <td>
                                <label>
                                    <input type="checkbox" name="send_pixel" value="1" checked> Pixel (Browser)
                                </label>
                                <br>
                                <label>
                                    <input type="checkbox" name="send_capi" value="1" checked> CAPI (Server)
                                </label>
                            </td>
                        </tr>
                        <tr id="test-product-row">
                            <th scope="row">Chọn sản phẩm (tùy chọn)</th>
                            <td>
                                <select name="product_id" id="test-product-id" class="smkt-product-select" style="width: 100%; max-width: 400px;">
                                    <option value="">-- Tìm và chọn sản phẩm --</option>
                                </select>
                                <p class="description">Gõ tên hoặc ID sản phẩm để tìm kiếm</p>
                            </td>
                        </tr>
                    </table>
                    
                    <p class="submit">
                        <button type="submit" class="button button-primary" id="btn-send-test">
                            <span class="dashicons dashicons-controls-play" style="margin-top: 4px;"></span> Gửi Test Event
                        </button>
                    </p>
                </form>
                
                <div id="test-result" style="display: none;">
                    <h3>Kết quả:</h3>
                    <pre id="test-result-content"></pre>
                </div>
            </div>
            
            <div class="smkt-meta-card">
                <h2>Hướng dẫn Test</h2>
                <ol>
                    <li>Vào <a href="https://business.facebook.com/events_manager" target="_blank">Meta Events Manager</a></li>
                    <li>Chọn Pixel của bạn</li>
                    <li>Click vào tab "Test Events"</li>
                    <li>Lấy Test Event Code và nhập vào trang cài đặt</li>
                    <li>Quay lại đây và gửi test event</li>
                    <li>Kiểm tra kết quả trong Events Manager</li>
                </ol>
            </div>
            
            <div class="smkt-meta-card">
                <h2>Kiểm tra kết nối CAPI</h2>
                <button type="button" class="button" id="btn-check-connection">
                    <span class="dashicons dashicons-admin-links" style="margin-top: 4px;"></span> Kiểm tra kết nối
                </button>
                <div id="connection-result" style="display: none; margin-top: 15px;">
                    <pre id="connection-result-content"></pre>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render Funnel Page
     */
    public function render_funnel_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        global $wpdb;
        $table_name = $wpdb->prefix . 'smkt_meta_events';
        
        // Filters
        $date_from = isset($_GET['date_from']) ? sanitize_text_field($_GET['date_from']) : date('Y-m-d', strtotime('-30 days'));
        $date_to = isset($_GET['date_to']) ? sanitize_text_field($_GET['date_to']) : date('Y-m-d');
        $product_id = isset($_GET['product_id']) ? absint($_GET['product_id']) : 0;
        $category_id = isset($_GET['category_id']) ? absint($_GET['category_id']) : 0;
        
        // Build WHERE clause
        $where_conditions = array("DATE(event_time) BETWEEN %s AND %s");
        $where_params = array($date_from, $date_to);
        
        if ($product_id > 0) {
            $where_conditions[] = "product_id = %d";
            $where_params[] = $product_id;
        }
        
        if ($category_id > 0) {
            $where_conditions[] = "category_id = %d";
            $where_params[] = $category_id;
        }
        
        $where_clause = implode(' AND ', $where_conditions);
        
        // Get funnel data
        $funnel_query = "SELECT event_name, COUNT(DISTINCT session_id) as unique_sessions, COUNT(*) as total_events
                         FROM $table_name 
                         WHERE $where_clause
                         AND event_name IN ('PageView', 'ViewContent', 'AddToCart', 'Purchase')
                         GROUP BY event_name";
        $funnel_data = $wpdb->get_results($wpdb->prepare($funnel_query, ...$where_params), OBJECT_K);
        
        // Define funnel steps
        $funnel_steps = array(
            'PageView' => array('label' => 'Xem trang', 'icon' => '👁️', 'color' => '#3b82f6'),
            'ViewContent' => array('label' => 'Xem sản phẩm', 'icon' => '🛍️', 'color' => '#f59e0b'),
            'AddToCart' => array('label' => 'Thêm giỏ hàng', 'icon' => '🛒', 'color' => '#10b981'),
            'Purchase' => array('label' => 'Mua hàng', 'icon' => '💰', 'color' => '#00b87a'),
        );
        
        // Calculate conversion rates
        $funnel_values = array();
        $prev_value = 0;
        foreach ($funnel_steps as $event_name => $step) {
            $count = isset($funnel_data[$event_name]) ? (int)$funnel_data[$event_name]->unique_sessions : 0;
            $total = isset($funnel_data[$event_name]) ? (int)$funnel_data[$event_name]->total_events : 0;
            
            $conversion_rate = 0;
            $drop_off_rate = 0;
            
            if ($prev_value > 0) {
                $conversion_rate = round(($count / $prev_value) * 100, 1);
                $drop_off_rate = round(100 - $conversion_rate, 1);
            }
            
            $funnel_values[$event_name] = array(
                'count' => $count,
                'total' => $total,
                'conversion_rate' => $conversion_rate,
                'drop_off_rate' => $drop_off_rate,
            );
            
            $prev_value = $count > 0 ? $count : $prev_value;
        }
        
        // Overall conversion rate (PageView → Purchase)
        $pageview_count = isset($funnel_values['PageView']['count']) ? $funnel_values['PageView']['count'] : 0;
        $purchase_count = isset($funnel_values['Purchase']['count']) ? $funnel_values['Purchase']['count'] : 0;
        $overall_conversion = $pageview_count > 0 ? round(($purchase_count / $pageview_count) * 100, 2) : 0;
        
        // Get product categories for filter
        $categories = get_terms(array(
            'taxonomy' => 'product_cat',
            'hide_empty' => true,
        ));
        
        ?>
        <div class="wrap smkt-meta-wrap">
            <h1><span class="dashicons dashicons-filter"></span> Phễu chuyển đổi (Conversion Funnel)</h1>
            
            <!-- Filter Card -->
            <div class="smkt-meta-card">
                <h2><span class="dashicons dashicons-admin-settings"></span> Bộ lọc</h2>
                
                <!-- Quick Date Buttons -->
                <div class="smkt-date-shortcuts" style="margin-bottom: 15px;">
                    <strong>Chọn nhanh: </strong>
                    <button type="button" class="button smkt-date-btn" data-range="7days">7 ngày</button>
                    <button type="button" class="button smkt-date-btn" data-range="30days">30 ngày</button>
                    <button type="button" class="button smkt-date-btn" data-range="this_month">Tháng này</button>
                    <button type="button" class="button smkt-date-btn" data-range="last_month">Tháng trước</button>
                </div>
                
                <form method="get" id="smkt-funnel-filter-form">
                    <input type="hidden" name="page" value="smkt-meta-funnel">
                    
                    <div style="display: flex; gap: 15px; flex-wrap: wrap; align-items: flex-end;">
                        <div>
                            <label><strong>Từ ngày:</strong><br>
                                <input type="date" name="date_from" id="smkt-date-from" value="<?php echo esc_attr($date_from); ?>">
                            </label>
                        </div>
                        <div>
                            <label><strong>Đến ngày:</strong><br>
                                <input type="date" name="date_to" id="smkt-date-to" value="<?php echo esc_attr($date_to); ?>">
                            </label>
                        </div>
                        <div>
                            <label><strong>Sản phẩm:</strong><br>
                                <select name="product_id" id="funnel-product-id" class="smkt-product-select" style="width: 250px;">
                                    <option value="">-- Tất cả sản phẩm --</option>
                                    <?php if ($product_id > 0): 
                                        $product = wc_get_product($product_id);
                                        if ($product): ?>
                                            <option value="<?php echo $product_id; ?>" selected><?php echo esc_html($product->get_name()); ?></option>
                                        <?php endif;
                                    endif; ?>
                                </select>
                            </label>
                        </div>
                        <div>
                            <label><strong>Danh mục:</strong><br>
                                <select name="category_id" id="funnel-category-id" style="min-width: 200px;">
                                    <option value="">-- Tất cả danh mục --</option>
                                    <?php if (!is_wp_error($categories)): 
                                        foreach ($categories as $cat): ?>
                                            <option value="<?php echo $cat->term_id; ?>" <?php selected($category_id, $cat->term_id); ?>>
                                                <?php echo esc_html($cat->name); ?> (<?php echo $cat->count; ?>)
                                            </option>
                                        <?php endforeach;
                                    endif; ?>
                                </select>
                            </label>
                        </div>
                        <div>
                            <button type="submit" class="button button-primary">
                                <span class="dashicons dashicons-filter" style="margin-top: 4px;"></span> Xem phễu
                            </button>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Overall Stats -->
            <div class="smkt-funnel-overview">
                <div class="smkt-stat-box">
                    <span class="stat-icon">📊</span>
                    <div class="stat-content">
                        <span class="stat-value"><?php echo number_format($pageview_count); ?></span>
                        <span class="stat-label">Tổng PageView</span>
                    </div>
                </div>
                <div class="smkt-stat-box">
                    <span class="stat-icon">💰</span>
                    <div class="stat-content">
                        <span class="stat-value"><?php echo number_format($purchase_count); ?></span>
                        <span class="stat-label">Đơn hàng</span>
                    </div>
                </div>
                <div class="smkt-stat-box smkt-stat-highlight">
                    <span class="stat-icon">🎯</span>
                    <div class="stat-content">
                        <span class="stat-value"><?php echo $overall_conversion; ?>%</span>
                        <span class="stat-label">Tỷ lệ chuyển đổi tổng</span>
                    </div>
                </div>
            </div>
            
            <!-- Funnel Visualization -->
            <div class="smkt-meta-card">
                <h2><span class="dashicons dashicons-chart-bar"></span> Biểu đồ phễu</h2>
                
                <?php if ($pageview_count > 0): ?>
                    <div class="smkt-funnel-container">
                        <?php 
                        $max_count = max(array_column($funnel_values, 'count'));
                        $step_index = 0;
                        foreach ($funnel_steps as $event_name => $step): 
                            $data = $funnel_values[$event_name];
                            $width_percent = $max_count > 0 ? ($data['count'] / $max_count) * 100 : 0;
                            $step_index++;
                        ?>
                            <div class="smkt-funnel-step">
                                <div class="funnel-step-header">
                                    <span class="step-number"><?php echo $step_index; ?></span>
                                    <span class="step-icon"><?php echo $step['icon']; ?></span>
                                    <span class="step-label"><?php echo $step['label']; ?></span>
                                </div>
                                <div class="funnel-bar-container">
                                    <div class="funnel-bar" style="width: <?php echo max(5, $width_percent); ?>%; background: <?php echo $step['color']; ?>;">
                                        <span class="funnel-bar-value"><?php echo number_format($data['count']); ?></span>
                                    </div>
                                </div>
                                <div class="funnel-step-stats">
                                    <span class="stat-events" title="Tổng số events (bao gồm lặp lại)">
                                        📋 <?php echo number_format($data['total']); ?> events
                                    </span>
                                    <?php if ($step_index > 1 && $data['conversion_rate'] > 0): ?>
                                        <span class="stat-conversion" style="color: #10b981;">
                                            ↗️ <?php echo $data['conversion_rate']; ?>% từ bước trước
                                        </span>
                                        <span class="stat-dropoff" style="color: #ef4444;">
                                            ↘️ <?php echo $data['drop_off_rate']; ?>% rời đi
                                        </span>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if ($step_index < count($funnel_steps)): ?>
                                    <div class="funnel-arrow">
                                        <span class="dashicons dashicons-arrow-down-alt"></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="smkt-empty-state">
                        <span class="dashicons dashicons-chart-bar" style="font-size: 48px; color: #ccc;"></span>
                        <p>Chưa có dữ liệu trong khoảng thời gian này.</p>
                        <p class="description">Hãy đảm bảo tracking đã được cài đặt và có traffic vào website.</p>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Insights -->
            <div class="smkt-meta-card">
                <h2><span class="dashicons dashicons-lightbulb"></span> Phân tích & Đề xuất</h2>
                <div class="smkt-insights">
                    <?php
                    // Generate insights
                    $insights = array();
                    
                    // ViewContent drop-off
                    if (isset($funnel_values['ViewContent']) && $funnel_values['ViewContent']['drop_off_rate'] > 70) {
                        $insights[] = array(
                            'type' => 'warning',
                            'icon' => '⚠️',
                            'text' => '<strong>Tỷ lệ rời đi cao ở ViewContent (' . $funnel_values['ViewContent']['drop_off_rate'] . '%)</strong> - Cần cải thiện trang sản phẩm: hình ảnh, mô tả, giá, reviews.'
                        );
                    }
                    
                    // AddToCart drop-off
                    if (isset($funnel_values['AddToCart']) && $funnel_values['AddToCart']['drop_off_rate'] > 60) {
                        $insights[] = array(
                            'type' => 'warning',
                            'icon' => '🛒',
                            'text' => '<strong>Nhiều người xem nhưng không thêm giỏ hàng (' . $funnel_values['AddToCart']['drop_off_rate'] . '% rời đi)</strong> - Xem xét: nút Add to Cart có nổi bật không? Có trust signals (reviews, badges)?'
                        );
                    }
                    
                    // Purchase drop-off (cart abandonment)
                    if (isset($funnel_values['Purchase']) && $funnel_values['Purchase']['drop_off_rate'] > 50) {
                        $insights[] = array(
                            'type' => 'alert',
                            'icon' => '💳',
                            'text' => '<strong>Cart Abandonment cao (' . $funnel_values['Purchase']['drop_off_rate'] . '%)</strong> - Kiểm tra: phí ship, phương thức thanh toán, form checkout có phức tạp không?'
                        );
                    }
                    
                    // Good conversion
                    if ($overall_conversion >= 2) {
                        $insights[] = array(
                            'type' => 'success',
                            'icon' => '🎉',
                            'text' => '<strong>Tỷ lệ chuyển đổi tốt (' . $overall_conversion . '%)!</strong> - Tiếp tục tối ưu và scale traffic.'
                        );
                    }
                    
                    // Low overall conversion
                    if ($overall_conversion < 1 && $pageview_count > 100) {
                        $insights[] = array(
                            'type' => 'alert',
                            'icon' => '📉',
                            'text' => '<strong>Tỷ lệ chuyển đổi thấp (' . $overall_conversion . '%)</strong> - Cần review toàn bộ funnel từ traffic source đến checkout.'
                        );
                    }
                    
                    if (empty($insights)) {
                        $insights[] = array(
                            'type' => 'info',
                            'icon' => 'ℹ️',
                            'text' => 'Cần thêm dữ liệu để đưa ra phân tích chi tiết. Hãy chờ thu thập thêm events.'
                        );
                    }
                    
                    foreach ($insights as $insight): ?>
                        <div class="smkt-insight smkt-insight-<?php echo $insight['type']; ?>">
                            <span class="insight-icon"><?php echo $insight['icon']; ?></span>
                            <span class="insight-text"><?php echo $insight['text']; ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <!-- Tips -->
            <div class="smkt-meta-card">
                <h2><span class="dashicons dashicons-info"></span> Cách đọc phễu chuyển đổi</h2>
                <ul style="margin-left: 20px;">
                    <li><strong>PageView:</strong> Số người truy cập website (unique sessions)</li>
                    <li><strong>ViewContent:</strong> Số người đã xem trang sản phẩm đủ lâu (scroll + thời gian)</li>
                    <li><strong>AddToCart:</strong> Số người đã thêm sản phẩm vào giỏ hàng</li>
                    <li><strong>Purchase:</strong> Số người đã hoàn thành mua hàng</li>
                </ul>
                <p class="description" style="margin-top: 15px;">
                    💡 <strong>Mẹo:</strong> Tập trung cải thiện bước có tỷ lệ rời đi cao nhất để tăng doanh thu nhanh nhất.
                </p>
            </div>
        </div>
        <?php
    }
    
    /**
     * Thêm meta box vào trang chi tiết đơn hàng WooCommerce
     */
    public function add_order_meta_box() {
        // Cho WooCommerce orders (HPOS)
        $screen = wc_get_page_screen_id('shop-order');
        add_meta_box(
            'smkt_meta_tracking_log',
            __('Meta Tracking Log', 'smkt-meta-tracking'),
            array($this, 'render_order_meta_box'),
            $screen,
            'side',
            'default'
        );
        
        // Cho orders truyền thống (post type)
        add_meta_box(
            'smkt_meta_tracking_log',
            __('Meta Tracking Log', 'smkt-meta-tracking'),
            array($this, 'render_order_meta_box'),
            'shop_order',
            'side',
            'default'
        );
    }
    
    /**
     * Hiển thị nội dung meta box
     */
    public function render_order_meta_box($post_or_order) {
        global $wpdb;
        
        // Lấy order ID (hỗ trợ cả HPOS và legacy)
        if (is_a($post_or_order, 'WC_Order')) {
            $order_id = $post_or_order->get_id();
        } else {
            $order_id = $post_or_order->ID;
        }
        
        // Lấy các event liên quan đến order này
        $table_name = $wpdb->prefix . 'smkt_meta_events';
        
        // Tìm events có order_id trong custom_data
        $events = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_name 
             WHERE (custom_data LIKE %s OR custom_data LIKE %s)
             AND event_name IN ('Purchase', 'InitiateCheckout')
             ORDER BY event_time DESC
             LIMIT 20",
            '%"order_id":' . $order_id . '%',
            '%"order_id":"' . $order_id . '"%'
        ));
        
        if (empty($events)) {
            echo '<p class="description">' . __('Chưa có sự kiện nào được gửi cho đơn hàng này.', 'smkt-meta-tracking') . '</p>';
            return;
        }
        
        echo '<div class="smkt-order-events-log">';
        echo '<style>
            .smkt-order-events-log { font-size: 12px; }
            .smkt-order-events-log .event-item { 
                padding: 8px 0; 
                border-bottom: 1px solid #eee; 
            }
            .smkt-order-events-log .event-item:last-child { border-bottom: none; }
            .smkt-order-events-log .event-name { 
                font-weight: 600; 
                color: #1d4ed8; 
            }
            .smkt-order-events-log .event-time { 
                color: #666; 
                font-size: 11px; 
            }
            .smkt-order-events-log .event-status { 
                display: flex; 
                gap: 10px; 
                margin-top: 4px; 
            }
            .smkt-order-events-log .status-badge {
                font-size: 10px;
                padding: 2px 6px;
                border-radius: 3px;
            }
            .smkt-order-events-log .status-success { 
                background: #dcfce7; 
                color: #166534; 
            }
            .smkt-order-events-log .status-failed { 
                background: #fee2e2; 
                color: #dc2626; 
            }
            .smkt-order-events-log .status-pending { 
                background: #fef3c7; 
                color: #d97706; 
            }
            .smkt-order-events-log .event-details {
                margin-top: 4px;
                font-size: 11px;
                color: #888;
            }
            .smkt-order-events-log .event-details code {
                background: #f3f4f6;
                padding: 1px 4px;
                border-radius: 2px;
                font-size: 10px;
            }
            .smkt-capi-response {
                margin-top: 5px;
                padding: 5px;
                background: #f8f9fa;
                border-radius: 3px;
                font-size: 10px;
                word-break: break-all;
                max-height: 60px;
                overflow-y: auto;
            }
            .smkt-capi-response.error {
                background: #fff5f5;
                color: #c53030;
            }
        </style>';
        
        foreach ($events as $event) {
            $pixel_status = $event->pixel_sent ? 'success' : 'pending';
            $capi_status = $event->capi_sent ? 'success' : 'pending';
            
            // Kiểm tra nếu có lỗi trong CAPI response
            $capi_response = '';
            if (!empty($event->capi_response)) {
                $response_data = json_decode($event->capi_response, true);
                if (isset($response_data['error'])) {
                    $capi_status = 'failed';
                    $capi_response = $response_data['error']['message'] ?? 'Unknown error';
                } elseif (isset($response_data['events_received'])) {
                    $capi_response = 'Events received: ' . $response_data['events_received'];
                }
            }
            
            // Parse custom_data để hiển thị giá trị
            $custom_data = json_decode($event->custom_data, true);
            $value = isset($custom_data['value']) ? number_format($custom_data['value'], 0, ',', '.') : '0';
            $currency = isset($custom_data['currency']) ? $custom_data['currency'] : 'VND';
            
            echo '<div class="event-item">';
            echo '<div><span class="event-name">' . esc_html($event->event_name) . '</span></div>';
            echo '<div class="event-time">' . date_i18n('d/m/Y H:i:s', strtotime($event->event_time)) . '</div>';
            echo '<div class="event-status">';
            echo '<span class="status-badge status-' . $pixel_status . '">Pixel: ' . ($event->pixel_sent ? '✓' : '○') . '</span>';
            echo '<span class="status-badge status-' . $capi_status . '">CAPI: ' . ($event->capi_sent ? '✓' : ($capi_status === 'failed' ? '✗' : '○')) . '</span>';
            echo '</div>';
            echo '<div class="event-details">';
            echo '<code>ID: ' . esc_html(substr($event->event_id, 0, 12)) . '...</code> ';
            echo '<code>' . esc_html($value) . ' ' . esc_html($currency) . '</code>';
            echo '</div>';
            
            if (!empty($capi_response)) {
                $response_class = ($capi_status === 'failed') ? 'error' : '';
                echo '<div class="smkt-capi-response ' . $response_class . '">' . esc_html($capi_response) . '</div>';
            }
            
            echo '</div>';
        }
        
        echo '</div>';
        
        // Link đến trang báo cáo chi tiết
        echo '<p style="margin-top: 10px;">';
        echo '<a href="' . admin_url('admin.php?page=smkt-meta-report') . '" class="button button-small">';
        echo '<span class="dashicons dashicons-chart-bar" style="margin-top: 3px; font-size: 14px;"></span> ';
        echo __('Xem báo cáo đầy đủ', 'smkt-meta-tracking');
        echo '</a>';
        echo '</p>';
    }
}
