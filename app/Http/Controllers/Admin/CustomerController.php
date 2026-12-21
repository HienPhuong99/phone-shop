<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminListFilterRequest;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(AdminListFilterRequest $request): View
    {
        $customers = User::query()
            ->where('is_admin', false)
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = (string) $request->string('q');
                $digits = (string) User::normalizePhone($term);

                $query->where(fn ($w) => $w->whereContains('name', $term)->whereContains('email', $term, 'or')->whereContains('phone', $term, 'or')
                    // Older accounts kept the number as typed ('0912 345 678').
                    ->when(strlen($digits) >= 4, fn ($w) => $w->orWhere(
                        DB::raw("replace(replace(replace(replace(phone, ' ', ''), '.', ''), '-', ''), '+', '')"), 'like', '%'.ltrim($digits, '0').'%')));
            })
            ->withCount('orders')
            ->withSum(['orders as total_spent' => fn ($q) => $q->where('status', '!=', Order::STATUS_CANCELLED)], 'total_amount')
            ->latest()
            ->paginateToLastPage(20);

        return view('admin.customers.index', compact('customers'));
    }

    public function show(User $customer): View
    {
        abort_if($customer->is_admin, 404);

        $customer->loadCount('orders')
            ->loadSum(['orders as total_spent' => fn ($q) => $q->where('status', '!=', Order::STATUS_CANCELLED)], 'total_amount')
            ->load('addresses');

        $orders = $customer->orders()->latest()->limit(20)->get();
        $reviews = $customer->reviews()->with('product')->latest()->get();

        return view('admin.customers.show', compact('customer', 'orders', 'reviews'));
    }
}
