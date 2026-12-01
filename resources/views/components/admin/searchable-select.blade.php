@props([
    'name',
    'inputId' => null,
    'initialOptions' => [],
    'totalCount' => 0,
    'selected' => null,
    'searchUrl' => '',
    'placeholder' => 'Tìm kiếm...',
    'emptyOptionLabel' => '-- Chọn mục --',
    'nullable' => false,
    'showAvatar' => false,
    'searchHint' => 'Gõ từ khóa để tìm nhanh',
])

@php
    $resolvedId = $inputId ?: $name;
@endphp

<div {{ $attributes->merge(['class' => 'relative']) }}
     x-data="adminSearchableSelect({
        initialOptions: @js($initialOptions),
        totalCount: {{ (int) $totalCount }},
        selected: @js($selected),
        searchUrl: @js($searchUrl),
        nullable: {{ $nullable ? 'true' : 'false' }}
     })"
     data-searchable-select="true"
     @click.away="open = false"
     @keydown.escape.window="open = false">

    <input type="hidden" name="{{ $name }}" id="{{ $resolvedId }}" :value="selected ? selected.id : ''">

    <button type="button"
            @click="toggle()"
            data-picker-trigger="true"
            class="w-full px-3.5 py-2.5 text-left rounded-xl border border-slate-200 bg-slate-50/50 hover:bg-white hover:border-pink-400 focus:outline-none focus:border-pink-600 focus:ring-1 focus:ring-pink-600 transition flex items-center justify-between gap-2.5 cursor-pointer">
        <div class="flex items-center gap-2.5 min-w-0">
            <template x-if="selected">
                <div class="flex items-center gap-2.5 min-w-0">
                    @if($showAvatar)
                        <template x-if="selected.avatar_url">
                            <img :src="selected.avatar_url" :alt="selected.label" class="w-6 h-6 rounded-full object-cover shrink-0 border border-slate-200">
                        </template>
                        <template x-if="!selected.avatar_url">
                            <span class="w-6 h-6 rounded-full bg-pink-600 text-white text-[11px] font-black flex items-center justify-center shrink-0" x-text="selected.initial || 'U'"></span>
                        </template>
                    @endif
                    <span class="text-xs sm:text-sm font-semibold text-slate-800 truncate"
                          x-text="selected.trigger_text || selected.label"></span>
                </div>
            </template>
            <template x-if="!selected">
                <span class="text-xs sm:text-sm font-semibold truncate"
                      :class="nullable ? 'text-slate-800' : 'text-slate-400 font-medium'"
                      x-text="@js($emptyOptionLabel)"></span>
            </template>
        </div>

        <svg class="w-4 h-4 text-slate-500 shrink-0 transition-transform duration-150"
             :class="open ? 'rotate-180 text-pink-600' : ''"
             fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
        </svg>
    </button>

    <!-- Dropdown panel with sticky search input -->
    <div x-show="open"
         x-cloak
         x-transition
         class="absolute z-50 mt-1.5 w-full bg-white border border-slate-200 rounded-2xl shadow-2xl overflow-hidden">

        <div class="p-2.5 border-b border-slate-100 bg-slate-50/80 space-y-1.5">
            <div class="relative">
                <span class="absolute inset-y-0 left-3 flex items-center pointer-events-none text-slate-400">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </span>
                <input type="text"
                       x-ref="searchInput"
                       x-model="query"
                       @input.debounce.200ms="performSearch()"
                       @keydown.enter.prevent="if (options.length > 0) choose(options[0])"
                       data-user-picker-search="true"
                       data-searchable-select-search="true"
                       placeholder="{{ $placeholder }}"
                       class="w-full pl-9 pr-8 py-2 text-xs font-medium border border-slate-200 rounded-xl bg-white text-slate-900 placeholder-slate-400 focus:outline-none focus:border-pink-600 focus:ring-1 focus:ring-pink-600">
                <button type="button"
                        x-show="query.length > 0"
                        @click="clearSearch()"
                        class="absolute inset-y-0 right-2.5 flex items-center text-slate-400 hover:text-slate-700 text-sm font-bold cursor-pointer"
                        title="Xóa tìm kiếm">
                    &times;
                </button>
            </div>

            <div class="flex items-center justify-between text-[11px] text-slate-500 px-1">
                <span x-show="!isLoading" x-text="query.trim() === '' ? `Hiển thị ${options.length} / ${totalMatches} mục` : `Tìm thấy ${totalMatches} kết quả phù hợp`"></span>
                <span x-show="isLoading" class="text-pink-600 font-semibold">Đang tìm kiếm...</span>
                <span class="text-slate-400 hidden sm:inline">{{ $searchHint }}</span>
            </div>
        </div>

        <div class="max-h-64 overflow-y-auto divide-y divide-slate-100">
            @if($nullable)
                <button type="button"
                        @click="choose(null)"
                        :class="!selected ? 'bg-pink-50/80' : 'hover:bg-slate-50'"
                        class="w-full px-3.5 py-2.5 text-left flex items-center justify-between gap-2.5 transition cursor-pointer">
                    <span class="text-xs font-bold text-slate-800">{{ $emptyOptionLabel }}</span>
                    <svg x-show="!selected"
                         class="w-4 h-4 text-pink-600 shrink-0"
                         fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                    </svg>
                </button>
            @endif

            <template x-if="options.length === 0 && !isLoading">
                <div class="px-4 py-6 text-center text-xs text-slate-500">
                    Không tìm thấy kết quả phù hợp với "<span class="font-bold text-slate-700" x-text="query"></span>".
                </div>
            </template>

            <template x-for="item in options" :key="item.id">
                <button type="button"
                        @click="choose(item)"
                        :class="selected && selected.id === item.id ? 'bg-pink-50/80' : 'hover:bg-slate-50'"
                        class="w-full px-3.5 py-2.5 text-left flex items-center justify-between gap-2.5 transition cursor-pointer">
                    <div class="flex items-center gap-2.5 min-w-0">
                        @if($showAvatar)
                            <template x-if="item.avatar_url">
                                <img :src="item.avatar_url" :alt="item.label" class="w-7 h-7 rounded-full object-cover shrink-0 border border-slate-200">
                            </template>
                            <template x-if="!item.avatar_url">
                                <span class="w-7 h-7 rounded-full bg-slate-900 text-white text-[11px] font-black flex items-center justify-center shrink-0" x-text="item.initial || 'U'"></span>
                            </template>
                        @endif
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="text-xs font-bold text-slate-900 truncate" x-text="item.label"></span>
                                <template x-if="item.badge">
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-bold shrink-0"
                                          :class="badgeClass(item.badge_tone)"
                                          x-text="item.badge"></span>
                                </template>
                            </div>
                            <template x-if="item.sublabel">
                                <div class="text-[11px] text-slate-500 truncate" x-text="item.sublabel"></div>
                            </template>
                        </div>
                    </div>

                    <svg x-show="selected && selected.id === item.id"
                         class="w-4 h-4 text-pink-600 shrink-0"
                         fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                    </svg>
                </button>
            </template>
        </div>
    </div>
