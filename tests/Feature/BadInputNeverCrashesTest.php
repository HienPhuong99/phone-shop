<?php

namespace Tests\Feature;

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
}
