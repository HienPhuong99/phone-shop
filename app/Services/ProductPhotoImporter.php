<?php

namespace App\Services;

use App\Models\Product;
use GdImage;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ProductPhotoImporter
{
    private const FULL_SIZE = 1400;

    private const FULL_CONTENT_SIZE = 1176;

    private const FULL_WEBP_QUALITY = 92;

    private const THUMB_SIZE = 700;

    private const THUMB_CONTENT_SIZE = 588;

    private const THUMB_WEBP_QUALITY = 90;

    private const WHITE_THRESHOLD = 248;

    public function __construct(private readonly ImageUploadService $imageUploadService) {}

    /**
     * Normalize a raw product photo into full (1000x1000) and thumb (500x500)
     * studio-framed WebP images on a pure white background, update the product,
     * and delete any previously uploaded storage thumbnail that is replaced.
     *
     * @return array{url: string, thumb_url: string}
     */
    public function importForProduct(Product $product, string $sourcePath): array
    {
        $this->ensureMemoryLimit();

        $source = $this->readSource($sourcePath);

        if ($source === false) {
            throw new RuntimeException("Không đọc được file ảnh: {$sourcePath}");
        }

        try {
            $white = $this->compositeOnWhite($source);
        } finally {
            imagedestroy($source);
        }

        try {
            [$cropX, $cropY, $cropW, $cropH] = $this->findContentBounds($white);

            $fullPath = "products/real-{$product->slug}.webp";
            $thumbPath = "products/real-{$product->slug}-thumb.webp";

            $fullBinary = $this->renderStudioWebp(
                $white,
                $cropX,
                $cropY,
                $cropW,
                $cropH,
                self::FULL_SIZE,
                self::FULL_CONTENT_SIZE,
                self::FULL_WEBP_QUALITY,
            );
            $thumbBinary = $this->renderStudioWebp(
                $white,
                $cropX,
                $cropY,
                $cropW,
                $cropH,
                self::THUMB_SIZE,
                self::THUMB_CONTENT_SIZE,
                self::THUMB_WEBP_QUALITY,
            );
        } finally {
            imagedestroy($white);
        }

        Storage::disk('public')->put($fullPath, $fullBinary);
        Storage::disk('public')->put($thumbPath, $thumbBinary);

        $fullUrl = ImageUploadService::URL_PREFIX.$fullPath;
        $thumbUrl = ImageUploadService::URL_PREFIX.$thumbPath;

        $oldThumbnails = array_filter([
            $product->thumbnail !== $fullUrl ? $product->thumbnail : null,
            $product->thumbnail_thumb !== $thumbUrl ? $product->thumbnail_thumb : null,
        ]);

        $product->update([
            'thumbnail' => $fullUrl,
            'thumbnail_thumb' => $thumbUrl,
        ]);

        if ($oldThumbnails !== []) {
            $this->imageUploadService->delete(...$oldThumbnails);
        }

        return [
            'url' => $fullUrl,
            'thumb_url' => $thumbUrl,
        ];
    }

    private function ensureMemoryLimit(): void
    {
        $limit = ini_get('memory_limit');

        if ($limit !== '-1' && ini_parse_quantity($limit) < 512 * 1024 * 1024) {
            ini_set('memory_limit', '512M');
        }
    }

    private function readSource(string $path): GdImage|false
    {
        $info = @getimagesize($path);

        if ($info === false) {
            return false;
        }

        $image = match ($info['mime'] ?? '') {
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => @imagecreatefromwebp($path),
            'image/jpeg' => @imagecreatefromjpeg($path),
            default => false,
        };

        if ($image === false) {
            return false;
        }

        if (($info['mime'] ?? '') === 'image/jpeg') {
            $image = $this->applyOrientation($image, $this->jpegOrientation($path));
        }

        return $image;
    }

    private function compositeOnWhite(GdImage $source): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);

        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, true);
        imagefilledrectangle($canvas, 0, 0, $width - 1, $height - 1, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $source, 0, 0, 0, 0, $width, $height);

        return $canvas;
    }

    /**
     * Find the tight bounding box of non-white pixels (with a small 2px safety
     * margin). Falls back to the full canvas if the image is all-white.
     *
     * @return array{0: int, 1: int, 2: int, 3: int}
     */
    private function findContentBounds(GdImage $image): array
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $step = max($width, $height) > 1200 ? 2 : 1;

        $minX = $width;
        $minY = $height;
        $maxX = -1;
        $maxY = -1;

        for ($y = 0; $y < $height; $y += $step) {
            for ($x = 0; $x < $width; $x += $step) {
                $rgb = imagecolorat($image, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;

                if ($r < self::WHITE_THRESHOLD || $g < self::WHITE_THRESHOLD || $b < self::WHITE_THRESHOLD) {
                    if ($x < $minX) {
                        $minX = $x;
                    }
                    if ($y < $minY) {
                        $minY = $y;
                    }
                    if ($x > $maxX) {
                        $maxX = $x;
                    }
                    if ($y > $maxY) {
                        $maxY = $y;
                    }
                }
            }
        }

        if ($maxX < $minX || $maxY < $minY) {
            return [0, 0, $width, $height];
        }

        $minX = max(0, $minX - 2);
        $minY = max(0, $minY - 2);
        $maxX = min($width - 1, $maxX + 2);
        $maxY = min($height - 1, $maxY + 2);

        return [$minX, $minY, $maxX - $minX + 1, $maxY - $minY + 1];
    }

    private function renderStudioWebp(
        GdImage $source,
        int $cropX,
        int $cropY,
        int $cropW,
        int $cropH,
        int $canvasSize,
        int $contentBoxSize,
        int $quality,
    ): string {
        $canvas = imagecreatetruecolor($canvasSize, $canvasSize);
        imagealphablending($canvas, true);
        imagefilledrectangle($canvas, 0, 0, $canvasSize - 1, $canvasSize - 1, imagecolorallocate($canvas, 255, 255, 255));

        $scale = min($contentBoxSize / $cropW, $contentBoxSize / $cropH);
        $destW = max(1, (int) round($cropW * $scale));
        $destH = max(1, (int) round($cropH * $scale));
        $destX = (int) round(($canvasSize - $destW) / 2);
        $destY = (int) round(($canvasSize - $destH) / 2);

        imagecopyresampled($canvas, $source, $destX, $destY, $cropX, $cropY, $destW, $destH, $cropW, $cropH);

        ob_start();
        imagewebp($canvas, null, $quality);
        $binary = (string) ob_get_clean();
        imagedestroy($canvas);

        return $binary;
    }

    private function applyOrientation(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, $orientation === 5 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }

        if ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        $angle = match ($orientation) {
            3 => 180,
            5, 6, 7 => -90,
            8 => 90,
            default => 0,
        };

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }

    private function jpegOrientation(string $path): int
    {
        if (function_exists('exif_read_data')) {
            return (int) (@exif_read_data($path)['Orientation'] ?? 1);
        }

        $head = (string) file_get_contents($path, false, null, 0, 65536);
        $start = strpos($head, "Exif\0\0");

        if ($start === false) {
            return 1;
        }

        $tiff = substr($head, $start + 6);
        $little = str_starts_with($tiff, 'II');
        $u16 = fn (int $at): int => strlen($tiff) >= $at + 2 ? unpack($little ? 'v' : 'n', $tiff, $at)[1] : 0;
        $u32 = fn (int $at): int => strlen($tiff) >= $at + 4 ? unpack($little ? 'V' : 'N', $tiff, $at)[1] : 0;
        $ifd = $u32(4);

        for ($i = 0, $count = $u16($ifd); $i < $count; $i++) {
            if ($u16($ifd + 2 + $i * 12) === 0x0112) {
                return $u16($ifd + 2 + $i * 12 + 8);
            }
        }

        return 1;
    }
}
