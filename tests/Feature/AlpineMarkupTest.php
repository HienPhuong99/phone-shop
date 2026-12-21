<?php

namespace Tests\Feature;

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
        $customer = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);

        $pages = [
            [null, '/'], [null, '/san-pham'], [null, route('products.show', $product->slug)], [null, '/tim-kiem?q=iphone'],
            [null, '/thu-cu-doi-moi'], [null, '/so-sanh'], [null, '/tin-tuc'], [null, '/login'], [null, '/register'],
            [$customer, '/gio-hang'], [$customer, '/profile'], [$customer, '/don-hang'],
            [$admin, '/admin'], [$admin, route('admin.products.edit', $product)], [$admin, '/admin/products/create'],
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
        }
    }
}
