<x-app-layout>
    <x-slot name="title">{{ $challenge->title }} - Challenge</x-slot>

    <div class="min-h-screen bg-[#0b0d13] text-slate-100"
         x-data="challengeWorkspace({
             runUrl: '{{ route('challenges.run', $challenge->slug) }}',
             submitUrl: '{{ route('challenges.submit', $challenge->slug) }}',
             starterCode: @js($challenge->starter_code ?: \App\Models\Challenge::defaultStarterCode($challenge->language ?: 'javascript')),
             initialCode: @js($latestCode),
             language: @js($challenge->language ?: 'javascript'),
             initialSolvedCount: {{ (int) $solvedCount }},
             initialIsSolved: {{ $isSolved ? 'true' : 'false' }},
             requiredCount: {{ (int) $requiredCount }},
             csrfToken: '{{ csrf_token() }}',
             isAuthenticated: {{ auth()->check() ? 'true' : 'false' }},
             loginUrl: '{{ route('login') }}'
         })">

        <!-- Top Workspace Bar -->
        <div class="border-b border-white/10 bg-[#111520]">
            <div class="max-w-[1440px] mx-auto px-4 sm:px-6 lg:px-8 py-3 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <a href="{{ route('challenges.index') }}"
                       class="px-3 py-1.5 rounded-lg bg-white/5 hover:bg-white/10 border border-white/10 text-xs font-bold text-slate-300 hover:text-white transition shrink-0">
                        &larr; Danh sách
                    </a>
                    <span class="px-2.5 py-1 rounded-lg text-[11px] font-extrabold uppercase tracking-wider border {{ $challenge->difficulty_badge_class }} shrink-0">
                        {{ $challenge->difficulty_label }}
                    </span>
                    <h1 class="text-base sm:text-lg font-black text-white truncate">
                        {{ $challenge->title }}
                    </h1>
                    <span x-show="isSolved" x-cloak
                          class="px-2.5 py-0.5 rounded-full bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 text-[11px] font-bold shrink-0">
                        Đã hoàn thành ✓
                    </span>
                </div>

                <div class="flex items-center gap-3">
                    <span class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl bg-white/5 border border-white/10 text-xs font-bold text-white">
                        <x-language-icon :language="$challenge->language" size="w-4 h-4" />
                        <span>{{ $challenge->language_name }}</span>
                    </span>
                    <span class="px-3 py-1.5 rounded-xl bg-white/5 border border-white/10 text-xs font-bold text-slate-300">
                        {{ $challenge->category }}
                    </span>
                </div>
            </div>
        </div>

        <!-- Main Split Workspace -->
        <div class="max-w-[1440px] mx-auto px-4 sm:px-6 lg:px-8 py-6 grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

            <!-- Left Pane: Problem Description -->
            <div class="lg:col-span-5 bg-[#141824] border border-white/10 rounded-2xl p-6 space-y-6 shadow-xl">
                <div class="flex items-center justify-between border-b border-white/10 pb-3">
                    <span class="text-xs font-extrabold uppercase tracking-wider text-pink-400">{{ $challenge->category }}</span>
                    <span class="text-xs text-slate-400">{{ $totalTestCases }} Test Cases</span>
                </div>

                <!-- Problem Statement -->
                <div class="space-y-2">
                    <h2 class="text-sm font-black uppercase tracking-wider text-slate-300">Đề bài</h2>
                    <div class="text-sm text-slate-200 leading-relaxed whitespace-pre-line">{{ $challenge->description }}</div>
                </div>

                @if($challenge->input_format)
                    <div class="space-y-1.5">
                        <h3 class="text-xs font-black uppercase tracking-wider text-slate-300">Định dạng đầu vào (Input Format)</h3>
                        <div class="text-sm text-slate-300 leading-relaxed whitespace-pre-line bg-black/20 p-3.5 rounded-xl border border-white/5">{{ $challenge->input_format }}</div>
                    </div>
                @endif

                @if($challenge->constraints)
                    <div class="space-y-1.5">
                        <h3 class="text-xs font-black uppercase tracking-wider text-slate-300">Ràng buộc (Constraints)</h3>
                        <div class="text-xs sm:text-sm font-mono text-amber-300 bg-black/30 p-3 rounded-xl border border-white/5 whitespace-pre-line">{{ $challenge->constraints }}</div>
                    </div>
                @endif

                @if($challenge->output_format)
                    <div class="space-y-1.5">
                        <h3 class="text-xs font-black uppercase tracking-wider text-slate-300">Định dạng đầu ra (Output Format)</h3>
                        <div class="text-sm text-slate-300 leading-relaxed whitespace-pre-line bg-black/20 p-3.5 rounded-xl border border-white/5">{{ $challenge->output_format }}</div>
                    </div>
                @endif

                <!-- Sample Input / Output -->
                @foreach($sampleCases as $idx => $sample)
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-white/10">
                        <div>
                            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1.5">Sample Input {{ $idx }}</div>
                            <pre class="bg-[#090b10] border border-white/10 rounded-xl p-3 text-xs font-mono text-cyan-300 overflow-x-auto">{{ $sample['input'] ?? '' }}</pre>
                        </div>
                        <div>
                            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-1.5">Sample Output {{ $idx }}</div>
                            <pre class="bg-[#090b10] border border-white/10 rounded-xl p-3 text-xs font-mono text-emerald-300 overflow-x-auto">{{ $sample['output'] ?? '' }}</pre>
                        </div>
                    </div>
                @endforeach

                @auth
                    @if($submissions->isNotEmpty())
                        <div class="pt-4 border-t border-white/10 space-y-2.5">
                            <h3 class="text-xs font-black uppercase tracking-wider text-slate-300">Lịch sử nộp bài gần đây</h3>
                            <div class="space-y-1.5 max-h-48 overflow-y-auto pr-1">
                                @foreach($submissions as $sub)
                                    <div class="flex items-center justify-between px-3 py-2 rounded-xl bg-black/25 border border-white/5 text-xs">
                                        <div class="flex items-center gap-2">
                                            <span class="w-2 h-2 rounded-full {{ $sub->is_passed ? 'bg-emerald-400' : 'bg-rose-400' }}"></span>
                                            <span class="font-bold {{ $sub->is_passed ? 'text-emerald-300' : 'text-rose-300' }}">
                                                {{ $sub->is_passed ? 'Accepted' : 'Wrong Answer' }}
                                            </span>
                                            <span class="text-slate-400">({{ $sub->passed_count }}/{{ $sub->total_count }})</span>
                                        </div>
                                        <span class="text-[11px] text-slate-500">{{ $sub->created_at->diffForHumans() }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @endauth
            </div>

            <!-- Right Pane: Code Editor & Judge Results -->
            <div class="lg:col-span-7 space-y-4">
                <div class="bg-[#141824] border border-white/10 rounded-2xl overflow-hidden shadow-2xl">
                    <!-- Editor Toolbar -->
                    <div class="px-4 py-3 bg-[#0f131d] border-b border-white/10 flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-2.5">
                            <span class="inline-flex items-center gap-2 px-2.5 py-1 rounded-lg bg-white/5 border border-white/10 text-white text-xs font-black">
                                <x-language-icon :language="$challenge->language" size="w-4 h-4" />
                                <span>{{ $challenge->language_name }}</span>
                            </span>
                            <span class="text-xs text-slate-400 hidden sm:inline">
                                Trả kết quả trong hàm <code class="text-cyan-300">solve(input)</code> hoặc in ra chuẩn STDOUT
                            </span>
                        </div>

                        <button type="button"
                                @click="resetCode()"
                                class="px-3 py-1.5 rounded-lg bg-white/5 hover:bg-white/10 border border-white/10 text-xs font-bold text-slate-300 hover:text-white transition">
                            Khôi phục code mẫu
                        </button>
                    </div>

                    <!-- Code Textarea -->
                    <div class="p-4 bg-[#090b10]">
                        <textarea x-model="code"
                                  @keydown.tab.prevent="insertTab($event)"
                                  spellcheck="false"
                                  rows="18"
                                  placeholder="// Nhập mã JavaScript của bạn tại đây..."
                                  class="w-full bg-transparent text-slate-100 font-mono text-sm leading-relaxed focus:outline-none resize-y min-h-[340px]"></textarea>
                    </div>

                    <!-- Action Buttons -->
                    <div class="px-4 py-3 bg-[#0f131d] border-t border-white/10 flex flex-wrap items-center justify-between gap-3">
                        <div class="text-xs text-slate-400">
                            @guest
                                <a href="{{ route('login') }}" class="text-pink-400 hover:text-pink-300 font-bold underline">Đăng nhập</a> để chạy thử &amp; lưu kết quả bài nộp.
                            @else
                                <span x-show="!isSolved">Nhấn <strong>Chạy thử</strong> để kiểm tra sample, <strong>Nộp bài</strong> để chấm toàn bộ test case.</span>
                                <span x-show="isSolved" x-cloak class="text-emerald-300 font-semibold">Bạn đã hoàn thành thử thách này. Có thể dùng <strong>Chạy thử (Sample)</strong> để kiểm tra thêm.</span>
                            @endguest
                        </div>

                        <div class="flex items-center gap-2.5">
                            <button type="button"
                                    @click="execute('run')"
                                    :disabled="isRunning"
                                    class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 disabled:opacity-50 border border-white/10 text-white text-xs font-extrabold transition flex items-center gap-2">
                                <svg x-show="!isRunning" class="w-3.5 h-3.5 text-emerald-400 shrink-0" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                <span x-show="!isRunning">Chạy thử (Sample)</span>
                                <span x-show="isRunning" x-cloak>Đang chạy...</span>
                            </button>

                            <button type="button"
                                    @click="execute('submit')"
                                    :disabled="isRunning || isSolved"
                                    :class="isSolved ? 'bg-slate-700 text-slate-300 border border-white/10 cursor-not-allowed' : 'bg-emerald-600 hover:bg-emerald-500 text-white shadow-lg shadow-emerald-600/20 cursor-pointer'"
                                    class="px-5 py-2.5 rounded-xl disabled:opacity-70 text-xs font-black transition flex items-center gap-2">
                                <span x-show="!isRunning && !isSolved">Nộp bài (Submit)</span>
                                <span x-show="isRunning" x-cloak>Đang chấm...</span>
                                <span x-show="!isRunning && isSolved" x-cloak>Đã hoàn thành ✓</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Judge Output Panel -->
                <div x-show="response !== null"
                     x-cloak
                     class="bg-[#141824] border border-white/10 rounded-2xl p-5 space-y-4 shadow-xl">

                    <!-- Status Banner -->
                    <template x-if="response">
                        <div class="space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-white/10">
                                <div class="flex items-center gap-3">
                                    <span class="px-3 py-1 rounded-xl text-xs font-black uppercase tracking-wider"
                                          :class="response.is_passed ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' : 'bg-rose-500/20 text-rose-300 border border-rose-500/30'"
                                          x-text="response.is_passed ? (response.mode === 'submit' ? 'Accepted ✓' : 'Sample Passed ✓') : 'Chưa đạt'"></span>
                                    <span class="text-sm font-bold text-slate-200"
                                          x-text="'Đúng ' + (response.passed_count || 0) + '/' + (response.total_count || 0) + ' test cases'"></span>
                                </div>
                                <span class="inline-flex items-center gap-1.5 text-xs font-mono text-slate-400">
                                    <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    <span x-text="(response.execution_time_ms || 0) + ' ms'"></span>
                                </span>
                            </div>

                            <template x-if="response.error">
                                <div class="p-3.5 rounded-xl bg-rose-500/10 border border-rose-500/30 text-xs font-mono text-rose-300 whitespace-pre-wrap"
                                     x-text="response.error"></div>
                            </template>

                            <!-- Test Cases Grid -->
                            <div class="grid grid-cols-1 gap-3">
                                <template x-for="tc in (response.results || [])" :key="tc.case_number">
                                    <div class="p-4 rounded-xl border text-xs space-y-2.5"
                                         :class="tc.passed ? 'bg-emerald-500/5 border-emerald-500/30' : 'bg-rose-500/5 border-rose-500/30'">
                                        <div class="flex items-center justify-between">
                                            <div class="font-extrabold flex items-center gap-2"
                                                 :class="tc.passed ? 'text-emerald-300' : 'text-rose-300'">
                                                <span x-text="tc.passed ? '✓' : '✗'"></span>
                                                <span x-text="'Test Case #' + tc.case_number + (tc.is_sample ? ' (Mẫu)' : ' (Ẩn)')"></span>
                                            </div>
                                            <span class="text-[11px] font-mono text-slate-400" x-text="tc.time_ms + ' ms'"></span>
                                        </div>

                                        <template x-if="tc.error">
                                            <pre class="p-2.5 rounded-lg bg-black/40 text-rose-300 font-mono overflow-x-auto" x-text="tc.error"></pre>
                                        </template>

                                        <template x-if="tc.is_sample">
                                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                                <div>
                                                    <div class="text-[10px] font-bold uppercase text-slate-400 mb-1">Input</div>
                                                    <pre class="p-2 rounded-lg bg-black/40 text-slate-200 font-mono overflow-x-auto" x-text="tc.input"></pre>
                                                </div>
                                                <div>
                                                    <div class="text-[10px] font-bold uppercase text-slate-400 mb-1">Expected Output</div>
                                                    <pre class="p-2 rounded-lg bg-black/40 text-emerald-300 font-mono overflow-x-auto" x-text="tc.expected"></pre>
                                                </div>
                                                <div>
                                                    <div class="text-[10px] font-bold uppercase text-slate-400 mb-1">Your Output</div>
                                                    <pre class="p-2 rounded-lg bg-black/40 font-mono overflow-x-auto"
                                                         :class="tc.passed ? 'text-emerald-300' : 'text-rose-300'"
                                                         x-text="tc.actual || '(Trống)'"></pre>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        function challengeWorkspace(config) {
            return {
                code: config.initialCode,
                isRunning: false,
                isSolved: config.initialIsSolved,
                response: null,
                solvedCount: config.initialSolvedCount,
                requiredCount: config.requiredCount,
                justUnlockedGlow: false,

                resetCode() {
                    if (confirm('Khôi phục lại đoạn code mẫu ban đầu?')) {
                        this.code = config.starterCode;
                    }
                },

                insertTab(e) {
                    const el = e.target;
                    const start = el.selectionStart;
                    const end = el.selectionEnd;
                    this.code = this.code.substring(0, start) + '    ' + this.code.substring(end);
                    this.$nextTick(() => {
                        el.selectionStart = el.selectionEnd = start + 4;
                    });
                },

                async execute(mode) {
                    if (!config.isAuthenticated) {
                        window.location.href = config.loginUrl;
                        return;
                    }
                    if (this.isRunning) return;
                    if (mode === 'submit' && this.isSolved) return;

                    this.isRunning = true;
                    const url = mode === 'submit' ? config.submitUrl : config.runUrl;

                    try {
                        const res = await fetch(url, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': config.csrfToken,
                            },
                            body: JSON.stringify({
                                code: this.code,
                                language: config.language,
                            }),
                        });

                        const data = await res.json();
                        if (!res.ok && !data.mode) {
                            this.response = {
                                mode,
                                is_passed: false,
                                passed_count: 0,
                                total_count: 0,
                                execution_time_ms: 0,
                                error: data.message || 'Có lỗi xảy ra khi gửi bài.',
                                results: [],
                            };
                            return;
                        }

                        this.response = data;
                        if (mode === 'submit' && (data.is_passed || data.already_solved)) {
                            this.isSolved = true;
                        }
                        if (typeof data.solved_count === 'number') {
                            this.solvedCount = data.solved_count;
                        }
                        if (data.just_unlocked_glow) {
                            this.justUnlockedGlow = true;
                        }
                    } catch (err) {
                        this.response = {
                            mode,
                            is_passed: false,
                            passed_count: 0,
                            total_count: 0,
                            execution_time_ms: 0,
                            error: 'Không thể kết nối tới máy chủ chấm bài.',
                            results: [],
                        };
                    } finally {
                        this.isRunning = false;
                    }
                },
            };
        }
    </script>
    @endpush
</x-app-layout>
