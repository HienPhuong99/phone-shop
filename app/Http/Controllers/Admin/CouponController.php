<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CouponController extends Controller
{
    public function index(): View
    {
        $coupons = Coupon::latest()->paginateToLastPage(20);

        return view('admin.coupons.index', compact('coupons'));
    }

    public function create(): View
    {
        return view('admin.coupons.create');
    }

    public function store(Request $request): RedirectResponse
    {
        Coupon::create($this->validated($request));

        return redirect()->route('admin.coupons.index')->with('status', 'Đã tạo mã giảm giá.');
    }

    public function edit(Coupon $coupon): View
    {
        return view('admin.coupons.edit', compact('coupon'));
    }

    public function update(Request $request, Coupon $coupon): RedirectResponse
    {
        $coupon->update($this->validated($request, $coupon));

        return redirect()->route('admin.coupons.index')->with('status', 'Đã cập nhật mã giảm giá.');
    }

    public function destroy(Coupon $coupon): RedirectResponse
    {
        $coupon->delete();

        return back()->with('status', 'Đã xoá mã giảm giá.');
    }

    private function validated(Request $request, ?Coupon $coupon = null): array
    {
        // Only a string is upper-cased; anything else is left for the 'string' rule to refuse.
        $code = $request->input('code');
        $request->merge(['code' => is_string($code) ? Str::upper($code) : $code]);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('coupons', 'code')->ignore($coupon)],
            'type' => ['required', 'in:percent,fixed'],
            'value' => [
                'required', 'numeric', 'gt:0', 'max:9999999999',
                function ($attribute, $value, $fail) use ($request) {
                    if ($request->input('type') === Coupon::TYPE_PERCENT && $value > 100) {
                        $fail('Giảm theo % không được vượt quá 100.');
                    }
                },
            ],
            'min_order_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            // A MySQL TIMESTAMP ends in January 2038; later is a 500, not a date.
            'expires_at' => ['nullable', 'date', 'before:2038-01-01'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $data['active'] = $request->boolean('active');

        // The form picks a day, and "hết hạn 31/12" means the code still
        // works all of 31/12 — not that it dies at midnight starting it.
        if (! empty($data['expires_at'])) {
            $data['expires_at'] = Carbon::parse($data['expires_at'])->endOfDay();
        }

        return $data;
    }
}
