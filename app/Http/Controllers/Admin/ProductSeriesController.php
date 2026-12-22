<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProductSeries;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProductSeriesController extends Controller
{
    public function index(): View
    {
        $productSeries = ProductSeries::withCount('products')
            ->orderBy('sort_order')
            ->paginateToLastPage(20);

        return view('admin.product-series.index', compact('productSeries'));
    }

    public function create(): View
    {
        return view('admin.product-series.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        if (! isset($data['sort_order'])) {
            $data['sort_order'] = ((int) ProductSeries::max('sort_order')) + 1;
        }

        ProductSeries::create($data);

        Cache::forget(ProductSeries::NAV_CACHE_KEY);

        return redirect()->route('admin.product-series.index')->with('status', 'Đã tạo dòng sản phẩm.');
    }

    public function edit(ProductSeries $productSeries): View
    {
        return view('admin.product-series.edit', compact('productSeries'));
    }

    public function update(Request $request, ProductSeries $productSeries): RedirectResponse
    {
        $data = $this->validated($request, $productSeries);

        if (! isset($data['sort_order'])) {
            $data['sort_order'] = $productSeries->sort_order ?? 0;
        }

        $productSeries->update($data);

        // Products carry this name in their search text, rebuilt on save.
        if ($productSeries->wasChanged('name')) {
            $productSeries->products()->each(fn ($product) => $product->save());
        }

        Cache::forget(ProductSeries::NAV_CACHE_KEY);

        return redirect()->route('admin.product-series.index')->with('status', 'Đã cập nhật dòng sản phẩm.');
    }

    public function destroy(ProductSeries $productSeries): RedirectResponse
    {
        try {
            $productSeries->delete();
        } catch (QueryException) {
            return back()->with('error', 'Không thể xoá dòng sản phẩm vì vẫn còn sản phẩm thuộc dòng này.');
        }

        Cache::forget(ProductSeries::NAV_CACHE_KEY);

        return back()->with('status', 'Đã xoá dòng sản phẩm.');
    }

    private function validated(Request $request, ?ProductSeries $productSeries = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        $data['slug'] = Str::slug($data['name']);

        if ($data['slug'] === '') {
            throw ValidationException::withMessages(['name' => 'Tên cần có ít nhất một chữ cái hoặc chữ số.']);
        }

        // The slug is the unique key, so two names that slug alike ("iPhone" / "iphone")
        // are refused here instead of surfacing as a database error.
        if (ProductSeries::where('slug', $data['slug'])->whereKeyNot($productSeries?->getKey())->exists()) {
            throw ValidationException::withMessages(['name' => 'Đã có dòng sản phẩm khác trùng tên này, hoặc từng mang tên này.']);
        }

        // Renaming keeps the address, as for products: links already shared or
        // in Google would otherwise open an empty list.
        $data['slug'] = $productSeries->slug ?? $data['slug'];

        return $data;
    }
}
