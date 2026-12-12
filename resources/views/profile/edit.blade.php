<x-app-layout>
    <x-slot name="header">
        <h1 class="font-bold text-2xl text-ink">Hồ sơ</h1>
    </x-slot>

    <div class="space-y-6">
        <div class="p-4 sm:p-8 bg-white border border-line shadow-sm rounded-2xl">
            <div class="max-w-xl">
                @include('profile.partials.update-profile-information-form')
            </div>
        </div>

        <div class="p-4 sm:p-8 bg-white border border-line shadow-sm rounded-2xl">
            <div class="max-w-xl">
                @include('profile.partials.update-password-form')
            </div>
        </div>

        <div class="p-4 sm:p-8 bg-white border border-line shadow-sm rounded-2xl">
            <div class="max-w-xl">
                @include('profile.partials.delete-user-form')
            </div>
        </div>
    </div>
</x-app-layout>
