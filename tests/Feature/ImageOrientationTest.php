<?php

namespace Tests\Feature;

use App\Services\ImageUploadService;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImageOrientationTest extends TestCase
{
    /** Upright picture: 30 wide, 60 tall, red top-left corner, white elsewhere. */
    private function upright(): GdImage
    {
        $image = imagecreatetruecolor(30, 60);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagefilledrectangle($image, 0, 0, 14, 14, imagecolorallocate($image, 255, 0, 0));

        return $image;
    }

    /** How a camera would have stored the upright picture for EXIF orientation $o. */
    private function storedFor(int $o): GdImage
    {
        $image = $this->upright();
        $cw = fn (GdImage $i) => imagerotate($i, -90, 0);

        return match ($o) {
            2 => tap($image, fn ($i) => imageflip($i, IMG_FLIP_HORIZONTAL)),
            3 => imagerotate($image, 180, 0),
            4 => tap($image, fn ($i) => imageflip($i, IMG_FLIP_VERTICAL)),
            5 => tap($cw($image), fn ($i) => imageflip($i, IMG_FLIP_HORIZONTAL)),
            6 => imagerotate($image, 90, 0),
            7 => tap($cw($image), fn ($i) => imageflip($i, IMG_FLIP_VERTICAL)),
            8 => $cw($image),
            default => $image,
        };
    }

    private function jpegWithOrientation(int $o): UploadedFile
    {
        ob_start();
        imagejpeg($this->storedFor($o), null, 95);
        $jpeg = ob_get_clean();

        $tiff = "MM\0*\0\0\0\x08".pack('n', 1).pack('nnNn', 0x0112, 3, 1, $o)."\0\0".pack('N', 0);
        $app1 = "\xFF\xE1".pack('n', strlen("Exif\0\0".$tiff) + 2)."Exif\0\0".$tiff;
        $path = tempnam(sys_get_temp_dir(), 'exif');
        file_put_contents($path, substr($jpeg, 0, 2).$app1.substr($jpeg, 2));

        return new UploadedFile($path, "o{$o}.jpg", 'image/jpeg', null, true);
    }

    private function storedImage(string $url): GdImage
    {
        $path = str_replace(Storage::disk('public')->url(''), '', $url);

        return imagecreatefromstring(Storage::disk('public')->get($path));
    }

    public function test_every_exif_orientation_comes_out_upright(): void
    {
        Storage::fake('public');

        foreach (range(1, 8) as $o) {
            $image = $this->storedImage(app(ImageUploadService::class)->store($this->jpegWithOrientation($o), 'products')->url);
            $red = fn (int $x, int $y) => (imagecolorat($image, $x, $y) >> 16 & 0xFF) > 200 && (imagecolorat($image, $x, $y) >> 8 & 0xFF) < 80;

            $this->assertSame([30, 60], [imagesx($image), imagesy($image)], "orientation {$o}");
            $this->assertTrue($red(3, 3), "orientation {$o}: red corner should be top-left");
            $this->assertFalse($red(26, 56), "orientation {$o}");
        }
    }

    public function test_webp_and_gif_uploads_are_read(): void
    {
        Storage::fake('public');

        foreach (['webp' => 'imagewebp', 'gif' => 'imagegif'] as $ext => $encode) {
            $path = tempnam(sys_get_temp_dir(), 'img');
            $encode($this->upright(), $path);
            $variant = app(ImageUploadService::class)->store(new UploadedFile($path, "a.{$ext}", "image/{$ext}", null, true), 'products');

            $this->assertSame(30, imagesx($this->storedImage($variant->url)), $ext);
        }
    }
}
