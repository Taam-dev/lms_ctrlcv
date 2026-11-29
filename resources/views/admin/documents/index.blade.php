<x-admin-layout breadcrumb="Quản lý Kho tài liệu">
    <x-slot name="header">
        <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4">
            <div class="min-w-0 flex-1 max-w-lg lg:max-w-xl">
                <div class="flex items-center gap-2 text-xs font-bold text-pink-600 uppercase tracking-wider mb-1">
                    <span class="w-2 h-2 rounded-full bg-pink-600"></span>
                    Học Liệu & Tài Liệu
                </div>
                <h1 class="font-black text-2xl sm:text-3xl text-slate-900 tracking-tight flex items-center gap-3">
                    Quản Lý Kho Tài Liệu Học Tập
                </h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-1">
                    Quản lý toàn bộ slide bài giảng, giáo trình PDF, đề thi ôn tập và mã nguồn mẫu được chia sẻ trên nền tảng.
                </p>
            </div>

            <!-- Nút Tạo Mới -->
            <div class="flex items-center gap-3 shrink-0">
                <a href="{{ route('documents.index') }}" target="_blank"
                   class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-700 border border-slate-200/90 text-xs font-bold shadow-2xs transition flex items-center gap-1.5 whitespace-nowrap">
                    <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                    </svg>
                    <span>Xem giao diện ngoài web</span>
                </a>

                <a href="{{ route('admin.documents.create') }}"
                   class="px-4 py-2 rounded-xl bg-pink-600 hover:bg-pink-700 text-white text-xs font-bold shadow-xs transition flex items-center gap-1.5 whitespace-nowrap">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                    </svg>
                    <span>+ Đăng tài liệu mới</span>
                </a>
            </div>
        </div>

        <!-- Quick Stats Cards -->
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mt-6"
             x-data="adminDocumentStatsCardTracker({
                 statsUrl: '{{ route('admin.documents.stats') }}',
                 initialTotalDownloads: {{ (int) $totalDownloads }}
             })"
             x-init="initTracker()">
            <div class="bg-white p-3.5 rounded-2xl border border-slate-200/90 shadow-2xs flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-slate-900 text-white flex items-center justify-center shrink-0 shadow-2xs">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
                    </svg>
                </div>
                <div>
                    <div class="text-xs text-slate-500 font-medium">Tổng tài liệu</div>
                    <div class="text-lg font-black text-slate-900 leading-tight">{{ number_format($totalDocuments) }}</div>
                </div>
            </div>

            <div class="bg-white p-3.5 rounded-2xl border border-slate-200/90 shadow-2xs flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-slate-900 text-white flex items-center justify-center shrink-0 shadow-2xs">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z"/>
                    </svg>
                </div>
                <div>
                    <div class="text-xs text-slate-500 font-medium">Tổng tệp tin</div>
                    <div class="text-lg font-black text-slate-900 leading-tight">{{ number_format($totalFiles) }}</div>
                </div>
            </div>

            <div class="bg-white p-3.5 rounded-2xl border border-slate-200/90 shadow-2xs flex items-center gap-3 transition duration-300"
                 :class="{ 'ring-2 ring-emerald-500 bg-emerald-50/50': isUpdated }">
                <div class="w-10 h-10 rounded-xl bg-slate-900 text-white flex items-center justify-center shrink-0 shadow-2xs">
                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                    </svg>
                </div>
                <div>
                    <div class="text-xs text-slate-500 font-medium">Tổng lượt tải</div>
                    <div class="text-lg font-black text-slate-900 leading-tight flex items-center gap-1.5">
                        <span x-text="formatNumber(totalDownloads)">{{ number_format($totalDownloads) }}</span>
                        <span x-show="isUpdated" x-cloak class="text-[10px] font-bold text-emerald-600 animate-pulse bg-emerald-100 px-1 rounded">+Mới</span>
                    </div>
                </div>
            </div>

            <div class="bg-white p-3.5 rounded-2xl border border-slate-200/90 shadow-2xs flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-slate-900 text-white flex items-center justify-center shrink-0 shadow-2xs">
                    <svg class="w-5 h-5 text-white fill-current" viewBox="0 0 20 20">
                        <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                    </svg>
                </div>
                <div>
                    <div class="text-xs text-slate-500 font-medium">Tài liệu nổi bật</div>
                    <div class="text-lg font-black text-slate-900 leading-tight">{{ number_format($featuredCount) }}</div>
                </div>
            </div>
        </div>
    </x-slot>

    <!-- Filters & Search Toolbar -->
    <div class="bg-white rounded-2xl border border-slate-200/90 p-4 shadow-2xs mb-6 space-y-3">
        <form method="GET" action="{{ route('admin.documents.index') }}" class="flex flex-col md:flex-row items-stretch md:items-center justify-between gap-3">
            <!-- Search Input -->
            <div class="relative flex-grow">
                <span class="absolute inset-y-0 left-3 flex items-center text-slate-400 pointer-events-none">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                </span>
                <input type="text"
                       name="search"
                       value="{{ $search }}"
                       placeholder="Tìm kiếm tài liệu theo tên, mô tả, tên file hoặc giảng viên..."
                       class="w-full pl-9 pr-9 py-2 text-xs border border-slate-200 rounded-xl focus:border-pink-600 focus:ring-1 focus:ring-pink-600 bg-slate-50/50 focus:bg-white transition">
                @if($search)
                    <a href="{{ route('admin.documents.index', array_filter(['category' => $selectedCategory, 'sort' => $sort])) }}"
                       class="absolute inset-y-0 right-3 flex items-center text-slate-400 hover:text-slate-600">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </a>
                @endif
            </div>

            <!-- Category & Sort Dropdowns -->
            <div class="flex items-center gap-2 shrink-0 flex-wrap sm:flex-nowrap">
                <select name="category" onchange="this.form.submit()"
                        class="text-xs font-semibold py-2 px-3 border border-slate-200 rounded-xl focus:border-pink-600 focus:ring-1 focus:ring-pink-600 bg-slate-50/50 focus:bg-white cursor-pointer">
                    <option value="">Tất cả chuyên mục ({{ $totalDocuments }})</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat }}" {{ $selectedCategory === $cat ? 'selected' : '' }}>
                            {{ $cat }} ({{ $categoryCounts[$cat] ?? 0 }})
                        </option>
                    @endforeach
                </select>

                <select name="sort" onchange="this.form.submit()"
                        class="text-xs font-semibold py-2 px-3 border border-slate-200 rounded-xl focus:border-pink-600 focus:ring-1 focus:ring-pink-600 bg-slate-50/50 focus:bg-white cursor-pointer">
                    <option value="newest" {{ $sort === 'newest' ? 'selected' : '' }}>Mới nhất</option>
                    <option value="downloads" {{ $sort === 'downloads' ? 'selected' : '' }}>Tải nhiều nhất</option>
                    <option value="views" {{ $sort === 'views' ? 'selected' : '' }}>Xem nhiều nhất</option>
                    <option value="name" {{ $sort === 'name' ? 'selected' : '' }}>Theo tên (A-Z)</option>
                </select>

                <button type="submit"
                        class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition">
                    Lọc
                </button>
            </div>
        </form>
    </div>

    <!-- Documents Table -->
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs overflow-hidden"
         x-data="adminDocumentTableTracker({
             statsUrl: '{{ route('admin.documents.stats') }}',
             initialDocDownloads: {
                 @foreach($documents as $d)
                     {{ $d->id }}: {{ (int) $d->download_count }},
                 @endforeach
             }
         })"
         x-init="initTracker()">
        @if($documents->count() > 0)
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-slate-100 bg-slate-50/75 text-slate-500 font-bold uppercase tracking-wider text-[11px]">
                            <th class="py-3.5 px-4">Tài liệu</th>
                            <th class="py-3.5 px-4">Chuyên mục</th>
                            <th class="py-3.5 px-4">Người đăng</th>
                            <th class="py-3.5 px-4 text-center">Tệp tin</th>
                            <th class="py-3.5 px-4 text-center">Lượt tải</th>
                            <th class="py-3.5 px-4 text-center">Lượt xem</th>
                            <th class="py-3.5 px-4 text-center">Nổi bật</th>
                            <th class="py-3.5 px-4 text-right">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 font-medium text-slate-700">
                        @foreach($documents as $doc)
                            <tr class="hover:bg-slate-50/60 transition group">
                                <!-- Thumbnail & Title -->
                                <td class="py-3 px-4">
                                    <div class="flex items-center gap-3 max-w-sm">
                                        <img src="{{ $doc->cover_image_url }}" alt="{{ $doc->title }}"
                                             class="w-14 h-10 object-cover rounded-lg bg-slate-100 border border-slate-200 shrink-0">
                                        <div class="min-w-0">
                                            <a href="{{ route('admin.documents.edit', $doc->id) }}"
                                               class="font-bold text-slate-900 hover:text-pink-600 transition truncate block leading-snug">
                                                {{ $doc->title }}
                                            </a>
                                            <div class="text-[11px] text-slate-400 mt-0.5">
                                                Đăng ngày {{ $doc->created_at->format('d/m/Y H:i') }}
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <!-- Category -->
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-800 border border-slate-200">
                                        {{ $doc->category }}
                                    </span>
                                </td>

                                <!-- Author -->
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <div class="flex items-center gap-2">
                                        @if($doc->user?->avatar_url)
                                            <img src="{{ $doc->user->avatar_url }}" alt="{{ $doc->user->name }}" class="w-6 h-6 rounded-full object-cover shrink-0">
                                        @else
                                            <div class="w-6 h-6 rounded-full bg-slate-900 text-white flex items-center justify-center font-black text-[9px] shrink-0">
                                                {{ strtoupper(substr($doc->user?->name ?? 'U', 0, 1)) }}
                                            </div>
                                        @endif
                                        <div class="min-w-0">
                                            <div class="font-bold text-slate-800 truncate text-xs">{{ $doc->user?->name ?? 'N/A' }}</div>
                                            <div class="text-[10px] text-slate-400">{{ $doc->user?->email }}</div>
                                        </div>
                                    </div>
                                </td>

                                <!-- Files count & size -->
                                <td class="py-3 px-4 text-center whitespace-nowrap">
                                    <span class="font-bold text-slate-800">{{ $doc->files_count ?? $doc->files->count() }} tệp</span>
                                    <div class="text-[10px] text-slate-400">{{ $doc->total_size_formatted }}</div>
                                </td>

                                <!-- Download count -->
                                <td class="py-3 px-4 text-center whitespace-nowrap font-bold text-slate-900">
                                    <span x-text="formatNumber(docDownloads[{{ $doc->id }}] ?? {{ $doc->download_count }})">
                                        {{ number_format($doc->download_count) }}
                                    </span>
                                </td>

                                <!-- View count -->
                                <td class="py-3 px-4 text-center whitespace-nowrap text-slate-500">
                                    {{ number_format($doc->view_count) }}
                                </td>

                                <!-- Is Featured -->
                                <td class="py-3 px-4 text-center whitespace-nowrap">
                                    @if($doc->is_featured)
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-900 text-white shadow-2xs">
                                            <svg class="w-3 h-3 text-white fill-current" viewBox="0 0 20 20">
                                                <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                                            </svg>
                                            <span>Ghim</span>
                                        </span>
                                    @else
                                        <span class="text-slate-300 text-xs font-semibold">—</span>
                                    @endif
                                </td>

                                <!-- Actions -->
                                <td class="py-3 px-4 text-right whitespace-nowrap">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <!-- Xem trên web -->
                                        <a href="{{ route('documents.show', $doc->slug ?: $doc->id) }}"
                                           target="_blank"
                                           class="p-1.5 text-slate-500 hover:text-slate-900 hover:bg-slate-100 rounded-lg border border-transparent hover:border-slate-200 transition"
                                           title="Xem giao diện học viên">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                                            </svg>
                                        </a>

                                        <!-- Chỉnh sửa trong Admin -->
                                        <a href="{{ route('admin.documents.edit', $doc->id) }}"
                                           class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold text-slate-900 bg-white hover:bg-slate-50 border border-slate-300 rounded-lg shadow-2xs transition"
                                           title="Chỉnh sửa tài liệu">
                                            <svg class="w-3.5 h-3.5 text-slate-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                            </svg>
                                            <span>Sửa</span>
                                        </a>

                                        <!-- Xóa -->
                                        <form action="{{ route('admin.documents.destroy', $doc->id) }}"
                                              method="POST"
                                              onsubmit="return confirm('Bạn có chắc chắn muốn xóa tài liệu \'{{ addslashes($doc->title) }}\' và toàn bộ các tệp tin vật lý đính kèm?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    class="p-1.5 text-slate-500 hover:text-rose-600 hover:bg-rose-50 rounded-lg border border-transparent hover:border-rose-100 transition"
                                                    title="Xóa tài liệu">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                                </svg>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div class="p-4 border-t border-slate-100">
                {{ $documents->links() }}
            </div>
        @else
            <!-- Empty State -->
            <div class="py-12 px-4 text-center">
                <div class="w-14 h-14 rounded-2xl bg-slate-900 text-white flex items-center justify-center mx-auto mb-3 shadow-2xs">
                    <svg class="w-7 h-7 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                </div>
                <h3 class="font-bold text-slate-800 text-base">Không tìm thấy tài liệu nào</h3>
                <p class="text-xs text-slate-500 max-w-sm mx-auto mt-1">
                    Chưa có tài liệu nào phù hợp với bộ lọc hiện tại. Bạn có thể xóa bộ lọc hoặc đăng thêm tài liệu mới.
                </p>
                <div class="mt-4">
                    <a href="{{ route('admin.documents.create') }}"
                       class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition">
                        <span>+ Đăng tài liệu mới</span>
                    </a>
                </div>
            </div>
        @endif
    </div>

    @push('scripts')
    <script>
        function adminDocumentStatsCardTracker(config) {
            return {
                totalDownloads: config.initialTotalDownloads || 0,
                isUpdated: false,

                initTracker() {
                    setInterval(() => {
                        if (document.visibilityState === 'visible') {
                            this.fetchStats();
                        }
                    }, 12000);
                },

                async fetchStats() {
                    try {
                        const res = await fetch(config.statsUrl, {
                            headers: { 'Accept': 'application/json' }
                        });
                        if (res.ok) {
                            const data = await res.json();
                            if (typeof data.total_downloads === 'number' && data.total_downloads !== this.totalDownloads) {
                                this.totalDownloads = data.total_downloads;
                                this.isUpdated = true;
                                setTimeout(() => this.isUpdated = false, 2500);
                            }
                        }
                    } catch (e) {}
                },

                formatNumber(num) {
                    return new Intl.NumberFormat('vi-VN').format(num || 0);
                }
            }
        }

        function adminDocumentTableTracker(config) {
            return {
                docDownloads: config.initialDocDownloads || {},

                initTracker() {
                    setInterval(() => {
                        if (document.visibilityState === 'visible') {
                            this.fetchStats();
                        }
                    }, 12000);
                },

                async fetchStats() {
                    try {
                        const res = await fetch(config.statsUrl, {
                            headers: { 'Accept': 'application/json' }
                        });
                        if (res.ok) {
                            const data = await res.json();
                            if (data.documents) {
                                for (const [id, info] of Object.entries(data.documents)) {
                                    this.docDownloads[id] = info.download_count;
                                }
                            }
                        }
                    } catch (e) {}
                },

                formatNumber(num) {
                    return new Intl.NumberFormat('vi-VN').format(num || 0);
                }
            }
        }
    </script>
    @endpush
</x-admin-layout>

