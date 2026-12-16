@php
    $totalEnrolledCount = $enrolledCourses instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator
        ? $enrolledCourses->total()
        : $enrolledCourses->count();
@endphp

<div id="enrolled-courses" class="p-6 sm:p-8 bg-white shadow-sm border border-slate-200/80 rounded-3xl space-y-5 scroll-mt-24">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h3 class="text-lg font-extrabold text-slate-900 flex items-center gap-2.5">
                <span>Khóa học đã đăng ký</span>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-black bg-pink-100 text-pink-700">
                    {{ $totalEnrolledCount }}
                </span>
            </h3>
            <p class="text-xs text-slate-500 mt-1">
                Danh sách các khóa học bạn đã đăng ký và tiến độ học tập hiện tại.
            </p>
        </div>

        <a href="{{ route('courses.index') }}"
           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-neutral-900 text-slate-700 hover:text-white text-xs font-bold transition self-start sm:self-auto">
            <span>Khám phá thêm khóa học</span>
            <span>&rarr;</span>
        </a>
    </div>

    @if($enrolledCourses->isEmpty())
        <div class="rounded-2xl border border-dashed border-slate-200 bg-slate-50/70 p-8 text-center space-y-3">
            <p class="text-sm font-bold text-slate-700">Bạn chưa đăng ký khóa học nào.</p>
            <p class="text-xs text-slate-500">Hãy chọn một khóa học phù hợp trong danh mục hoặc nhờ Trợ lý AI tìm và đăng ký giúp bạn.</p>
            <div>
                <a href="{{ route('courses.index') }}"
                   class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-pink-600 hover:bg-pink-700 text-white text-xs font-bold shadow-xs transition">
                    <span>Xem tất cả khóa học</span>
                </a>
            </div>
        </div>
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach($enrolledCourses as $course)
                <div class="flex flex-col justify-between p-4 rounded-2xl border border-slate-200/90 hover:border-pink-300 bg-slate-50/40 hover:bg-white transition shadow-2xs gap-3.5">
                    <div class="flex items-start gap-3.5">
                        <a href="{{ $course->url }}" class="w-20 h-14 rounded-xl overflow-hidden bg-slate-200 shrink-0 border border-slate-200">
                            <img src="{{ $course->banner_url }}"
                                 alt="{{ $course->title }}"
                                 class="w-full h-full object-cover">
                        </a>

                        <div class="min-w-0 flex-1 space-y-1">
                            <a href="{{ $course->url }}"
                               class="block text-sm font-extrabold text-slate-900 hover:text-pink-600 transition line-clamp-2 leading-snug">
                                {{ $course->title }}
                            </a>
                            <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] text-slate-500">
                                <span>GV: <strong class="text-slate-700">{{ $course->teacher?->name ?? 'Ban Đào Tạo' }}</strong></span>
                                <span>&bull;</span>
                                <span class="font-bold {{ ($course->purchased_price ?? 0) > 0 ? 'text-slate-800' : 'text-emerald-600' }}">
                                    {{ ($course->purchased_price ?? 0) > 0 ? number_format($course->purchased_price, 0, ',', '.').' đ' : 'Miễn phí' }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div class="flex items-center justify-between text-[11px] font-semibold text-slate-600">
                            <span>Tiến độ: {{ $course->completed_lessons_count }}/{{ $course->total_lessons_count }} bài học</span>
                            <span class="font-extrabold text-pink-600">{{ $course->progress_percent }}%</span>
                        </div>
                        <div class="w-full h-2 rounded-full bg-slate-200 overflow-hidden">
                            <div class="h-full rounded-full bg-pink-600 transition-all duration-300"
                                 style="width: {{ min(100, max(0, (int) $course->progress_percent)) }}%"></div>
                        </div>

                        <div class="flex items-center justify-between gap-2 pt-1">
                            <span class="text-[10px] text-slate-400">
                                Đăng ký: {{ $course->enrolled_at?->format('d/m/Y') ?? 'Gần đây' }}
                            </span>
                            <a href="{{ $course->next_lesson_url ?: $course->url }}"
                               class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-neutral-900 hover:bg-pink-600 text-white text-xs font-bold transition">
                                <span>{{ $course->progress_percent > 0 && $course->progress_percent < 100 ? 'Tiếp tục học' : 'Vào học ngay' }}</span>
                            </a>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        @if($enrolledCourses instanceof \Illuminate\Contracts\Pagination\Paginator && $enrolledCourses->hasPages())
            <div class="pt-4 border-t border-slate-100">
                {{ $enrolledCourses->links() }}
            </div>
        @endif
    @endif
</div>
