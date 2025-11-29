# SMKT Ads Tracking

**SMKT Ads Tracking** là plugin WordPress hỗ trợ tracking chuyển đổi chuyên sâu cho Meta (Facebook) Pixel và Conversion API (CAPI). Plugin giúp tối ưu hóa dữ liệu quảng cáo bằng cách kết hợp tracking trình duyệt và server-side, đồng thời loại bỏ trùng lặp (deduplication) và lọc bot.

## 🚀 Tính năng nổi bật

*   **Meta Pixel & CAPI Integration:** Tích hợp song song cả Pixel (Browser-side) và Conversion API (Server-side) để đảm bảo không bỏ sót sự kiện nào (do chặn quảng cáo, lỗi mạng, iOS 14+, v.v.).
*   **Cơ chế Deduplication (Khử trùng lặp):** Sử dụng `event_id` duy nhất để Meta có thể nhận diện và gộp các sự kiện trùng lặp từ Pixel và CAPI, giúp báo cáo chính xác hơn.
*   **Bot Detection (Phát hiện Bot):** Tự động phát hiện và loại bỏ các sự kiện được kích hoạt bởi bot (Googlebot, Bingbot, SEO tools, v.v.) để làm sạch dữ liệu pixel.
*   **Hỗ trợ WooCommerce:** Tự động tracking các sự kiện thương mại điện tử chuẩn:
    *   ViewContent (Xem sản phẩm)
    *   AddToCart (Thêm vào giỏ)
    *   InitiateCheckout (Bắt đầu thanh toán)
    *   Purchase (Mua hàng thành công)
*   **Dashboard báo cáo:** Xem thống kê các sự kiện đã gửi qua CAPI ngay trong admin WordPress.

## 📦 Yêu cầu hệ thống

*   WordPress 5.0 trở lên
*   PHP 7.4 trở lên
*   WooCommerce 5.0 trở lên (để tracking ecommerce)

## 🔧 Cài đặt

1.  Tải file `.zip` của plugin.
2.  Truy cập Admin WordPress -> **Plugins** -> **Add New** -> **Upload Plugin**.
3.  Chọn file và cài đặt, sau đó kích hoạt plugin.

## ⚙️ Cấu hình

Truy cập menu **SMKT Ads Tracking** trong trang quản trị WordPress:

1.  **Pixel ID:** Nhập ID của Meta Pixel.
2.  **Access Token:** Nhập Access Token của Conversion API (lấy trong Events Manager -> Settings -> Generate Access Token).
3.  **Test Event Code:** (Tùy chọn) Nhập mã test (ví dụ: `TEST12345`) để kiểm tra sự kiện trong tab "Test Events" của Meta.

## 🗺️ Lộ trình phát triển (Roadmap)

*   [x] Meta Pixel & CAPI
*   [x] Deduplication
*   [x] Bot Detection
*   [ ] Google Ads Conversion Tracking
*   [ ] TikTok Ads Pixel & Events API
*   [ ] Báo cáo nâng cao

## 🤝 Đóng góp

Dự án được phát triển bởi **Sơn Marketing**. Mọi đóng góp và báo lỗi vui lòng tạo Issue hoặc Pull Request trên GitHub.

## 📄 License

GPL v2 or later.
