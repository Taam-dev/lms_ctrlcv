<x-admin-layout breadcrumb="Quản lý Challenge">
    <x-slot name="header">
        <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4">
            <div class="min-w-0 flex-1 max-w-2xl">
                <div class="flex items-center gap-2 text-xs font-bold text-pink-600 uppercase tracking-wider mb-1">
                    <span class="w-2 h-2 rounded-full bg-pink-600"></span>
                    Chỉ Dành Cho Quản Trị Viên
                </div>
                <h1 class="font-black text-2xl sm:text-3xl text-slate-900 tracking-tight">
                    Quản Lý Thử Thách Lập Trình (Challenge)
                </h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-1">
                    Tạo mới, chỉnh sửa đề bài kiểu HackerRank và quản lý test case chấm bài tự động. Người dùng cần hoàn thành 5 bài để mở khóa Viền Avatar Glow.
                </p>
            </div>

            <div class="flex items-center gap-3 shrink-0">
                <a href="{{ route('challenges.index') }}" target="_blank"
                   class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-700 border border-slate-200/90 text-xs font-bold shadow-2xs transition flex items-center gap-1.5 whitespace-nowrap">
                    <span>Xem ngoài web</span>
                </a>

                <a href="{{ route('admin.challenges.create') }}"
                   class="px-4 py-2 rounded-xl bg-pink-600 hover:bg-pink-700 text-white text-xs font-bold shadow-xs transition flex items-center gap-1.5 whitespace-nowrap">
                    <span>+ Tạo Challenge mới</span>
                </a>
            </div>
        </div>

        <!-- Quick Stats -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mt-6">
            <div class="bg-white p-3.5 rounded-2xl border border-slate-200/90 shadow-2xs">
                <div class="text-xs text-slate-500 font-medium">Tổng Challenge</div>
                <div class="text-lg font-black text-slate-900 mt-0.5">{{ number_format($totalChallenges) }}</div>
            </div>
            <div class="bg-white p-3.5 rounded-2xl border border-slate-200/90 shadow-2xs">
                <div class="text-xs text-slate-500 font-medium">Đang mở công khai</div>
                <div class="text-lg font-black text-emerald-600 mt-0.5">{{ number_format($activeChallenges) }}</div>
            </div>
            <div class="bg-white p-3.5 rounded-2xl border border-slate-200/90 shadow-2xs">
                <div class="text-xs text-slate-500 font-medium">Tổng lượt nộp bài</div>
                <div class="text-lg font-black text-slate-900 mt-0.5">{{ number_format($totalSubmissions) }}</div>
            </div>
            <div class="bg-white p-3.5 rounded-2xl border border-slate-200/90 shadow-2xs">
                <div class="text-xs text-slate-500 font-medium">Lượt giải đạt (Pass)</div>
                <div class="text-lg font-black text-pink-600 mt-0.5">{{ number_format($passedSubmissions) }}</div>
            </div>
        </div>
    </x-slot>

    <div class="py-6 space-y-5">
        @if(session('success'))
            <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-bold">
                {{ session('success') }}
            </div>
        @endif

        <!-- Filter & Search -->
        <form method="GET" action="{{ route('admin.challenges.index') }}" class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-1.5">
                @foreach(['' => 'Tất cả', 'easy' => 'Dễ', 'medium' => 'Trung bình', 'hard' => 'Khó'] as $key => $label)
                    <a href="{{ route('admin.challenges.index', array_filter(['difficulty' => $key, 'search' => $search])) }}"
                       class="px-3 py-1.5 rounded-xl text-xs font-bold border transition {{ $difficulty === $key ? 'bg-pink-600 text-white border-pink-600' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50' }}">
                        {{ $label }}
                    </a>
                @endforeach
            </div>

            <div class="flex items-center gap-2">
                <input type="text"
                       name="search"
                       value="{{ $search }}"
                       placeholder="Tìm tiêu đề, slug, chủ đề..."
                       class="px-3.5 py-2 bg-white border border-slate-200 rounded-xl text-xs text-slate-800 w-full sm:w-64 focus:outline-none focus:ring-2 focus:ring-pink-500">
                <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition shrink-0">
                    Tìm
                </button>
            </div>
        </form>

        <!-- Table -->
        <div class="bg-white rounded-3xl border border-slate-200/80 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-[11px] font-black uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5">Bài toán Challenge</th>
                            <th class="px-4 py-3.5">Ngôn ngữ</th>
                            <th class="px-4 py-3.5">Độ khó</th>
                            <th class="px-4 py-3.5">Chủ đề</th>
                            <th class="px-4 py-3.5">Test Cases</th>
                            <th class="px-4 py-3.5">Nộp / Pass</th>
                            <th class="px-4 py-3.5">Trạng thái</th>
                            <th class="px-5 py-3.5 text-right">Hành động</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($challenges as $challenge)
                            <tr class="hover:bg-pink-50/30 transition">
                                <td class="px-5 py-4">
                                    <div class="font-bold text-slate-900">{{ $challenge->title }}</div>
                                    <div class="text-xs text-slate-400 font-mono">/{{ $challenge->slug }}</div>
                                </td>
                                <td class="px-4 py-4">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-xs font-bold {{ $challenge->language_meta['badge_class'] }}">
                                        <x-language-icon :language="$challenge->language" size="w-4 h-4" />
                                        <span>{{ $challenge->language_name }}</span>
                                    </span>
                                </td>
                                <td class="px-4 py-4">
                                    <span class="px-2.5 py-1 rounded-lg text-xs font-bold {{ $challenge->difficulty === 'hard' ? 'bg-rose-100 text-rose-700' : ($challenge->difficulty === 'medium' ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700') }}">
                                        {{ $challenge->difficulty_label }}
                                    </span>
                                </td>
                                <td class="px-4 py-4 text-xs font-semibold text-slate-700">{{ $challenge->category }}</td>
                                <td class="px-4 py-4 text-xs text-slate-600 font-bold">{{ count($challenge->test_cases ?? []) }} cases</td>
                                <td class="px-4 py-4 text-xs text-slate-600">
                                    <span class="font-bold text-slate-900">{{ $challenge->submissions_count }}</span>
                                    /
                                    <span class="font-bold text-emerald-600">{{ $challenge->passed_submissions_count }} pass</span>
                                </td>
                                <td class="px-4 py-4">
                                    @if($challenge->is_active)
                                        <span class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-700 text-[11px] font-bold">Đang mở</span>
                                    @else
                                        <span class="px-2.5 py-1 rounded-full bg-slate-200 text-slate-600 text-[11px] font-bold">Đang ẩn</span>
                                    @endif
                                </td>
                                <td class="px-5 py-4 text-right space-x-2 whitespace-nowrap">
                                    <a href="{{ route('challenges.show', $challenge->slug) }}" target="_blank"
                                       class="inline-flex items-center px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition">
                                        Xem
                                    </a>
                                    <a href="{{ route('admin.challenges.edit', $challenge) }}"
                                       class="inline-flex items-center px-3 py-1.5 rounded-xl bg-pink-50 hover:bg-pink-100 text-pink-700 text-xs font-bold transition">
                                        Sửa
                                    </a>
                                    <form method="POST" action="{{ route('admin.challenges.destroy', $challenge) }}"
                                          class="inline-block"
                                          onsubmit="return confirm('Xóa vĩnh viễn Challenge này cùng lịch sử nộp bài?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="inline-flex items-center px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold transition">
                                            Xóa
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-5 py-10 text-center text-slate-500 text-sm">
                                    Chưa có Challenge nào. Hãy nhấn "+ Tạo Challenge mới" để thêm bài tập!
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($challenges->hasPages())
                <div class="px-5 py-4 border-t border-slate-100">
                    {{ $challenges->links() }}
                </div>
            @endif
        </div>
    </div>
</x-admin-layout>
