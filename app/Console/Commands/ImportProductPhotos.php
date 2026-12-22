<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\ProductPhotoImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

class ImportProductPhotos extends Command
{
    /** @var list<string> */
    private const EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp'];

    /** @var list<list<string>> */
    private const EXTERIOR_GROUPS = [
        ['iphone-16-pro-max', 'iphone-16-pro'],
        ['iphone-16-plus', 'iphone-16'],
        ['iphone-15-pro-max', 'iphone-15-pro'],
        ['iphone-15-plus', 'iphone-15'],
        ['iphone-14-pro-max', 'iphone-14-pro'],
        ['iphone-14-plus', 'iphone-14'],
        ['iphone-13-pro-max', 'iphone-13-pro'],
        ['iphone-13', 'iphone-13-mini'],
        ['iphone-12-pro-max', 'iphone-12-pro'],
    ];

    /** @var list<string> */
    private const RECOMMENDED_FILES = [
        'iphone-16-pro-max.png',
        'iphone-16.png',
        'iphone-15-pro-max.png',
        'iphone-15.png',
        'iphone-14-pro-max.png',
        'iphone-14.png',
        'iphone-se-3-2022.png',
        'iphone-13-pro-max.png',
        'iphone-13.png',
        'iphone-12-pro-max.png',
        'iphone-12.png',
    ];

    protected $signature = 'products:import-photos
        {dir=raw-images : Thư mục chứa ảnh nguồn (.png, .jpg, .jpeg, .webp)}
        {--no-share : Không tự dùng chung ảnh giữa các cặp máy cùng ngoại hình (Pro/Pro Max, thường/Plus/mini)}
        {--dry-run : Chỉ xem trước ánh xạ, không ghi file hay cập nhật DB}';

    protected $description = 'Chuẩn hoá ảnh sản phẩm thực tế (khung vuông nền trắng kiểu studio) và gắn vào các sản phẩm trong database';

    public function handle(ProductPhotoImporter $importer): int
    {
        $rawDir = (string) $this->argument('dir');
        $directory = $this->resolveDirectory($rawDir);
        $dryRun = (bool) $this->option('dry-run');
        $shareSiblings = ! (bool) $this->option('no-share');

        if (! File::isDirectory($directory)) {
            if (! $dryRun) {
                File::makeDirectory($directory, 0755, true);
            }

            $this->warn("Thư mục ảnh nguồn chưa tồn tại: {$directory}");
            $this->line('Hãy thả các ảnh (.png, .jpg, .jpeg, .webp) đặt tên theo slug sản phẩm vào thư mục này. 11 tên gợi ý tối thiểu:');

            foreach (self::RECOMMENDED_FILES as $filename) {
                $this->line("  - {$filename}");
            }

            return self::FAILURE;
        }

        $files = $this->discoverImages($directory);

        if ($files === []) {
            $this->warn("Không tìm thấy file ảnh (.png, .jpg, .jpeg, .webp) trong: {$directory}");

            return self::FAILURE;
        }

        $products = Product::query()->orderBy('id')->get();
        $rows = [];
        $updated = 0;
        $skipped = [];
        $missingActive = [];
        $corruptPaths = [];

        foreach ($products as $product) {
            [$sourcePath, $sourceSlug] = $this->resolveSource($product->slug, $files, $shareSiblings);

            if ($sourcePath === null || $sourceSlug === null) {
                if ($product->status === 'active') {
                    $missingActive[] = $product->slug;
                }

                continue;
            }

            $matchType = $sourceSlug === $product->slug ? 'Riêng' : "Dùng chung từ {$sourceSlug}";
            $filename = basename($sourcePath);

            if ($dryRun) {
                $rows[] = [$product->slug, $filename, $matchType, 'Xem trước'];
                $updated++;

                continue;
            }

            if (isset($corruptPaths[$sourcePath])) {
                $skipped[] = "{$filename} (lỗi đọc file)";
                $rows[] = [$product->slug, $filename, $matchType, 'Bỏ qua (lỗi file)'];

                continue;
            }

            try {
                $importer->importForProduct($product, $sourcePath);
                $rows[] = [$product->slug, $filename, $matchType, 'Đã cập nhật'];
                $updated++;
            } catch (Throwable $exception) {
                $corruptPaths[$sourcePath] = true;
                $skipped[] = "{$filename}: {$exception->getMessage()}";
                $rows[] = [$product->slug, $filename, $matchType, 'Lỗi'];
                $this->warn("Không thể xử lý {$filename}: {$exception->getMessage()}");
            }
        }

        if ($rows !== []) {
            $this->table(['Sản phẩm (slug)', 'File nguồn', 'Kiểu gắn', 'Kết quả'], $rows);
        }

        $this->info($dryRun
            ? "Xem trước xong: sẽ cập nhật {$updated} sản phẩm."
            : "Đã nhập ảnh studio cho {$updated} sản phẩm.");

        if ($skipped !== []) {
            $this->warn('Các file bị bỏ qua do lỗi: '.count($skipped));
        }

        if ($missingActive !== []) {
            $this->line('Sản phẩm đang bán chưa có ảnh trong thư mục nguồn:');
            foreach ($missingActive as $slug) {
                $this->line("  - {$slug}");
            }
        }

        if (! $dryRun && ! file_exists(public_path('storage'))) {
            $this->warn('Chưa có liên kết public/storage. Hãy chạy: php artisan storage:link');
        }

        return self::SUCCESS;
    }

    private function resolveDirectory(string $dir): string
    {
        if (Str::startsWith($dir, ['/', '\\']) || preg_match('/^[A-Za-z]:[\\\\\/]/', $dir) === 1) {
            return $dir;
        }

        return base_path($dir);
    }

    /**
     * @return array<string, string> Normalized stem => full file path
     */
    private function discoverImages(string $directory): array
    {
        $files = [];

        foreach (File::files($directory) as $file) {
            $extension = Str::lower($file->getExtension());

            if (! in_array($extension, self::EXTENSIONS, true)) {
                continue;
            }

            $stem = Str::slug($file->getFilenameWithoutExtension());

            if ($stem === '') {
                continue;
            }

            $files[$stem] ??= $file->getPathname();
        }

        return $files;
    }

    /**
     * @param  array<string, string>  $files
     * @return array{0: string|null, 1: string|null}
     */
    private function resolveSource(string $slug, array $files, bool $shareSiblings): array
    {
        if (isset($files[$slug])) {
            return [$files[$slug], $slug];
        }

        if (! $shareSiblings) {
            return [null, null];
        }

        foreach (self::EXTERIOR_GROUPS as $group) {
            if (! in_array($slug, $group, true)) {
                continue;
            }

            foreach ($group as $sibling) {
                if ($sibling !== $slug && isset($files[$sibling])) {
                    return [$files[$sibling], $sibling];
                }
            }
        }

        return [null, null];
    }
}
