<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(AdminUserSeeder::class);

        // The sample catalog overwrites prices and stock and recreates every
        // variant, which would detach past orders from what they bought. Only
        // seed it into a shop that has none yet.
        if (Product::exists()) {
            $this->command?->warn('Đã có sản phẩm: bỏ qua dữ liệu mẫu.');

            return;
        }

        $this->call([
            BrandSeeder::class,
            CategorySeeder::class,
            ProductSeriesSeeder::class,
            ProductSeeder::class,
            PostSeeder::class,
        ]);
    }
}
