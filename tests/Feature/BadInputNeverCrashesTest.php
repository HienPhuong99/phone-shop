<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Brand;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Post;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductSeries;
use App\Models\Review;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Every write route, as a guest and as an admin, fed empty, wrongly-typed
 * (arrays where text is expected) and oversized input: a bad form must end
 * in a validation error or a redirect, never a 500.
 */
class BadInputNeverCrashesTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_write_route_answers_bad_input_with_a_server_error(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $admin = User::factory()->create(['is_admin' => true, 'email_verified_at' => now()]);
        $payloads = [[], ['name' => ['x' => 1], 'title' => ['a'], 'quantity' => 'abc', 'price' => 'x', 'code' => ['z'], 'status' => ['q'], 'rating' => 'abc', 'variant_id' => 'x', 'product_id' => ['1'], 'items' => 'x', 'email' => ['a'], 'password' => ['a'], 'current_password' => ['a'], 'password_confirmation' => ['a'], 'token' => ['a'], 'q' => ['a'], 'ids' => 'x', 'phone' => ['1'], 'province' => ['x'], 'payment_method' => ['x'], 'body' => ['x'], 'images' => 'x', 'specifications' => ['a' => 'b'], 'sort_order' => 'x', 'is_active' => ['x'], 'discount_value' => 'x', 'starts_at' => 'notadate', 'ends_at' => ['x'], 'order' => 'x', 'image_ids' => 'x', 'positions' => ['a' => 'b']], ['name' => str_repeat('x', 300000), 'quantity' => '-99999999999999999999', 'price' => '1e309', 'rating' => '999', 'email' => 'a@b', 'password' => 'x']];
        $sub = $this->realRouteKeys($admin);
        // Every field name any rule in app/Http checks: all nested arrays, then all junk text.
        $fields = ['active', 'address_id', 'address_line', 'amount', 'base_price', 'body', 'brand_id', 'category', 'category_id', 'code', 'color', 'compare_at_price', 'content', 'coupon_code', 'cta_label', 'cta_url', 'current_password', 'description', 'discount_amount', 'email', 'ends_at', 'excerpt', 'expires_at', 'faqs', 'featured_tagline', 'focus_keyword', 'icon', 'image', 'images', 'in_stock', 'is_default', 'is_featured', 'label', 'max_price', 'max_uses', 'message', 'meta_description', 'meta_title', 'min_order_amount', 'min_price', 'name', 'order', 'order_code', 'parent_id', 'password', 'password_confirmation', 'payment_method', 'phone', 'price', 'product_id', 'province', 'published_at', 'q', 'quantity', 'rating', 'recipient_name', 'series', 'series_id', 'shipping_fee', 'sku', 'slug', 'sort', 'sort_order', 'specifications', 'spec_highlights', 'starts_at', 'status', 'stock', 'stock_quantity', 'storage', 'thumbnail', 'title', 'token', 'topic', 'type', 'url', 'user_id', 'value', 'variant_id', 'remember', 'note', 'ward', 'district'];
        $payloads[] = array_fill_keys($fields, ['x' => ['y']]);
        $payloads[] = array_fill_keys($fields, "'\"<>%_\\".str_repeat('é', 5000));
        $payloads[] = array_fill_keys($fields, ['faq' => ['question' => ['a'], 'answer' => ['b']]]);
        $bad = [];
        $calls = [];
        foreach (Route::getRoutes() as $route) {
            foreach (array_diff($route->methods(), ['GET', 'HEAD']) as $method) {
                $calls[] = [$method, $route];
            }
        }
        // Deletes last: an early DELETE would leave every later route on that record a 404.
        usort($calls, fn ($a, $b) => ($a[0] === 'DELETE') <=> ($b[0] === 'DELETE'));
        foreach ($calls as [$method, $route]) {

            // Real records, so the request reaches validation rather than a 404.
            $uri = preg_replace_callback('/\{([^}?]+)\??\}/', fn ($m) => (string) ($sub[$m[1]] ?? '1'), $route->uri());
            foreach ([null, $admin] as $who) {
                foreach ($payloads as $i => $data) {
                    $this->app['auth']->forgetGuards();
                    $req = $who ? $this->actingAs($who) : $this;
                    try {
                        $res = $req->json($method, '/'.ltrim($uri, '/'), $data);
                        $s = $res->status();
                    } catch (\Throwable $e) {
                        $s = 'EX '.class_basename($e).': '.substr($e->getMessage(), 0, 100);
                    }
                    if (! is_int($s) || $s >= 500) {
                        $bad[] = "$method $uri ".($who ? 'admin' : 'guest')." p$i => $s";
                    }
                }
            }

        }
        $this->assertSame([], $bad);
    }

    /**
     * Every page, fed every filter/query key the controllers read, as an array,
     * a huge number, quote/LIKE/null-byte junk and empty: never a 500.
     */
    public function test_no_page_answers_a_malformed_query_string_with_a_server_error(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::factory()->create(['is_admin' => true, 'email_verified_at' => now()]);
        $keys = ['active', 'code', 'email', 'is_featured', 'phone', 'q', 'quantity', 'rating', 'redirect', 'search', 'slugs', 'sort', 'status', 'type', 'variant_id', 'brand', 'category', 'color', 'compare', 'max_price', 'min_price', 'page', 'price', 'series', 'storage', 'to', 'topic', 'vnp_Amount', 'vnp_ResponseCode', 'vnp_TxnRef', 'vnp_SecureHash'];
        $sets = [
            array_fill_keys($keys, ['x' => ['y']]),
            array_fill_keys($keys, '-99999999999999999999999'),
            array_fill_keys($keys, "'\"<>%_\\\0".str_repeat('é', 3000)),
            array_fill_keys($keys, ''),
        ];
        $product = Product::first();
        $post = Post::first();
        $sub = ['product' => $product?->slug, 'slug' => $product?->slug, 'post' => $post?->slug ?? 'x'];
        $bad = [];
        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods())) {
                continue;
            }
            $uri = preg_replace_callback('/\{([^}?]+)\??\}/', fn ($m) => $sub[$m[1]] ?? '1', $route->uri());
            foreach ([null, $admin] as $who) {
                foreach ($sets as $i => $q) {
                    $this->app['auth']->forgetGuards();
                    $req = $who ? $this->actingAs($who) : $this;
                    try {
                        $s = $req->get('/'.ltrim($uri, '/').'?'.http_build_query($q))->status();
                    } catch (\Throwable $e) {
                        $s = 'EX '.$e->getMessage();
                    }
                    if (! is_int($s) || $s >= 500) {
                        $bad[] = "$uri ".($who ? 'admin' : 'guest')." set$i => ".substr((string) $s, 0, 120);
                    }
                }
            }
        }
        $this->assertSame([], $bad);
    }

    /**
     * A PNG cut short mid-upload keeps a valid header, passes the image rules
     * and used to blow up in GD; every upload field must answer with its own error.
     */
    public function test_a_broken_image_upload_is_a_form_error_on_its_own_field(): void
    {
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);
        $admin = User::factory()->create(['is_admin' => true]);
        $product = Product::firstOrFail();
        $post = Post::firstOrFail();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $broken = fn () => UploadedFile::fake()->createWithContent('anh.png', substr($png, 0, 40));

        $this->actingAs($admin)->postJson(route('admin.products.images.store', $product), ['images' => [UploadedFile::fake()->image('tot.png', 20, 20), $broken()]])
            ->assertJsonValidationErrors(['images.1' => 'Không đọc được ảnh']);
        $this->actingAs($admin)->putJson(route('admin.products.update', $product), ['thumbnail' => $broken()] + $product->only('name', 'category_id', 'brand_id', 'series_id', 'base_price', 'status'))
            ->assertJsonValidationErrors(['thumbnail' => 'Không đọc được ảnh']);
        $this->actingAs($admin)->putJson(route('admin.posts.update', $post), ['thumbnail' => $broken()] + $post->only('title', 'slug', 'topic', 'status', 'excerpt', 'body'))
            ->assertJsonValidationErrors(['thumbnail' => 'Không đọc được ảnh']);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    /**
     * One real record for every route parameter, owned by $admin where it matters.
     *
     * @return array<string, string|int>
     */
    private function realRouteKeys(User $admin): array
    {
        $product = Product::active()->whereHas('variants', fn ($q) => $q->where('stock_quantity', '>', 0))->firstOrFail();
        $variant = $product->variants()->where('stock_quantity', '>', 0)->firstOrFail();
        $image = ProductImage::create(['product_id' => $product->id, 'url' => '/images/x.webp', 'thumb_url' => '/images/x-thumb.webp', 'sort_order' => 1]);
        $order = Order::create(['user_id' => $admin->id, 'order_code' => 'DHFUZZ1', 'total_amount' => 100000, 'payment_method' => 'cod', 'status' => 'pending']);
        $this->actingAs($admin)->post(route('cart.store'), ['variant_id' => $variant->id, 'quantity' => 1]);
        $this->app['auth']->forgetGuards();

        return [
            'announcement' => Announcement::create(['title' => 'A', 'message' => 'M'])->id,
            'brand' => Brand::firstOrFail()->id,
            'category' => Category::firstOrFail()->id,
            'coupon' => Coupon::create(['code' => 'FUZZ', 'type' => 'percent', 'value' => 10])->id,
            'order' => $order->id,
            'post' => Post::firstOrFail()->slug,
            'product_series' => ProductSeries::firstOrFail()->id,
            'product' => $product->slug,
            'image' => $image->id,
            'variant' => $variant->id,
            'review' => Review::create(['product_id' => $product->id, 'user_id' => $admin->id, 'rating' => 5, 'content' => 'Danh gia de thu du lieu sai'])->id,
            'cartItem' => CartItem::latest('id')->firstOrFail()->id,
        ];
    }
}
