<?php
/**
 * Helper functions
 */

if (!defined('ABSPATH')) {
    exit;
}

class SMKT_Helper {
    
    /**
     * Check if a boolean option is enabled
     * Xử lý đúng các trường hợp: '1', 1, true, '0', 0, false, không tồn tại
     * 
     * @param string $option_name Tên option
     * @param bool $default Giá trị mặc định nếu option chưa tồn tại
     * @return bool
     */
    public static function is_option_enabled($option_name, $default = true) {
        $value = get_option($option_name);
        
        // Option chưa tồn tại trong DB
        if ($value === false) {
            return $default;
        }
        
        // Check các giá trị true
        return ($value === '1' || $value === 1 || $value === true || $value === 'yes');
    }
    
    /**
     * Get currency code - follows WooCommerce setting by default
     */
    public static function get_currency() {
        $currency = get_option('smkt_meta_currency', '');
        
        // If empty, get from WooCommerce
        if (empty($currency) && function_exists('get_woocommerce_currency')) {
            $currency = get_woocommerce_currency();
        }
        
        // Fallback to USD
        if (empty($currency)) {
            $currency = 'USD';
        }
        
        return $currency;
    }
    
    /**
     * Get client IP address
     */
    public static function get_client_ip() {
        $ip = '';
        
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            $ip = sanitize_text_field($_SERVER['HTTP_CLIENT_IP']);
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip = sanitize_text_field(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        } elseif (!empty($_SERVER['REMOTE_ADDR'])) {
            $ip = sanitize_text_field($_SERVER['REMOTE_ADDR']);
        }
        
        return $ip;
    }
    
    /**
     * Get user agent
     */
    public static function get_user_agent() {
        return isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field($_SERVER['HTTP_USER_AGENT']) : '';
    }
    
    /**
     * Get current URL
     */
    public static function get_current_url() {
        $protocol = is_ssl() ? 'https://' : 'http://';
        return $protocol . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
    }
    
    /**
     * Generate unique event ID
     */
    public static function generate_event_id() {
        return 'smkt_' . wp_generate_uuid4();
    }
    
    /**
     * Hash data for Facebook (SHA256)
     */
    public static function hash_data($data) {
        if (empty($data)) {
            return '';
        }
        $data = strtolower(trim($data));
        return hash('sha256', $data);
    }
    
    /**
     * Get fbp from cookie
     */
    public static function get_fbp() {
        return isset($_COOKIE['_fbp']) ? sanitize_text_field($_COOKIE['_fbp']) : '';
    }
    
    /**
     * Get fbc from cookie or URL
     */
    public static function get_fbc() {
        if (isset($_COOKIE['_fbc'])) {
            return sanitize_text_field($_COOKIE['_fbc']);
        }
        
        // Try to get from URL parameter
        if (isset($_GET['fbclid'])) {
            $fbclid = sanitize_text_field($_GET['fbclid']);
            $domain = parse_url(home_url(), PHP_URL_HOST);
            $timestamp = time() * 1000;
            return "fb.1.{$timestamp}.{$fbclid}";
        }
        
        return '';
    }
    
