<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\ImageUploadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProductImageController extends Controller
{
    public function __construct(private readonly ImageUploadService $imageUploadService) {}

    public function store(Request $request, Product $product): RedirectResponse
    {
        if ($request->hasFile('images')) {
            $request->validate([
                'images' => ['required', 'array', 'max:10'],
                'images.*' => ['required', ...ImageUploadService::RULE],
            ]);

            $files = $request->file('images');
            $field = 'images.0';
        } else {
            $request->validate([
                'image' => ['required', ...ImageUploadService::RULE],
            ]);

            $files = [$request->file('image')];
            $field = 'image';
        }

        $nextSort = (int) $product->images()->max('sort_order');

        foreach ($files as $index => $file) {
            $image = $this->imageUploadService->store($file, 'products', $request->hasFile('images') ? "images.{$index}" : $field);
            $nextSort++;

            $product->images()->create([
                'url' => $image->url,
                'thumb_url' => $image->thumbUrl,
                'sort_order' => $nextSort,
            ]);
        }

        $count = count($files);

        return back()->with('status', $count > 1 ? "Đã thêm {$count} ảnh." : 'Đã thêm ảnh.');
    }

    public function destroy(Product $product, ProductImage $image): RedirectResponse
    {
        abort_unless($image->product_id === $product->id, 404);

        $image->delete();
        $this->imageUploadService->delete($image->url, $image->thumb_url);

        return back()->with('status', 'Đã xoá ảnh.');
    }
}
