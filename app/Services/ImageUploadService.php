<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ImageUploadService
{
    private const FULL_MAX_DIMENSION = 1200;

    private const THUMB_MAX_DIMENSION = 600;

    private const WEBP_QUALITY = 80;

    /**
     * Without the host: saved with it, every photo breaks the day the shop
     * moves to another domain (or APP_URL is corrected).
     */
    private const URL_PREFIX = '/storage/';

    /**
     * Validation for every image upload. Only formats GD re-encodes (which also
     * drops EXIF, GPS included): Laravel's 'image' alone lets HEIC/AVIF/BMP
     * through, stored as-is and broken in most browsers. The pixel cap keeps a
     * small but huge-dimension file from exhausting memory while decoding.
     *
     * @var list<string>
     */
    public const RULE = ['image', 'mimes:jpg,jpeg,png,webp,gif', 'dimensions:max_width=6000,max_height=6000', 'max:12288'];

    /** @var list<string> */
    private const OPTIMIZABLE_MIMES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    /**
     * Store an uploaded image as two WebP variants: a full size (capped at
     * FULL_MAX_DIMENSION, for detail/zoom views) and a thumb (capped at
     * THUMB_MAX_DIMENSION, for grid cards and gallery strips), so listing
     * pages never ship a full-resolution photo for a small preview.
     * Nothing is ever stored as uploaded: a file served back unchanged (an
     * SVG, an HTML polyglot) could carry script, so anything GD cannot
     * re-encode is refused even if RULE is loosened one day.
     */
    public function store(UploadedFile $file, string $directory, string $field = 'image'): ImageVariant
    {
        if (! in_array($file->getMimeType(), self::OPTIMIZABLE_MIMES, true)) {
            throw new \InvalidArgumentException('Unsupported image type: '.$file->getMimeType());
        }

        // A 6000x6000 photo needs ~150 MB decoded; PHP's default is 128 MB.
        // Only ever raise the limit, never lower one set higher (or -1).
        $limit = ini_get('memory_limit');

        if ($limit !== '-1' && ini_parse_quantity($limit) < 512 * 1024 * 1024) {
            ini_set('memory_limit', '512M');
        }

        // A file cut short mid-upload keeps a valid header, so it passes the
        // image/dimensions rules and only fails here, where GD reads it all.
        $source = $this->readSource($file);

        if ($source === false) {
            throw ValidationException::withMessages([$field => 'Không đọc được ảnh này (file bị hỏng hoặc tải lên chưa xong). Hãy chọn lại ảnh khác.']);
        }

        if ($file->getMimeType() === 'image/jpeg') {
            $source = $this->applyOrientation($source, $this->jpegOrientation($file->getRealPath()));
        }
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);

        $basename = Str::random(40);
        $url = $this->renderVariant($source, $sourceWidth, $sourceHeight, self::FULL_MAX_DIMENSION, $directory, $basename);
        $thumbUrl = $this->renderVariant($source, $sourceWidth, $sourceHeight, self::THUMB_MAX_DIMENSION, $directory, $basename.'-thumb');

        imagedestroy($source);

        return new ImageVariant($url, $thumbUrl);
    }

    /**
     * Remove the files behind URLs this service handed out. URLs that do not
     * point at the public disk (seeded remote photos) are left alone.
     */
    public function delete(?string ...$urls): void
    {
        $paths = collect($urls)
            ->filter(fn (?string $url) => $url !== null && str_starts_with($url, self::URL_PREFIX))
            ->map(fn (string $url) => substr($url, strlen(self::URL_PREFIX)))
            ->unique()
            ->all();

        Storage::disk('public')->delete($paths);
    }

    private function renderVariant(GdImage $source, int $sourceWidth, int $sourceHeight, int $maxDimension, string $directory, string $filename): string
    {
        [$width, $height] = $this->fitDimensions($sourceWidth, $sourceHeight, $maxDimension);

        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight);

        $path = $directory.'/'.$filename.'.webp';

        ob_start();
        imagewebp($canvas, null, self::WEBP_QUALITY);
        Storage::disk('public')->put($path, ob_get_clean());
        imagedestroy($canvas);

        return self::URL_PREFIX.$path;
    }

    private function readSource(UploadedFile $file): GdImage|false
    {
        // @: GD warns on a broken file before returning false; the caller reports it.
        return match ($file->getMimeType()) {
            'image/png' => @imagecreatefrompng($file->getRealPath()),
            'image/webp' => @imagecreatefromwebp($file->getRealPath()),
            'image/gif' => @imagecreatefromgif($file->getRealPath()),
            default => @imagecreatefromjpeg($file->getRealPath()),
        };
    }

    /**
     * Phones save photos sideways plus an EXIF tag saying how to turn them;
     * re-encoding drops the tag, so the turn has to be applied here.
     */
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

        return $angle === 0 ? $image : imagerotate($image, $angle, 0);
    }

    /**
     * The EXIF Orientation tag (1 = upright). Reads it directly when the exif
     * extension is missing, as it is on some PHP builds.
     */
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
        $u16 = fn (int $at) => strlen($tiff) >= $at + 2 ? unpack($little ? 'v' : 'n', $tiff, $at)[1] : 0;
        $u32 = fn (int $at) => strlen($tiff) >= $at + 4 ? unpack($little ? 'V' : 'N', $tiff, $at)[1] : 0;
        $ifd = $u32(4);

        for ($i = 0, $count = $u16($ifd); $i < $count; $i++) {
            if ($u16($ifd + 2 + $i * 12) === 0x0112) {
                return $u16($ifd + 2 + $i * 12 + 8);
            }
        }

        return 1;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function fitDimensions(int $width, int $height, int $maxDimension): array
    {
        if ($width <= $maxDimension && $height <= $maxDimension) {
            return [$width, $height];
        }

        $ratio = min($maxDimension / $width, $maxDimension / $height);

        return [(int) round($width * $ratio), (int) round($height * $ratio)];
    }
}
