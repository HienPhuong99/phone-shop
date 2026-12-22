<x-admin-layout title="Tin tức - Admin">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h1 class="text-lg font-semibold text-gray-900">Bài viết</h1>
        <a href="{{ route('admin.posts.create') }}" class="bg-brand hover:bg-brand-dark text-white text-sm font-medium px-4 py-2 rounded-md">+ Viết bài mới</a>
    </div>

    <form method="GET" class="mb-4">
        <input type="search" name="search" value="{{ request('search') }}" placeholder="Tìm theo tiêu đề..." aria-label="Tìm bài viết"
               class="w-full max-w-sm rounded-md border-gray-300 text-sm">
        @if ($activeState)
            <input type="hidden" name="trang-thai" value="{{ $activeState }}">
        @endif
    </form>

    <div class="mb-4 flex flex-wrap gap-2">
        <a href="{{ route('admin.posts.index', request()->except(['trang-thai', 'page'])) }}"
           class="px-3 py-1.5 rounded-md text-sm font-medium border {{ $activeState === null ? 'bg-brand text-white border-brand' : 'bg-white text-gray-600 border-gray-300 hover:border-brand/60' }}">
            Tất cả
        </a>
        @foreach ($stateFilters as $value => $label)
            <a href="{{ route('admin.posts.index', array_merge(request()->except(['trang-thai', 'page']), ['trang-thai' => $value])) }}"
               class="px-3 py-1.5 rounded-md text-sm font-medium border {{ $activeState === $value ? 'bg-brand text-white border-brand' : 'bg-white text-gray-600 border-gray-300 hover:border-brand/60' }}">
                {{ $label }}
            </a>
        @endforeach
    </div>

    <div class="bg-white border border-gray-200 rounded-lg divide-y divide-gray-100">
        @forelse ($posts as $post)
            @php
                $statusColor = match ($post->status_label) {
                    'Đang hiện' => 'bg-emerald-100 text-emerald-700',
                    'Lên lịch' => 'bg-amber-100 text-amber-700',
                    default => 'bg-gray-100 text-gray-600',
                };
            @endphp
            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 p-4">
                <div class="min-w-0">
                    <p class="font-medium text-gray-900 truncate">{{ $post->title }}</p>
                    <p class="text-sm text-gray-500 truncate">
                        {{ $post->topic_label }}
                        @if ($post->focus_keyword)
                            &middot; từ khoá: {{ $post->focus_keyword }}
                        @endif
                        @if ($post->published_at)
                            &middot;
                            {{ $post->published_at->isFuture() ? 'sẽ đăng ' : '' }}{{ $post->published_at->format('d/m/Y H:i') }}
                        @endif
                    </p>
                </div>
                <div class="flex items-center gap-3 text-sm shrink-0">
                    <span class="px-2 py-1 rounded-full text-xs font-semibold whitespace-nowrap {{ $statusColor }}">{{ $post->status_label }}</span>
                    <a href="{{ route('posts.show', $post->slug) }}" target="_blank" class="inline-flex items-center min-h-[44px] px-1 text-gray-500 hover:underline">Xem</a>
                    <a href="{{ route('admin.posts.edit', $post) }}" class="inline-flex items-center min-h-[44px] px-1 text-brand hover:underline">Sửa</a>
                    <form method="POST" action="{{ route('admin.posts.destroy', $post) }}" onsubmit="return confirm('Xoá bài viết này?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="inline-flex items-center min-h-[44px] px-1 text-red-600 hover:underline">Xoá</button>
                    </form>
                </div>
            </div>
        @empty
            <p class="p-4 text-sm text-gray-500">Không có bài viết nào ở mục này.</p>
        @endforelse
    </div>

    <div class="mt-4">{{ $posts->links() }}</div>
</x-admin-layout>