</div>

@once
    @push('scripts')
    <script>
        function adminSearchableSelect(config) {
            return {
                open: false,
                query: '',
                isLoading: false,
                initialOptions: config.initialOptions || [],
                options: config.initialOptions || [],
                totalCount: config.totalCount || 0,
                totalMatches: config.totalCount || 0,
                selected: config.selected || null,
                searchUrl: config.searchUrl || '',
                nullable: Boolean(config.nullable),
                abortController: null,

                badgeClass(tone) {
                    if (tone === 'pink') return 'bg-pink-100 text-pink-700';
                    if (tone === 'emerald') return 'bg-emerald-100 text-emerald-700';
                    if (tone === 'amber') return 'bg-amber-100 text-amber-700';
                    if (tone === 'rose') return 'bg-rose-100 text-rose-700';
                    return 'bg-slate-100 text-slate-700';
                },

                toggle() {
                    this.open = !this.open;
                    if (this.open) {
                        this.$nextTick(() => {
                            if (this.$refs.searchInput) {
                                this.$refs.searchInput.focus();
                                this.$refs.searchInput.select();
                            }
                        });
                    }
                },

                clearSearch() {
                    this.query = '';
                    this.options = this.initialOptions;
                    this.totalMatches = this.totalCount;
                    this.$nextTick(() => this.$refs.searchInput?.focus());
                },

                choose(item) {
                    this.selected = item;
                    this.open = false;
                },

                async performSearch() {
                    const q = (this.query || '').trim();
                    if (q === '') {
                        if (this.abortController) {
                            this.abortController.abort();
                        }
                        this.isLoading = false;
                        this.options = this.initialOptions;
                        this.totalMatches = this.totalCount;
                        return;
                    }

                    const lower = q.toLowerCase();
                    const localMatches = this.initialOptions.filter((u) =>
                        (u.label || '').toLowerCase().includes(lower) ||
                        (u.sublabel || '').toLowerCase().includes(lower) ||
                        (u.trigger_text || '').toLowerCase().includes(lower)
                    );
                    if (localMatches.length > 0) {
                        this.options = localMatches;
                    }

                    if (!this.searchUrl) {
                        this.totalMatches = localMatches.length;
                        return;
                    }

                    if (this.abortController) {
                        this.abortController.abort();
                    }
                    const controller = new AbortController();
                    this.abortController = controller;
                    this.isLoading = true;

                    try {
                        const url = `${this.searchUrl}?q=${encodeURIComponent(q)}&limit=30`;
                        const res = await fetch(url, {
                            headers: { 'Accept': 'application/json' },
                            signal: controller.signal,
                        });
                        if (res.ok) {
                            const data = await res.json();
                            const remoteItems = Array.isArray(data.items)
                                ? data.items
                                : (Array.isArray(data.users) ? data.users : []);
                            this.options = remoteItems;
                            this.totalMatches = typeof data.total_matches === 'number' ? data.total_matches : remoteItems.length;
                        }
                    } catch (err) {
                        if (err.name !== 'AbortError') {
                            this.options = localMatches;
                            this.totalMatches = localMatches.length;
                        }
                    } finally {
                        if (this.abortController === controller) {
                            this.isLoading = false;
                        }
                    }
                }
            };
        }
    </script>
    @endpush
@endonce
