<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminListFilterRequest;
use App\Models\Order;
use App\Models\User;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(AdminListFilterRequest $request): View
    {
        $customers = User::query()
            ->where('is_admin', false)
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q').'%';
                $query->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term));
            })
            ->withCount('orders')
            ->withSum(['orders as total_spent' => fn ($q) => $q->where('status', '!=', Order::STATUS_CANCELLED)], 'total_amount')
            ->latest()
            ->paginate(20)
            ->withQueryString();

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
