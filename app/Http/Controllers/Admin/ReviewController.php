<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminListFilterRequest;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ReviewController extends Controller
{
    public function index(AdminListFilterRequest $request): View
    {
        $rating = (int) $request->input('rating');
        $status = $request->input('status');

        $reviews = Review::query()
            ->with(['product', 'user'])
            ->when($rating >= 1 && $rating <= 5, fn ($q) => $q->where('rating', $rating))
            ->when(in_array($status, ['hidden', 'visible'], true), fn ($q) => $q->where('is_hidden', $status === 'hidden'))
            ->when($request->filled('q'), fn ($q) => $q->whereHas('product', fn ($p) => $p->whereContains('name', (string) $request->string('q'))))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.reviews.index', compact('reviews'));
    }

    public function toggleHidden(Review $review): RedirectResponse
    {
        $review->update(['is_hidden' => ! $review->is_hidden]);

        return back()->with('status', $review->is_hidden ? 'Đã ẩn đánh giá.' : 'Đã hiện lại đánh giá.');
    }

    public function destroy(Review $review): RedirectResponse
    {
        $review->delete();

        return back()->with('status', 'Đã xoá đánh giá.');
    }
}
