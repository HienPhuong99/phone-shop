<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductVariantController extends Controller
{
    public function store(Request $request, Product $product): RedirectResponse
    {
        $data = $this->validated($request);

        $product->variants()->create($data);

        return back()->with('status', 'Đã thêm biến thể.');
    }

    public function update(Request $request, Product $product, ProductVariant $variant): RedirectResponse
    {
        abort_unless($variant->product_id === $product->id, 404);

        $data = $this->validated($request, $variant);
        $seen = $request->validate(['stock_seen' => ['nullable', 'integer', 'min:0']])['stock_seen'] ?? null;

        DB::transaction(function () use ($variant, $data, $seen) {
            $variant = ProductVariant::whereKey($variant->id)->lockForUpdate()->first();

            // Orders placed or cancelled while the form was open moved the
            // stock: apply only the admin's change to what they saw, so
            // saving a new price does not put sold units back on sale.
            if ($seen !== null) {
                $data['stock_quantity'] = max(0, $variant->stock_quantity + $data['stock_quantity'] - $seen);
            }

            $variant->update($data);
        });

        return back()->with('status', 'Đã cập nhật biến thể.');
    }

    public function destroy(Product $product, ProductVariant $variant): RedirectResponse
    {
        abort_unless($variant->product_id === $product->id, 404);

        $variant->delete();

        return back()->with('status', 'Đã xoá biến thể.');
    }

    private function validated(Request $request, ?ProductVariant $variant = null): array
    {
        return $request->validate([
            'color' => ['required', 'string', 'max:100'],
            'storage' => ['required', 'string', 'max:50'],
            'price' => ['required', 'numeric', 'min:1000', 'max:9999999999'],
            'sku' => ['required', 'string', 'max:100', 'unique:product_variants,sku,'.$variant?->id],
            'stock_quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]);
    }
}
