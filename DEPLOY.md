# Deploy lên Railway

Các bước dưới đây cần thực hiện trên trang railway.app (yêu cầu tài khoản của bạn) — phần này mình không tự làm thay được. Repo đã có sẵn `nixpacks.toml` để Railway build/chạy đúng mà không cần cấu hình thêm.

## 1. Tạo project

1. Đăng nhập [railway.app](https://railway.app) (có thể dùng tài khoản GitHub).
2. **New Project → Deploy from GitHub repo** → chọn `HienPhuong99/phone-shop`.
3. Railway tự phát hiện `nixpacks.toml` và build theo đó (composer install, npm build, sau đó chạy migrate + serve).

## 2. Thêm MySQL

1. Trong project, bấm **+ New → Database → Add MySQL**.
2. Railway tự tạo các biến `MYSQLHOST`, `MYSQLPORT`, `MYSQLUSER`, `MYSQLPASSWORD`, `MYSQLDATABASE` cho service MySQL đó.

## 3. Cấu hình biến môi trường cho service web

Vào service web (chứa code Laravel) → tab **Variables**, thêm:

| Biến | Giá trị |
|---|---|
| `APP_NAME` | phuonghihi |
| `APP_ENV` | production |
| `APP_DEBUG` | false |
| `APP_KEY` | (xem bước 4) |
| `APP_URL` | `https://<domain-railway-cap-cho-ban>` |
| `DB_CONNECTION` | mysql |
| `DB_HOST` | `${{MySQL.MYSQLHOST}}` |
| `DB_PORT` | `${{MySQL.MYSQLPORT}}` |
| `DB_DATABASE` | `${{MySQL.MYSQLDATABASE}}` |
| `DB_USERNAME` | `${{MySQL.MYSQLUSER}}` |
| `DB_PASSWORD` | `${{MySQL.MYSQLPASSWORD}}` |
| `ADMIN_PASSWORD` | (mật khẩu mạnh, tự đặt — seeder dùng cho tài khoản admin đầu tiên) |
| `SESSION_DRIVER` | database |
| `SESSION_SECURE_COOKIE` | true |
| `CACHE_STORE` | database |
| `QUEUE_CONNECTION` | database |
| `FILESYSTEM_DISK` | local |
| `LOG_CHANNEL` | stderr (để lỗi hiện trong tab Logs của Railway; file log trong container mất sau mỗi lần deploy) |
| `LOG_LEVEL` | info |
| `MAIL_MAILER` | smtp (hoặc resend/postmark). Mặc định là `log`: email đặt lại mật khẩu chỉ ghi vào log, khách không nhận được. **Railway chặn SMTP ở gói Free/Trial/Hobby** (chỉ gói Pro trở lên mở): ở các gói đó dùng `resend` (cần `composer require resend/resend-php` và `RESEND_API_KEY`) hoặc `postmark` (cần `composer require symfony/postmark-mailer symfony/http-client` và `POSTMARK_API_KEY`). Mail lỗi không còn gây trang 500: quên mật khẩu báo "chưa gửi được email", đổi email vẫn lưu và ghi lỗi vào log |
| `MAIL_HOST` / `MAIL_PORT` / `MAIL_USERNAME` / `MAIL_PASSWORD` | thông tin SMTP của nhà cung cấp email |
| `MAIL_FROM_ADDRESS` | địa chỉ gửi đi, ví dụ `hotro@<domain-cua-ban>` |
| `MAIL_FROM_NAME` | tên cửa hàng |
| `VNPAY_TMN_CODE` | mã merchant VNPay (sandbox hoặc thật). Để trống thì trang thanh toán chỉ có COD |
| `VNPAY_HASH_SECRET` | secret đi kèm mã trên. Cần cả hai thì mới bật VNPay: nếu thiếu secret, ai cũng ký giả được callback |
| `VNPAY_RETURN_URL` | `https://<domain-railway>/vnpay/return` |
| `SHOP_PHONE`, `SHOP_EMAIL`, `SHOP_STREET`, `SHOP_DISTRICT`, `SHOP_CITY`, `SHOP_OPENING_HOURS` | thông tin thật của cửa hàng (xem `.env.example`). Không đặt thì trang liên hệ, nút "Gọi đặt mua" và dữ liệu gửi Google dùng số và địa chỉ mẫu |

Cú pháp `${{MySQL.MYSQLHOST}}` là cách Railway tham chiếu biến từ service MySQL sang service web — gõ đúng như vậy trong ô value.

## 4. Sinh APP_KEY

Chạy lệnh này ở máy local rồi copy giá trị `base64:...` dán vào biến `APP_KEY` ở Railway (đơn giản hơn là cài Railway CLI):

```bash
php artisan key:generate --show
```

## 5. Lấy domain public

Trong service web → tab **Settings → Networking → Generate Domain**. Railway cấp một domain dạng `phone-shop-production.up.railway.app`. Cập nhật lại `APP_URL` và `VNPAY_RETURN_URL` ở bước 3 cho khớp domain này rồi redeploy.

## 6. Kiểm tra sau khi deploy

- Truy cập domain, xác nhận trang chủ load được sản phẩm (nghĩa là đã kết nối MySQL và migrate/seed thành công).
- Thử đăng ký tài khoản, thêm giỏ hàng, đặt hàng COD.
- Đăng nhập `admin@phoneshop.test` bằng mật khẩu đã đặt ở `ADMIN_PASSWORD` để vào `/admin`. Nếu chưa đặt, `db:seed` in ra một mật khẩu ngẫu nhiên đúng một lần.
- IP khách: app lấy IP thật từ header `X-Real-IP` mà edge của Railway ghi (middleware `UseRailwayClientIp`), để giới hạn đăng nhập/thanh toán tính riêng từng khách. Kiểm tra: đăng nhập sai 5 lần từ điện thoại dùng 4G, rồi đăng nhập từ máy khác (Wi-Fi khác) vẫn phải vào được.

## 6b. (Nên làm) Bật OPcache: trang nhanh hơn khoảng 4–5 lần

`php artisan serve` chạy PHP ở chế độ CLI, nơi OPcache mặc định **tắt** (`opcache.enable_cli=0`). Mỗi request PHP phải biên dịch lại toàn bộ framework. Đo trên MySQL với 20 nghìn đơn: trang chủ ~200 ms, bật OPcache còn ~44 ms; thời gian truy vấn DB chỉ 1–28 ms mỗi trang.

1. Kiểm tra trên Railway: `railway ssh` vào service web, chạy `php -m | grep -i opcache` và `php -i | grep opcache.enable_cli`.
2. Nếu có module `Zend OPcache` nhưng `enable_cli => Off`: bật nó cho tiến trình `php -S` mà `artisan serve` khởi chạy. Cách ít rủi ro nhất là thêm vào `nixpacks.toml` một file ini của dự án, rồi kiểm lại bằng bước 1 trước khi coi là xong. **Đừng** đổi lệnh thành `php -S ... server.php` chạy từ thư mục gốc: `server.php` tìm `index.php` theo thư mục hiện tại, phải chạy từ `public/`.
3. Không nên thêm `php artisan optimize` khi chưa có OPcache: đo được gần như không nhanh hơn.
## 7. (Khuyến nghị) Thêm Redis cho cache/session/queue

Mặc định `CACHE_STORE`, `SESSION_DRIVER`, `QUEUE_CONNECTION` đều dùng driver `database` — đơn giản, chạy được ngay không cần thêm gì, nhưng mỗi lần đọc/ghi cache hay session lại tốn thêm một round-trip MySQL. Khi đã có traffic thật, nâng cấp sang Redis rẻ và nhanh hơn đáng kể:

1. Trong project Railway, bấm **+ New → Database → Add Redis**. Railway tự tạo các biến `REDISHOST`, `REDISPORT`, `REDISUSER`, `REDISPASSWORD`.
2. Ở service web → tab **Variables**, cập nhật:

   | Biến | Giá trị |
   |---|---|
   | `CACHE_STORE` | redis |
   | `SESSION_DRIVER` | redis |
   | `QUEUE_CONNECTION` | redis |
   | `REDIS_HOST` | `${{Redis.REDISHOST}}` |
   | `REDIS_PORT` | `${{Redis.REDISPORT}}` |
   | `REDIS_PASSWORD` | `${{Redis.REDISPASSWORD}}` |

3. Redeploy. `REDIS_CLIENT=phpredis` đã có sẵn trong `.env.example`/config mặc định của Laravel và dùng extension `redis` của PHP (không cần thêm package Composer nào).

Không bắt buộc cho môi trường local/demo — driver `database` mặc định vẫn hoạt động đúng, chỉ là chậm hơn khi có nhiều người dùng đồng thời.

## Lưu ý quan trọng

- **Không cài dev dependencies ở production:** `nixpacks.toml` dùng `composer install --no-dev`. Seeder không còn cần `fakerphp/faker` nên `db:seed` vẫn chạy được trên server; đừng dùng `fake()` hay factory trong seeder.
- **Ảnh upload không bền vững:** Railway không giữ lại file trên đĩa giữa các lần deploy/restart (container ephemeral). Ảnh sản phẩm upload qua admin panel sẽ mất khi service restart. Với dự án demo/CV thì chấp nhận được; nếu cần bền vững thật, nên chuyển `FILESYSTEM_DISK` sang một dịch vụ object storage như Cloudflare R2 hoặc AWS S3 (Laravel hỗ trợ sẵn qua `league/flysystem-aws-s3-v3`).
- **Web server:** vẫn là `php artisan serve`, nhưng chạy 4 tiến trình (`PHP_CLI_SERVER_WORKERS=4` + `--no-reload`) nên một request chậm (gọi VNPay, upload ảnh) không chặn mọi khách khác. Đổi biến môi trường trên Railway thì cần restart mới có hiệu lực. Khi lưu lượng lớn thật, nên chuyển sang PHP-FPM + Nginx hoặc FrankenPHP. Ảnh tải lên tối đa 12 MB: `deploy/php/uploads.ini` nâng giới hạn mặc định 2 MB của PHP (nối thêm vào `PHP_INI_SCAN_DIR` trong `nixpacks.toml`; không được ghi đè biến này vì PHP của Nix nạp mọi extension qua nó).
- **Lịch chạy nền:** lệnh khởi động chạy kèm `php artisan schedule:work` ở nền. Nó gọi `orders:expire-unpaid` mỗi 5 phút để huỷ đơn VNPay bỏ dở quá 30 phút, trả hàng về kho và trả lượt dùng mã giảm giá. Nếu tách thành service cron riêng trên Railway, bỏ `(php artisan schedule:work &)` khỏi `nixpacks.toml` và cho cron chạy `php artisan schedule:run` mỗi phút. Lưu ý: `schedule:work` chạy nền không có gì tự khởi động lại nếu nó chết; khi đó đơn VNPay bỏ dở giữ hàng mãi (sản phẩm hiện "Hết hàng"). Thấy đơn VNPay "Chờ xử lý" quá 30 phút mà không tự huỷ thì restart service, hoặc chuyển sang service cron riêng như trên.
- **Seed dữ liệu mẫu:** `nixpacks.toml` chỉ chạy `migrate`, không tự `--seed` (tránh seed lại mỗi lần deploy). Sau lần deploy đầu tiên, mở shell **bên trong** container bằng Railway CLI: `railway ssh` (chọn service web), rồi chạy `php artisan db:seed --force`. Đừng dùng `railway run php artisan db:seed`: lệnh đó chạy trên máy của bạn, không tới được MySQL nội bộ của Railway (`mysql.railway.internal`). Chưa seed thì cửa hàng không có tài khoản admin nào. Chạy lại `db:seed` khi cửa hàng đã có sản phẩm thì chỉ tạo/cập nhật tài khoản admin, không đụng đến sản phẩm, bài viết hay đơn hàng.
- Đổi mật khẩu tài khoản admin mẫu trước khi chia sẻ link demo công khai.
