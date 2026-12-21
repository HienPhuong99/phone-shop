<x-admin-layout title="Sửa bài viết - Admin">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h2 class="text-lg font-semibold text-gray-900">Sửa bài: {{ $post->title }}</h2>
        <a href="{{ route('posts.show', $post->slug) }}" target="_blank" class="inline-flex items-center min-h-[44px] text-sm text-brand hover:underline">Xem trên web &rarr;</a>
    </div>

    <form method="POST" action="{{ route('admin.posts.update', $post) }}" enctype="multipart/form-data">
        @include('admin.posts._form')
    </form>
</x-admin-layout>