    /**
     * Get user data for CAPI (Advanced Matching)
     * Includes all available user data for better Event Match Quality
     */
    public static function get_user_data() {
        $user_data = array();
        
        // IP and User Agent (required)
        $user_data['client_ip_address'] = self::get_client_ip();
        $user_data['client_user_agent'] = self::get_user_agent();
        
        // FBP & FBC
        $fbp = self::get_fbp();
        $fbc = self::get_fbc();
        
        if ($fbp) {
            $user_data['fbp'] = $fbp;
        }
        if ($fbc) {
            $user_data['fbc'] = $fbc;
        }
        
        // Get logged in user data
        if (is_user_logged_in()) {
            $user = wp_get_current_user();
            
            // External ID (User ID) - Very important for matching
            $user_data['external_id'] = self::hash_data((string)$user->ID);
            
            if ($user->user_email) {
                $user_data['em'] = self::hash_data($user->user_email);
            }
            if ($user->first_name) {
                $user_data['fn'] = self::hash_data($user->first_name);
            }
            if ($user->last_name) {
                $user_data['ln'] = self::hash_data($user->last_name);
            }
            
            // Try to get phone from user meta
            $phone = get_user_meta($user->ID, 'billing_phone', true);
            if ($phone) {
                $user_data['ph'] = self::hash_data(self::normalize_phone($phone));
            }
        }
        
        // Get billing/shipping data from WooCommerce
        if (class_exists('WooCommerce')) {
            $customer = WC()->customer;
            
            if ($customer) {
                // Email
                $billing_email = $customer->get_billing_email();
                if ($billing_email && !isset($user_data['em'])) {
                    $user_data['em'] = self::hash_data($billing_email);
                }
                
                // Phone
                $billing_phone = $customer->get_billing_phone();
                if ($billing_phone && !isset($user_data['ph'])) {
                    $user_data['ph'] = self::hash_data(self::normalize_phone($billing_phone));
                }
                
                // First name
                $billing_first_name = $customer->get_billing_first_name();
                if ($billing_first_name && !isset($user_data['fn'])) {
                    $user_data['fn'] = self::hash_data($billing_first_name);
                }
                
                // Last name
                $billing_last_name = $customer->get_billing_last_name();
                if ($billing_last_name && !isset($user_data['ln'])) {
                    $user_data['ln'] = self::hash_data($billing_last_name);
                }
                
                // City (ct)
                $billing_city = $customer->get_billing_city();
                if ($billing_city) {
                    $user_data['ct'] = self::hash_data(self::normalize_city($billing_city));
                }
                
                // State (st)
                $billing_state = $customer->get_billing_state();
                if ($billing_state) {
                    $user_data['st'] = self::hash_data(strtolower($billing_state));
                }
                
                // Country (country) - 2 letter ISO code
                $billing_country = $customer->get_billing_country();
                if ($billing_country) {
                    $user_data['country'] = self::hash_data(strtolower($billing_country));
                }
                
                // Zip/Postal code (zp)
                $billing_postcode = $customer->get_billing_postcode();
                if ($billing_postcode) {
                    $user_data['zp'] = self::hash_data(self::normalize_zip($billing_postcode));
                }
                
                // Try shipping address if billing is empty
                if (!$billing_city) {
                    $shipping_city = $customer->get_shipping_city();
                    if ($shipping_city) {
                        $user_data['ct'] = self::hash_data(self::normalize_city($shipping_city));
                    }
                }
                if (!$billing_state) {
                    $shipping_state = $customer->get_shipping_state();
                    if ($shipping_state) {
                        $user_data['st'] = self::hash_data(strtolower($shipping_state));
                    }
                }
                if (!$billing_country) {
                    $shipping_country = $customer->get_shipping_country();
                    if ($shipping_country) {
                        $user_data['country'] = self::hash_data(strtolower($shipping_country));
                    }
                }
                if (!$billing_postcode) {
                    $shipping_postcode = $customer->get_shipping_postcode();
                    if ($shipping_postcode) {
                        $user_data['zp'] = self::hash_data(self::normalize_zip($shipping_postcode));
                    }
                }
            }
        }
        
        return $user_data;
    }
    
    /**
     * Get user data from order (for Purchase event)
     */
    public static function get_user_data_from_order($order) {
        if (!$order) {
            return self::get_user_data();
        }
        
        $user_data = array();
        
        // IP and User Agent
        $user_data['client_ip_address'] = $order->get_customer_ip_address() ?: self::get_client_ip();
        $user_data['client_user_agent'] = $order->get_customer_user_agent() ?: self::get_user_agent();
        
        // FBP & FBC
        $fbp = self::get_fbp();
        $fbc = self::get_fbc();
        if ($fbp) $user_data['fbp'] = $fbp;
        if ($fbc) $user_data['fbc'] = $fbc;
        
        // External ID
        $customer_id = $order->get_customer_id();
        if ($customer_id) {
            $user_data['external_id'] = self::hash_data((string)$customer_id);
        }
        
        // Email
        $email = $order->get_billing_email();
        if ($email) {
            $user_data['em'] = self::hash_data($email);
        }
        
        // Phone
        $phone = $order->get_billing_phone();
        if ($phone) {
            $user_data['ph'] = self::hash_data(self::normalize_phone($phone));
        }
        
        // First name
        $first_name = $order->get_billing_first_name();
        if ($first_name) {
            $user_data['fn'] = self::hash_data($first_name);
        }
        
        // Last name
        $last_name = $order->get_billing_last_name();
        if ($last_name) {
            $user_data['ln'] = self::hash_data($last_name);
        }
        
        // City
        $city = $order->get_billing_city();
        if ($city) {
            $user_data['ct'] = self::hash_data(self::normalize_city($city));
        }
        
        // State
        $state = $order->get_billing_state();
        if ($state) {
            $user_data['st'] = self::hash_data(strtolower($state));
        }
        
        // Country
        $country = $order->get_billing_country();
        if ($country) {
            $user_data['country'] = self::hash_data(strtolower($country));
        }
        
        // Zip
        $zip = $order->get_billing_postcode();
        if ($zip) {
            $user_data['zp'] = self::hash_data(self::normalize_zip($zip));
        }
        
        return $user_data;
    }
    
