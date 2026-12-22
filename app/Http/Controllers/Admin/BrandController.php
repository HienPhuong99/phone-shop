<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BrandController extends Controller
{
    public function index(): View
    {
        $brands = Brand::orderBy('name')->paginateToLastPage(20);

        return view('admin.brands.index', compact('brands'));
    }

    public function create(): View
    {
        return view('admin.brands.create');
    }

    public function store(Request $request): RedirectResponse
    {
        Brand::create($this->validated($request));

        return redirect()->route('admin.brands.index')->with('status', 'Đã tạo thương hiệu.');
    }

    public function edit(Brand $brand): View
    {
        return view('admin.brands.edit', compact('brand'));
    }

    public function update(Request $request, Brand $brand): RedirectResponse
    {
        $brand->update($this->validated($request, $brand));

        return redirect()->route('admin.brands.index')->with('status', 'Đã cập nhật thương hiệu.');
    }

    public function destroy(Brand $brand): RedirectResponse
    {
        try {
            $brand->delete();
        } catch (QueryException) {
            return back()->with('error', 'Không thể xoá thương hiệu vì vẫn còn sản phẩm thuộc thương hiệu này.');
        }

        return back()->with('status', 'Đã xoá thương hiệu.');
    }

    private function validated(Request $request, ?Brand $brand = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $data['slug'] = Str::slug($data['name']);

        if ($data['slug'] === '') {
            throw ValidationException::withMessages(['name' => 'Tên cần có ít nhất một chữ cái hoặc chữ số.']);
        }

        // The slug is the unique key, so two names that slug alike ("iPhone" / "iphone")
        // are refused here instead of surfacing as a database error.
        if (Brand::where('slug', $data['slug'])->whereKeyNot($brand?->getKey())->exists()) {
            throw ValidationException::withMessages(['name' => 'Đã có thương hiệu khác trùng tên này, hoặc từng mang tên này.']);
        }

        // Renaming keeps the address, as for products: links already shared or
        // in Google would otherwise open an empty list.
        $data['slug'] = $brand->slug ?? $data['slug'];

        return $data;
    }
}
