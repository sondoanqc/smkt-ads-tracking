<?php
/**
 * Event handling and WooCommerce integration
 */

if (!defined('ABSPATH')) {
    exit;
}

class SMKT_Events {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        // Check if WooCommerce is active
        if (!class_exists('WooCommerce')) {
            return;
        }
        
        // Server-side AddToCart tracking
        add_action('woocommerce_add_to_cart', array($this, 'track_add_to_cart'), 10, 6);
        
        // Determine which event to send on order completion
        $use_initiate_checkout_instead = get_option('smkt_meta_order_complete_as_initiatecheckout', 0);
        
        if ($use_initiate_checkout_instead) {
            // BẬT: Gửi InitiateCheckout khi hoàn thành đơn (thay vì Purchase)
            // Không gửi InitiateCheckout khi vào trang checkout
            // Không gửi Purchase
            add_action('woocommerce_checkout_order_created', array($this, 'track_initiate_checkout_on_order'), 10, 1);
            add_action('woocommerce_order_status_processing', array($this, 'track_initiate_checkout_from_status'), 10, 1);
            add_action('woocommerce_order_status_completed', array($this, 'track_initiate_checkout_from_status'), 10, 1);
        } else {
            // TẮT (mặc định): 
            // - InitiateCheckout khi vào trang checkout (xử lý ở pixel.js frontend)
            // - Purchase khi hoàn thành đơn
            add_action('woocommerce_checkout_order_created', array($this, 'track_purchase'), 10, 1);
            add_action('woocommerce_order_status_processing', array($this, 'track_purchase_from_status'), 10, 1);
            add_action('woocommerce_order_status_completed', array($this, 'track_purchase_from_status'), 10, 1);
        }
        
        // Add product data attributes for AJAX add to cart
        add_filter('woocommerce_loop_add_to_cart_args', array($this, 'add_product_data_attributes'), 10, 2);
        