    /**
     * Normalize phone number (remove non-digits)
     */
    public static function normalize_phone($phone) {
        // Remove all non-digit characters
        $phone = preg_replace('/[^0-9]/', '', $phone);
        
        // For Vietnam, if starts with 0, replace with 84
        if (strpos($phone, '0') === 0 && strlen($phone) >= 10) {
            $phone = '84' . substr($phone, 1);
        }
        
        return $phone;
    }
    
    /**
     * Normalize city name
     */
    public static function normalize_city($city) {
        // Lowercase, remove special characters
        $city = strtolower(trim($city));
        $city = preg_replace('/[^a-z0-9\s]/', '', $city);
        $city = preg_replace('/\s+/', '', $city); // Remove spaces
        return $city;
    }
    
    /**
     * Normalize zip/postal code
     */
    public static function normalize_zip($zip) {
        // Remove spaces and special characters
        return preg_replace('/[^a-zA-Z0-9]/', '', strtolower($zip));
    }
    
    /**
     * Get product data
     */
    public static function get_product_data($product_id) {
        if (!class_exists('WooCommerce')) {
            return array();
        }
        
        $product = wc_get_product($product_id);
        
        if (!$product) {
            return array();
        }
        
        $data = array(
            'content_ids' => array((string)$product->get_id()),
            'content_name' => $product->get_name(),
            'content_type' => 'product',
            'value' => (float)$product->get_price(),
            'currency' => self::get_currency(),
        );
        
        // Get categories
        $categories = wp_get_post_terms($product_id, 'product_cat', array('fields' => 'names'));
        if (!is_wp_error($categories) && !empty($categories)) {
            $data['content_category'] = implode(', ', $categories);
        }
        
        // Get SKU
        $sku = $product->get_sku();
        if ($sku) {
            $data['content_ids'] = array($sku);
        }
        
        return $data;
    }
    
    /**
     * Get cart data
     */
    public static function get_cart_data() {
        if (!class_exists('WooCommerce') || !WC()->cart) {
            return array();
        }
        
        $cart = WC()->cart;
        $content_ids = array();
        $contents = array();
        $num_items = 0;
        
        foreach ($cart->get_cart() as $cart_item) {
            $product = $cart_item['data'];
            $product_id = $cart_item['product_id'];
            $quantity = $cart_item['quantity'];
            
            $sku = $product->get_sku();
            $id = $sku ? $sku : (string)$product_id;
            
            $content_ids[] = $id;
            $contents[] = array(
                'id' => $id,
                'quantity' => $quantity,
                'item_price' => (float)$product->get_price(),
            );
            $num_items += $quantity;
        }
        
        return array(
            'content_ids' => $content_ids,
            'contents' => $contents,
            'content_type' => 'product',
            'value' => (float)$cart->get_cart_contents_total(),
            'currency' => self::get_currency(),
            'num_items' => $num_items,
        );
    }
    
    /**
     * Log debug message
     */
    public static function log($message, $data = array()) {
        if (!get_option('smkt_meta_debug_mode', 0)) {
            return;
        }
        
        $log_entry = date('Y-m-d H:i:s') . ' - ' . $message;
        if (!empty($data)) {
            $log_entry .= ' - ' . wp_json_encode($data);
        }
        
        error_log($log_entry);
    }
    
    /**
     * Get option with prefix
     */
    public static function get_option($key, $default = '') {
        return get_option('smkt_meta_' . $key, $default);
    }
    
    /**
     * Check if event is enabled
     */
    public static function is_event_enabled($event_name) {
        $event_map = array(
            'PageView' => 'pageview',
            'ViewContent' => 'viewcontent',
            'AddToCart' => 'addtocart',
            'InitiateCheckout' => 'initiatecheckout',
            'Purchase' => 'purchase',
        );
        
        $option_key = isset($event_map[$event_name]) ? $event_map[$event_name] : strtolower($event_name);
        return (bool)self::get_option('enable_' . $option_key, 1);
    }
    
    /**
     * Get order data for Purchase event
     */
    public static function get_order_data($order) {
        if (!$order || !class_exists('WooCommerce')) {
            return array();
        }
        
        $content_ids = array();
        $contents = array();
        $num_items = 0;
        
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            if (!$product) continue;
            
            $product_id = $item->get_product_id();
            $quantity = $item->get_quantity();
            
            $sku = $product->get_sku();
            $id = $sku ? $sku : (string)$product_id;
            
            $content_ids[] = $id;
            $contents[] = array(
                'id' => $id,
                'quantity' => $quantity,
                'item_price' => (float)$product->get_price(),
            );
            $num_items += $quantity;
        }
        
        return array(
            'content_ids' => $content_ids,
            'contents' => $contents,
            'content_type' => 'product',
            'value' => (float)$order->get_total(),
            'currency' => self::get_currency(), // Sử dụng currency từ settings plugin
            'num_items' => $num_items,
            'order_id' => $order->get_id(),
        );
    }
}
