<x-app-layout>
    <x-slot name="title">Thử Thách Lập Trình (Challenge) - Ctrl C+V</x-slot>

    <div class="min-h-screen bg-[#fdf2f8]">
        <!-- Hero Banner -->
        <section class="relative overflow-hidden bg-neutral-950 text-white border-b border-white/10">
            <div class="h-1 bg-pink-600"></div>
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
                <div class="max-w-2xl space-y-2.5">
                    <h1 class="text-3xl sm:text-4xl font-black tracking-tight text-white">
                        Thử Thách Thuật Toán &amp; Code Challenge
                    </h1>
                    <p class="text-sm sm:text-base text-neutral-300 leading-relaxed">
                        Rèn luyện tư duy lập trình với các bài toán.
                    </p>
                </div>
            </div>
        </section>

        <!-- Filters & List -->
        <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">
            <div class="flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-4">
                <!-- Difficulty Filters -->
                <div class="flex flex-wrap items-center gap-2">
                    @php
                        $difficulties = [
                            '' => 'Tất cả',
                            'easy' => 'Dễ (Easy)',
                            'medium' => 'Trung bình (Medium)',
                            'hard' => 'Khó (Hard)',
                        ];
                    @endphp
                    @foreach($difficulties as $key => $label)
                        <a href="{{ route('challenges.index', array_filter(['difficulty' => $key, 'language' => $language, 'search' => $search])) }}"
                           class="px-3.5 py-2 rounded-xl text-xs font-bold border transition {{ $difficulty === $key ? 'bg-pink-600 text-white border-pink-600 shadow-sm' : 'bg-white text-slate-700 border-slate-200 hover:border-pink-400 hover:text-pink-600' }}">
                            {{ $label }}
                        </a>
                    @endforeach
                </div>

                <!-- Search & Language Filter -->
                <form method="GET" action="{{ route('challenges.index') }}" class="flex flex-wrap sm:flex-nowrap items-center gap-2">
                    @if($difficulty !== '')
                        <input type="hidden" name="difficulty" value="{{ $difficulty }}">
                    @endif
                    <select name="language"
                            onchange="this.form.submit()"
                            class="px-3.5 py-2 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-pink-500">
                        <option value="">Tất cả ngôn ngữ</option>
                        @foreach(\App\Models\Challenge::LANGUAGES as $langKey => $langMeta)
                            <option value="{{ $langKey }}" @selected($language === $langKey)>{{ $langMeta['name'] }}</option>
                        @endforeach
                    </select>
                    <input type="text"
                           name="search"
                           value="{{ $search }}"
                           placeholder="Tìm tên bài toán, chủ đề..."
                           class="w-full sm:w-64 px-4 py-2 rounded-xl bg-white border border-slate-200 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-pink-500 focus:border-pink-500">
                    <button type="submit"
                            class="px-4 py-2 rounded-xl bg-neutral-900 hover:bg-neutral-800 text-white text-xs font-bold transition shrink-0">
                        Tìm kiếm
                    </button>
                </form>
            </div>

            @if($challenges->isEmpty())
                <div class="bg-white border border-slate-200 rounded-2xl p-12 text-center space-y-3 shadow-sm">
                    <div class="w-12 h-12 rounded-2xl bg-slate-100 border border-slate-200 text-slate-500 flex items-center justify-center mx-auto">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4"/>
                        </svg>
                    </div>
                    <h3 class="text-lg font-bold text-slate-900">Chưa tìm thấy thử thách phù hợp</h3>
                    <p class="text-sm text-slate-500">Hãy thử thay đổi từ khóa, ngôn ngữ hoặc bộ lọc độ khó.</p>
                </div>
            @else
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                    @foreach($challenges as $challenge)
                        @php
                            $isSolved = isset($solvedChallengeIds[$challenge->id]);
                            $diffBadgeClass = match ($challenge->difficulty) {
                                'hard' => 'bg-rose-50 text-rose-700 border-rose-200',
                                'medium' => 'bg-amber-50 text-amber-700 border-amber-200',
                                default => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                            };
                            $langMeta = $challenge->language_meta;
                        @endphp
                        <div class="group bg-white border {{ $isSolved ? 'border-emerald-300 ring-1 ring-emerald-500/20' : 'border-slate-200/90 hover:border-pink-300' }} rounded-2xl p-6 flex flex-col justify-between transition duration-200 shadow-sm hover:shadow-md">
                            <div class="space-y-3.5">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="px-2.5 py-1 rounded-lg text-[11px] font-extrabold uppercase tracking-wider border {{ $diffBadgeClass }}">
                                        {{ $challenge->difficulty_label }}
                                    </span>

                                    <!-- Official Language Badge & Icon -->
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-[11px] font-extrabold {{ $langMeta['badge_class'] }}">
                                        <x-language-icon :language="$challenge->language" size="w-4 h-4" />
                                        <span>{{ $langMeta['name'] }}</span>
                                    </span>
                                </div>

                                <div>
                                    <div class="flex items-center justify-between gap-2 mb-1">
                                        <span class="text-[11px] font-extrabold uppercase tracking-wider text-pink-600">
                                            {{ $challenge->category }}
                                        </span>
                                        @if($isSolved)
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                                Đã giải
                                            </span>
                                        @endif
                                    </div>
                                    <h2 class="text-lg font-black text-slate-900 group-hover:text-pink-600 transition line-clamp-2">
                                        {{ $challenge->title }}
                                    </h2>
                                </div>
                            </div>

                            <div class="pt-4 mt-5 border-t border-slate-100 flex items-center justify-between gap-3">
                                <span class="text-xs text-slate-500">
                                    <strong class="text-slate-800">{{ number_format($challenge->passed_submissions_count ?? 0) }}</strong> lượt Pass
                                </span>

                                <a href="{{ route('challenges.show', $challenge->slug) }}"
                                   class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl {{ $isSolved ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-pink-600 hover:bg-pink-700' }} text-white text-xs font-extrabold transition shadow-xs">
                                    <span>{{ $isSolved ? 'Xem lại' : 'Giải bài ngay' }}</span>
                                    <span>&rarr;</span>
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