        // Hook into Buy Now button (if using custom)
        add_action('woocommerce_before_single_product', array($this, 'add_buy_now_tracking'));
    }
    
    /**
     * Track AddToCart server-side (non-AJAX add to cart)
     */
    public function track_add_to_cart($cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data) {
        // Skip if CAPI is disabled
        if (!SMKT_Helper::is_option_enabled('smkt_meta_enable_capi', true) || !SMKT_Helper::is_option_enabled('smkt_meta_enable_addtocart', true)) {
            return;
        }
        
        // Check if this is an AJAX request - let JS handle it
        if (wp_doing_ajax()) {
            return;
        }
        
        $actual_product_id = $variation_id ? $variation_id : $product_id;
        $product_data = SMKT_Helper::get_product_data($actual_product_id);
        
        if (empty($product_data)) {
            return;
        }
        
        // Adjust quantity
        $product_data['value'] = $product_data['value'] * $quantity;
        
        // Add quantity to contents
        $product_data['contents'] = array(
            array(
                'id' => $product_data['content_ids'][0],
                'quantity' => $quantity,
                'item_price' => (float)wc_get_product($actual_product_id)->get_price(),
            )
        );
        $product_data['num_items'] = $quantity;
        
        $event_id = SMKT_Helper::generate_event_id();
        
        // Send via CAPI
        $capi = SMKT_CAPI::get_instance();
        $capi->send_event('AddToCart', $product_data, $event_id);
    }
    
    /**
     * Track InitiateCheckout when order is created (used when option is ON)
     * This replaces Purchase event
     */
    public function track_initiate_checkout_on_order($order) {
        if (!SMKT_Helper::is_option_enabled('smkt_meta_enable_capi', true)) {
            return;
        }
        
        // Check if we already sent this event
        $event_sent = $order->get_meta('_smkt_initiate_checkout_sent');
        if ($event_sent) {
            SMKT_Helper::log('InitiateCheckout already sent, skipping', array('order_id' => $order->get_id()));
            return;
        }
        
        // Mark as sent IMMEDIATELY to prevent race condition
        $order->update_meta_data('_smkt_initiate_checkout_sent', 1);
        $order->save();
        
        $this->send_initiate_checkout_event($order);
    }
    
    /**
     * Track InitiateCheckout from order status change
     */
    public function track_initiate_checkout_from_status($order_id) {
        if (!SMKT_Helper::is_option_enabled('smkt_meta_enable_capi', true)) {
            return;
        }
        
        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }
        
        // Check if we already sent this event
        $event_sent = $order->get_meta('_smkt_initiate_checkout_sent');
        if ($event_sent) {
            SMKT_Helper::log('InitiateCheckout already sent from status change, skipping', array('order_id' => $order_id));
            return;
        }
        
        // Mark as sent IMMEDIATELY to prevent race condition
        $order->update_meta_data('_smkt_initiate_checkout_sent', 1);
        $order->save();
        
        $this->send_initiate_checkout_event($order);
    }
    
    /**
     * Send InitiateCheckout event
     */
    private function send_initiate_checkout_event($order) {
        if (!$order) {
            return;
        }
        
        // Build order data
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
        
        $custom_data = array(
            'content_ids' => $content_ids,
            'contents' => $contents,
            'content_type' => 'product',
            'value' => (float)$order->get_total(),
            'currency' => SMKT_Helper::get_currency(),
            'num_items' => $num_items,
            'order_id' => (string)$order->get_id(),
        );
        
        $event_id = SMKT_Helper::generate_event_id();
        
        // Store user data from order for better matching
        $user_data = SMKT_Helper::get_user_data();
        
        // Add order billing info
        $billing_email = $order->get_billing_email();
        $billing_phone = $order->get_billing_phone();
        $billing_first_name = $order->get_billing_first_name();
        $billing_last_name = $order->get_billing_last_name();
        
        if ($billing_email) {
            $user_data['em'] = SMKT_Helper::hash_data($billing_email);
        }
        if ($billing_phone) {
            $user_data['ph'] = SMKT_Helper::hash_data(preg_replace('/[^0-9]/', '', $billing_phone));
        }
        if ($billing_first_name) {
            $user_data['fn'] = SMKT_Helper::hash_data($billing_first_name);
        }
        if ($billing_last_name) {
            $user_data['ln'] = SMKT_Helper::hash_data($billing_last_name);
        }
        
        // Send via CAPI
        $capi = SMKT_CAPI::get_instance();
        $capi->send_event('InitiateCheckout', $custom_data, $event_id);
        
        // Save event ID (sent flag already set)
        $order->update_meta_data('_smkt_initiate_checkout_event_id', $event_id);
        $order->save();
    }
    
    /**
     * Track Purchase when order is created
     */
    public function track_purchase($order) {
        if (!SMKT_Helper::is_option_enabled('smkt_meta_enable_capi', true) || !SMKT_Helper::is_option_enabled('smkt_meta_enable_purchase', true)) {
            return;
        }
        
        // Check if we already sent this event
        $event_sent = $order->get_meta('_smkt_purchase_sent');
        if ($event_sent) {
            SMKT_Helper::log('Purchase already sent, skipping', array('order_id' => $order->get_id()));
            return;
        }
        
        // Mark as sent IMMEDIATELY to prevent race condition
        $order->update_meta_data('_smkt_purchase_sent', 1);
        $order->save();
        
        $this->send_purchase_event($order);
    }
    
    /**
     * Track Purchase from order status change
     */
    public function track_purchase_from_status($order_id) {
        if (!SMKT_Helper::is_option_enabled('smkt_meta_enable_capi', true) || !SMKT_Helper::is_option_enabled('smkt_meta_enable_purchase', true)) {
            return;
        }
        
        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }
        
        // Check if we already sent this event
        $event_sent = $order->get_meta('_smkt_purchase_sent');
        if ($event_sent) {
            SMKT_Helper::log('Purchase already sent from status change, skipping', array('order_id' => $order_id));
            return;
        }
        
        // Mark as sent IMMEDIATELY to prevent race condition
        $order->update_meta_data('_smkt_purchase_sent', 1);
        $order->save();
        
        $this->send_purchase_event($order);
    }
    
    /**
     * Send Purchase event
     */
    private function send_purchase_event($order) {
        if (!$order) {
            return;
        }
        
        // Generate event ID
        $event_id = SMKT_Helper::generate_event_id();
        
        // Save event ID to order meta
        $order->update_meta_data('_smkt_purchase_event_id', $event_id);
        $order->save();
        
        // Get order data
        $order_data = SMKT_Helper::get_order_data($order);
        
        $custom_data = array(
            'content_ids' => $order_data['content_ids'],
            'contents' => $order_data['contents'],
            'content_type' => 'product',
            'value' => $order_data['value'],
            'currency' => $order_data['currency'],
            'num_items' => $order_data['num_items'],
            'order_id' => (string)$order->get_id(),
        );
        
        // Get user data from order for better matching
        $user_data = SMKT_Helper::get_user_data_from_order($order);
        
        // Send via CAPI with user data override
        $capi = SMKT_CAPI::get_instance();
        $capi->send_event('Purchase', $custom_data, $event_id, false, $user_data);
        
        // Log
        SMKT_Helper::log('Purchase event sent', array(
            'order_id' => $order->get_id(),
            'event_id' => $event_id,
            'value' => $custom_data['value'],
        ));
    }
    
    /**
     * Add product data attributes for AJAX add to cart buttons
     */
    public function add_product_data_attributes($args, $product) {
        if (!$product) {
            return $args;
        }
        
        $sku = $product->get_sku();
        $content_id = $sku ? $sku : (string)$product->get_id();
        
        $args['attributes']['data-smkt-product-id'] = $product->get_id();
        $args['attributes']['data-smkt-content-id'] = $content_id;
        $args['attributes']['data-smkt-product-name'] = $product->get_name();
        $args['attributes']['data-smkt-product-price'] = $product->get_price();
        
        return $args;
    }
    
    /**
     * Add tracking for Buy Now button
     */
    public function add_buy_now_tracking() {
        if (!is_product()) {
            return;
        }
        
        // Add a hidden field to track buy now clicks
        ?>
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Track Buy Now buttons (common selectors)
            var buyNowSelectors = [
                '.buy-now',
                '.buy_now',
                '.btn-buy-now',
                '[data-buy-now]',
                '.single_add_to_cart_button.buy-now',
                'button[name="buy_now"]'
            ];
            
            buyNowSelectors.forEach(function(selector) {
                document.querySelectorAll(selector).forEach(function(btn) {
                    btn.addEventListener('click', function() {
                        if (typeof smktMetaTracker !== 'undefined') {
                            smktMetaTracker.isBuyNow = true;
                        }
                    });
                });
            });
        });
        </script>
        <?php
    }
}
