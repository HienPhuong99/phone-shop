<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pieces that only show in some states (a filled cart, an open sheet, a
 * suggestion list), so a page-load accessibility scan never sees them.
 */
class ScreenReaderMarkupTest extends TestCase
{
    use RefreshDatabase;

    public function test_floating_and_sheet_pieces_sit_in_named_landmarks(): void
    {
        $html = $this->get(route('products.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<aside\s+aria-label="So sánh sản phẩm"/', $html);
        $this->assertMatchesRegularExpression('/id="account-sheet"\s+role="dialog"\s+aria-label="Tài khoản"/', $html);
    }

    public function test_the_suggestion_listbox_holds_only_its_options(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();

        // The phone search covers the page: a modal dialog, so Tab stays inside it.
        $this->assertMatchesRegularExpression('/x-ref="mobileOverlay"\s+role="dialog"\s+aria-modal="true"/', $html);
        // A combobox states it is closed before Alpine runs, not only once it does.
        $this->assertMatchesRegularExpression('/role="combobox"[^>]*\saria-expanded="false"/', $html);
        // Heading and "see all" button outside the listbox, options inside.
        $this->assertMatchesRegularExpression('#<div role="listbox" aria-label="Sản phẩm phù hợp">\s*<template x-for="\(item, index\) in results"#', $html);
    }

    public function test_each_admin_page_names_itself_in_its_one_h1(): void
    {
        $admin = User::forceCreate(['name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password', 'is_admin' => true]);
        $pages = ['admin.dashboard' => 'Tổng quan cửa hàng', 'admin.products.index' => 'Sản phẩm', 'admin.products.create' => 'Thêm sản phẩm',
            'admin.categories.index' => 'Danh mục', 'admin.brands.index' => 'Thương hiệu', 'admin.product-series.index' => 'Dòng sản phẩm',
            'admin.coupons.index' => 'Mã giảm giá', 'admin.posts.create' => 'Viết bài mới', 'admin.orders.index' => 'Đơn hàng',
            'admin.customers.index' => 'Khách hàng', 'admin.reviews.index' => 'Đánh giá'];

        foreach ($pages as $route => $name) {
            $html = $this->actingAs($admin)->get(route($route))->assertOk()->getContent();

            // Not "Quản trị" on every page: the h1 is what a screen reader announces as the page.
            $this->assertSame(1, preg_match_all('/<h1[\\s>]/', $html), $route);
            $this->assertMatchesRegularExpression('#<h1[^>]*>\\s*'.preg_quote($name, '#').'#', $html, $route);
        }
    }

    public function test_the_cart_links_say_the_count_once_in_their_visible_label(): void
    {
        $product = Product::create([
            'category_id' => Category::create(['name' => 'Điện thoại', 'slug' => 'dien-thoai'])->id,
            'brand_id' => Brand::create(['name' => 'Apple', 'slug' => 'apple'])->id,
            'series_id' => ProductSeries::create(['name' => 'iPhone 15 Series', 'slug' => 'iphone-15-series'])->id,
            'name' => 'iPhone Test', 'slug' => 'iphone-test', 'base_price' => 15000000, 'status' => 'active',
        ]);
        $variant = ProductVariant::create(['product_id' => $product->id, 'color' => 'Đen', 'storage' => '128GB', 'price' => 15000000, 'sku' => 'SKU-A11Y', 'stock_quantity' => 5]);
        $this->post(route('cart.store'), ['variant_id' => $variant->id, 'quantity' => 2]);

        $html = $this->get(route('home'))->assertOk()->getContent();

        // An aria-label would hide the visible badge from voice control; the
        // badge itself is aria-hidden so the count is not read twice.
        $this->assertSame(2, substr_count($html, 'sr-only">Giỏ hàng (2 sản phẩm)') + substr_count($html, 'Giỏ hàng<span class="sr-only"> (2 sản phẩm)'));
        $this->assertSame(2, preg_match_all('/<span aria-hidden="true" class="absolute[^"]*">2<\/span>/', $html));
        $this->assertStringNotContainsString('aria-label="Giỏ hàng', $html);
    }
}
