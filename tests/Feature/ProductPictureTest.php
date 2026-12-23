<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Post;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductPictureTest extends TestCase
{
    use RefreshDatabase;

    private ?string $publicPath = null;

    protected function tearDown(): void
    {
        if ($this->publicPath) {
            File::deleteDirectory($this->publicPath);
        }

        parent::tearDown();
    }

    /** Stand-in pictures in a throwaway public folder. */
    private function withPictures(string ...$paths): void
    {
        $this->publicPath = storage_path('framework/testing/public-'.uniqid());

        foreach ($paths as $path) {
            File::ensureDirectoryExists(dirname("{$this->publicPath}/images/{$path}"));
            File::put("{$this->publicPath}/images/{$path}", 'x');
        }

        $this->app->usePublicPath($this->publicPath);
        $this->withoutVite();
    }

    /** @param array<string, mixed> $attributes */
    private function product(array $attributes = []): Product
    {
        $product = Product::create($attributes + [
            'category_id' => Category::firstOrCreate(['slug' => 'dien-thoai'], ['name' => 'Điện thoại'])->id,
            'brand_id' => Brand::firstOrCreate(['slug' => 'apple'], ['name' => 'Apple'])->id,
            'series_id' => ProductSeries::firstOrCreate(['slug' => 'iphone-16-series'], ['name' => 'iPhone 16 Series'])->id,
            'name' => 'iPhone 16', 'slug' => 'iphone-16', 'base_price' => 20000000, 'status' => 'active',
            'thumbnail' => '/images/products/iphone-16.webp', 'thumbnail_thumb' => '/images/products/iphone-16-thumb.webp',
        ]);

        foreach (['Đen' => 20000000, 'Xanh Mòng Két' => 21000000, 'Trắng' => 22000000] as $color => $price) {
            $product->variants()->create([
                'color' => $color, 'storage' => '128GB', 'price' => $price, 'sku' => 'SKU-'.uniqid(), 'stock_quantity' => 5,
            ]);
        }

        return $product;
    }

    public function test_the_product_page_shows_the_render_in_the_selected_colour(): void
    {
        $this->withPictures('products/iphone-16/den.webp', 'products/iphone-16/xanh-mong-ket.webp', 'products/og/iphone-16.jpg');
        $product = $this->product();
        $variant = fn (string $color) => $product->variants()->where('color', $color)->value('id');

        $this->get(route('products.show', $product))
            ->assertSee('src="/images/products/iphone-16/den.webp"', false)
            ->assertSee('alt="iPhone 16 màu Đen"', false)
            ->assertSee('Ảnh dựng 3D minh hoạ.')
            ->assertSee('<meta property="og:image" content="'.url('/images/products/og/iphone-16.jpg').'">', false)
            ->assertSee('"image":'.json_encode([url('/images/products/og/iphone-16.jpg')]), false);

        $this->get(route('products.show', ['product' => $product, 'phien-ban' => $variant('Xanh Mòng Két')]))
            ->assertSee('src="/images/products/iphone-16/xanh-mong-ket.webp"', false)
            ->assertSee('alt="iPhone 16 màu Xanh Mòng Két"', false);

        // Never drawn in white: the model's own picture, and no colour claimed.
        $this->get(route('products.show', ['product' => $product, 'phien-ban' => $variant('Trắng')]))
            ->assertSee('src="/images/products/iphone-16.webp"', false)
            ->assertDontSee('iPhone 16 màu Trắng')
            ->assertSee('drawn\u0022:false', false);
    }

    public function test_a_card_shows_the_colour_the_list_was_filtered_by(): void
    {
        $this->withPictures('products/iphone-16/den.webp', 'products/iphone-16/xanh-mong-ket.webp');
        $this->product();

        $this->get(route('products.index'))->assertSee('src="/images/products/iphone-16/den-thumb.webp"', false);
        $this->get(route('products.index', ['color' => ['Xanh Mòng Két']]))
            ->assertSee('src="/images/products/iphone-16/xanh-mong-ket-thumb.webp"', false);
    }

    public function test_an_uploaded_photo_always_wins_over_the_renders(): void
    {
        $this->withPictures('products/iphone-16/den.webp', 'products/og/iphone-16.jpg');
        $product = $this->product(['thumbnail' => '/storage/products/that.webp', 'thumbnail_thumb' => '/storage/products/that-thumb.webp']);

        $this->get(route('products.show', $product))
            ->assertSee('src="/storage/products/that.webp"', false)
            ->assertSee('<meta property="og:image" content="'.url('/storage/products/that.webp').'">', false)
            ->assertDontSee('/images/products/iphone-16', false)
            ->assertDontSee('Ảnh dựng 3D minh hoạ.');
        $this->get(route('products.index'))->assertSee('src="/storage/products/that-thumb.webp"', false);
    }

    public function test_a_product_without_a_picture_shows_the_grey_phone(): void
    {
        $product = $this->product(['thumbnail' => null, 'thumbnail_thumb' => null]);

        foreach ([route('products.show', $product), route('products.index'), route('home')] as $page) {
            $this->get($page)->assertSee('src="/images/products/placeholder.svg"', false);
        }

        $this->get(route('products.show', $product))->assertDontSee('Ảnh dựng 3D minh hoạ.');
    }

    public function test_replacing_or_deleting_a_render_in_the_admin_leaves_our_files_alone(): void
    {
        Storage::fake('public');
        $files = ['products/iphone-16.webp', 'products/iphone-16-thumb.webp'];
        $this->withPictures(...$files);
        // The same paths on the upload disk: only a URL that is not an upload's may be ignored.
        Storage::disk('public')->put('images/products/iphone-16.webp', 'x');
        $admin = User::factory()->create(['is_admin' => true]);
        $product = $this->product();

        $this->actingAs($admin)->put(route('admin.products.update', $product), [
            'thumbnail' => UploadedFile::fake()->image('moi.jpg'),
        ] + $product->only('name', 'category_id', 'brand_id', 'series_id', 'base_price', 'status'))->assertSessionHasNoErrors();
        $this->assertStringContainsString('/storage/products/', $product->fresh()->thumbnail);

        $this->actingAs($admin)->delete(route('admin.products.destroy', $this->product(['slug' => 'iphone-16-b'])));
        $this->assertDatabaseMissing('products', ['slug' => 'iphone-16-b']);

        Storage::disk('public')->assertExists('images/products/iphone-16.webp');
        foreach ($files as $file) {
            $this->assertFileExists(public_path("images/{$file}"));
        }
    }

    public function test_the_migration_moves_only_untouched_seeded_drawings(): void
    {
        $seeded = $this->product(['thumbnail' => '/images/products/iphone-16.svg', 'thumbnail_thumb' => null]);
        $uploaded = $this->product(['slug' => 'b', 'thumbnail' => '/storage/products/x.webp', 'thumbnail_thumb' => '/storage/products/x-thumb.webp']);
        $migration = require database_path('migrations/2026_12_22_000001_point_products_at_rendered_pictures.php');

        $migration->up();
        $this->assertSame(['/images/products/iphone-16.webp', '/images/products/iphone-16-thumb.webp'], array_values($seeded->fresh()->only('thumbnail', 'thumbnail_thumb')));
        $this->assertSame('/storage/products/x.webp', $uploaded->fresh()->thumbnail);

        $migration->down();
        $this->assertSame(['/images/products/iphone-16.svg', null], array_values($seeded->fresh()->only('thumbnail', 'thumbnail_thumb')));
        $this->assertSame('/storage/products/x-thumb.webp', $uploaded->fresh()->thumbnail_thumb);
    }

    public function test_a_post_cover_falls_back_from_upload_to_article_to_topic(): void
    {
        $this->withPictures('posts/co-bia.jpg');
        $post = fn (array $attributes) => Post::factory()->create($attributes + ['topic' => 'so-sanh', 'thumbnail' => null]);

        $uploaded = $post(['slug' => 'tai-len', 'thumbnail' => '/storage/posts/a.webp', 'thumbnail_thumb' => '/storage/posts/a-thumb.webp']);
        $this->assertSame(['/storage/posts/a.webp', '/storage/posts/a-thumb.webp'], [$uploaded->cover_url, $uploaded->cover_thumb_url]);

        $drawn = $post(['slug' => 'co-bia']);
        $this->assertSame(['/images/posts/co-bia.jpg', '/images/posts/co-bia.jpg'], [$drawn->cover_url, $drawn->cover_thumb_url]);

        $this->assertSame('/images/posts/topic-so-sanh.jpg', $post(['slug' => 'chua-co'])->cover_url);

        $this->get(route('posts.show', $drawn))
            ->assertSee('<meta property="og:image" content="'.url('/images/posts/co-bia.jpg').'">', false)
            ->assertSee('"image":'.json_encode([url('/images/posts/co-bia.jpg')]), false);
    }

    public function test_every_seeded_colour_has_its_own_tone_for_the_dot(): void
    {
        $this->seed();

        foreach (Product::with('variants')->get() as $product) {
            $missing = $product->variants->pluck('color')->unique()->diff(array_keys($product->colorTones()));
            $this->assertEmpty($missing, "{$product->slug}: ".$missing->implode(', '));
        }

        $this->assertSame('#b01e2e', Product::firstWhere('slug', 'iphone-7')->colorTones()['(PRODUCT)RED']);
        $this->assertSame([], (new Product(['slug' => 'may-shop-tu-them']))->colorTones());
    }

    public function test_a_studio_picture_stands_for_its_own_colour_and_the_renders_for_the_others(): void
    {
        $this->withPictures('products/iphone-16/den.webp', 'products/iphone-16/xanh-luu-ly-ultramarine.webp');
        $product = $this->product(['thumbnail' => '/images/products/studio/iphone-16.webp', 'thumbnail_thumb' => '/images/products/studio/iphone-16-thumb.webp']);
        $blue = $product->variants()->create(['color' => 'Xanh Lưu Ly (Ultramarine)', 'storage' => '128GB', 'price' => 20000000, 'sku' => 'SKU-LUU-LY', 'stock_quantity' => 5]);
        $black = $product->variants()->firstWhere('color', 'Đen');

        // Same price as black: the page and the card open on the colour of the studio picture.
        $this->get(route('products.show', $product))
            ->assertSee('src="/images/products/studio/iphone-16.webp"', false)
            ->assertSee('alt="iPhone 16 màu Xanh Lưu Ly (Ultramarine)"', false)
            ->assertSee('Ảnh minh hoạ.');
        $this->get(route('products.index'))->assertSee('src="/images/products/studio/iphone-16-thumb.webp"', false);

        $this->get(route('products.show', ['product' => $product, 'phien-ban' => $black->id]))
            ->assertSee('src="/images/products/iphone-16/den.webp"', false)
            ->assertSee('Ảnh dựng 3D minh hoạ.');
        $this->get(route('products.index', ['color' => ['Đen']]))->assertSee('src="/images/products/iphone-16/den-thumb.webp"', false);

        // Sold out in that colour: open on one that can be bought.
        $blue->update(['stock_quantity' => 0]);
        $this->get(route('products.show', $product))->assertSee('src="/images/products/iphone-16/den.webp"', false);
    }

    public function test_every_studio_colour_is_one_the_shop_sells(): void
    {
        $this->seed();

        foreach (Product::with('variants')->where('thumbnail', 'like', '/images/products/studio/%')->get() as $product) {
            $this->assertContains($product->thumbnail, $product->variants->map(fn ($variant) => $product->illustrationIn($variant->color)['url']), $product->slug);
        }
    }

    public function test_studio_photo_migration_moves_only_seeded_renders_and_hides_3d_notice(): void
    {
        $this->withoutVite();
        $seeded = $this->product(['slug' => 'iphone-16-pro-max', 'name' => 'iPhone 16 Pro Max', 'thumbnail' => '/images/products/iphone-16-pro-max.webp', 'thumbnail_thumb' => '/images/products/iphone-16-pro-max-thumb.webp']);
        $uploaded = $this->product(['slug' => 'iphone-16', 'name' => 'iPhone 16', 'thumbnail' => '/storage/products/shop.webp', 'thumbnail_thumb' => '/storage/products/shop-thumb.webp']);
        $migration = require database_path('migrations/2026_12_23_000001_point_active_products_at_studio_photos.php');

        $migration->up();
        $this->assertSame(['/images/products/studio/iphone-16-pro-max.webp', '/images/products/studio/iphone-16-pro-max-thumb.webp'], array_values($seeded->fresh()->only('thumbnail', 'thumbnail_thumb')));
        $this->assertSame('/storage/products/shop.webp', $uploaded->fresh()->thumbnail);

        $this->get(route('products.show', $seeded->fresh()))
            ->assertOk()
            ->assertSee('src="/images/products/studio/iphone-16-pro-max.webp"', false)
            ->assertDontSee('Ảnh dựng 3D minh hoạ.');

        $migration->down();
        $this->assertSame(['/images/products/iphone-16-pro-max.webp', '/images/products/iphone-16-pro-max-thumb.webp'], array_values($seeded->fresh()->only('thumbnail', 'thumbnail_thumb')));
        $this->assertSame('/storage/products/shop-thumb.webp', $uploaded->fresh()->thumbnail_thumb);
    }

    public function test_remaining_studio_photo_migration_moves_all_seven_models_and_keeps_uploads(): void
    {
        $this->withoutVite();
        $seeded = $this->product(['slug' => 'iphone-14-pro-max', 'name' => 'iPhone 14 Pro Max', 'thumbnail' => '/images/products/iphone-14-pro-max.webp', 'thumbnail_thumb' => '/images/products/iphone-14-pro-max-thumb.webp']);
        $uploaded = $this->product(['slug' => 'iphone-12', 'name' => 'iPhone 12', 'thumbnail' => '/storage/products/shop-12.webp', 'thumbnail_thumb' => '/storage/products/shop-12-thumb.webp']);
        $migration = require database_path('migrations/2026_12_23_000002_point_remaining_active_products_at_studio_photos.php');

        $migration->up();
        $this->assertSame(['/images/products/studio/iphone-14-pro-max.webp', '/images/products/studio/iphone-14-pro-max-thumb.webp'], array_values($seeded->fresh()->only('thumbnail', 'thumbnail_thumb')));
        $this->assertSame('/storage/products/shop-12.webp', $uploaded->fresh()->thumbnail);

        $this->get(route('products.show', $seeded->fresh()))
            ->assertOk()
            ->assertSee('src="/images/products/studio/iphone-14-pro-max.webp"', false)
            ->assertDontSee('Ảnh dựng 3D minh hoạ.');

        $migration->down();
        $this->assertSame(['/images/products/iphone-14-pro-max.webp', '/images/products/iphone-14-pro-max-thumb.webp'], array_values($seeded->fresh()->only('thumbnail', 'thumbnail_thumb')));
        $this->assertSame('/storage/products/shop-12-thumb.webp', $uploaded->fresh()->thumbnail_thumb);
    }

    public function test_all_twenty_active_seeded_products_use_studio_photos_without_3d_notice(): void
    {
        $this->seed();
        $active = Product::active()->get();

        $this->assertCount(20, $active);

        foreach ($active as $product) {
            $this->assertStringStartsWith('/images/products/studio/', $product->thumbnail, $product->slug);
            $this->assertSame($product->slug, $product->illustration);
            $this->assertFileExists(public_path(ltrim($product->thumbnail, '/')));
            $this->assertFileExists(public_path(ltrim($product->thumbnail_thumb, '/')));
        }
    }

    public function test_every_seeded_product_and_article_has_its_pictures(): void
    {
        $this->seed();
        $expected = collect(['favicon.ico', 'apple-touch-icon.png', 'images/products/placeholder.svg']);

        foreach (Product::with('variants')->get() as $product) {
            if (! $product->illustration) {
                $expected->push(ltrim($product->thumbnail, '/'), ltrim($product->thumbnail_thumb, '/'));

                continue;
            }

            $name = "images/products/{$product->illustration}";
            $expected->push("{$name}.webp", "{$name}-thumb.webp", "images/products/og/{$product->illustration}.jpg");

            foreach ($product->variants->pluck('color')->unique() as $color) {
                $expected->push("{$name}/".Str::slug($color).'.webp', "{$name}/".Str::slug($color).'-thumb.webp');
            }
        }

        foreach (Post::pluck('slug')->merge(collect(Post::TOPICS)->keys()->map(fn ($topic) => "topic-{$topic}")) as $name) {
            $expected->push("images/posts/{$name}.jpg");
        }

        $missing = $expected->reject(fn (string $path) => is_file(public_path($path)) && filesize(public_path($path)) > 0);

        $this->assertSame([], $missing->values()->all());
    }
}
