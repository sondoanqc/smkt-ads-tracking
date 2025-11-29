/**
 * SMKT Meta Tracking - Admin Scripts
 */

(function($) {
    'use strict';

    var adminConfig = window.smktMetaAdmin || {};

    $(document).ready(function() {
        
        // ========================================
        // SMKT Intro Banner
        // ========================================
        
        // Close banner (just hide for this session, will show again on next page load)
        $('#smkt-intro-close').on('click', function() {
            $('#smkt-intro-banner').addClass('smkt-hidden');
        });
        
        // Copy promo code
        $('#smkt-copy-code, #smkt-promo-code').on('click', function() {
            var code = 'PLG25';
            var $btn = $('#smkt-copy-code');
            
            // Copy to clipboard
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(code).then(function() {
                    showCopySuccess($btn);
                });
            } else {
                // Fallback for older browsers
                var $temp = $('<input>');
                $('body').append($temp);
                $temp.val(code).select();
                document.execCommand('copy');
                $temp.remove();
                showCopySuccess($btn);
            }
        });
        
        function showCopySuccess($btn) {
            $btn.addClass('copied');
            $btn.find('.dashicons').removeClass('dashicons-clipboard').addClass('dashicons-yes');
            
            setTimeout(function() {
                $btn.removeClass('copied');
                $btn.find('.dashicons').removeClass('dashicons-yes').addClass('dashicons-clipboard');
            }, 2000);
        }
        
        // ========================================
        // Check for Plugin Updates
        // ========================================
        
        checkPluginUpdate();
        
        function checkPluginUpdate() {
            var $notice = $('#smkt-update-notice');
            
            console.log('SMKT: Checking for updates...', adminConfig.ajaxUrl);
            
            // Gọi qua AJAX để tránh CORS
            $.ajax({
                url: adminConfig.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'smkt_check_plugin_update',
                    nonce: adminConfig.nonce
                },
                timeout: 10000,
                success: function(response) {
                    console.log('SMKT Update Response:', response);
                    
                    if (response.success && response.data && response.data.show) {
                        var type = response.data.type || 'info';
                        
                        // Thêm class theo type
                        $notice.removeClass('notice-info notice-warning notice-critical')
                               .addClass('notice-' + type);
                        
                        $notice.find('.smkt-update-message').html(response.data.message);
                        $notice.slideDown();
                    }
                },
                error: function(xhr, status, error) {
                    console.log('SMKT Update Error:', status, error);
                }
            });
        }
        
        // Close update notice
        $('.smkt-update-close').on('click', function() {
            $('#smkt-update-notice').slideUp();
        });
        
        // ========================================
        // Clear Logs Button
        // ========================================
        
        $('#smkt-clear-logs').on('click', function() {
            if (!confirm('Bạn có chắc muốn xóa TẤT CẢ dữ liệu tracking? Hành động này không thể hoàn tác!')) {
                return;
            }
            
            var $btn = $(this);
            var $spinner = $('#smkt-clear-spinner');
            var $result = $('#smkt-clear-result');
            
            $btn.prop('disabled', true);
            $spinner.addClass('is-active');
            $result.text('');
            
            $.ajax({
                url: adminConfig.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'smkt_clear_all_logs',
                    nonce: adminConfig.nonce
                },
                success: function(response) {
                    $spinner.removeClass('is-active');
                    $btn.prop('disabled', false);
                    
                    if (response.success) {
                        $result.css('color', 'green').text('✓ ' + response.data.message);
                        // Reload sau 2s để cập nhật thống kê
                        setTimeout(function() {
                            location.reload();
                        }, 2000);
                    } else {
                        $result.css('color', 'red').text('✗ ' + (response.data.message || 'Có lỗi xảy ra'));
                    }
                },
                error: function() {
                    $spinner.removeClass('is-active');
                    $btn.prop('disabled', false);
                    $result.css('color', 'red').text('✗ Lỗi kết nối');
                }
            });
        });
        
        // ========================================
        // Facebook Pixel SDK
        // ========================================
        
        // Load Facebook Pixel SDK nếu có (cho trang Test Event)
        if (adminConfig.loadPixelSdk && adminConfig.loadPixelSdk.length > 0) {
            try {
                eval(adminConfig.loadPixelSdk);
                console.log('SMKT Meta: Facebook Pixel SDK loaded for testing');
            } catch (e) {
                console.error('SMKT Meta: Failed to load Pixel SDK', e);
            }
        }
        
        // Init Select2 cho product search (Test Event page)
        if ($.fn.select2 && $('#test-product-id').length) {
            $('#test-product-id').select2({
                placeholder: '-- Tìm và chọn sản phẩm --',
                allowClear: true,
                minimumInputLength: 0,
                ajax: {
                    url: adminConfig.ajaxUrl,
                    dataType: 'json',
                    delay: 300,
                    data: function(params) {
                        return {
                            action: 'smkt_meta_search_products',
                            nonce: adminConfig.nonce,
                            search: params.term || '',
                            page: params.page || 1
                        };
                    },
                    processResults: function(data, params) {
                        params.page = params.page || 1;
                        return {
                            results: data.results,
                            pagination: data.pagination
                        };
                    },
                    cache: true
                },
                templateResult: formatProductResult,
                templateSelection: formatProductSelection
            });
        }
        
        // Init Select2 cho Funnel page
        if ($.fn.select2 && $('#funnel-product-id').length) {
            $('#funnel-product-id').select2({
                placeholder: '-- Tất cả sản phẩm --',
                allowClear: true,
                minimumInputLength: 0,
                ajax: {
                    url: adminConfig.ajaxUrl,
                    dataType: 'json',
                    delay: 300,
                    data: function(params) {
                        return {
                            action: 'smkt_meta_search_products',
                            nonce: adminConfig.nonce,
                            search: params.term || '',
                            page: params.page || 1
                        };
                    },
                    processResults: function(data, params) {
                        params.page = params.page || 1;
                        return {
                            results: data.results,
                            pagination: data.pagination
                        };
                    },
                    cache: true
                },
                templateResult: formatProductResult,
                templateSelection: formatProductSelection
            });
        }
        
        // Format product result với hình ảnh
        function formatProductResult(product) {
            if (product.loading) {
                return $('<span>Đang tải...</span>');
            }
            
            if (!product.id) {
                return product.text;
            }
            
            var $container = $(
                '<div class="product-result">' +
                    '<div style="display: flex; align-items: center; gap: 10px;">' +
                        (product.image ? '<img src="' + product.image + '" style="width: 40px; height: 40px; object-fit: cover; border-radius: 4px;">' : '<span style="width: 40px; height: 40px; background: #f0f0f0; display: inline-block; border-radius: 4px;"></span>') +
                        '<div>' +
                            '<strong>' + product.title + '</strong><br>' +
                            '<small style="color: #666;">ID: ' + product.id + (product.price ? ' | Giá: ' + Number(product.price).toLocaleString('vi-VN') + 'đ' : '') + '</small>' +
                        '</div>' +
                    '</div>' +
                '</div>'
            );
            
            return $container;
        }
        
        // Format selected product
        function formatProductSelection(product) {
            if (!product.id) {
                return product.text;
            }
            return product.title ? product.title + ' (#' + product.id + ')' : product.text;
        }

        // Test Event Form
        $('#smkt-test-event-form').on('submit', function(e) {
            e.preventDefault();

            var $btn = $('#btn-send-test');
            var $result = $('#test-result');
            var $resultContent = $('#test-result-content');

            var eventName = $('#test-event-name').val();
            var sendPixel = $('input[name="send_pixel"]').is(':checked');
            var sendCapi = $('input[name="send_capi"]').is(':checked');
            var productId = $('#test-product-id').val();

            $btn.prop('disabled', true).text(adminConfig.strings.testing);

            $.ajax({
                url: adminConfig.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'smkt_meta_test_event',
                    nonce: adminConfig.nonce,
                    event_name: eventName,
                    send_pixel: sendPixel,
                    send_capi: sendCapi,
                    product_id: productId
                },
                success: function(response) {
                    $result.show();
                    
                    if (response.success) {
                        $resultContent.html(formatJSON(response.data));
                        
                        // If pixel is enabled, send via browser
                        if (sendPixel && response.data.pixel) {
                            if (typeof fbq !== 'undefined') {
                                var pixelData = response.data.pixel;
                                fbq('track', pixelData.event_name, pixelData.custom_data, {
                                    eventID: pixelData.event_id
                                });
                                $resultContent.append('\n\n✅ Pixel event đã gửi qua browser (Trình duyệt)');
                                $resultContent.append('\n⚠️ Lưu ý: Pixel browser KHÔNG hỗ trợ Test Event Code.');
                                $resultContent.append('\n   → Event sẽ hiển thị trong tab "Tổng quan" hoặc "Sự kiện" (không phải "Thử nghiệm sự kiện")');
                                $resultContent.append('\n   → Để test Pixel hiển thị trong "Thử nghiệm sự kiện", hãy truy cập website thực và thực hiện hành động.');
                            } else {
                                $resultContent.append('\n\n⚠️ Không thể gửi Pixel: Facebook SDK chưa được load. Vui lòng kiểm tra Pixel ID đã được cấu hình.');
                            }
                        }
                    } else {
                        $resultContent.html('❌ Error: ' + (response.data ? response.data.message : 'Unknown error'));
                    }
                },
                error: function(xhr, status, error) {
                    $result.show();
                    $resultContent.html('❌ AJAX Error: ' + error);
                },
                complete: function() {
                    $btn.prop('disabled', false).html('<span class="dashicons dashicons-controls-play" style="margin-top: 4px;"></span> Gửi Test Event');
                }
            });
        });

        // Check Connection
        $('#btn-check-connection').on('click', function() {
            var $btn = $(this);
            var $result = $('#connection-result');
            var $resultContent = $('#connection-result-content');

            $btn.prop('disabled', true).text('Đang kiểm tra...');

            $.ajax({
                url: adminConfig.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'smkt_meta_check_connection',
                    nonce: adminConfig.nonce
                },
                success: function(response) {
                    $result.show();
                    
                    if (response.success) {
                        var info = '✅ ' + response.data.message + '\n\n';
                        info += '📊 Events received: ' + (response.data.events_received || 0) + '\n';
                        if (response.data.fbtrace_id) {
                            info += '🔗 Trace ID: ' + response.data.fbtrace_id + '\n';
                        }
                        
                        // Cảnh báo nếu không có Test Code
                        if (!response.data.has_test_code) {
                            info += '\n⚠️ CẢNH BÁO: Chưa cấu hình Test Event Code!';
                            info += '\n   → Event vừa gửi được tính như event THẬT (không phải test)';
                            info += '\n   → Để test mà không ảnh hưởng data, hãy nhập Test Event Code trong Cài đặt';
                        } else {
                            info += '\n✅ Đang dùng Test Event Code - Event chỉ hiển thị trong tab "Thử nghiệm sự kiện"';
                        }
                        
                        $resultContent.html(info);
                    } else {
                        $resultContent.html('❌ ' + response.data.message + '\n\n' + formatJSON(response.data.error || ''));
                    }
                },
                error: function(xhr, status, error) {
                    $result.show();
                    $resultContent.html('❌ AJAX Error: ' + error);
                },
                complete: function() {
                    $btn.prop('disabled', false).html('<span class="dashicons dashicons-admin-links" style="margin-top: 4px;"></span> Kiểm tra kết nối');
                }
            });
        });

        // Show/hide product ID field based on event type
        $('#test-event-name').on('change', function() {
            var val = $(this).val();
            if (val === 'ViewContent' || val === 'AddToCart' || val === 'InitiateCheckout') {
                $('#test-product-row').show();
            } else {
                $('#test-product-row').hide();
            }
        }).trigger('change');

        // Toggle password visibility for access token
        var $tokenField = $('#smkt_meta_access_token');
        if ($tokenField.length) {
            var $toggleBtn = $('<button type="button" class="button" style="margin-left: 10px;">Hiện</button>');
            $tokenField.after($toggleBtn);
            
            $toggleBtn.on('click', function() {
                if ($tokenField.attr('type') === 'password') {
                    $tokenField.attr('type', 'text');
                    $(this).text('Ẩn');
                } else {
                    $tokenField.attr('type', 'password');
                    $(this).text('Hiện');
                }
            });
        }
        
        // Handle Purchase / InitiateCheckout toggle
        var $purchaseCheckbox = $('#smkt_enable_purchase');
        var $initiateCheckoutCheckbox = $('#smkt_enable_initiatecheckout');
        var $orderCompleteToggle = $('#smkt_order_complete_as_initiatecheckout');
        
        if ($orderCompleteToggle.length) {
            // When toggle changes
            $orderCompleteToggle.on('change', function() {
                if ($(this).is(':checked')) {
                    // Using InitiateCheckout for order completion
                    // Tự động tắt Purchase và bật InitiateCheckout
                    $purchaseCheckbox.prop('checked', false).prop('disabled', true);
                    $initiateCheckoutCheckbox.prop('checked', true);
                } else {
                    // Using Purchase for order completion (default)
                    // Chỉ enable Purchase, KHÔNG tự động bật
                    $purchaseCheckbox.prop('disabled', false);
                }
            });
            
            // Initialize on page load - chỉ xử lý disable state, không thay đổi checked
            if ($orderCompleteToggle.is(':checked')) {
                $purchaseCheckbox.prop('disabled', true);
            }
        }

        // Force Process Queue
        $('#btn-force-process-queue').on('click', function() {
            var $btn = $(this);
            var originalText = $btn.html();

            $btn.prop('disabled', true).text('Đang xử lý...');

            $.ajax({
                url: adminConfig.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'smkt_meta_force_process_queue',
                    nonce: adminConfig.nonce
                },
                success: function(response) {
                    if (response.success) {
                        alert('✅ ' + response.data.message + '\nĐã xử lý: ' + response.data.processed + ' events');
                        // Reload page to update stats
                        location.reload();
                    } else {
                        alert('❌ ' + (response.data ? response.data.message : 'Lỗi'));
                    }
                },
                error: function(xhr, status, error) {
                    alert('❌ Lỗi: ' + error);
                },
                complete: function() {
                    $btn.prop('disabled', false).html(originalText);
                }
            });
        });

        // Date range shortcuts for Report page
        $('.smkt-date-btn').on('click', function() {
            var range = $(this).data('range');
            var today = new Date();
            var fromDate, toDate;
            
            // Reset to today for toDate by default
            toDate = formatDate(today);
            
            switch (range) {
                case 'today':
                    fromDate = formatDate(today);
                    break;
                    
                case 'yesterday':
                    var yesterday = new Date(today);
                    yesterday.setDate(yesterday.getDate() - 1);
                    fromDate = formatDate(yesterday);
                    toDate = formatDate(yesterday);
                    break;
                    
                case '7days':
                    var sevenDaysAgo = new Date(today);
                    sevenDaysAgo.setDate(sevenDaysAgo.getDate() - 6);
                    fromDate = formatDate(sevenDaysAgo);
                    break;
                    
                case '30days':
                    var thirtyDaysAgo = new Date(today);
                    thirtyDaysAgo.setDate(thirtyDaysAgo.getDate() - 29);
                    fromDate = formatDate(thirtyDaysAgo);
                    break;
                    
                case 'this_month':
                    fromDate = formatDate(new Date(today.getFullYear(), today.getMonth(), 1));
                    break;
                    
                case 'last_month':
                    var lastMonthStart = new Date(today.getFullYear(), today.getMonth() - 1, 1);
                    var lastMonthEnd = new Date(today.getFullYear(), today.getMonth(), 0);
                    fromDate = formatDate(lastMonthStart);
                    toDate = formatDate(lastMonthEnd);
                    break;
            }
            
            // Update form fields
            $('#smkt-date-from').val(fromDate);
            $('#smkt-date-to').val(toDate);
            
            // Highlight active button
            $('.smkt-date-btn').removeClass('button-primary');
            $(this).addClass('button-primary');
            
            // Auto submit form
            $('#smkt-report-filter-form').submit();
        });
        
        // Format date to YYYY-MM-DD
        function formatDate(date) {
            var year = date.getFullYear();
            var month = String(date.getMonth() + 1).padStart(2, '0');
            var day = String(date.getDate()).padStart(2, '0');
            return year + '-' + month + '-' + day;
        }
        
        // Copy filter URL to clipboard
        $('#smkt-copy-filter-url').on('click', function() {
            var $btn = $(this);
            var url = $('#smkt-filter-url').val();
            
            // Use modern clipboard API
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url).then(function() {
                    showCopySuccess($btn);
                }).catch(function() {
                    fallbackCopy(url, $btn);
                });
            } else {
                fallbackCopy(url, $btn);
            }
        });
        
        function fallbackCopy(text, $btn) {
            var $temp = $('<input>');
            $('body').append($temp);
            $temp.val(text).select();
            document.execCommand('copy');
            $temp.remove();
            showCopySuccess($btn);
        }
        
        function showCopySuccess($btn) {
            var originalHtml = $btn.html();
            $btn.html('<span class="dashicons dashicons-yes" style="margin-top: 3px;"></span> Đã copy!');
            $btn.addClass('button-primary');
            setTimeout(function() {
                $btn.html(originalHtml);
                $btn.removeClass('button-primary');
            }, 2000);
        }

    });

    /**
     * Format JSON for display
     */
    function formatJSON(obj) {
        if (typeof obj === 'string') {
            try {
                obj = JSON.parse(obj);
            } catch (e) {
                return obj;
            }
        }
        return JSON.stringify(obj, null, 2);
    }

})(jQuery);
