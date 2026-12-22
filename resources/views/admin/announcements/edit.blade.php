<x-admin-layout title="Sửa thông báo - Admin">
    <h1 class="text-lg font-semibold text-gray-900 mb-4">Sửa thông báo: {{ $announcement->title }}</h1>

    <form method="POST" action="{{ route('admin.announcements.update', $announcement) }}">
        @include('admin.announcements._form')
    </form>
</x-admin-layout>
