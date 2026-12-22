<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminListFilterRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSeries;
use App\Services\ImageUploadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(private readonly ImageUploadService $imageUploadService) {}

    public function index(AdminListFilterRequest $request): View
    {
        $products = Product::query()
            ->with(['brand', 'category', 'series'])
            // The name, or the SKU on the box when counting stock.
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q
                ->whereContains('name', (string) $request->string('search'))
                ->orWhereHas('variants', fn ($v) => $v->whereContains('sku', (string) $request->string('search')))))
            ->latest()
            ->paginateToLastPage(15);

        return view('admin.products.index', compact('products'));
    }

    public function create(): View
    {
        $categories = Category::orderBy('name')->get();
        $brands = Brand::orderBy('name')->get();
        $allSeries = ProductSeries::orderBy('sort_order')->get();

        return view('admin.products.create', compact('categories', 'brands', 'allSeries'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        if ($request->hasFile('thumbnail')) {
            $image = $this->imageUploadService->store($request->file('thumbnail'), 'products', 'thumbnail');
            $data['thumbnail'] = $image->url;
            $data['thumbnail_thumb'] = $image->thumbUrl;
        }

        $product = Product::create($data);

        $this->bustCategoryAndSeriesNavCache();

        return redirect()->route('admin.products.edit', $product)->with('status', 'Đã tạo sản phẩm. Thêm biến thể bên dưới.');
    }

    public function edit(Product $product): View
    {
        $product->load(['variants', 'images']);
        $categories = Category::orderBy('name')->get();
        $brands = Brand::orderBy('name')->get();
        $allSeries = ProductSeries::orderBy('sort_order')->get();

        return view('admin.products.edit', compact('product', 'categories', 'brands', 'allSeries'));
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $this->validated($request, $product);

        $oldThumbnails = [$product->thumbnail, $product->thumbnail_thumb];

        if ($request->hasFile('thumbnail')) {
            $image = $this->imageUploadService->store($request->file('thumbnail'), 'products', 'thumbnail');
            $data['thumbnail'] = $image->url;
            $data['thumbnail_thumb'] = $image->thumbUrl;
        }

        $product->update($data);

        if ($request->hasFile('thumbnail')) {
            $this->imageUploadService->delete(...$oldThumbnails);
        }

        $this->bustCategoryAndSeriesNavCache();

        return redirect()->route('admin.products.edit', $product)->with('status', 'Đã cập nhật sản phẩm.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $files = $product->images()->get(['url', 'thumb_url'])
            ->flatMap(fn ($image) => [$image->url, $image->thumb_url])
            ->push($product->thumbnail, $product->thumbnail_thumb)
            ->all();

        $product->delete();
        $this->imageUploadService->delete(...$files);

        $this->bustCategoryAndSeriesNavCache();

        return redirect()->route('admin.products.index')->with('status', 'Đã xoá sản phẩm.');
    }

    public function toggleStatus(Product $product): RedirectResponse
    {
        $product->update(['status' => $product->status === 'active' ? 'inactive' : 'active']);

        $this->bustCategoryAndSeriesNavCache();

        $message = $product->status === 'active' ? 'Đã hiện sản phẩm.' : 'Đã ẩn sản phẩm.';

        return back()->with('status', $message);
    }

    public function toggleFeatured(Product $product): RedirectResponse
    {
        $product->update(['is_featured' => ! $product->is_featured]);

        $message = $product->is_featured ? 'Đã thêm vào sản phẩm nổi bật.' : 'Đã bỏ khỏi sản phẩm nổi bật.';

        return back()->with('status', $message);
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'brand_id' => ['required', 'integer', 'exists:brands,id'],
            'series_id' => ['required', 'integer', 'exists:product_series,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'], // a MySQL TEXT column holds 64 KB; Vietnamese takes up to 3 bytes a letter
            'specifications' => ['nullable', 'string'],
            'spec_highlights' => ['nullable', 'string', 'max:2000'],
            // decimal(12,2): MySQL refuses anything bigger with a 500.
            'base_price' => ['required', 'numeric', 'min:1000', 'max:9999999999'],
            'compare_at_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999', 'gt:base_price'],
            'status' => ['required', 'in:active,inactive'],
            'thumbnail' => ['nullable', ...ImageUploadService::RULE],
            'is_featured' => ['sometimes', 'boolean'],
            'featured_tagline' => ['nullable', 'string', 'max:160'],
        ]);

        unset($data['thumbnail']);
        $data['is_featured'] = $request->boolean('is_featured');
        $data['specifications'] = $this->parseSpecifications($data['specifications'] ?? null);

        if (array_key_exists('spec_highlights', $data)) {
            $data['spec_highlights'] = $this->parseSpecifications($data['spec_highlights']);
        }

        $data['slug'] = $product?->slug ?? (substr(Str::slug($data['name']), 0, 240) ?: 'san-pham').'-'.Str::lower(Str::random(4));

        return $data;
    }

    /**
     * Parse "Label: value" lines from the admin textarea into an ordered map.
     *
     * @return array<string, string>|null
     */
    private function parseSpecifications(?string $raw): ?array
    {
        if (blank($raw)) {
            return null;
        }

        $specifications = [];

        foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
            if (blank($line) || ! str_contains($line, ':')) {
                continue;
            }

            [$label, $value] = explode(':', $line, 2);
            $label = trim($label);
            $value = trim($value);

            if ($label !== '' && $value !== '') {
                $specifications[$label] = $value;
            }
        }

        return $specifications === [] ? null : $specifications;
    }

    /**
     * Category::navList() and ProductSeries::navList() only list entries
     * with at least one active product, so any change to a product's
     * status/category/series can flip that — bust both caches rather than
     * try to work out which one actually changed.
     */
    private function bustCategoryAndSeriesNavCache(): void
    {
        Cache::forget(Category::NAV_CACHE_KEY);
        Cache::forget(ProductSeries::NAV_CACHE_KEY);
    }
}
