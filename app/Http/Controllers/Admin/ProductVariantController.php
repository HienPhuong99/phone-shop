<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductVariantController extends Controller
{
    public function store(Request $request, Product $product): RedirectResponse
    {
        $data = $this->validated($request, $product);

        $product->variants()->create($data);

        return back()->with('status', 'Đã thêm biến thể.');
    }

    public function update(Request $request, Product $product, ProductVariant $variant): RedirectResponse
    {
        abort_unless($variant->product_id === $product->id, 404);

        $data = $this->validated($request, $product, $variant);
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

    /**
     * One spelling for each storage and colour: search, the filter boxes and
     * the product page's buttons all compare them as text, so "256 GB" beside
     * "256GB", or "đen" beside "Đen", would be two different things there.
     */
    private function normalize(Request $request, ?ProductVariant $variant): void
    {
        if (is_string($storage = $request->input('storage'))) {
            $storage = preg_match('/^(\d+)\s*(gb?|tb?)?$/i', trim($storage), $match)
                ? $match[1].(strtoupper($match[2][0] ?? '') === 'T' ? 'TB' : 'GB')
                : Str::squish($storage);
        }

        if (is_string($color = $request->input('color'))) {
            $color = Str::squish($color);
            $color = ProductVariant::whereKeyNot($variant?->id)->distinct()->pluck('color')
                ->first(fn (string $known) => mb_strtolower($known) === mb_strtolower($color)) ?? $color;
        }

        $request->merge(['storage' => $storage, 'color' => $color]);
    }

    private function validated(Request $request, Product $product, ?ProductVariant $variant = null): array
    {
        $this->normalize($request, $variant);

        return $request->validate([
            'color' => ['required', 'string', 'max:100'],
            // The product page offers one button per colour and storage: a second
            // version of the same pair could never be picked.
            'storage' => ['required', 'string', 'max:50', Rule::unique('product_variants')
                ->where('product_id', $product->id)
                ->where('color', is_string($request->input('color')) ? $request->input('color') : '')
                ->ignore($variant)],
            'price' => ['required', 'numeric', 'min:1000', 'max:9999999999'],
            'sku' => ['required', 'string', 'max:100', 'unique:product_variants,sku,'.$variant?->id],
            'stock_quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
        ], [
            'storage.unique' => 'Máy này đã có phiên bản cùng màu và dung lượng. Hãy sửa giá hoặc tồn kho của phiên bản đó.',
        ]);
    }
}
