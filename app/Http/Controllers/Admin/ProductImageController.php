<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\ImageUploadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ProductImageController extends Controller
{
    public function __construct(private readonly ImageUploadService $imageUploadService) {}

    public function store(Request $request, Product $product): RedirectResponse
    {
        $request->validate([
            'images' => ['required', 'array', 'max:5'],
            'images.*' => ['required', ...ImageUploadService::RULE],
        ]);

        $stored = [];

        try {
            foreach ($request->file('images') as $index => $file) {
                $stored[] = $this->imageUploadService->store($file, 'products', "images.{$index}");
            }
        } catch (ValidationException $exception) {
            // All or nothing: picking the same photos again would double the good ones.
            foreach ($stored as $image) {
                $this->imageUploadService->delete($image->url, $image->thumbUrl);
            }

            throw $exception;
        }

        $nextSort = (int) $product->images()->max('sort_order');

        foreach ($stored as $image) {
            $product->images()->create([
                'url' => $image->url,
                'thumb_url' => $image->thumbUrl,
                'sort_order' => ++$nextSort,
            ]);
        }

        $count = count($stored);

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
