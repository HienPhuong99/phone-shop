<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Cart;
use App\Models\Post;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AlpineMarkupTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A stray double quote inside an x-data="{ ... }" (a comment, an unescaped
     * value) ends the attribute early: Alpine then fails and the page shows
     * blank prices and dead buttons, with nothing in the HTTP status to tell.
     */
    public function test_every_alpine_object_on_the_main_pages_is_whole(): void
    {
        $this->seed(DatabaseSeeder::class);
        $product = Product::active()->firstOrFail();
        // Names with both quote kinds, as an admin may well type them.
        $product->update(['name' => 'iPhone "Pro" Zebra\'s <b>']);
        $other = Product::active()->whereKeyNot($product->id)->firstOrFail();
        Announcement::create(['title' => 'Sale "Tết" it\'s on', 'message' => 'Giảm "20%" it\'s', 'active' => true]);
        $post = Post::factory()->create(['title' => 'Bài "hay" it\'s']);
        $customer = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);
        // The seeder gives random stock (0 included): checkout sends an out-of-stock cart back.
        $variant = $product->variants()->firstOrFail();
        $variant->update(['stock_quantity' => 5]);
        Cart::create(['user_id' => $customer->id])->items()->create(['variant_id' => $variant->id, 'quantity' => 1]);

        config(['shop.installment' => true]);
        $pages = [
            [null, '/'], [null, '/san-pham'], [null, route('products.show', $product->slug)], [null, '/tim-kiem?q=iphone'], [null, '/tim-kiem?q=zebra'],
            [null, '/thu-cu-doi-moi'], [null, '/so-sanh?slugs='.$product->slug.','.$other->slug], [null, route('pages.installment')], [null, '/tin-tuc'], [null, '/login'], [null, '/register'],
            [$customer, '/gio-hang'], [$customer, route('checkout.index')], [$customer, route('wishlist.index')], [$customer, '/profile'], [$customer, '/don-hang'],
            [$admin, '/admin'], [$admin, route('admin.products.edit', $product)], [$admin, '/admin/products/create'],
            [$admin, route('admin.posts.create')], [$admin, route('admin.posts.edit', $post)], [$admin, route('admin.orders.index')],
        ];

        foreach ($pages as [$user, $url]) {
            $response = $user ? $this->actingAs($user)->get($url) : $this->get($url);
            $response->assertOk();

            $dom = new DOMDocument;
            @$dom->loadHTML('<?xml encoding="utf-8"?>'.$response->getContent());

            foreach ((new DOMXPath($dom))->query('//*[@x-data]') as $node) {
                $data = trim($node->getAttribute('x-data'));

                if (str_starts_with($data, '{')) {
                    $this->assertStringEndsWith('}', $data, "$url: x-data cut short: ".substr($data, -80));
                }
            }

            // Any Alpine expression a quote cut short leaves its brackets open.
            foreach ((new DOMXPath($dom))->query('//@*') as $attr) {
                if (preg_match('/^(x-|@|:)/', $attr->nodeName)) {
                    // Brackets inside quoted strings or escaped in a regex don't count.
                    $v = preg_replace(['/\\\\./', "/'[^']*'|\"[^\"]*\"|`[^`]*`/"], '', $attr->nodeValue);
                    $this->assertTrue(substr_count($v, '{') === substr_count($v, '}') && substr_count($v, '(') === substr_count($v, ')'),
                        "$url: {$attr->nodeName} unbalanced: ".substr($v, 0, 120));
                }
            }
        }
    }
}
