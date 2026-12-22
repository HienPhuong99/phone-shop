<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function index(): View
    {
        $categories = Category::with('parent')->orderBy('name')->paginateToLastPage(20);

        return view('admin.categories.index', compact('categories'));
    }

    public function create(): View
    {
        $categories = Category::whereNull('parent_id')->orderBy('name')->get();

        return view('admin.categories.create', compact('categories'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        Category::create($data);

        Cache::forget(Category::NAV_CACHE_KEY);

        return redirect()->route('admin.categories.index')->with('status', 'Đã tạo danh mục.');
    }

    public function edit(Category $category): View
    {
        $categories = Category::whereNull('parent_id')->where('id', '!=', $category->id)->orderBy('name')->get();

        return view('admin.categories.edit', compact('category', 'categories'));
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $data = $this->validated($request, $category);

        $category->update($data);

        // Products carry this name in their search text, rebuilt on save.
        if ($category->wasChanged('name')) {
            $category->products()->each(fn ($product) => $product->save());
        }

        Cache::forget(Category::NAV_CACHE_KEY);

        return redirect()->route('admin.categories.index')->with('status', 'Đã cập nhật danh mục.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        if ($category->children()->exists()) {
            return back()->with('error', 'Không thể xoá danh mục vì vẫn còn sản phẩm hoặc danh mục con thuộc danh mục này.');
        }

        try {
            $category->delete();
        } catch (QueryException) {
            return back()->with('error', 'Không thể xoá danh mục vì vẫn còn sản phẩm hoặc danh mục con thuộc danh mục này.');
        }

        Cache::forget(Category::NAV_CACHE_KEY);

        return back()->with('status', 'Đã xoá danh mục.');
    }

    private function validated(Request $request, ?Category $category = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            // One level only: the storefront folds a subcategory into its
            // parent, and a deeper tree (or a loop) would drop out of sight.
            'parent_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->whereNull('parent_id'), Rule::notIn([$category?->id])],
        ]);

        if (! empty($data['parent_id']) && $category?->children()->exists()) {
            throw ValidationException::withMessages(['parent_id' => 'Danh mục này đang có danh mục con nên không thể nằm trong danh mục khác.']);
        }

        $data['slug'] = Str::slug($data['name']);

        if ($data['slug'] === '') {
            throw ValidationException::withMessages(['name' => 'Tên cần có ít nhất một chữ cái hoặc chữ số.']);
        }

        // The slug is the unique key, so two names that slug alike ("iPhone" / "iphone")
        // are refused here instead of surfacing as a database error.
        if (Category::where('slug', $data['slug'])->whereKeyNot($category?->getKey())->exists()) {
            throw ValidationException::withMessages(['name' => 'Đã có danh mục khác trùng tên này, hoặc từng mang tên này.']);
        }

        // Renaming keeps the address, as for products: links already shared or
        // in Google would otherwise open an empty list.
        $data['slug'] = $category->slug ?? $data['slug'];

        return $data;
    }
}
