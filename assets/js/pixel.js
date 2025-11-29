/**
 * SMKT Meta Pixel - Frontend Tracking Script
 * Handles PageView, ViewContent (with scroll/time conditions), AddToCart, InitiateCheckout
 */

(function($) {
    'use strict';

    // Global tracker object
    window.smktMetaTracker = {
        initialized: false,
        pageLoadTime: Date.now(),
        maxScrollPercent: 0,
        viewContentSent: false,
        isBuyNow: false,
        sentEvents: {},
        isBot: false
    };

    var tracker = window.smktMetaTracker;
    var config = window.smktMetaPixel || {};

    /**
     * Simple bot detection on client-side
     */
    function detectBot() {
        // Check for common bot indicators
        var ua = navigator.userAgent.toLowerCase();
        var botPatterns = [
            'bot', 'crawler', 'spider', 'headless', 'phantom', 
            'selenium', 'puppeteer', 'playwright'
        ];
        
        for (var i = 0; i < botPatterns.length; i++) {
            if (ua.indexOf(botPatterns[i]) !== -1) {
                return true;
            }
        }
        
        // Check for headless browser
        if (navigator.webdriver) {
            return true;
        }
        
        // Check for missing features common in headless browsers
        if (!window.chrome && ua.indexOf('chrome') !== -1) {
            return true;
        }
        
        return false;
    }

    /**
     * Initialize tracker
     */
    function init() {
        if (tracker.initialized) {
            return;
        }

        tracker.initialized = true;
        
        // Check for bot
        tracker.isBot = detectBot();
        if (tracker.isBot) {
            console.log('SMKT Meta: Bot detected, tracking disabled');
            return;
        }
        
        // Set session_id cookie for funnel tracking
        setSessionCookie();

        // Track PageView immediately
        if (config.enablePageview) {
            trackPageView();
        }

        // Setup ViewContent tracking on product pages
        if (config.enableViewContent && config.isProductPage) {
            setupViewContentTracking();
        }

        // Setup AddToCart tracking
        if (config.enableAddToCart) {
            setupAddToCartTracking();
        }

        // Track InitiateCheckout on checkout page (only when NOT using it for order completion)
        // sendInitiateOnCheckoutPage = true when: option OFF + enable_initiatecheckout ON
        if (config.sendInitiateOnCheckoutPage && config.isCheckoutPage && config.cartData) {
            // Double check: don't send if isThankYouPage (sometimes both flags might be true)
            if (!config.isThankYouPage) {
                trackInitiateCheckoutOnCheckoutPage(config.cartData);
            }
        }
        
        // Track event on Thank You page (Purchase or InitiateCheckout depending on option)
        // LUÔN gửi Pixel ở đây, Meta sẽ dedupe dựa trên event_id
        if (config.isThankYouPage && config.orderData && config.thankYouEvent) {
            trackThankYouPageEvent(config.orderData, config.thankYouEvent);
        }
    }
    
    /**
     * Set session cookie for funnel tracking
     */
    function setSessionCookie() {
        // Check if cookie already exists
        if (getCookie('smkt_session_id')) {
            return;
        }
        
        // Generate session ID
        var sessionId = 'smkt_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
        
        // Set cookie for 24 hours (same day session)
        var expires = new Date();
        expires.setTime(expires.getTime() + (24 * 60 * 60 * 1000));
        document.cookie = 'smkt_session_id=' + sessionId + ';expires=' + expires.toUTCString() + ';path=/;SameSite=Lax';
    }
    
    /**
     * Get cookie value
     */
    function getCookie(name) {
        var match = document.cookie.match(new RegExp('(^| )' + name + '=([^;]+)'));
        return match ? match[2] : null;
    }

    /**
     * Generate unique event ID
     */
    function generateEventId() {
        return 'smkt_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
    }

    /**
     * Track event via Pixel
     * Returns true if sent successfully
     */
    function trackPixelEvent(eventName, customData, eventId) {
        if (typeof fbq === 'undefined') {
            console.warn('SMKT Meta: fbq not defined, skipping Pixel tracking');
            return false;
        }

        var params = customData || {};
        
        // Add eventID for deduplication
        if (eventId) {
            params.eventID = eventId;
        }

        fbq('track', eventName, params);
        
        console.log('SMKT Meta Pixel:', eventName, params);
        
        return true;
    }
    
    /**
     * Log event to server database
     * @param pixelSent - true nếu đã gửi qua Pixel
     */
    function logEventToServer(eventName, customData, eventId, pixelSent) {
        $.ajax({
            url: config.ajaxUrl,
            type: 'POST',
            data: {
                action: 'smkt_log_pixel_event',
                nonce: config.nonce,
                event_name: eventName,
                event_id: eventId,
                custom_data: JSON.stringify(customData),
                source_url: window.location.href,
                pixel_sent: pixelSent ? 1 : 0
            },
            success: function(response) {
                console.log('SMKT Meta Log:', eventName, response);
            },
            error: function(xhr, status, error) {
                console.error('SMKT Meta Log Error:', error);
            }
        });
    }

    /**
     * Send event via CAPI (AJAX)
     */
    function sendCAPIEvent(eventName, customData, eventId, callback) {
        $.ajax({
            url: config.ajaxUrl,
            type: 'POST',
            data: {
                action: 'smkt_meta_capi_event',
                nonce: config.nonce,
                event_name: eventName,
                event_id: eventId,
                custom_data: JSON.stringify(customData),
                event_source_url: window.location.href
            },
            success: function(response) {
                console.log('SMKT Meta CAPI:', eventName, response);
                if (callback) callback(response);
            },
            error: function(xhr, status, error) {
                console.error('SMKT Meta CAPI Error:', error);
                if (callback) callback({ success: false, error: error });
            }
        });
    }

    /**
     * Track event (both Pixel and CAPI based on settings)
     */
    function trackEvent(eventName, customData, forceNew) {
        var eventKey = eventName + '_' + JSON.stringify(customData);
        
        // Prevent duplicate sends in same session
        if (!forceNew && tracker.sentEvents[eventKey]) {
            console.log('SMKT Meta: Event already sent', eventName);
            return;
        }

        var eventId = generateEventId();
        
        // Mark as sent
        tracker.sentEvents[eventKey] = eventId;
        
        var pixelSent = false;

        // Send via Pixel if enabled
        if (config.enablePixel) {
            pixelSent = trackPixelEvent(eventName, customData, eventId);
        }
        
        // Log event to database (for report)
        logEventToServer(eventName, customData, eventId, pixelSent);

        // Send via CAPI if enabled
        if (config.enableCapi) {
            sendCAPIEvent(eventName, customData, eventId);
        }
    }

    /**
     * Track PageView
     */
    function trackPageView() {
        trackEvent('PageView', {});
    }

    /**
     * Setup ViewContent tracking with scroll and time conditions
     */
    function setupViewContentTracking() {
        var scrollThreshold = config.viewContentScrollPercent || 50;
        var timeThreshold = (config.viewContentTimeSeconds || 10) * 1000;

        // Track scroll
        $(window).on('scroll.smktMeta', function() {
            var scrollTop = $(window).scrollTop();
            var docHeight = $(document).height();
            var winHeight = $(window).height();
            var scrollPercent = Math.round((scrollTop / (docHeight - winHeight)) * 100);

            if (scrollPercent > tracker.maxScrollPercent) {
                tracker.maxScrollPercent = scrollPercent;
            }

            checkViewContentConditions(scrollThreshold, timeThreshold);
        });

        // Check time periodically
        var timeCheckInterval = setInterval(function() {
            checkViewContentConditions(scrollThreshold, timeThreshold);
            
            if (tracker.viewContentSent) {
                clearInterval(timeCheckInterval);
            }
        }, 1000);

        // Also check on visibility change
        document.addEventListener('visibilitychange', function() {
            if (!document.hidden) {
                checkViewContentConditions(scrollThreshold, timeThreshold);
            }
        });
    }

    /**
     * Check if ViewContent conditions are met
     */
    function checkViewContentConditions(scrollThreshold, timeThreshold) {
        if (tracker.viewContentSent) {
            return;
        }

        var timeOnPage = Date.now() - tracker.pageLoadTime;
        var scrollMet = tracker.maxScrollPercent >= scrollThreshold;
        var timeMet = timeOnPage >= timeThreshold;

        if (scrollMet && timeMet) {
            tracker.viewContentSent = true;
            trackViewContent();
            $(window).off('scroll.smktMeta');
        }
    }

    /**
     * Track ViewContent
     */
    function trackViewContent() {
        if (!config.productData) {
            return;
        }

        var customData = {
            content_ids: config.productData.content_ids,
            content_name: config.productData.content_name,
            content_type: config.productData.content_type,
            content_category: config.productData.content_category || '',
            value: config.productData.value,
            currency: config.currency
        };

        trackEvent('ViewContent', customData);
    }

    /**
     * Setup AddToCart tracking
     */
    function setupAddToCartTracking() {
        // Single product add to cart
        $(document).on('click', '.single_add_to_cart_button:not(.disabled)', function(e) {
            var $btn = $(this);
            var $form = $btn.closest('form.cart');
            
            // Skip if variations not selected
            if ($btn.hasClass('wc-variation-selection-needed')) {
                return;
            }

            var quantity = parseInt($form.find('input.qty').val()) || 1;
            
            // Use product data from config
            if (config.productData) {
                trackAddToCart(config.productData, quantity);
            }
        });

        // Archive/shop page AJAX add to cart
        $(document).on('click', '.add_to_cart_button:not(.single_add_to_cart_button)', function(e) {
            var $btn = $(this);
            var productId = $btn.data('product_id');
            var quantity = parseInt($btn.data('quantity')) || 1;
            
            // Get data from attributes
            var productData = {
                content_ids: [$btn.data('smkt-content-id') || String(productId)],
                content_name: $btn.data('smkt-product-name') || '',
                content_type: 'product',
                value: parseFloat($btn.data('smkt-product-price')) || 0,
                currency: config.currency
            };

            trackAddToCart(productData, quantity);
        });

        // WooCommerce AJAX add to cart success
        $(document.body).on('added_to_cart', function(e, fragments, cart_hash, $button) {
            // Event already tracked on click, skip
        });

        // Buy Now buttons
        $(document).on('click', '.buy-now, .buy_now, .btn-buy-now, [data-buy-now]', function() {
            tracker.isBuyNow = true;
            
            if (config.productData) {
                var quantity = parseInt($('input.qty').val()) || 1;
                trackAddToCart(config.productData, quantity);
            }
        });
    }

    /**
     * Track AddToCart
     */
    function trackAddToCart(productData, quantity) {
        quantity = quantity || 1;

        var customData = {
            content_ids: productData.content_ids,
            content_name: productData.content_name,
            content_type: 'product',
            value: productData.value * quantity,
            currency: config.currency,
            contents: [{
                id: productData.content_ids[0],
                quantity: quantity,
                item_price: productData.value
            }],
            num_items: quantity
        };

        if (productData.content_category) {
            customData.content_category = productData.content_category;
        }

        trackEvent('AddToCart', customData, true);
    }

    /**
     * Track InitiateCheckout on checkout page (when option is OFF)
     * cartData comes from SMKT_Helper::get_cart_data()
     */
    function trackInitiateCheckoutOnCheckoutPage(cartData) {
        var customData = {
            content_ids: cartData.content_ids || [],
            contents: cartData.contents || [],
            content_type: 'product',
            value: cartData.value || 0,
            currency: config.currency,
            num_items: cartData.num_items || 0
        };

        trackEvent('InitiateCheckout', customData);
    }
    
    /**
     * Track event on Thank You page (Purchase or InitiateCheckout)
     * This sends via Pixel and/or CAPI based on settings
     * CAPI for Purchase/InitiateCheckout is handled server-side via hooks
     */
    function trackThankYouPageEvent(orderData, eventName) {
        // Check if already sent in this session
        var eventKey = 'thankyou_' + eventName + '_' + orderData.order_id;
        if (tracker.sentEvents[eventKey]) {
            console.log('SMKT Meta: ' + eventName + ' already sent for this order');
            return;
        }
        
        var customData = {
            content_ids: orderData.content_ids || [],
            contents: orderData.contents || [],
            content_type: 'product',
            value: orderData.value || 0,
            currency: config.currency,
            num_items: orderData.num_items || 0,
            order_id: orderData.order_id || ''
        };
        
        // Sử dụng event_id từ server nếu có (để dedupe với CAPI)
        // Nếu không có, generate mới
        var eventId = config.serverEventId || generateEventId();
        
        // Mark as sent
        tracker.sentEvents[eventKey] = eventId;
        
        var pixelSent = false;
        
        // Send via Pixel only if enabled
        if (config.enablePixel) {
            pixelSent = trackPixelEvent(eventName, customData, eventId);
        }
        
        // LUÔN log event để cập nhật pixel_sent status
        // CAPI cho Purchase/InitiateCheckout đã được gửi từ server-side hooks
        // Log này sẽ UPDATE record đã tồn tại (từ CAPI) với pixel_sent status
        logEventToServer(eventName, customData, eventId, pixelSent);
        
        console.log('SMKT Meta: ' + eventName + ' tracked on Thank You page (event_id: ' + eventId + ', pixel: ' + pixelSent + ')', customData);
    }

    // Initialize when DOM ready
    $(document).ready(function() {
        init();
    });

    // Expose functions for external use
    window.smktMetaTracker.trackEvent = trackEvent;
    window.smktMetaTracker.trackAddToCart = trackAddToCart;

})(jQuery);
