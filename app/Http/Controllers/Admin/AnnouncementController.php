<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    public function index(): View
    {
        $announcements = Announcement::latest()->paginateToLastPage(20);

        return view('admin.announcements.index', compact('announcements'));
    }

    public function create(): View
    {
        return view('admin.announcements.create');
    }

    public function store(Request $request): RedirectResponse
    {
        Announcement::create($this->validated($request));

        return redirect()->route('admin.announcements.index')->with('status', 'Đã tạo thông báo.');
    }

    public function edit(Announcement $announcement): View
    {
        return view('admin.announcements.edit', compact('announcement'));
    }

    public function update(Request $request, Announcement $announcement): RedirectResponse
    {
        $announcement->update($this->validated($request, $announcement));

        return redirect()->route('admin.announcements.index')->with('status', 'Đã cập nhật thông báo.');
    }

    public function destroy(Announcement $announcement): RedirectResponse
    {
        $announcement->delete();

        return back()->with('status', 'Đã xoá thông báo.');
    }

    private function validated(Request $request, ?Announcement $announcement = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'message' => ['required', 'string', 'max:500'],
            'cta_label' => ['nullable', 'string', 'max:40', 'required_with:cta_url'],
            // A site path or an http(s) URL only — the popup shows on every
            // page, so a javascript: link here would run on all of them.
            'cta_url' => ['nullable', 'string', 'max:255', 'required_with:cta_label', 'regex:~^(/(?![/\\\\])|https?://)[^\x00-\x20\x7F\\\\]*\z~i'],
            // A MySQL TIMESTAMP ends in January 2038; later is a 500, not a date.
            'starts_at' => ['nullable', 'date', 'before:2038-01-01'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at', 'before:2038-01-01'],
            'active' => ['sometimes', 'boolean'],
        ], [
            'cta_url.regex' => 'Link phải là đường dẫn trong web (bắt đầu bằng /) hoặc địa chỉ http(s)://.',
        ]);

        $data['active'] = $request->boolean('active');

        return $data;
    }
}
