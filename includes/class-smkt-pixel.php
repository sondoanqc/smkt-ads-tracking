<?php
/**
 * Meta Pixel (Client-side tracking)
 */

if (!defined('ABSPATH')) {
    exit;
}

class SMKT_Pixel {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        // Only run on frontend
        if (is_admin()) {
            return;
        }
        
        $pixel_enabled = SMKT_Helper::is_option_enabled('smkt_meta_enable_pixel', true);
        $capi_enabled = SMKT_Helper::is_option_enabled('smkt_meta_enable_capi', true);
        
        // Nếu cả Pixel và CAPI đều tắt → không làm gì
        if (!$pixel_enabled && !$capi_enabled) {
            return;
        }
        
        // Check if pixel ID exists (cần cho cả Pixel và CAPI)
        if (!get_option('smkt_meta_pixel_id')) {
            return;
        }
        
        // Chỉ output Pixel base code nếu Pixel được bật
        if ($pixel_enabled) {
            add_action('wp_head', array($this, 'output_pixel_base_code'), 1);
        }
        
        // LUÔN load tracking script nếu Pixel HOẶC CAPI được bật
        // Script này track events và gọi AJAX để gửi CAPI
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
    }
    
    public function output_pixel_base_code() {
        $pixel_id = get_option('smkt_meta_pixel_id');
        
        if (empty($pixel_id)) {
            return;
        }
        ?>
<!-- Meta Pixel Code - SMKT Meta Tracking -->
<script>
!function(f,b,e,v,n,t,s)
{if(f.fbq)return;n=f.fbq=function(){n.callMethod?
n.callMethod.apply(n,arguments):n.queue.push(arguments)};
if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
n.queue=[];t=b.createElement(e);t.async=!0;
t.src=v;s=b.getElementsByTagName(e)[0];
s.parentNode.insertBefore(t,s)}(window, document,'script',
'https://connect.facebook.net/en_US/fbevents.js');
fbq('init', '<?php echo esc_js($pixel_id); ?>');
</script>
<noscript><img height="1" width="1" style="display:none"
src="https://www.facebook.com/tr?id=<?php echo esc_attr($pixel_id); ?>&ev=PageView&noscript=1"
/></noscript>
<!-- End Meta Pixel Code -->
        <?php
    }
    
    public function enqueue_scripts() {
        wp_enqueue_script(
            'smkt-meta-pixel',
            SMKT_META_PLUGIN_URL . 'assets/js/pixel.js',
            array('jquery'),
            SMKT_META_VERSION,
            true
        );
        
        // Prepare data for JavaScript
        $data = $this->get_pixel_data();
        
        wp_localize_script('smkt-meta-pixel', 'smktMetaPixel', $data);
    }
    
    private function get_pixel_data() {
        // Check if using InitiateCheckout instead of Purchase on order completion
        $use_initiate_on_order = SMKT_Helper::is_option_enabled('smkt_meta_order_complete_as_initiatecheckout', false);
        
        // Debug log
        if (SMKT_Helper::is_option_enabled('smkt_meta_debug_mode', false)) {
            error_log('SMKT Debug: use_initiate_on_order = ' . ($use_initiate_on_order ? 'true' : 'false'));
            error_log('SMKT Debug: sendInitiateOnCheckoutPage = ' . (!$use_initiate_on_order ? 'true' : 'false'));
        }
        
        $data = array(
            'pixelId' => get_option('smkt_meta_pixel_id'),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('smkt_meta_pixel'),
            // Tracking method flags
            'enablePixel' => SMKT_Helper::is_option_enabled('smkt_meta_enable_pixel', true),
            'enableCapi' => SMKT_Helper::is_option_enabled('smkt_meta_enable_capi', true),
            // Event flags
            'enablePageview' => SMKT_Helper::is_option_enabled('smkt_meta_enable_pageview', true),
            'enableViewContent' => SMKT_Helper::is_option_enabled('smkt_meta_enable_viewcontent', true),
            'enableAddToCart' => SMKT_Helper::is_option_enabled('smkt_meta_enable_addtocart', true),
            'enablePurchase' => SMKT_Helper::is_option_enabled('smkt_meta_enable_purchase', true),
            'enableInitiateCheckout' => SMKT_Helper::is_option_enabled('smkt_meta_enable_initiatecheckout', false),
            // Only send InitiateCheckout on checkout page if NOT using it for order completion
            'sendInitiateOnCheckoutPage' => !$use_initiate_on_order && SMKT_Helper::is_option_enabled('smkt_meta_enable_initiatecheckout', false),
            'viewContentScrollPercent' => (int)get_option('smkt_meta_viewcontent_scroll_percent', 50),
            'viewContentTimeSeconds' => (int)get_option('smkt_meta_viewcontent_time_seconds', 10),
            'currency' => SMKT_Helper::get_currency(),
            'isProductPage' => false,
            'isCheckoutPage' => false,
            'isThankYouPage' => false,
            'productData' => null,
            'cartData' => null,
            'testEventCode' => get_option('smkt_meta_test_event_code', ''),
        );
        
        // Check page types and get data
        if (class_exists('WooCommerce')) {
            // Product page
            if (is_product()) {
                $data['isProductPage'] = true;
                global $post;
                $data['productData'] = SMKT_Helper::get_product_data($post->ID);
            }
            
            // Checkout page
            if (is_checkout() && !is_wc_endpoint_url('order-received')) {
                $data['isCheckoutPage'] = true;
                $data['cartData'] = SMKT_Helper::get_cart_data();
            }
            
            // Thank you / Order received page
            if (is_wc_endpoint_url('order-received')) {
                $data['isThankYouPage'] = true;
                
                // Get order data
                $order_id = absint(get_query_var('order-received'));
                if ($order_id) {
                    $order = wc_get_order($order_id);
                    if ($order) {
                        $data['orderData'] = $this->get_order_data($order);
                        
                        // Check which event to send on thank you page (for Pixel)
                        // If option is ON: send InitiateCheckout
                        // If option is OFF: send Purchase
                        $use_initiate = SMKT_Helper::is_option_enabled('smkt_meta_order_complete_as_initiatecheckout', false);
                        
                        // Kiểm tra xem event có được bật không
                        $enable_purchase = SMKT_Helper::is_option_enabled('smkt_meta_enable_purchase', true);
                        $enable_initiate = SMKT_Helper::is_option_enabled('smkt_meta_enable_initiatecheckout', false);
                        
                        if ($use_initiate && $enable_initiate) {
                            $data['thankYouEvent'] = 'InitiateCheckout';
                            $event_id_key = '_smkt_initiate_checkout_event_id';
                        } elseif (!$use_initiate && $enable_purchase) {
                            $data['thankYouEvent'] = 'Purchase';
                            $event_id_key = '_smkt_purchase_event_id';
                        } else {
                            // Không gửi event nào
                            $data['thankYouEvent'] = null;
                            $event_id_key = null;
                        }
                        
                        // Lấy event_id từ CAPI đã gửi để Pixel dùng cùng ID (dedupe)
                        if ($event_id_key) {
                            $data['serverEventId'] = $order->get_meta($event_id_key);
                        }
                    }
                }
            }
            
            // Cart data for any page (for AddToCart)
            if (WC()->cart) {
                $data['currentCartData'] = SMKT_Helper::get_cart_data();
            }
        }
        
        // Add user data
        $data['userData'] = $this->get_user_data_for_advanced_matching();
        
        return $data;
    }
    
    private function get_user_data_for_advanced_matching() {
        $user_data = array();
        
        if (is_user_logged_in()) {
            $user = wp_get_current_user();
            
            if ($user->user_email) {
                $user_data['em'] = SMKT_Helper::hash_data($user->user_email);
            }
            if ($user->first_name) {
                $user_data['fn'] = SMKT_Helper::hash_data($user->first_name);
            }
            if ($user->last_name) {
                $user_data['ln'] = SMKT_Helper::hash_data($user->last_name);
            }
        }
        
        if (class_exists('WooCommerce') && WC()->customer) {
            $customer = WC()->customer;
            
            $billing_email = $customer->get_billing_email();
            $billing_phone = $customer->get_billing_phone();
            
            if ($billing_email && !isset($user_data['em'])) {
                $user_data['em'] = SMKT_Helper::hash_data($billing_email);
            }
            if ($billing_phone) {
                $user_data['ph'] = SMKT_Helper::hash_data(preg_replace('/[^0-9]/', '', $billing_phone));
            }
        }
        
        return $user_data;
    }
    
    private function get_order_data($order) {
        $content_ids = array();
        $contents = array();
        $num_items = 0;
        
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            if (!$product) {
                continue;
            }
            
            $sku = $product->get_sku();
            $id = $sku ? $sku : (string)$product->get_id();
            $quantity = $item->get_quantity();
            
            $content_ids[] = $id;
            $contents[] = array(
                'id' => $id,
                'quantity' => $quantity,
                'item_price' => (float)$product->get_price(),
            );
            $num_items += $quantity;
        }
        
        return array(
            'order_id' => $order->get_id(),
            'content_ids' => $content_ids,
            'contents' => $contents,
            'content_type' => 'product',
            'value' => (float)$order->get_total(),
            'currency' => SMKT_Helper::get_currency(),
            'num_items' => $num_items,
        );
    }
}
