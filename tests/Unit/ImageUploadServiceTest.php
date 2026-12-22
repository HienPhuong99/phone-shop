<?php

namespace Tests\Unit;

use App\Services\ImageUploadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImageUploadServiceTest extends TestCase
{
    public function test_it_downscales_an_oversized_image_and_reencodes_it_as_webp(): void
    {
        Storage::fake('public');

        $file = UploadedFile::fake()->image('photo.png', 2000, 1500);

        $image = (new ImageUploadService)->store($file, 'products');

        $path = 'products/'.basename(parse_url($image->url, PHP_URL_PATH));
        $this->assertStringEndsWith('.webp', $path);
        Storage::disk('public')->assertExists($path);

        [$width, $height] = getimagesize(Storage::disk('public')->path($path));
        $this->assertLessThanOrEqual(1200, $width);
        $this->assertLessThanOrEqual(1200, $height);
        $this->assertEqualsWithDelta(4 / 3, $width / $height, 0.01);
    }

    public function test_it_leaves_an_already_small_full_image_at_its_original_size(): void
    {
        Storage::fake('public');

        $file = UploadedFile::fake()->image('photo.jpg', 400, 300);

        $image = (new ImageUploadService)->store($file, 'products');

        $path = 'products/'.basename(parse_url($image->url, PHP_URL_PATH));
        [$width, $height] = getimagesize(Storage::disk('public')->path($path));

        $this->assertSame(400, $width);
        $this->assertSame(300, $height);
    }

    public function test_it_also_generates_a_smaller_thumb_variant(): void
    {
        Storage::fake('public');

        $file = UploadedFile::fake()->image('photo.jpg', 2000, 1500);

        $image = (new ImageUploadService)->store($file, 'products');

        $this->assertNotSame($image->url, $image->thumbUrl);

        $thumbPath = 'products/'.basename(parse_url($image->thumbUrl, PHP_URL_PATH));
        $this->assertStringEndsWith('-thumb.webp', $thumbPath);
        Storage::disk('public')->assertExists($thumbPath);

        [$thumbWidth, $thumbHeight] = getimagesize(Storage::disk('public')->path($thumbPath));
        $this->assertLessThanOrEqual(600, $thumbWidth);
        $this->assertLessThanOrEqual(600, $thumbHeight);
        $this->assertEqualsWithDelta(4 / 3, $thumbWidth / $thumbHeight, 0.01);
    }

    public function test_a_server_on_php_default_memory_limit_gets_room_to_decode_a_big_photo_but_a_higher_one_is_kept(): void
    {
        Storage::fake('public');
        $before = ini_get('memory_limit');

        try {
            // Below 512M like PHP's 128M default, but above what a long test run already uses.
            ini_set('memory_limit', '300M');
            (new ImageUploadService)->store(UploadedFile::fake()->image('a.jpg', 400, 400), 'products');
            $this->assertSame('512M', ini_get('memory_limit'));

            ini_set('memory_limit', '1G');
            (new ImageUploadService)->store(UploadedFile::fake()->image('b.jpg', 400, 400), 'products');
            $this->assertSame('1G', ini_get('memory_limit'));
        } finally {
            ini_set('memory_limit', $before);
        }
    }

    /** Nix PHP loads its extensions through PHP_INI_SCAN_DIR: overwriting it stops the site from booting. */
    public function test_the_deploy_command_keeps_the_ini_dir_php_already_has(): void
    {
        $toml = file_get_contents(__DIR__.'/../../nixpacks.toml');

        $this->assertStringContainsString('PHP_INI_SCAN_DIR="$(php -r "echo getenv(\'PHP_INI_SCAN_DIR\');"):$PWD/deploy/php"', $toml);
        $this->assertFileExists(__DIR__.'/../../deploy/php/uploads.ini');
        // Without it PHP prints warnings into the page and an oversized upload answers 200.
        $this->assertSame('', parse_ini_file(__DIR__.'/../../deploy/php/errors.ini')['display_errors']);
    }
}
