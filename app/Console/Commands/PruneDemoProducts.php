<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSeries;
use Database\Factories\ProductFactory;
use Database\Seeders\ProductSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use ReflectionMethod;

class PruneDemoProducts extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'products:prune-demo {--force : Skip the confirmation prompt}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete leftover Product::factory() demo rows (a model name + 4 random digits) that predate ProductSeeder, one-off cleanup for envs seeded before the real catalog existed';

    public function handle(): int
    {
        $realSlugs = $this->realCatalogSlugs();

        $modelSlugs = collect(array_keys(ProductFactory::CATALOG))->map(fn (string $model) => Str::slug($model))
            ->merge($realSlugs)->unique()->all();

        // Only the factory's shape — a known model name plus 4 random digits.
        // "Not in the seeder" alone would also take every product the shop
        // has added in the admin since (an "iPhone 17 Pro", say).
        $stale = Product::query()->whereNotIn('slug', $realSlugs)->get(['id', 'name', 'slug'])
            ->filter(fn (Product $product) => preg_match('/^(.+)-\d{4}$/', $product->slug, $m) === 1
                && in_array($m[1], $modelSlugs, true)
                && Str::slug($product->name) === $product->slug)
            ->values();

        if ($stale->isEmpty()) {
            $this->info('Khong co san pham demo nao can xoa.');

            return self::SUCCESS;
        }

        $this->line("Se xoa {$stale->count()} san pham khong nam trong catalog that:");
        foreach ($stale as $product) {
            $this->line("  - {$product->name} ({$product->slug})");
        }

        if (! $this->option('force') && ! $this->confirm('Xac nhan xoa?')) {
            $this->info('Da huy.');

            return self::SUCCESS;
        }

        Product::query()->whereIn('id', $stale->pluck('id'))->delete();

        // The menus list only categories/series with an active product, cached
        // for an hour: without this one emptied here stays a dead link.
        Cache::forget(Category::NAV_CACHE_KEY);
        Cache::forget(ProductSeries::NAV_CACHE_KEY);

        $this->info("Da xoa {$stale->count()} san pham demo.");

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function realCatalogSlugs(): array
    {
        $seeder = new ProductSeeder;
        $method = new ReflectionMethod($seeder, 'models');
        $method->setAccessible(true);

        return collect($method->invoke($seeder))
            ->map(fn (array $model) => Str::slug($model['name']))
            ->all();
    }
}
