# Đưa lên Railway

Hướng dẫn cho hai trường hợp, khác nhau ở bước 7:

- **Bản demo / CV:** có sẵn máy và bài viết mẫu, VNPay dùng cổng thử.
- **Cửa hàng thật:** không nạp dữ liệu mẫu, tên miền riêng, VNPay thật. Đổi tên, màu, điều khoản trước theo [docs/doi-thuong-hieu.md](docs/doi-thuong-hieu.md).

Các bước làm trên [railway.com](https://railway.com) bằng tài khoản của bạn.

> **Chưa chắc chắn: Railway có dùng `nixpacks.toml` không.** File này viết cho Nixpacks. Tài liệu Railway (đọc ngày 23/12/2026) chỉ còn ghi hai cách build là Railpack (mặc định) và Dockerfile. Vì vậy ở lần deploy đầu tiên **phải làm bước 3** trước khi cho khách vào. Nếu file bị bỏ qua: đơn VNPay bỏ dở giữ hàng mãi vì lịch chạy nền không chạy, ảnh trên 2 MB có thể không tải lên được, và web có thể không khởi động vì thiếu phần mở rộng PHP.

## 1. Tạo project

1. Đăng nhập Railway, chọn **New Project → Deploy from GitHub repo**, chọn repo.
2. Lần build đầu sẽ lỗi hoặc web chưa chạy vì chưa có cơ sở dữ liệu và biến môi trường. Làm tiếp các bước dưới.

## 2. MySQL, ổ lưu ảnh và biến môi trường

**MySQL:** trong project, bấm **+ New → Database → Add MySQL**.

**Ổ lưu ảnh (Volume), bắt buộc:** mỗi lần deploy, ổ đĩa của web bị xoá. Tạo một Volume, gắn vào service web, đường dẫn `/app/storage/app/public`. Thiếu bước này thì mọi ảnh sản phẩm và bài viết tải lên sẽ mất ở lần deploy sau. Đổi `FILESYSTEM_DISK` không có tác dụng: code luôn ghi ảnh vào thư mục trên.

**Biến môi trường:** vào service web → tab **Variables**.

| Biến | Giá trị |
|---|---|
| `APP_NAME` | tên cửa hàng, hiện ở mọi trang và email |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_KEY` | chạy `php artisan key:generate --show` ở máy bạn, dán kết quả `base64:...` vào đây |
| `APP_URL` | địa chỉ web, có `https://`, không có `/` ở cuối (lấy ở bước 4) |
| `DB_CONNECTION` | `mysql` |
| `DB_HOST` | `${{MySQL.MYSQLHOST}}` |
| `DB_PORT` | `${{MySQL.MYSQLPORT}}` |
| `DB_DATABASE` | `${{MySQL.MYSQLDATABASE}}` |
| `DB_USERNAME` | `${{MySQL.MYSQLUSER}}` |
| `DB_PASSWORD` | `${{MySQL.MYSQLPASSWORD}}` |
| `SESSION_SECURE_COOKIE` | `true` |
| `LOG_LEVEL` | `info` |
| `ADMIN_EMAIL` | email thật của người quản trị. Để mẫu thì quên mật khẩu sẽ không nhận được link đặt lại |
| `ADMIN_PASSWORD` | mật khẩu mạnh, tự đặt |
| `SHOP_PHONE`, `SHOP_STREET`, `SHOP_DISTRICT`, `SHOP_CITY` | số điện thoại và địa chỉ thật. Không đặt thì khách thấy số và địa chỉ mẫu |
| `SHOP_EMAIL` | email cửa hàng: hiện ở trang Liên hệ và **nhận thư báo mỗi đơn mới**. Không đặt thì không có thư báo |
| `SHOP_OPENING_HOURS`, `SHOP_OPENING_HOURS_SCHEMA` | giờ mở cửa, xem mẫu trong `.env.example` |
| `MAIL_...` | xem bảng email bên dưới |
| `VNPAY_...` | xem bước 6. Chưa có thì bỏ trống, trang thanh toán chỉ còn trả tiền khi nhận hàng |

Gõ đúng cả dấu `${{...}}`: đó là cách Railway lấy giá trị từ service MySQL. Không đặt `LOG_CHANNEL` và `LOG_STACK`: khi `APP_ENV=production`, lỗi tự hiện ở tab Logs của Railway. Cảnh báo quan trọng như "đơn đã huỷ nhưng khách đã trả tiền, cần hoàn" cũng nằm ở đó.

**Email:** mặc định web chỉ ghi email vào log, không gửi đi.

| Biến | Giá trị |
|---|---|
| `MAIL_MAILER` | `smtp`, `resend` hoặc `postmark` |
| `MAIL_FROM_ADDRESS` | địa chỉ gửi đi, thuộc tên miền đã xác minh với nhà cung cấp email |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | chỉ cần khi dùng `smtp` |
| `RESEND_API_KEY` | khi dùng `resend`; chạy trước `composer require resend/resend-php` rồi commit |
| `POSTMARK_API_KEY` | khi dùng `postmark`; chạy trước `composer require symfony/postmark-mailer symfony/http-client` rồi commit |

Railway chỉ mở SMTP cho gói Pro trở lên. Gói thấp hơn phải dùng `resend` hoặc `postmark`. Máy chủ mail hỏng không làm hỏng đơn hàng: đơn vẫn được ghi, lỗi nằm trong log.

## 3. Kiểm tra cách build (lần deploy đầu)

1. Mở **Build Logs**, xem những dòng đầu ghi Nixpacks hay Railpack.
2. Nếu là **Railpack**: dừng lại, chưa cho khách vào. Repo cần thêm một `Dockerfile` làm cùng việc với `nixpacks.toml` (build, `migrate`, `storage:link`, `schedule:work`, giới hạn ảnh trong `deploy/php/uploads.ini`, các phần mở rộng `pdo_mysql`, `gd`, `mbstring`). Việc này **chưa làm**.
3. Nếu là **Nixpacks**: làm tiếp, và vẫn thử đủ ba mục đánh dấu (*) ở bước 8. Phiên bản Node lấy từ `.nvmrc`; nếu có đặt `NIXPACKS_NODE_VERSION` thì phải từ 22 trở lên.

## 4. Lấy địa chỉ web

Service web → **Settings → Networking → Generate Domain**. Điền địa chỉ đó vào `APP_URL`, rồi deploy lại.

## 5. Tên miền riêng (cửa hàng thật)

1. **Settings → Networking → Custom Domain**, nhập tên miền. Railway đưa ra một bản ghi `CNAME` và một bản ghi `TXT`.
2. Tạo **cả hai** bản ghi ở nơi quản lý tên miền, chờ dấu xác nhận (có thể mất tới 72 giờ). Tên miền gốc (không có `www`) cần nhà cung cấp hỗ trợ CNAME ở gốc, ví dụ Cloudflare.
3. Đổi `APP_URL` sang tên miền mới. Link trong email, link ảnh và địa chỉ VNPay trả khách về đều đi theo biến này.
4. Đổi `MAIL_FROM_ADDRESS` sang tên miền mới và xác minh tên miền với nhà cung cấp email.
5. Nếu dùng VNPay: khai báo lại IPN URL (bước 6).
6. Khi tên miền mới đã chạy, xoá địa chỉ `...up.railway.app` (cũng ở mục Networking) để Google không thấy hai trang giống nhau.

## 6. VNPay

| Biến | Giá trị |
|---|---|
| `VNPAY_TMN_CODE`, `VNPAY_HASH_SECRET` | do VNPay cấp. Phải có cả hai thì trang thanh toán mới hiện VNPay |
| `VNPAY_URL` | **cổng thật do VNPay cấp khi ký hợp đồng.** Không đặt thì web dùng cổng thử (sandbox): đơn báo "đã trả" nhưng không có tiền thật |
| `VNPAY_RETURN_URL` | không cần đặt, web tự dùng `APP_URL` + `/vnpay/return`. Nếu đã đặt thì phải sửa mỗi khi đổi tên miền |

**Bắt buộc:** trong trang quản trị của VNPay, khai báo **IPN URL** là `https://<tên-miền>/vnpay/ipn`. Chỉ địa chỉ này mới xác nhận đơn đã trả tiền. Quên khai báo thì khách trả tiền xong đơn vẫn "Chờ xử lý".

Bản demo dùng cổng thử thì trang tổng quan luôn hiện cảnh báo "VNPay đang ở chế độ thử". Như vậy là đúng.

## 7. Tạo dữ liệu ban đầu

Deploy không tự nạp dữ liệu. Cài [Railway CLI](https://docs.railway.com/guides/cli), mở shell **trong** web bằng `railway ssh`, rồi chạy **một** trong hai lệnh. Đừng dùng `railway run`: lệnh đó chạy trên máy bạn, không tới được MySQL của Railway.

**Bản demo / CV** (tài khoản quản trị, máy mẫu, 24 bài viết mẫu; một số bài hẹn ngày đăng sau):

```bash
php artisan db:seed --force
```

**Cửa hàng thật** (chỉ tài khoản quản trị):

```bash
php artisan db:seed --class=AdminUserSeeder --force
```

Với cửa hàng thật, đừng chạy lệnh thứ nhất khi chưa có sản phẩm nào: nó sẽ nạp iPhone mẫu và bài viết mang tên phuonghihi. Sau đó đăng nhập `/admin` và thêm theo thứ tự: **danh mục → thương hiệu → dòng sản phẩm → sản phẩm → phiên bản (màu, dung lượng, giá, số lượng)**. Sản phẩm bắt buộc có đủ ba mục đầu; không có phiên bản thì khách không mua được.

Nếu chưa đặt `ADMIN_PASSWORD`, lệnh in ra một mật khẩu ngẫu nhiên đúng một lần. Chạy lại lệnh không đổi mật khẩu đã có.

## 8. Kiểm tra trước khi cho khách vào

- [ ] (*) Trang chủ mở được, hình và màu hiện đúng.
- [ ] (*) Tải một ảnh khoảng 5 MB vào một sản phẩm ở trang quản trị, thấy ảnh ở trang sản phẩm. Deploy lại, ảnh vẫn còn.
- [ ] Đặt thử một đơn trả tiền khi nhận, không đăng nhập. Hộp thư `SHOP_EMAIL` nhận được thư báo, bấm link trong thư mở đúng đơn.
- [ ] (*) Nếu có VNPay: đặt một đơn VNPay rồi bỏ dở. Sau khoảng 35 phút đơn tự chuyển "Đã huỷ" và số máy trong kho tăng lại.
- [ ] Nếu có VNPay: trả thử một đơn, đơn tự chuyển "Đã thanh toán".
- [ ] Đăng nhập sai 5 lần từ điện thoại dùng 4G, rồi đăng nhập đúng từ máy dùng mạng khác: vẫn phải vào được.
- [ ] Quên mật khẩu với tài khoản quản trị: nhận được thư.
- [ ] Trang tổng quan `/admin` không còn khung "Cài đặt còn để mặc định" (bản demo có thể còn vài dòng).
- [ ] Đã có cách sao lưu MySQL và ổ lưu ảnh, và đã thử khôi phục một lần.

## Ghi chú vận hành

- **Lịch chạy nền:** `schedule:work` chạy cùng web, mỗi 5 phút huỷ đơn VNPay bỏ dở quá 30 phút. Nếu nó chết thì không tự chạy lại. Thấy đơn VNPay "Chờ xử lý" quá lâu thì khởi động lại service. Muốn chắc hơn: bỏ `(php artisan schedule:work &)` khỏi `nixpacks.toml` và tạo service cron chạy `php artisan schedule:run` mỗi phút.
- **Máy chủ web:** `php artisan serve` với 4 tiến trình, đủ cho cửa hàng nhỏ. Khi đông khách, chuyển sang PHP-FPM + Nginx hoặc FrankenPHP.
- **Giới hạn ảnh:** 12 MB mỗi ảnh. `nixpacks.toml` nối `deploy/php` vào `PHP_INI_SCAN_DIR`; không ghi đè biến này vì PHP của Nixpacks nạp mọi phần mở rộng qua nó.
- **Thư viện:** production cài bằng `composer install --no-dev`, nên seeder không được dùng `fake()` hay factory.
- **Redis (khi đông khách):** thêm Redis trong project, đặt `CACHE_STORE`, `SESSION_DRIVER` là `redis`, `REDIS_HOST`=`${{Redis.REDISHOST}}`, `REDIS_PORT`=`${{Redis.REDISPORT}}`, `REDIS_PASSWORD`=`${{Redis.REDISPASSWORD}}`. PHP phải có phần mở rộng `redis`. Mặc định dùng MySQL, vẫn chạy đúng.
- **OPcache:** không cần bật. Đã đo ngày 22/12/2026 trên bản dựng Nixpacks: không nhanh hơn.
