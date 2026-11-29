<x-admin-layout breadcrumb="Chỉnh sửa tài liệu">
    <x-slot name="header">
        <div class="max-w-5xl mx-auto flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
            <div>
                <div class="flex items-center gap-2 text-xs font-bold text-slate-600 uppercase tracking-wider mb-1">
                    <a href="{{ route('admin.documents.index') }}" class="hover:underline">Kho tài liệu</a>
                    <span>/</span>
                    <span class="text-slate-500 truncate max-w-xs">{{ $document->title }}</span>
                    <span>/</span>
                    <span class="text-slate-900 font-extrabold">Chỉnh sửa</span>
                </div>
                <h1 class="font-black text-2xl sm:text-3xl text-slate-900 tracking-tight truncate max-w-xl">
                    Chỉnh Sửa: {{ $document->title }}
                </h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-1">
                    Cập nhật thông tin, gỡ bỏ file cũ hoặc tải thêm các file đính kèm mới.
                </p>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <a href="{{ route('documents.show', $document->slug ?: $document->id) }}" target="_blank"
                   class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-700 border border-slate-200/90 text-xs font-bold shadow-2xs transition flex items-center gap-1.5">
                    <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                    </svg>
                    <span>Xem ngoài web</span>
                </a>

                <a href="{{ route('admin.documents.index') }}"
                   class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-700 border border-slate-200/90 text-xs font-bold shadow-2xs transition flex items-center gap-1.5">
                    &larr; Danh sách
                </a>
            </div>
        </div>
    </x-slot>

    <div class="max-w-5xl mx-auto space-y-6">
        @if ($errors->any())
            <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs space-y-1">
                <div class="font-bold text-rose-800 text-sm flex items-center gap-1.5">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span>Vui lòng kiểm tra lại thông tin:</span>
                </div>
                <ul class="list-disc list-inside space-y-0.5 pl-2">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('admin.documents.update', $document->id) }}"
              method="POST"
              enctype="multipart/form-data"
              x-data="adminDocumentEditor()"
              class="space-y-6">
        @csrf
        @method('PUT')

        <!-- Card 1: Thông tin cơ bản -->
        <div class="bg-white rounded-2xl border border-slate-200/90 p-6 shadow-2xs space-y-5">
            <h2 class="font-bold text-sm text-slate-900 uppercase tracking-wider flex items-center gap-2 border-b border-slate-100 pb-3">
                <span class="w-2 h-2 rounded-full bg-pink-600"></span>
                1. Thông tin chung về tài liệu
            </h2>

            <!-- Tiêu đề -->
            <div class="space-y-1.5">
                <label for="title" class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                    Tiêu đề tài liệu <span class="text-rose-500">*</span>
                </label>
                <input type="text"
                       name="title"
                       id="title"
                       required
                       value="{{ old('title', $document->title) }}"
                       class="w-full px-4 py-2.5 text-xs sm:text-sm border border-slate-200 rounded-xl focus:border-pink-600 focus:ring-1 focus:ring-pink-600 bg-slate-50/50 focus:bg-white transition">
                @error('title')
                    <p class="text-rose-500 text-xs mt-1">{{ $message }}</p>
                @enderror
            </div>

            <!-- Chuyên mục & Người đăng -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label for="category" class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                        Chuyên mục tài liệu <span class="text-rose-500">*</span>
                    </label>
                    <select name="category"
                            id="category"
                            required
                            class="w-full px-3.5 py-2.5 text-xs font-semibold border border-slate-200 rounded-xl focus:border-pink-600 focus:ring-1 focus:ring-pink-600 bg-slate-50/50 focus:bg-white cursor-pointer">
                        @foreach($categories as $cat)
                            <option value="{{ $cat }}" {{ old('category', $document->category) === $cat ? 'selected' : '' }}>{{ $cat }}</option>
                        @endforeach
                    </select>
                    @error('category')
                        <p class="text-rose-500 text-xs mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="space-y-1.5">
                    <label for="author_id" class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                        Tác giả / Người đăng tải
                    </label>
                    <select name="author_id"
                            id="author_id"
                            class="w-full px-3.5 py-2.5 text-xs font-semibold border border-slate-200 rounded-xl focus:border-pink-600 focus:ring-1 focus:ring-pink-600 bg-slate-50/50 focus:bg-white cursor-pointer">
                        @foreach($teachers as $teacher)
                            <option value="{{ $teacher->id }}" {{ old('author_id', $document->user_id) == $teacher->id ? 'selected' : '' }}>
                                {{ $teacher->name }} ({{ $teacher->isAdmin() ? 'Admin' : 'Giảng viên' }} - {{ $teacher->email }})
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <!-- Mô tả -->
            <div class="space-y-1.5">
                <label for="description" class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                    Mô tả chi tiết & Hướng dẫn sử dụng
                </label>
                <textarea name="description"
                          id="description"
                          rows="4"
                          class="w-full px-4 py-2.5 text-xs sm:text-sm border border-slate-200 rounded-xl focus:border-pink-600 focus:ring-1 focus:ring-pink-600 bg-slate-50/50 focus:bg-white transition">{{ old('description', $document->description) }}</textarea>
                @error('description')
                    <p class="text-rose-500 text-xs mt-1">{{ $message }}</p>
                @enderror
            </div>

            <!-- Nổi bật -->
            <div class="pt-1">
                <label class="inline-flex items-center gap-2 cursor-pointer bg-slate-50 hover:bg-slate-100 p-2.5 rounded-xl border border-slate-200 transition">
                    <input type="checkbox" name="is_featured" value="1" {{ old('is_featured', $document->is_featured) ? 'checked' : '' }}
                           class="rounded border-slate-300 text-slate-900 focus:ring-slate-900 w-4 h-4 cursor-pointer">
                    <span class="inline-flex items-center gap-1.5 text-xs font-bold text-slate-800">
                        <svg class="w-3.5 h-3.5 text-slate-900 fill-current" viewBox="0 0 20 20">
                            <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                        </svg>
                        <span>Đánh dấu là tài liệu nổi bật (Ghim lên đầu trang Kho tài liệu)</span>
                    </span>
                </label>
            </div>
        </div>

        <!-- Card 2: Ảnh bìa (Cover Image with Diverse Crop) -->
        <div class="bg-white rounded-2xl border border-slate-200/90 p-6 shadow-2xs">
            <x-document-cover-picker :document="$document" :default-covers="$defaultCovers" theme="light" />
        </div>

        <!-- Card 3: Quản lý tệp tin hiện tại -->
        <div class="bg-white rounded-2xl border border-slate-200/90 p-6 shadow-2xs space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <h2 class="font-bold text-sm text-slate-900 uppercase tracking-wider flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-pink-600"></span>
                    3. Quản lý tệp tin hiện tại ({{ $document->files->count() }} tệp)
                </h2>
                <span class="text-xs text-slate-400">Tích chọn để gỡ bỏ file không cần thiết</span>
            </div>

            <div class="space-y-2">
                @forelse($document->files as $file)
                    <div class="p-3 bg-slate-50/70 border border-slate-200/80 rounded-xl flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <span class="w-8 h-8 rounded-lg bg-pink-100 text-pink-700 font-black flex items-center justify-center text-[10px] uppercase shrink-0">
                                {{ $file->file_type }}
                            </span>
                            <div class="min-w-0">
                                <div class="text-xs font-bold text-slate-800 truncate">{{ $file->file_name }}</div>
                                <div class="text-[10px] text-slate-400">{{ $file->formatted_size }} • {{ number_format($file->download_count) }} lượt tải</div>
                            </div>
                        </div>

                        <label class="inline-flex items-center gap-1.5 cursor-pointer bg-rose-50 hover:bg-rose-100 text-rose-700 px-3 py-1 rounded-lg border border-rose-200 text-xs transition font-semibold">
                            <input type="checkbox"
                                   name="delete_file_ids[]"
                                   value="{{ $file->id }}"
                                   class="rounded border-rose-300 text-rose-600 focus:ring-rose-500 w-3.5 h-3.5 cursor-pointer">
                            <span>Xóa file này</span>
                        </label>
                    </div>
                @empty
                    <p class="text-xs text-slate-400 italic">Hiện chưa có tệp tin nào đính kèm.</p>
                @endforelse
            </div>
        </div>

        <!-- Card 4: Tải thêm file mới -->
        <div class="bg-white rounded-2xl border border-slate-200/90 p-6 shadow-2xs space-y-4">
            <h2 class="font-bold text-sm text-slate-900 uppercase tracking-wider flex items-center gap-2 border-b border-slate-100 pb-3">
                <span class="w-2 h-2 rounded-full bg-pink-600"></span>
                4. Tải thêm tệp tin mới (Tùy chọn)
            </h2>

            <div class="space-y-3">
                <input type="file"
                       name="new_files[]"
                       id="new_files_input"
                       multiple
                       @change="handleNewFilesSelect($event)"
                       class="w-full text-xs text-slate-500 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-pink-50 file:text-pink-700 hover:file:bg-pink-100 file:transition file:cursor-pointer cursor-pointer">
                <p class="text-[11px] text-slate-400">Chọn 1 hoặc nhiều tệp tin để bổ sung thêm vào tài liệu này.</p>
            </div>

            <!-- New Files Preview List -->
            <div x-show="newFiles.length > 0" class="space-y-2 pt-1" style="display: none;">
                <h4 class="text-xs font-bold text-slate-700 uppercase tracking-wider">Tệp tin mới sẽ tải lên:</h4>
                <div class="divide-y divide-slate-100 border border-slate-200 rounded-xl overflow-hidden bg-slate-50/50">
                    <template x-for="(file, index) in newFiles" :key="index">
                        <div class="px-4 py-2 flex items-center justify-between gap-3 text-xs">
                            <div class="truncate text-slate-800 font-medium" x-text="file.name"></div>
                            <div class="text-[10px] text-slate-400 shrink-0" x-text="formatSize(file.size)"></div>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        <!-- Submit Toolbar -->
        <div class="flex items-center justify-between gap-4 pt-2">
            <a href="{{ route('admin.documents.index') }}"
               class="px-4 py-2.5 rounded-xl text-xs font-bold bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 transition">
                &larr; Hủy thay đổi
            </a>

            <button type="submit"
                    class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl font-bold text-xs uppercase tracking-wider bg-pink-600 hover:bg-pink-700 text-white shadow-xs transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
                <span>Cập nhật tài liệu</span>
            </button>
        </div>
    </form>
    </div>

    @push('scripts')
    <script>
        function adminDocumentEditor() {
            return {
                newFiles: [],

                handleNewFilesSelect(event) {
                    const input = event.target;
                    if (input.files && input.files.length > 0) {
                        this.newFiles = Array.from(input.files);
                    }
                },

                formatSize(bytes) {
                    if (bytes === 0) return '0 B';
                    const k = 1024;
                    const sizes = ['B', 'KB', 'MB', 'GB'];
                    const i = Math.floor(Math.log(bytes) / Math.log(k));
                    return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
                }
            }
        }
    </script>
    @endpush
</x-admin-layout>

