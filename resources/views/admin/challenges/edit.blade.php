<x-admin-layout breadcrumb="Chỉnh sửa Challenge">
    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div>
                <div class="text-xs font-bold text-pink-600 uppercase tracking-wider mb-1">Admin Challenge</div>
                <h1 class="font-black text-2xl text-slate-900">Chỉnh sửa: {{ $challenge->title }}</h1>
            </div>
            <a href="{{ route('admin.challenges.index') }}"
               class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 border border-slate-200 text-xs font-bold text-slate-700 transition">
                &larr; Quay lại danh sách
            </a>
        </div>
    </x-slot>

    <div class="py-6">
        <form method="POST" action="{{ route('admin.challenges.update', $challenge) }}" class="space-y-6">
            @csrf
            @method('PUT')
            @include('admin.challenges._form', ['challenge' => $challenge])
        </form>
    </div>
</x-admin-layout>
