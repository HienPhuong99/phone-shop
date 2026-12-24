# Đổi thành cửa hàng khác

Danh sách việc cần làm để dùng mã nguồn này cho một cửa hàng khác. Ví dụ dưới đây đổi thành "Shop ABC". Làm trên một bản sao riêng của repo, đã cài theo phần "Cài trên máy" trong [README](../README.md), và chạy các lệnh trong Git Bash hoặc Terminal, ở thư mục gốc.

## 1. Tên và thông tin cửa hàng

- [ ] Trong `.env` (máy bạn) và trong biến môi trường của server, đặt `APP_NAME="Shop ABC"`. Tên này hiện ở mọi trang, email và dữ liệu gửi Google.
- [ ] Bỏ dấu `#` và điền giá trị thật: `SHOP_PHONE`, `SHOP_EMAIL`, `SHOP_STREET`, `SHOP_DISTRICT`, `SHOP_CITY`, `SHOP_OPENING_HOURS`, `SHOP_OPENING_HOURS_SCHEMA`. Tên trên giấy đăng ký kinh doanh khác tên cửa hàng thì đặt thêm `SHOP_LEGAL_NAME`.
- [ ] Thêm dòng `SHOP_PRICE_RANGE="..."` nếu giá máy không nằm trong khoảng 5.000.000đ - 40.000.000đ (chỉ dùng cho Google).
- [ ] `SHOP_INSTALLMENT=true` chỉ khi cửa hàng thật sự có trả góp 0%; đọc lại trang `/tra-gop` trước khi bật.

## 2. Màu

- [ ] Tìm và thay trong `resources/`, `tailwind.config.js` và `scripts/`:

| Màu cũ | Dùng ở đâu |
|---|---|
| `#0B4174` | màu chính: đầu trang, nút, link, email, trang lỗi |
| `#083150` | nút khi rê chuột, đậm hơn màu chính |
| `#FF6B4A` | màu nhấn |
| `rgba(11, 65, 116` | cột trong biểu đồ doanh thu (cùng màu chính, viết dạng số) |
| `#14528f` | hình trang trí trong ảnh chia sẻ, nhạt hơn màu chính một chút |

Lệnh thay một màu, ví dụ sang xanh lá `#14532D`:

```bash
git grep -lI -i '#0B4174' -- resources tailwind.config.js scripts | xargs sed -i 's/#0B4174/#14532D/gI'
```

(Trên macOS dùng `sed -i ''` và bỏ chữ `I` ở cuối.) Chữ trắng nằm trên màu chính, nên chọn màu đủ đậm.

- [ ] Chạy `npm run build`.
- [ ] Kiểm lại, lệnh này không được in ra gì:

```bash
git grep -niE '#0B4174|#083150|#FF6B4A|#14528f|rgba\(11, ?65' -- resources tailwind.config.js scripts
```

## 3. Logo và ảnh chia sẻ

- [ ] Thay `public/images/logo-icon.svg` bằng logo mới, hình vuông, giữ nguyên tên file. File này dùng cho đầu trang, trang đăng nhập, trang quản trị, trang lỗi và biểu tượng tab.
- [ ] Xoá `public/images/logo.svg`: logo chữ cũ, web không dùng.
- [ ] Vẽ lại biểu tượng tab, biểu tượng iPhone và ảnh hiện ra khi gửi link qua Zalo, Facebook. Lệnh lấy tên từ `.env`:

```bash
npx playwright install chromium
node --env-file=.env scripts/post-covers.mjs icons
```

- [ ] Mở `public/images/og-default.png` xem tên và logo có đúng, có bị cắt không.

## 4. Điều khoản và lời hứa với khách

Mỗi cửa hàng một khác, nên phải đọc và sửa bằng tay. **Chủ cửa hàng duyệt cả 4 trang chính sách trước khi mở bán.**

- [ ] Tìm mọi chỗ có lời hứa, sửa từng chỗ:

```bash
git grep -nE 'xách tay|[0-9]+ tháng|1 đổi 1|[Mm]iễn phí|[0-9]+-[0-9]+ (giờ|ngày)|đồng kiểm|[Hh]oàn tiền|[Tt]hu cũ|kiểm tra kỹ|VAT' -- resources/views app/Notifications
```

