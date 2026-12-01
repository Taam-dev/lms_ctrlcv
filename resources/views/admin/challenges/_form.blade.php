@php
    $isEdit = isset($challenge);
    $selectedLanguage = old('language', $isEdit ? ($challenge->language ?: 'javascript') : 'javascript');
    $languagesCatalog = \App\Models\Challenge::LANGUAGES;
    $starterTemplates = [];
    foreach ($languagesCatalog as $langKey => $meta) {
        $starterTemplates[$langKey] = \App\Models\Challenge::defaultStarterCode($langKey);
    }

    $initialCases = old('test_cases', $isEdit ? ($challenge->test_cases ?? []) : [
        ['input' => "6\n1 2 3 4 10 11", 'output' => '31', 'is_sample' => true],
        ['input' => "3\n1 2 3", 'output' => '6', 'is_sample' => false],
    ]);
    $defaultStarter = \App\Models\Challenge::defaultStarterCode($selectedLanguage);
@endphp

@if($errors->any())
    <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
        <div class="font-black uppercase tracking-wider">Vui lòng kiểm tra lại dữ liệu:</div>
        <ul class="list-disc list-inside space-y-0.5">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div x-data="{
        selectedLanguage: '{{ $selectedLanguage }}',
        langMenuOpen: false,
        starterCode: @js(old('starter_code', $isEdit ? $challenge->starter_code : $defaultStarter)),
        starterTemplates: @js($starterTemplates),
        isEdit: {{ $isEdit ? 'true' : 'false' }},

        chooseLanguage(langKey) {
            const prevTemplate = this.starterTemplates[this.selectedLanguage] || '';
            this.selectedLanguage = langKey;
            this.langMenuOpen = false;
            if (!this.isEdit && (!this.starterCode || this.starterCode.trim() === prevTemplate.trim())) {
                this.starterCode = this.starterTemplates[langKey] || '';
            }
        }
     }"
     class="bg-white rounded-3xl border border-slate-200/80 shadow-sm p-6 sm:p-8 space-y-6">

    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div>
            <label class="block text-xs font-black uppercase tracking-wider text-slate-700 mb-1.5">Tiêu đề Challenge *</label>
            <input type="text"
                   name="title"
                   required
                   value="{{ old('title', $isEdit ? $challenge->title : '') }}"
                   placeholder="Ví dụ: Time Conversion"
                   class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-pink-500">
        </div>

        <div>
            <label class="block text-xs font-black uppercase tracking-wider text-slate-700 mb-1.5">Slug URL (tùy chọn)</label>
            <input type="text"
                   name="slug"
                   value="{{ old('slug', $isEdit ? $challenge->slug : '') }}"
                   placeholder="Tự động tạo theo tiêu đề nếu để trống"
                   class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-pink-500">
        </div>

        <div>
            <label class="block text-xs font-black uppercase tracking-wider text-slate-700 mb-1.5">Độ khó *</label>
            <select name="difficulty" required class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-pink-500">
                @php $curDiff = old('difficulty', $isEdit ? $challenge->difficulty : 'easy'); @endphp
                <option value="easy" @selected($curDiff === 'easy')>Dễ (Easy)</option>
                <option value="medium" @selected($curDiff === 'medium')>Trung bình (Medium)</option>
                <option value="hard" @selected($curDiff === 'hard')>Khó (Hard)</option>
            </select>
        </div>

        <div>
            <label class="block text-xs font-black uppercase tracking-wider text-slate-700 mb-1.5">Chủ đề / Category *</label>
            <input type="text"
                   name="category"
                   required
                   value="{{ old('category', $isEdit ? $challenge->category : 'Algorithms') }}"
                   placeholder="Ví dụ: Warmup / Arrays / Strings"
                   class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-pink-500">
        </div>

        <!-- Custom Clickable Programming Language Selector with Authentic Vector Icons -->
        <div class="md:col-span-2 relative" @click.away="langMenuOpen = false">
            <label class="block text-xs font-black uppercase tracking-wider text-slate-700 mb-1.5">Ngôn ngữ lập trình *</label>
            <input type="hidden" name="language" :value="selectedLanguage">

            <button type="button"
                    @click="langMenuOpen = !langMenuOpen"
                    data-language-picker-trigger="true"
                    class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-white hover:border-pink-400 text-left flex items-center justify-between gap-3 transition focus:outline-none focus:ring-2 focus:ring-pink-500">
                <div class="flex items-center gap-3">
                    @foreach($languagesCatalog as $langKey => $langMeta)
                        <div x-show="selectedLanguage === '{{ $langKey }}'" class="flex items-center gap-2.5">
                            <x-language-icon :language="$langKey" size="w-6 h-6" />
                            <span class="text-sm font-black text-slate-900">{{ $langMeta['name'] }}</span>
                            @if($langMeta['live_judge'])
                                <span class="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">
                                    Chấm code trực tiếp
                                </span>
                            @else
                                <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 border border-slate-200 text-[10px] font-bold">
                                    Lưu trữ chuẩn đề
                                </span>
                            @endif
                        </div>
                    @endforeach
                </div>

                <svg class="w-4 h-4 text-slate-500 transition-transform duration-150" :class="langMenuOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M19 9l-7 7-7-7"/>
                </svg>
            </button>

            <!-- Dropdown Grid List of All Languages + Official Icons -->
            <div x-show="langMenuOpen"
                 x-cloak
                 x-transition
                 data-language-picker-list="true"
                 class="absolute z-40 mt-2 w-full bg-white border border-slate-200 rounded-2xl shadow-2xl p-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 max-h-80 overflow-y-auto">
                @foreach($languagesCatalog as $langKey => $langMeta)
                    <button type="button"
                            @click="chooseLanguage('{{ $langKey }}')"
                            :class="selectedLanguage === '{{ $langKey }}' ? 'bg-pink-50 border-pink-500 ring-1 ring-pink-500/30' : 'bg-white border-slate-200 hover:bg-slate-50 hover:border-slate-300'"
                            class="w-full px-3 py-2.5 rounded-xl border text-left flex items-center justify-between gap-2 transition">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <x-language-icon :language="$langKey" size="w-6 h-6" />
                            <span class="text-xs font-extrabold text-slate-900 truncate">{{ $langMeta['name'] }}</span>
                        </div>
                        @if($langMeta['live_judge'])
                            <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0" title="Hỗ trợ chấm trực tiếp"></span>
                        @endif
                    </button>
                @endforeach
            </div>
        </div>
    </div>

    <div>
        <label class="block text-xs font-black uppercase tracking-wider text-slate-700 mb-1.5">Mô tả đề bài (Problem Statement) *</label>
        <textarea name="description"
                  rows="5"
                  required
                  placeholder="Mô tả chi tiết bài toán..."
                  class="w-full px-4 py-2.5 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-pink-500">{{ old('description', $isEdit ? $challenge->description : '') }}</textarea>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
        <div>
            <label class="block text-xs font-black uppercase tracking-wider text-slate-700 mb-1.5">Input Format</label>
            <textarea name="input_format" rows="3" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs focus:outline-none focus:ring-2 focus:ring-pink-500">{{ old('input_format', $isEdit ? $challenge->input_format : '') }}</textarea>
        </div>
        <div>
            <label class="block text-xs font-black uppercase tracking-wider text-slate-700 mb-1.5">Output Format</label>
            <textarea name="output_format" rows="3" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs focus:outline-none focus:ring-2 focus:ring-pink-500">{{ old('output_format', $isEdit ? $challenge->output_format : '') }}</textarea>
        </div>
        <div>
            <label class="block text-xs font-black uppercase tracking-wider text-slate-700 mb-1.5">Constraints</label>
            <textarea name="constraints" rows="3" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-mono focus:outline-none focus:ring-2 focus:ring-pink-500">{{ old('constraints', $isEdit ? $challenge->constraints : '') }}</textarea>
        </div>
    </div>

    <div>
        <div class="flex items-center justify-between mb-1.5">
            <label class="block text-xs font-black uppercase tracking-wider text-slate-700">Code mẫu khởi tạo (Starter Code)</label>
            <button type="button"
                    @click="starterCode = starterTemplates[selectedLanguage] || ''"
                    class="text-[11px] font-bold text-pink-600 hover:text-pink-700">
                Nạp code mẫu theo ngôn ngữ đang chọn
            </button>
        </div>
        <textarea name="starter_code"
                  x-model="starterCode"
                  rows="7"
                  class="w-full px-4 py-3 rounded-xl bg-neutral-950 text-slate-100 border border-neutral-800 font-mono text-xs focus:outline-none focus:ring-2 focus:ring-pink-500"></textarea>
    </div>

    <!-- Dynamic Test Cases Builder -->
    <div x-data="{
        cases: @js(array_values($initialCases)),
        addCase() {
            this.cases.push({ input: '', output: '', is_sample: false });
        },
        removeCase(idx) {
            if (this.cases.length <= 1) return;
            this.cases.splice(idx, 1);
        }
    }" class="space-y-3 pt-4 border-t border-slate-200">
        <div class="flex items-center justify-between">
            <div>
                <h3 class="text-sm font-black text-slate-900">Danh sách Test Cases chấm tự động *</h3>
                <p class="text-xs text-slate-500">Đánh dấu "Sample" cho các test case hiển thị công khai khi người học bấm Chạy thử.</p>
            </div>
            <button type="button"
                    @click="addCase()"
                    class="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition">
                + Thêm Test Case
            </button>
        </div>

        <div class="space-y-3">
            <template x-for="(tc, index) in cases" :key="index">
                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200 space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-black text-slate-700" x-text="'Test Case #' + (index + 1)"></span>
                        <div class="flex items-center gap-4">
                            <label class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-700 cursor-pointer">
                                <input type="checkbox"
                                       :name="'test_cases[' + index + '][is_sample]'"
                                       value="1"
                                       x-model="tc.is_sample"
                                       class="rounded border-slate-300 text-pink-600 focus:ring-pink-500">
                                <span>Hiển thị Sample</span>
                            </label>
                            <button type="button"
                                    x-show="cases.length > 1"
                                    @click="removeCase(index)"
                                    class="text-xs font-bold text-rose-600 hover:text-rose-700">
                                Xóa
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-500 mb-1">Input (STDIN)</label>
                            <textarea :name="'test_cases[' + index + '][input]'"
                                      x-model="tc.input"
                                      rows="3"
                                      placeholder="Dữ liệu đầu vào..."
                                      class="w-full px-3 py-2 rounded-xl bg-white border border-slate-200 font-mono text-xs focus:outline-none focus:ring-2 focus:ring-pink-500"></textarea>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-500 mb-1">Expected Output *</label>
                            <textarea :name="'test_cases[' + index + '][output]'"
                                      x-model="tc.output"
                                      rows="3"
                                      required
                                      placeholder="Kết quả đúng..."
                                      class="w-full px-3 py-2 rounded-xl bg-white border border-slate-200 font-mono text-xs focus:outline-none focus:ring-2 focus:ring-pink-500"></textarea>
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </div>

    <div class="flex items-center justify-between pt-4 border-t border-slate-200">
        <label class="inline-flex items-center gap-2 text-sm font-bold text-slate-700 cursor-pointer">
            <input type="checkbox"
                   name="is_active"
                   value="1"
                   @checked(old('is_active', $isEdit ? $challenge->is_active : true))
                   class="rounded border-slate-300 text-pink-600 focus:ring-pink-500">
            <span>Hiển thị công khai cho học viên</span>
        </label>

        <div class="flex items-center gap-3">
            <a href="{{ route('admin.challenges.index') }}"
               class="px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition">
                Hủy
            </a>
            <button type="submit"
                    class="px-6 py-2.5 rounded-xl bg-pink-600 hover:bg-pink-700 text-white text-xs font-black shadow-sm transition">
                {{ $isEdit ? 'Lưu thay đổi Challenge' : 'Tạo Challenge' }}
            </button>
        </div>
    </div>
</div>
