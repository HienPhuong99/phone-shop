<x-admin-layout title="Viết bài mới - Admin">
    <h1 class="text-lg font-semibold text-gray-900 mb-4">Viết bài mới</h1>

    <form method="POST" action="{{ route('admin.posts.store') }}" enctype="multipart/form-data">
        @include('admin.posts._form')
    </form>
</x-admin-layout>
