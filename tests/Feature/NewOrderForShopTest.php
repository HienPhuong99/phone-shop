<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\ProductVariant;
use App\Notifications\NewOrderForShop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class NewOrderForShopTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['shop.email' => 'chu@shop.vn', 'app.url' => 'https://shop.vn']);
        Notification::fake();
    }

    private function placeGuestCodOrder(): Order
    {
        $variant = ProductVariant::create([
            'product_id' => Product::create([
                'category_id' => Category::create(['name' => 'Điện thoại', 'slug' => 'dien-thoai'])->id,
                'brand_id' => Brand::create(['name' => 'Apple', 'slug' => 'apple'])->id,
                'series_id' => ProductSeries::create(['name' => 'iPhone 15 Series', 'slug' => 'iphone-15-series'])->id,
                'name' => 'iPhone Test', 'slug' => 'iphone-test', 'base_price' => 15000000, 'status' => 'active',
            ])->id,
            'color' => 'Đen', 'storage' => '128GB', 'price' => 15000000, 'sku' => 'SKU-1', 'stock_quantity' => 5,
        ]);

        $this->post(route('cart.store'), ['variant_id' => $variant->id, 'quantity' => 1]);
        // A forged Host must not end up in the link the owner clicks.
        $this->withHeader('X-Forwarded-Host', 'evil.test')->post(route('checkout.store'), [
            'recipient_name' => '[Bấm](http://evil.test)', 'phone' => '0911222333', 'address_line' => '45 Nguyễn Trãi',
            'province' => 'Thành phố Hồ Chí Minh', 'payment_method' => 'cod',
        ])->assertRedirect();

        return Order::sole();
    }

    public function test_a_guest_cash_order_emails_the_shop_once(): void
    {
        $order = $this->placeGuestCodOrder();

        Notification::assertCount(1);
        Notification::assertSentOnDemand(NewOrderForShop::class, function (NewOrderForShop $mail, array $channels, object $notifiable) use ($order) {
            $html = (string) $mail->toMail($notifiable)->render();

            $this->assertSame('chu@shop.vn', $notifiable->routes['mail']);
            $this->assertStringContainsString($order->order_code, $html);
            $this->assertStringContainsString('15.000.000đ', $html);
            $this->assertStringContainsString('thu khi giao hàng', $html);
            $this->assertStringContainsString('0911222333', $html);
            $this->assertStringContainsString("href=\"https://shop.vn/admin/orders/{$order->id}\"", $html);
            $this->assertStringNotContainsString('href="http://evil.test', $html);
            $this->assertStringNotContainsString('//evil.test/admin', $html);

            return true;
        });
    }

    public function test_the_sample_or_an_empty_address_gets_no_email(): void
    {
        config(['shop.email' => 'hotro@phuonghihi.example']);
        $order = $this->placeGuestCodOrder();

        config(['shop.email' => '']);
        $order->sendConfirmation();
        app(DeferredCallbackCollection::class)->invoke();

        Notification::assertNothingSent();
    }

    public function test_a_vnpay_order_emails_the_shop_once_and_only_when_paid(): void
    {
        $address = Address::create(['recipient_name' => 'Khách', 'phone' => '0911222333', 'address_line' => '45 Nguyễn Trãi', 'province' => 'Thành phố Hồ Chí Minh']);
        $order = Order::create(['address_id' => $address->id, 'order_code' => 'DHSHOP0001', 'total_amount' => 15000000, 'shipping_fee' => 0, 'status' => Order::STATUS_PENDING, 'payment_method' => 'vnpay']);
        $params = [
            'vnp_Amount' => 1500000000, 'vnp_ResponseCode' => '00', 'vnp_TmnCode' => 'TESTCODE',
            'vnp_TransactionNo' => '14000001', 'vnp_TransactionStatus' => '00', 'vnp_TxnRef' => 'DHSHOP0001',
        ];
        Log::spy();

        $this->get('/vnpay/ipn?'.http_build_query($params + ['vnp_SecureHash' => 'forged']))->assertJson(['RspCode' => '97']);
        Notification::assertNothingSent();
        // The log keeps the order code of a refused call and nothing else a stranger sent.
        Log::shouldNotHaveReceived('info');
        Log::shouldHaveReceived('warning')->once()->with('VNPay IPN refused: invalid signature', ['order_code' => 'DHSHOP0001']);

        $url = '/vnpay/ipn?'.http_build_query($params + ['vnp_SecureHash' => hash_hmac('sha512', http_build_query($params), 'TESTSECRET123')]);
        $this->get($url)->assertJson(['RspCode' => '00']);
        $this->get($url)->assertJson(['RspCode' => '02']);

        Notification::assertCount(1);
        Notification::assertSentOnDemand(NewOrderForShop::class, fn (NewOrderForShop $mail, array $channels, object $notifiable) => str_contains((string) $mail->toMail($notifiable)->render(), 'đã trả qua VNPay'));
    }
}
