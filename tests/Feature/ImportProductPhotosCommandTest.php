<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImportProductPhotosCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $rawDir;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->rawDir = storage_path('framework/testing/raw-photos-'.uniqid());
        File::ensureDirectoryExists($this->rawDir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->rawDir);

        parent::tearDown();
    }

    private function makeProduct(string $slug, string $name, string $status = 'active'): Product
    {
        $product = Product::create([
            'category_id' => Category::firstOrCreate(['slug' => 'dien-thoai'], ['name' => 'Điện thoại'])->id,
            'brand_id' => Brand::firstOrCreate(['slug' => 'apple'], ['name' => 'Apple'])->id,
            'series_id' => ProductSeries::firstOrCreate(['slug' => 'iphone-16-series'], ['name' => 'iPhone 16 Series'])->id,
            'name' => $name,
            'slug' => $slug,
            'base_price' => 25000000,
            'status' => $status,
            'thumbnail' => "/images/products/{$slug}.webp",
            'thumbnail_thumb' => "/images/products/{$slug}-thumb.webp",
        ]);

        $product->variants()->create([
            'color' => 'Titan Sa Mạc (Desert)',
            'storage' => '256GB',
            'price' => 25000000,
            'sku' => 'SKU-'.uniqid(),
            'stock_quantity' => 5,
        ]);

        return $product;
    }

    /**
     * Create a real PNG image with a colored subject rectangle centered on a
     * white (or transparent) background so GD trim & studio framing run for real.
     */
    private function makeStudioPng(string $filename, int $width = 600, int $height = 900, bool $transparent = false, array $rgb = [30, 64, 175]): string
    {
        $path = "{$this->rawDir}/{$filename}";
        $img = imagecreatetruecolor($width, $height);

        if ($transparent) {
            imagesavealpha($img, true);
            $bg = imagecolorallocatealpha($img, 0, 0, 0, 127);
            imagefill($img, 0, 0, $bg);
        } else {
            $bg = imagecolorallocate($img, 255, 255, 255);
            imagefill($img, 0, 0, $bg);
        }

        $subject = imagecolorallocate($img, $rgb[0], $rgb[1], $rgb[2]);
        imagefilledrectangle($img, (int) ($width * 0.2), (int) ($height * 0.15), (int) ($width * 0.8), (int) ($height * 0.85), $subject);

        imagepng($img, $path);
        imagedestroy($img);

        return $path;
    }

    public function test_exact_slug_import_creates_studio_webp_and_hides_3d_notice(): void
    {
        $this->withoutVite();
        $product = $this->makeProduct('iphone-16-pro-max', 'iPhone 16 Pro Max');
        $this->makeStudioPng('iphone-16-pro-max.png', transparent: true);

        $this->artisan('products:import-photos', ['dir' => $this->rawDir])
            ->assertSuccessful();

        Storage::disk('public')->assertExists('products/real-iphone-16-pro-max.webp');
        Storage::disk('public')->assertExists('products/real-iphone-16-pro-max-thumb.webp');

        [$fullW, $fullH] = getimagesizefromstring(Storage::disk('public')->get('products/real-iphone-16-pro-max.webp'));
        [$thumbW, $thumbH] = getimagesizefromstring(Storage::disk('public')->get('products/real-iphone-16-pro-max-thumb.webp'));
        $this->assertSame([1000, 1000], [$fullW, $fullH]);
        $this->assertSame([500, 500], [$thumbW, $thumbH]);

        // Corners must be pure white after alpha compositing.
        $decoded = imagecreatefromstring(Storage::disk('public')->get('products/real-iphone-16-pro-max.webp'));
        $corner = imagecolorat($decoded, 5, 5);
        $this->assertGreaterThanOrEqual(250, ($corner >> 16) & 0xFF);
        $this->assertGreaterThanOrEqual(250, ($corner >> 8) & 0xFF);
        $this->assertGreaterThanOrEqual(250, $corner & 0xFF);
        imagedestroy($decoded);

        $fresh = $product->fresh();
        // No host: the photo must survive the shop moving to another domain.
        $this->assertSame('/storage/products/real-iphone-16-pro-max.webp', $fresh->thumbnail);
        $this->assertSame('/storage/products/real-iphone-16-pro-max-thumb.webp', $fresh->thumbnail_thumb);

        // Importing again must not delete the file it has just rewritten.
        $this->artisan('products:import-photos', ['dir' => $this->rawDir])->assertSuccessful();
        Storage::disk('public')->assertExists(['products/real-iphone-16-pro-max.webp', 'products/real-iphone-16-pro-max-thumb.webp']);

        $this->assertNull($fresh->illustration);

        $this->get(route('products.show', $fresh))
            ->assertOk()
            ->assertSee('src="'.$fresh->thumbnail.'"', false)
            ->assertDontSee('Ảnh dựng 3D minh hoạ.');
    }

    public function test_sibling_exterior_sharing_and_no_share_flag(): void
    {
        $proMax = $this->makeProduct('iphone-16-pro-max', 'iPhone 16 Pro Max');
        $pro = $this->makeProduct('iphone-16-pro', 'iPhone 16 Pro');
        $this->makeStudioPng('iphone-16-pro-max.png');

        // With --no-share, only the exact slug is updated.
        $this->artisan('products:import-photos', ['dir' => $this->rawDir, '--no-share' => true])
            ->assertSuccessful();

        Storage::disk('public')->assertExists('products/real-iphone-16-pro-max.webp');
        Storage::disk('public')->assertMissing('products/real-iphone-16-pro.webp');
        $this->assertSame('/images/products/iphone-16-pro.webp', $pro->fresh()->thumbnail);

        // Without --no-share, sibling shares the photo.
        $this->artisan('products:import-photos', ['dir' => $this->rawDir])
            ->assertSuccessful();

        Storage::disk('public')->assertExists('products/real-iphone-16-pro.webp');
        $this->assertStringContainsString('real-iphone-16-pro.webp', $pro->fresh()->thumbnail);

        // When both files exist, each product uses its own file.
        $this->makeStudioPng('iphone-16-pro.png', rgb: [220, 38, 38]);
        $this->artisan('products:import-photos', ['dir' => $this->rawDir])
            ->assertSuccessful();

        $proImg = imagecreatefromstring(Storage::disk('public')->get('products/real-iphone-16-pro.webp'));
        $proMaxImg = imagecreatefromstring(Storage::disk('public')->get('products/real-iphone-16-pro-max.webp'));
        $proCenter = imagecolorat($proImg, 500, 500);
        $proMaxCenter = imagecolorat($proMaxImg, 500, 500);
        $this->assertNotSame($proCenter, $proMaxCenter);
        $this->assertGreaterThan(150, ($proCenter >> 16) & 0xFF);
        imagedestroy($proImg);
        imagedestroy($proMaxImg);
        $this->assertStringContainsString('real-iphone-16-pro-max.webp', $proMax->fresh()->thumbnail);
    }

    public function test_dry_run_makes_no_writes_or_db_changes(): void
    {
        $product = $this->makeProduct('iphone-16-pro-max', 'iPhone 16 Pro Max');
        $this->makeStudioPng('iphone-16-pro-max.png');

        $this->artisan('products:import-photos', ['dir' => $this->rawDir, '--dry-run' => true])
            ->expectsOutputToContain('Xem trước xong')
            ->assertSuccessful();

        Storage::disk('public')->assertMissing('products/real-iphone-16-pro-max.webp');
        $this->assertSame('/images/products/iphone-16-pro-max.webp', $product->fresh()->thumbnail);
    }

    public function test_corrupt_file_is_skipped_while_valid_files_import(): void
    {
        $bad = $this->makeProduct('iphone-16', 'iPhone 16');
        $good = $this->makeProduct('iphone-16-pro-max', 'iPhone 16 Pro Max');
        File::put("{$this->rawDir}/iphone-16.png", 'not-an-image');
        $this->makeStudioPng('iphone-16-pro-max.png');

        $this->artisan('products:import-photos', ['dir' => $this->rawDir])
            ->expectsOutputToContain('Không thể xử lý iphone-16.png')
            ->assertSuccessful();

        Storage::disk('public')->assertMissing('products/real-iphone-16.webp');
        Storage::disk('public')->assertExists('products/real-iphone-16-pro-max.webp');
        $this->assertSame('/images/products/iphone-16.webp', $bad->fresh()->thumbnail);
        $this->assertStringContainsString('real-iphone-16-pro-max.webp', $good->fresh()->thumbnail);
    }

    public function test_admin_gallery_supports_multiple_uploads(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $product = $this->makeProduct('iphone-16-pro-max', 'iPhone 16 Pro Max');

        $this->actingAs($admin)->post(route('admin.products.images.store', $product), [
            'images' => [
                UploadedFile::fake()->image('goc-1.jpg', 800, 800),
                UploadedFile::fake()->image('goc-2.png', 800, 800),
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(2, $product->images()->count());
    }
}
