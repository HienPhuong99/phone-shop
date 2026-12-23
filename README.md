# phuonghihi

Website bán iPhone cũ cho một cửa hàng nhỏ, làm bằng Laravel: khách xem máy, đặt hàng không cần tài khoản, trả tiền khi nhận hoặc qua VNPay; cửa hàng quản lý mọi thứ ở trang quản trị. Mã nguồn dùng lại được cho cửa hàng khác (xem [Đổi thương hiệu](docs/doi-thuong-hieu.md)).

> **In English:** A phone shop built with Laravel 13, Blade, Alpine.js and Tailwind CSS.
> It covers the catalogue, cart, guest checkout, VNPay (Vietnam's payment gateway) and a full admin panel.
> Built with AI help and backed by more than 500 automated tests. The prices and orders shown are sample data.

**[Xem thử giao diện](https://hienphuong99.github.io/phone-shop/)** (bản tĩnh: xem được các trang, không đặt hàng và không vào quản trị được).

| Trang chủ | Trang sản phẩm |
|---|---|
| ![Trang chủ trên máy tính](docs/images/trang-chu.jpg) | ![Trang sản phẩm iPhone 14 Pro](docs/images/san-pham.jpg) |

| Sản phẩm trên điện thoại | Thanh toán trên điện thoại |
|---|---|
| <img src="docs/images/dt-san-pham.jpg" width="300" alt="Trang sản phẩm trên điện thoại"> | <img src="docs/images/dt-thanh-toan.jpg" width="300" alt="Trang thanh toán trên điện thoại"> |

| Quản trị: tổng quan | Quản trị: chi tiết đơn |
|---|---|
| ![Trang tổng quan quản trị](docs/images/quan-tri.jpg) | ![Chi tiết một đơn hàng trong quản trị](docs/images/don-hang.jpg) |

Trang sửa sản phẩm: [xem ảnh](docs/images/sua-san-pham.jpg). Đơn hàng và doanh thu trong ảnh là dữ liệu mẫu.

## Tính năng

**Khách hàng**
- Xem máy theo dòng, lọc theo giá, dung lượng, màu; tìm kiếm có gợi ý
- Chọn màu và dung lượng, giá và số máy còn lại đổi theo
- So sánh tối đa 3 máy, danh sách yêu thích, máy đã xem gần đây
- Giỏ hàng cho cả khách chưa đăng nhập, tự gộp khi đăng nhập
- Đặt hàng không cần tài khoản, mã giảm giá, trả tiền khi nhận hoặc qua VNPay
- Tra cứu đơn bằng mã đơn và số điện thoại; khách có tài khoản xem lại được mọi đơn
- Đánh giá sản phẩm, chỉ dành cho người đã mua và nhận hàng
- Tin tức, thu cũ đổi mới, các trang chính sách

**Quản trị** (`/admin`)
- Sản phẩm, phiên bản, ảnh, danh mục, thương hiệu, dòng máy
- Đơn hàng, khách hàng, mã giảm giá, đánh giá, bài viết, thông báo đầu trang
- Tổng quan: doanh thu, đơn mới, máy sắp hết, cảnh báo cài đặt còn để mẫu trên web thật
- Email báo cửa hàng khi có đơn mới; email báo khách có tài khoản khi đặt hàng và khi đơn đổi trạng thái

**Phần kỹ thuật đáng xem**
- Hai người cùng mua chiếc máy cuối: đơn được tạo trong transaction, khoá dòng tồn kho và kiểm lại số lượng trước khi trừ ([CheckoutController](app/Http/Controllers/CheckoutController.php))
- Giá luôn lấy từ cơ sở dữ liệu, không tin số trình duyệt gửi lên
- VNPay: chỉ callback từ máy chủ VNPay, đúng chữ ký HMAC-SHA512 và đúng số tiền, mới tự ghi đơn đã trả; gọi lặp lại không xử lý hai lần ([VnpayController](app/Http/Controllers/VnpayController.php))
- Đơn VNPay bỏ dở quá 30 phút tự huỷ và trả máy về kho
- Khách không xem được giỏ hàng hay đơn của người khác; trang quản trị có lớp kiểm quyền riêng

## Công nghệ

Laravel 13 (PHP 8.3 trở lên), MySQL hoặc SQLite, Blade, Tailwind CSS, Alpine.js, Chart.js, Vite, PHPUnit, Playwright.

## Cách làm dự án

<!-- CHỦ DỰ ÁN XÁC NHẬN: câu "Mình quyết định..." dưới đây. Viết lại bằng lời của bạn, chỉ giữ điều đúng. -->

- **Có dùng AI.** Phần lớn mã nguồn được viết cùng Claude Code; giai đoạn đầu có dùng thêm Gemini (trong Antigravity). Lịch sử commit ghi rõ: hầu hết commit có dòng đồng tác giả là Claude.
- **Phần của mình.** Mình quyết định cửa hàng bán gì, điều khoản ra sao (máy cũ xách tay, 1 đổi 1 trong 12 tháng, miễn phí giao hàng), tính năng nào làm và tính năng nào bỏ.
- **Cách kiểm tra.** Hơn 500 test tự động, chạy cả trên SQLite lẫn MySQL; vài test Playwright bấm thử trên trình duyệt thật; nhiều đợt rà soát riêng về bảo mật, thanh toán và giao diện.
- **Một lỗi thật đã sửa.** Khách đặt hàng ở tab này và thêm giỏ ở tab kia cùng lúc thì trên MySQL một trong hai bị trang lỗi 500, vì hai thao tác khoá dữ liệu theo thứ tự ngược nhau. SQLite không khoá từng dòng nên không lộ lỗi này. Cách sửa là cho cả hai khoá theo cùng một thứ tự, kèm test (commit `ace0259`).
- **Nguồn tham khảo.** Thiết kế ban đầu lấy ý tưởng từ tam300.com. Giá trong dữ liệu mẫu tham khảo từ trang đó, không phải giá bán thật.

## Cài trên máy

Cần PHP 8.3+ (bật `curl`, `fileinfo`, `gd`, `mbstring`, `openssl`, `pdo_sqlite`, `zip`), Composer và Node.js 22+. Không cần cài MySQL.

```bash
git clone https://github.com/HienPhuong99/phone-shop.git
cd phone-shop
composer setup
php artisan db:seed
php artisan storage:link
php artisan serve
```

Mở <http://localhost:8000>. `composer setup` cài thư viện, tạo `.env`, tạo cơ sở dữ liệu SQLite và build giao diện. `db:seed` nạp máy, bài viết mẫu và tài khoản quản trị `admin@phoneshop.test` / `password` (mật khẩu này chỉ dùng ở máy local). `storage:link` để ảnh tải lên hiện được. Muốn tải ảnh lớn hơn 2 MB thì tăng `upload_max_filesize` và `post_max_size` trong `php.ini`.

**Dùng MySQL:** trước khi chạy `composer setup`, chép `.env.example` thành `.env`, đổi `DB_CONNECTION=mysql`, bỏ dấu `#` ở các dòng `DB_...` bên dưới, điền thông tin và tạo sẵn cơ sở dữ liệu trống.

**Thử VNPay (không bắt buộc):** đăng ký tại [sandbox.vnpayment.vn](https://sandbox.vnpayment.vn), điền `VNPAY_TMN_CODE` và `VNPAY_HASH_SECRET` vào `.env`. Để trống thì trang thanh toán chỉ có trả tiền khi nhận hàng. Để đơn chuyển sang "Đã thanh toán", VNPay phải gọi được về máy bạn: chạy `ngrok http 8000` rồi khai báo IPN URL `https://<địa-chỉ-ngrok>/vnpay/ipn` ở trang sandbox.

## Chạy test

```bash
php artisan test
```

Test trình duyệt cần web đang chạy ở cổng 8000 và đã có dữ liệu mẫu:

```bash
npx playwright install chromium webkit
npx playwright test
```

## Đưa lên mạng, đổi thành cửa hàng khác

- [DEPLOY.md](DEPLOY.md): đưa lên Railway, cho bản demo hoặc cho cửa hàng thật
- [docs/doi-thuong-hieu.md](docs/doi-thuong-hieu.md): đổi tên, màu, logo và điều khoản cho một cửa hàng khác

## Cấu trúc thư mục

```
app/Http/Controllers/          Trang khách: giỏ hàng, thanh toán, đơn hàng, VNPay
app/Http/Controllers/Admin/    Trang quản trị
app/Services/                  Giỏ hàng, VNPay, phí giao, xử lý ảnh
resources/views/               Giao diện Blade
routes/web.php, routes/admin.php
scripts/                       Script vẽ ảnh bài viết, ảnh chia sẻ, ảnh máy
tests/Feature/, tests/Unit/    Test PHPUnit
tests/*.spec.ts                Test Playwright
```

## Sơ đồ dữ liệu

```mermaid
erDiagram
    USERS |o--o{ ADDRESSES : "lưu"
    USERS |o--o{ ORDERS : "đặt (khách vãng lai: không có user)"
    USERS |o--o| CARTS : "có"
    USERS ||--o{ REVIEWS : "viết"
    USERS ||--o{ WISHLISTS : "yêu thích"
    CATEGORIES |o--o{ CATEGORIES : "danh mục con"
    CATEGORIES ||--o{ PRODUCTS : "gồm"
    BRANDS ||--o{ PRODUCTS : "gồm"
    PRODUCT_SERIES ||--o{ PRODUCTS : "gồm"
    PRODUCTS ||--o{ PRODUCT_VARIANTS : "màu, dung lượng, giá, tồn kho"
    PRODUCTS ||--o{ PRODUCT_IMAGES : "có"
    PRODUCTS ||--o{ REVIEWS : "nhận"
    PRODUCTS ||--o{ WISHLISTS : "nằm trong"
    CARTS ||--o{ CART_ITEMS : "gồm"
    PRODUCT_VARIANTS ||--o{ CART_ITEMS : "được chọn"
    PRODUCTS |o--o{ ORDER_ITEMS : "được mua"
    PRODUCT_VARIANTS |o--o{ ORDER_ITEMS : "được mua"
    ADDRESSES |o--o{ ORDERS : "giao tới"
    ORDERS ||--o{ ORDER_ITEMS : "gồm (tên và giá lúc mua)"
    ORDERS ||--o| PAYMENTS : "có"
    ORDER_ITEMS |o--o| REVIEWS : "được đánh giá"
```

Bảng `coupons`, `posts` và `announcements` đứng riêng, không có khoá ngoại.
