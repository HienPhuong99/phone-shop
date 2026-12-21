<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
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
        $bad = [];
        foreach (Route::getRoutes() as $route) {
            foreach (array_diff($route->methods(), ['GET', 'HEAD']) as $method) {
                $uri = preg_replace('/\{[^}]+\}/', '1', $route->uri());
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
}