- [ ] Đọc cả trang: `resources/views/pages/policies/` (bảo hành, đổi trả, vận chuyển, bảo mật), `about.blade.php`, `services.blade.php`, `trade-in.blade.php` và `home.blade.php`. Đổi số tháng bảo hành thì sửa cả `WARRANTY_MONTHS` trong `app/Models/Order.php`, trang tra cứu bảo hành tính theo số đó.
- [ ] Bán máy mới: trong `resources/views/products/show.blade.php` đổi `UsedCondition` thành `NewCondition`. Dòng này không hiện trên trang nhưng báo Google là máy cũ.
- [ ] Thu cũ đổi mới: giá ước tính là 70%, 55%, 40% giá máy, đặt ở `rate` trong `resources/views/pages/trade-in.blade.php`.
- [ ] Không chỉ bán iPhone: `git grep -n 'iPhone' -- resources/views` rồi sửa câu chữ.

## 5. Phí giao hàng

Mặc định miễn phí toàn quốc. Nếu có thu phí:

- [ ] Đặt số tiền ở `FEE` trong `app/Services/ShippingService.php` (một mức cho cả nước).
- [ ] Sửa mọi câu "miễn phí" tìm được ở bước 4. Riêng các dòng `shipping_fee > 0 ? ... : 'Miễn phí'` và `shippingFee ? ...` thì giữ nguyên: chúng tự hiện số tiền.

## 6. Dữ liệu

- [ ] Cửa hàng thật bắt đầu từ cơ sở dữ liệu trống, chỉ tạo tài khoản quản trị (đặt `ADMIN_EMAIL` và `ADMIN_PASSWORD` trước). `migrate:fresh` xoá sạch dữ liệu mẫu đã nạp trên máy bạn; **không bao giờ chạy nó trên server**:

```bash
php artisan migrate:fresh
php artisan db:seed --class=AdminUserSeeder
```

- [ ] **Không** chạy `php artisan db:seed` trống không: nó nạp iPhone mẫu và bài viết mang tên phuonghihi.
- [ ] Vào `/admin` thêm danh mục, thương hiệu, dòng sản phẩm, rồi sản phẩm và phiên bản. Dùng ảnh chụp máy thật của cửa hàng.
- [ ] Chỉ khi làm bản demo có máy mẫu: vẽ lại ảnh chia sẻ của từng máy để mang tên mới, bằng `node --env-file=.env scripts/product-art.mjs`.

## 7. Kiểm lại

- [ ] Tìm tên cũ:

```bash
git grep -il phuonghihi
```

Chỉ còn lại tài liệu, test (cả `phpunit.xml`), bài viết mẫu, migration cũ, và giá trị dự phòng trong `config/`, `.env.example`, `scripts/`. `config/mail.php` còn nhắc tên file màu email `phuonghihi.css`. Khách không thấy những chỗ này. Không được còn file nào trong `resources/` hay `public/`.

- [ ] `php artisan test`. Test giữ tên phuonghihi riêng nên đổi tên không làm hỏng. Đổi điều khoản thì vài test kiểm đúng câu chữ cũ sẽ báo lỗi (`ShopTermsTest`, `ProductShowTest`, `SeoTest`); đổi phí giao thì thêm các test tính tổng tiền (`ShippingPolicyTest`, `CheckoutTest`, `CouponTest`, `NewOrderForShopTest`). Đọc từng lỗi, sửa con số hoặc câu chữ trong test theo điều khoản mới. Test khác báo lỗi thì là lỗi thật.
- [ ] Mở từng trang trên máy tính và điện thoại: trang chủ, danh sách, sản phẩm, giỏ hàng, thanh toán, đăng nhập, tra cứu đơn, tin tức, dịch vụ, thu cũ, giới thiệu, liên hệ, 4 trang chính sách, một địa chỉ không tồn tại (trang lỗi).
- [ ] Đặt thử một đơn, xem email khách nhận và email cửa hàng nhận.

Xong thì đưa lên mạng theo [DEPLOY.md](../DEPLOY.md).
