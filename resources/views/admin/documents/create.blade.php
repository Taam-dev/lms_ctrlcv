<x-admin-layout breadcrumb="Đăng tài liệu mới">
    <x-slot name="header">
        <div class="max-w-5xl mx-auto flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
            <div>
                <div class="flex items-center gap-2 text-xs font-bold text-slate-600 uppercase tracking-wider mb-1">
                    <a href="{{ route('admin.documents.index') }}" class="hover:underline">Kho tài liệu</a>
                    <span>/</span>
                    <span class="text-slate-900 font-extrabold">Đăng tải mới</span>
                </div>
                <h1 class="font-black text-2xl sm:text-3xl text-slate-900 tracking-tight">
                    Đăng Tải Tài Liệu Học Tập Mới
                </h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-1">
                    Thêm giáo trình, slide bài giảng, đề thi ôn tập hoặc mã nguồn đồ án mẫu vào hệ thống.
                </p>
            </div>

            <a href="{{ route('admin.documents.index') }}"
               class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-50 text-slate-700 border border-slate-200/90 text-xs font-bold shadow-2xs transition flex items-center gap-1.5 shrink-0">
                &larr; Quay lại danh sách
            </a>
        </div>
    </x-slot>

    <div class="max-w-5xl mx-auto space-y-6">
        @if ($errors->any())
            <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs space-y-1">
                <div class="font-bold text-rose-800 text-sm flex items-center gap-1.5">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span>Vui lòng kiểm tra lại các trường thông tin:</span>
                </div>
                <ul class="list-disc list-inside space-y-0.5 pl-2">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('admin.documents.store') }}"
              method="POST"
              enctype="multipart/form-data"
              x-data="adminDocumentUploader()"
              class="space-y-6">
        @csrf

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
                       value="{{ old('title') }}"
                       placeholder="Ví dụ: Giáo trình Lập trình Web Fullstack Laravel 11 từ A-Z..."
                       class="w-full px-4 py-2.5 text-xs sm:text-sm border border-slate-200 rounded-xl focus:border-pink-600 focus:ring-1 focus:ring-pink-600 bg-slate-50/50 focus:bg-white transition">
                @error('title')
                    <p class="text-rose-500 text-xs mt-1">{{ $message }}</p>
                @enderror
            </div>

            <!-- Chuyên mục & Người đăng tải -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label for="category" class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
                        Chuyên mục tài liệu <span class="text-rose-500">*</span>
                    </label>
                    <select name="category"
                            id="category"
                            required
                            class="w-full px-3.5 py-2.5 text-xs font-semibold border border-slate-200 rounded-xl focus:border-pink-600 focus:ring-1 focus:ring-pink-600 bg-slate-50/50 focus:bg-white cursor-pointer">
                        <option value="">-- Chọn chuyên mục --</option>
                        @foreach($categories as $cat)
                            <option value="{{ $cat }}" {{ old('category') === $cat ? 'selected' : '' }}>{{ $cat }}</option>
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
                            <option value="{{ $teacher->id }}" {{ (old('author_id') == $teacher->id || (!old('author_id') && auth()->id() == $teacher->id)) ? 'selected' : '' }}>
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
                          placeholder="Mô tả nội dung tài liệu, đối tượng học viên nên đọc, kiến thức trọng tâm..."
                          class="w-full px-4 py-2.5 text-xs sm:text-sm border border-slate-200 rounded-xl focus:border-pink-600 focus:ring-1 focus:ring-pink-600 bg-slate-50/50 focus:bg-white transition">{{ old('description') }}</textarea>
                @error('description')
                    <p class="text-rose-500 text-xs mt-1">{{ $message }}</p>
                @enderror
            </div>

            <!-- Nổi bật -->
            <div class="pt-1">
                <label class="inline-flex items-center gap-2 cursor-pointer bg-slate-50 hover:bg-slate-100 p-2.5 rounded-xl border border-slate-200 transition">
                    <input type="checkbox" name="is_featured" value="1" {{ old('is_featured') ? 'checked' : '' }}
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
            <x-document-cover-picker :default-covers="$defaultCovers" theme="light" />
        </div>

        <!-- Card 3: Tải lên danh sách file đính kèm -->
        <div class="bg-white rounded-2xl border border-slate-200/90 p-6 shadow-2xs space-y-5">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <h2 class="font-bold text-sm text-slate-900 uppercase tracking-wider flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-pink-600"></span>
                    3. Tệp tin đính kèm (Nhiều file) <span class="text-rose-500">*</span>
                </h2>
                <span class="text-xs font-bold text-slate-500" x-text="selectedFiles.length + ' tệp đã chọn'">0 tệp đã chọn</span>
            </div>

            <!-- Drag & Drop Zone -->
            <div class="relative border-2 border-dashed border-slate-200 hover:border-pink-500 rounded-2xl p-8 text-center transition group bg-slate-50/50 hover:bg-pink-50/20 cursor-pointer"
                 @dragover.prevent="isDragging = true"
                 @dragleave.prevent="isDragging = false"
                 @drop.prevent="handleFilesDrop($event)"
                 :class="{ 'border-pink-500 bg-pink-50/40': isDragging }">

                <input type="file"
                       name="files[]"
                       id="files_input"
                       multiple
                       required
                       @change="handleFilesSelect($event)"
                       class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10">

                <div class="space-y-2 pointer-events-none">
                    <div class="w-12 h-12 rounded-2xl bg-pink-50 text-pink-600 flex items-center justify-center mx-auto group-hover:scale-105 transition-transform shadow-2xs">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                        </svg>
                    </div>
                    <div>
                        <p class="text-sm font-bold text-slate-800">
                            Kéo thả các tệp tin vào đây hoặc <span class="text-pink-600 underline">Bấm để chọn file</span>
                        </p>
                        <p class="text-xs text-slate-400 mt-0.5">
                            Hỗ trợ PDF, DOCX, PPTX, XLSX, ZIP, RAR, MP4, hình ảnh... (Tối đa 50MB mỗi tệp)
                        </p>
                    </div>
                </div>
            </div>

            <!-- Selected Files List -->
            <div x-show="selectedFiles.length > 0" class="space-y-2 pt-1" style="display: none;">
                <h4 class="text-xs font-bold text-slate-700 uppercase tracking-wider">Danh sách tệp tin chuẩn bị đăng:</h4>
                <div class="divide-y divide-slate-100 border border-slate-200 rounded-xl overflow-hidden bg-slate-50/50">
                    <template x-for="(file, index) in selectedFiles" :key="index">
                        <div class="px-4 py-2.5 flex items-center justify-between gap-3 text-xs">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <span class="w-7 h-7 rounded-lg bg-pink-100 text-pink-700 font-black flex items-center justify-center text-[10px] uppercase shrink-0"
                                      x-text="getFileExtension(file.name)">
                                    FILE
                                </span>
                                <div class="min-w-0">
                                    <div class="font-bold text-slate-800 truncate" x-text="file.name"></div>
                                    <div class="text-[10px] text-slate-400" x-text="formatSize(file.size)"></div>
                                </div>
                            </div>
                            <button type="button"
                                    @click="removeFile(index)"
                                    class="text-slate-400 hover:text-rose-600 p-1.5 rounded-lg hover:bg-white transition"
                                    title="Bỏ tệp này">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        <!-- Submit Toolbar -->
        <div class="flex items-center justify-between gap-4 pt-2">
            <a href="{{ route('admin.documents.index') }}"
               class="px-4 py-2.5 rounded-xl text-xs font-bold bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 transition">
                &larr; Hủy bỏ
            </a>

            <button type="submit"
                    :disabled="selectedFiles.length === 0"
                    class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl font-bold text-xs uppercase tracking-wider bg-pink-600 hover:bg-pink-700 disabled:opacity-50 disabled:cursor-not-allowed text-white shadow-xs transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
                <span>Đăng tài liệu ngay</span>
            </button>
        </div>
    </form>
    </div>

    @push('scripts')
    <script>
        function adminDocumentUploader() {
            return {
                selectedFiles: [],
                isDragging: false,

                handleFilesSelect(event) {
                    const input = event.target;
                    if (input.files && input.files.length > 0) {
                        this.selectedFiles = Array.from(input.files);
                    }
                },

                handleFilesDrop(event) {
                    this.isDragging = false;
                    const dt = event.dataTransfer;
                    if (dt.files && dt.files.length > 0) {
                        const input = document.getElementById('files_input');
                        input.files = dt.files;
                        this.selectedFiles = Array.from(dt.files);
                    }
                },

                removeFile(index) {
                    this.selectedFiles.splice(index, 1);
                    const dt = new DataTransfer();
                    this.selectedFiles.forEach(file => dt.items.add(file));
                    document.getElementById('files_input').files = dt.files;
                },

                getFileExtension(filename) {
                    const parts = filename.split('.');
                    return parts.length > 1 ? parts.pop().toUpperCase() : 'FILE';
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

