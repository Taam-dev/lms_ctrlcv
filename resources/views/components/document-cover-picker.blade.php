@props([
    'document' => null,
    'defaultCovers' => [],
    'theme' => 'dark', // 'dark' | 'light'
    'initialCategory' => '',
])

@php
    $currentCover = $document ? $document->cover_image_url : '';
    $currentRaw = $document ? $document->cover_image : '';
    $currentUrl = ($currentRaw && (str_starts_with($currentRaw, 'http://') || str_starts_with($currentRaw, 'https://'))) ? $currentRaw : '';
    $isDark = ($theme === 'dark');
    $fallbackCover = $currentCover ?: ($defaultCovers['Tài liệu khác'] ?? 'https://images.unsplash.com/photo-1499750310107-5fef28a66643?w=1000&auto=format&fit=crop&q=80');
    $selectedCategory = $initialCategory ?: old('category', $document->category ?? '');

    $pickerConfig = [
        'isDark' => $isDark,
        'previewUrl' => $fallbackCover,
        'rawImageSrc' => $currentCover,
        'customUrl' => $currentUrl,
        'defaultCovers' => $defaultCovers,
        'selectedCategory' => $selectedCategory,
        'hasCustomImage' => (bool)$currentCover,
    ];
@endphp

<script>
    if (typeof window.documentCoverPickerComponent !== 'function') {
        window.documentCoverPickerComponent = function(config) {
            return {
                isDark: Boolean(config.isDark),
                previewUrl: config.previewUrl || '',
                rawImageSrc: config.rawImageSrc || '',
                customUrl: config.customUrl || '',
                defaultCovers: config.defaultCovers || {},
                selectedCategory: config.selectedCategory || '',
                hasCustomImage: Boolean(config.hasCustomImage),
                isCustomCropped: false,
                croppedBase64: '',
                showCropModal: false,
                cropperInstance: null,
                selectedRatioKey: '16:9',
                currentRatioLabel: '16:9 (Slide/Ngang)',
                currentRatioValue: 16 / 9,
                scaleXVal: 1,
                scaleYVal: 1,
                isDragging: false,

                init() {
                    if (!this.rawImageSrc) {
                        this.updateDefaultIfUnset();
                    }

                    const catEl = document.getElementById('category');
                    if (catEl) {
                        if (catEl.value && !this.hasCustomImage) {
                            this.selectedCategory = catEl.value;
                            this.updateDefaultIfUnset();
                        }
                        catEl.addEventListener('change', (e) => {
                            this.selectedCategory = e.target.value;
                            if (!this.hasCustomImage) {
                                this.updateDefaultIfUnset();
                            }
                        });
                    }
                },

                updateDefaultIfUnset() {
                    if (this.customUrl) {
                        this.previewUrl = this.customUrl;
                        return;
                    }
                    if (this.selectedCategory && this.defaultCovers[this.selectedCategory]) {
                        this.previewUrl = this.defaultCovers[this.selectedCategory];
                    } else if (this.defaultCovers['Tài liệu khác']) {
                        this.previewUrl = this.defaultCovers['Tài liệu khác'];
                    }
                },

                resetToDefaultCover() {
                    this.customUrl = '';
                    this.rawImageSrc = '';
                    this.croppedBase64 = '';
                    this.hasCustomImage = false;
                    this.isCustomCropped = false;

                    const fileInput = document.getElementById('cover_image_file');
                    if (fileInput) fileInput.value = '';

                    const urlInput = document.getElementById('cover_image_url');
                    if (urlInput) urlInput.value = '';

                    const croppedInput = document.getElementById('cover_image_cropped_data');
                    if (croppedInput) croppedInput.value = '';

                    this.updateDefaultIfUnset();
                },

                triggerFileSelect() {
                    const input = document.getElementById('cover_image_file');
                    if (input) input.click();
                },

                onFileInputChange(event) {
                    const file = event.target.files[0];
                    if (!file) return;

                    if (!file.type.startsWith('image/')) {
                        alert('Vui lòng chọn một tệp hình ảnh hợp lệ (PNG, JPG, JPEG, WEBP).');
                        return;
                    }

                    const reader = new FileReader();
                    reader.onload = (e) => {
                        this.rawImageSrc = e.target.result;
                        this.openCropModal();
                    };
                    reader.readAsDataURL(file);
                },

                onDrop(event) {
                    this.isDragging = false;
                    const dt = event.dataTransfer;
                    if (dt && dt.files && dt.files.length > 0) {
                        const file = dt.files[0];
                        if (!file.type.startsWith('image/')) {
                            alert('Vui lòng kéo thả tệp hình ảnh.');
                            return;
                        }
                        const input = document.getElementById('cover_image_file');
                        if (input) input.files = dt.files;

                        const reader = new FileReader();
                        reader.onload = (e) => {
                            this.rawImageSrc = e.target.result;
                            this.openCropModal();
                        };
                        reader.readAsDataURL(file);
                    }
                },

                onUrlInput() {
                    if (this.customUrl) {
                        this.previewUrl = this.customUrl;
                        this.rawImageSrc = this.customUrl;
                        this.hasCustomImage = true;
                    } else {
                        this.hasCustomImage = false;
                        this.updateDefaultIfUnset();
                    }
                },

                applyUrlAndCrop() {
                    if (!this.customUrl) return;
                    this.rawImageSrc = this.customUrl;
                    this.openCropModal();
                },

                openCropModal() {
                    if (!this.rawImageSrc) return;
                    this.showCropModal = true;

                    this.$nextTick(() => {
                        const img = document.getElementById('document-crop-target-image');
                        if (!img) return;

                        const initCropper = () => {
                            if (typeof Cropper === 'undefined') {
                                console.error('Cropper.js chưa sẵn sàng');
                                return;
                            }

                            if (this.cropperInstance) {
                                this.cropperInstance.destroy();
                                this.cropperInstance = null;
                            }

                            this.scaleXVal = 1;
                            this.scaleYVal = 1;

                            const ratio = (this.selectedRatioKey === 'free') ? NaN : this.currentRatioValue;

                            this.cropperInstance = new Cropper(img, {
                                aspectRatio: ratio,
                                viewMode: 1,
                                dragMode: 'move',
                                autoCropArea: 0.95,
                                restore: false,
                                guides: true,
                                center: true,
                                highlight: true,
                                cropBoxMovable: true,
                                cropBoxResizable: true,
                                toggleDragModeOnDblclick: false,
                                checkCrossOrigin: true,
                            });
                        };

                        img.onload = () => initCropper();
                        img.onerror = () => {
                            alert('Không thể tải hình ảnh này để cắt. Vui lòng tải ảnh từ máy tính hoặc sử dụng link khác.');
                            this.closeCropModal();
                        };

                        if (this.rawImageSrc.startsWith('http://') || this.rawImageSrc.startsWith('https://')) {
                            img.crossOrigin = 'anonymous';
                        } else {
                            img.removeAttribute('crossorigin');
                        }

                        if (img.src === this.rawImageSrc && img.complete && img.naturalWidth > 0) {
                            initCropper();
                        } else {
                            img.src = this.rawImageSrc;
                            if (img.complete && img.naturalWidth > 0) {
                                initCropper();
                            }
                        }
                    });
                },

                setRatio(ratio, label) {
                    if (ratio === 'free') {
                        this.selectedRatioKey = 'free';
                        this.currentRatioValue = NaN;
                    } else {
                        this.currentRatioValue = ratio;
                        if (Math.abs(ratio - (16/9)) < 0.01) this.selectedRatioKey = '16:9';
                        else if (Math.abs(ratio - (4/3)) < 0.01) this.selectedRatioKey = '4:3';
                        else if (Math.abs(ratio - 1) < 0.01) this.selectedRatioKey = '1:1';
                        else if (Math.abs(ratio - (3/4)) < 0.01) this.selectedRatioKey = '3:4';
                        else if (Math.abs(ratio - (2/3)) < 0.01) this.selectedRatioKey = '2:3';
                        else this.selectedRatioKey = 'custom';
                    }
                    this.currentRatioLabel = label;

                    if (this.cropperInstance) {
                        this.cropperInstance.setAspectRatio(this.currentRatioValue);
                    }
                },

                zoom(delta) {
                    if (this.cropperInstance) this.cropperInstance.zoom(delta);
                },

                rotate(degree) {
                    if (this.cropperInstance) this.cropperInstance.rotate(degree);
                },

                flipX() {
                    if (this.cropperInstance) {
                        this.scaleXVal = -this.scaleXVal;
                        this.cropperInstance.scaleX(this.scaleXVal);
                    }
                },

                flipY() {
                    if (this.cropperInstance) {
                        this.scaleYVal = -this.scaleYVal;
                        this.cropperInstance.scaleY(this.scaleYVal);
                    }
                },

                resetCrop() {
                    if (this.cropperInstance) {
                        this.cropperInstance.reset();
                        this.scaleXVal = 1;
                        this.scaleYVal = 1;
                    }
                },

                applyCroppedImage() {
                    if (!this.cropperInstance) return;

                    try {
                        const canvas = this.cropperInstance.getCroppedCanvas({
                            maxWidth: 1920,
                            maxHeight: 1920,
                            fillColor: '#141417',
                            imageSmoothingEnabled: true,
                            imageSmoothingQuality: 'high',
                        });

                        if (!canvas) {
                            alert('Không thể xuất ảnh đã cắt. Vui lòng thử lại!');
                            return;
                        }

                        const croppedDataUrl = canvas.toDataURL('image/jpeg', 0.92);
                        this.previewUrl = croppedDataUrl;
                        this.hasCustomImage = true;
                        this.isCustomCropped = true;
                        this.croppedBase64 = croppedDataUrl;

                        canvas.toBlob((blob) => {
                            if (blob) {
                                const file = new File([blob], 'cover-' + Date.now() + '.jpg', { type: 'image/jpeg' });
                                const fileInput = document.getElementById('cover_image_file');
                                if (fileInput) {
                                    const dt = new DataTransfer();
                                    dt.items.add(file);
                                    fileInput.files = dt.files;
                                }
                            }
                        }, 'image/jpeg', 0.92);

                        this.closeCropModal();
                    } catch (e) {
                        console.error('Lỗi khi cắt ảnh:', e);
                        alert('Không thể cắt ảnh từ link trực tiếp do hạn chế bảo mật CORS của máy chủ lưu ảnh. Vui lòng tải ảnh về máy và tải lên để cắt thoải mái.');
                        this.closeCropModal();
                    }
                },

                closeCropModal() {
                    if (this.cropperInstance) {
                        this.cropperInstance.destroy();
                        this.cropperInstance = null;
                    }
                    this.showCropModal = false;
                }
            };
        };
    }
</script>

<div x-data="documentCoverPickerComponent(@js($pickerConfig))"
     class="space-y-4">

    <!-- Header Section -->
    <div class="flex items-center justify-between pb-3 {{ $isDark ? 'border-b border-white/10' : 'border-b border-slate-100' }}">
        <h2 class="{{ $isDark ? 'text-base font-black text-white' : 'font-bold text-sm text-slate-900' }} uppercase tracking-wider flex items-center gap-2">
            <span class="w-2.5 h-2.5 rounded-full bg-pink-600 shadow-sm shadow-pink-600"></span>
            <span>2. Ảnh bìa tài liệu (Cover Image)</span>
        </h2>
        <span class="text-[11px] font-semibold {{ $isDark ? 'text-neutral-400' : 'text-slate-500' }}">
            Hỗ trợ Cắt ảnh đa dạng tỉ lệ (Tự do, 16:9, 4:3, 1:1, 3:4, 2:3)
        </span>
    </div>

    <!-- Hidden Form Inputs -->
    <input type="file"
           name="cover_image_file"
           id="cover_image_file"
           accept="image/png,image/jpeg,image/webp"
           class="hidden"
           @change="onFileInputChange($event)">

    <input type="hidden"
           name="cover_image_cropped_data"
           id="cover_image_cropped_data"
           x-model="croppedBase64">

    <!-- Main Grid: Preview & Controls -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        
        <!-- Left: Image Preview (7 cols) -->
        <div class="lg:col-span-7 space-y-3">
            <div class="flex items-center justify-between">
                <label class="block text-xs font-bold uppercase tracking-wider {{ $isDark ? 'text-neutral-300' : 'text-slate-700' }}">
                    Xem trước ảnh bìa:
                </label>
                <div class="flex items-center gap-2">
                    <template x-if="isCustomCropped">
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-400 border border-emerald-500/30">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                            Đã cắt tùy chỉnh
                        </span>
                    </template>
                    <template x-if="!isCustomCropped && !hasCustomImage">
                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold {{ $isDark ? 'bg-white/10 text-neutral-300' : 'bg-slate-100 text-slate-600' }}">
                            Ảnh minh họa mặc định
                        </span>
                    </template>
                </div>
            </div>

            <!-- Preview Frame -->
            <div class="relative aspect-video rounded-2xl overflow-hidden {{ $isDark ? 'bg-neutral-900 border border-white/10 shadow-2xl' : 'bg-slate-100 border border-slate-200 shadow-sm' }} flex items-center justify-center group">
                <img :src="previewUrl"
                     src="{{ $fallbackCover }}"
                     alt="Ảnh bìa tài liệu"
                     class="w-full h-full object-cover transition duration-300 group-hover:scale-[1.02]">

                <!-- Overlay Actions on Hover -->
                <div class="absolute inset-0 bg-black/50 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center gap-2.5 p-4 backdrop-blur-[2px]">
                    <label for="cover_image_file"
                           class="px-3.5 py-2 rounded-xl bg-pink-600 hover:bg-pink-500 text-white text-xs font-bold shadow-lg shadow-pink-600/30 transition flex items-center gap-1.5 cursor-pointer">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                        </svg>
                        <span>Tải ảnh khác</span>
                    </label>

                    <template x-if="rawImageSrc">
                        <button type="button"
                                @click="openCropModal()"
                                class="px-3.5 py-2 rounded-xl bg-white hover:bg-slate-100 text-slate-900 text-xs font-bold shadow-lg transition flex items-center gap-1.5 cursor-pointer">
                            <svg class="w-3.5 h-3.5 text-pink-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.121 14.121L19 19m-7-7l7-7m-7 7l-2.879 2.879M12 12L9.121 9.121m0 5.758a3 3 0 10-4.243 4.243 3 3 0 004.243-4.243zm0-5.758a3 3 0 10-4.243-4.243 3 3 0 004.243 4.243z"/>
                            </svg>
                            <span>Cắt lại ảnh</span>
                        </button>
                    </template>
                </div>

                <div class="absolute bottom-2.5 left-2.5 px-2.5 py-0.5 rounded-lg text-[10px] font-bold bg-black/70 text-white backdrop-blur-sm pointer-events-none">
                    Xem trước trang chi tiết
                </div>
            </div>

            <!-- Quick Action Bar under preview -->
            <div class="flex items-center justify-between gap-2 text-xs">
                <template x-if="rawImageSrc">
                    <button type="button"
                            @click="openCropModal()"
                            class="inline-flex items-center gap-1.5 font-bold text-pink-600 hover:text-pink-500 hover:underline cursor-pointer">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.121 14.121L19 19m-7-7l7-7m-7 7l-2.879 2.879M12 12L9.121 9.121m0 5.758a3 3 0 10-4.243 4.243 3 3 0 004.243-4.243zm0-5.758a3 3 0 10-4.243-4.243 3 3 0 004.243 4.243z"/>
                        </svg>
                        <span>Mở công cụ Cắt & Xoay ảnh</span>
                    </button>
                </template>
                <template x-if="!rawImageSrc">
                    <span class="text-[11px] {{ $isDark ? 'text-neutral-500' : 'text-slate-400' }}">
                        Chọn ảnh từ máy hoặc dán link để mở công cụ cắt ảnh.
                    </span>
                </template>

                <template x-if="hasCustomImage">
                    <button type="button"
                            @click="resetToDefaultCover()"
                            class="inline-flex items-center gap-1 font-semibold text-rose-400 hover:text-rose-300 hover:underline text-[11px] cursor-pointer">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                        </svg>
                        <span>Dùng ảnh mẫu theo chuyên mục</span>
                    </button>
                </template>
            </div>
        </div>

        <!-- Right: Upload / URL Options (5 cols) -->
        <div class="lg:col-span-5 space-y-4">
            <!-- Dropzone Button -->
            <div class="space-y-1.5">
                <label class="block text-xs font-bold uppercase tracking-wider {{ $isDark ? 'text-neutral-300' : 'text-slate-700' }}">
                    1. Tải ảnh từ máy tính
                </label>

                <label for="cover_image_file"
                       @dragover.prevent="isDragging = true"
                       @dragleave.prevent="isDragging = false"
                       @drop.prevent="onDrop($event)"
                       :class="{ '{{ $isDark ? 'border-pink-500 bg-pink-500/10' : 'border-pink-500 bg-pink-50' }}': isDragging }"
                       class="block border-2 border-dashed {{ $isDark ? 'border-white/15 bg-neutral-900/60 hover:bg-neutral-900 hover:border-pink-500/50' : 'border-slate-300 bg-slate-50/70 hover:bg-white hover:border-pink-500' }} rounded-2xl p-5 text-center cursor-pointer transition group">
                    
                    <div class="w-10 h-10 rounded-xl {{ $isDark ? 'bg-pink-500/15 text-pink-400 border border-pink-500/30' : 'bg-pink-100 text-pink-600 border border-pink-200' }} flex items-center justify-center mx-auto mb-2.5 group-hover:scale-110 transition-transform">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                    </div>

                    <p class="text-xs font-bold {{ $isDark ? 'text-white' : 'text-slate-800' }}">
                        Nhấn để chọn ảnh hoặc kéo thả vào đây
                    </p>
                    <p class="text-[11px] {{ $isDark ? 'text-neutral-400' : 'text-slate-500' }} mt-1">
                        PNG, JPG, JPEG, WEBP (Tối đa 5MB)
                    </p>
                </label>
            </div>

            <!-- Divider -->
            <div class="flex items-center gap-2 text-xs {{ $isDark ? 'text-neutral-500' : 'text-slate-400' }}">
                <div class="flex-grow h-px {{ $isDark ? 'bg-white/10' : 'bg-slate-200' }}"></div>
                <span class="text-[10px] font-extrabold uppercase tracking-widest">HOẶC DÙNG LINK</span>
                <div class="flex-grow h-px {{ $isDark ? 'bg-white/10' : 'bg-slate-200' }}"></div>
            </div>

            <!-- Direct URL Input -->
            <div class="space-y-1.5">
                <label for="cover_image_url" class="block text-xs font-bold uppercase tracking-wider {{ $isDark ? 'text-neutral-300' : 'text-slate-700' }}">
                    2. Dán liên kết ảnh trực tiếp (URL)
                </label>
                <div class="flex items-center gap-2">
                    <input type="url"
                           name="cover_image_url"
                           id="cover_image_url"
                           x-model="customUrl"
                           @input="onUrlInput()"
                           placeholder="https://images.unsplash.com/..."
                           class="flex-1 px-3.5 py-2.5 text-xs rounded-xl transition {{ $isDark ? 'bg-neutral-900 border border-white/10 text-white placeholder-neutral-500 focus:border-pink-500 focus:ring-1 focus:ring-pink-500' : 'bg-slate-50 border border-slate-200 text-slate-900 placeholder-slate-400 focus:border-pink-600 focus:ring-1 focus:ring-pink-600' }}">
                    
                    <button type="button"
                            @click="applyUrlAndCrop()"
                            :disabled="!customUrl"
                            :class="!customUrl ? 'opacity-40 cursor-not-allowed' : 'hover:scale-105 active:scale-95 cursor-pointer'"
                            class="px-3.5 py-2.5 rounded-xl bg-pink-600 hover:bg-pink-500 text-white text-xs font-bold shrink-0 transition flex items-center gap-1 shadow-md shadow-pink-600/20"
                            title="Tải ảnh từ link và mở công cụ cắt">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.121 14.121L19 19m-7-7l7-7m-7 7l-2.879 2.879M12 12L9.121 9.121m0 5.758a3 3 0 10-4.243 4.243 3 3 0 004.243-4.243zm0-5.758a3 3 0 10-4.243-4.243 3 3 0 004.243 4.243z"/>
                        </svg>
                        <span>Cắt ảnh</span>
                    </button>
                </div>
            </div>
        </div>

    </div>

    <!-- ============================================================== -->
    <!-- DIVERSE CROP MODAL POPUP (Cropper.js)                           -->
    <!-- ============================================================== -->
    <div x-show="showCropModal"
         x-transition.opacity
         class="fixed inset-0 z-[99999] bg-black/85 backdrop-blur-md flex items-center justify-center p-3 sm:p-6 overflow-y-auto"
         style="display: none;">

        <div @click.away="closeCropModal()"
             class="bg-neutral-950 text-white border border-neutral-800 rounded-3xl w-full max-w-4xl shadow-2xl overflow-hidden flex flex-col my-auto max-h-[94vh]">

            <!-- Modal Header -->
            <div class="px-6 py-3.5 border-b border-white/10 flex items-center justify-between shrink-0 bg-neutral-900/60">
                <div class="flex items-center gap-3">
                    <span class="w-3 h-3 rounded-full bg-pink-500 shadow-sm shadow-pink-500"></span>
                    <div>
                        <h3 class="text-sm sm:text-base font-black uppercase tracking-tight text-white flex items-center gap-2">
                            <span>Cắt & Căn Chỉnh Ảnh Bìa Tài Liệu</span>
                            <span class="text-[10px] font-extrabold px-2 py-0.5 rounded-full bg-pink-500/20 text-pink-400 border border-pink-500/30"
                                  x-text="currentRatioLabel">
                            </span>
                        </h3>
                        <p class="text-[11px] text-neutral-400">
                            Chọn tỉ lệ mong muốn bên dưới và kéo khung cắt để chọn góc ảnh đẹp nhất
                        </p>
                    </div>
                </div>

                <button type="button"
                        @click="closeCropModal()"
                        class="text-neutral-400 hover:text-white p-2 rounded-xl hover:bg-white/10 transition text-xl leading-none cursor-pointer">
                    &times;
                </button>
            </div>

            <!-- Aspect Ratio Selector Bar (Đa dạng tỉ lệ) -->
            <div class="px-6 py-2.5 bg-neutral-900 border-b border-white/5 flex items-center gap-2 flex-wrap shrink-0">
                <span class="text-[11px] font-bold uppercase tracking-wider text-neutral-400 mr-1">Tỉ lệ cắt:</span>

                <!-- Free / Tự do -->
                <button type="button"
                        @click="setRatio('free', 'Tự do (Free)')"
                        :class="selectedRatioKey === 'free' ? 'bg-pink-600 text-white shadow-md shadow-pink-600/30' : 'bg-white/5 text-neutral-300 hover:bg-white/10 hover:text-white'"
                        class="px-3 py-1 rounded-lg text-xs font-bold transition flex items-center gap-1 cursor-pointer">
                    <span>⤢ Tự do</span>
                </button>

                <!-- 16:9 -->
                <button type="button"
                        @click="setRatio(16/9, '16:9 (Slide/Ngang)')"
                        :class="selectedRatioKey === '16:9' ? 'bg-pink-600 text-white shadow-md shadow-pink-600/30' : 'bg-white/5 text-neutral-300 hover:bg-white/10 hover:text-white'"
                        class="px-3 py-1 rounded-lg text-xs font-bold transition flex items-center gap-1 cursor-pointer">
                    <span>16:9 (Slide)</span>
                </button>

                <!-- 4:3 -->
                <button type="button"
                        @click="setRatio(4/3, '4:3 (Tài liệu)')"
                        :class="selectedRatioKey === '4:3' ? 'bg-pink-600 text-white shadow-md shadow-pink-600/30' : 'bg-white/5 text-neutral-300 hover:bg-white/10 hover:text-white'"
                        class="px-3 py-1 rounded-lg text-xs font-bold transition flex items-center gap-1 cursor-pointer">
                    <span>4:3 (Tài liệu)</span>
                </button>

                <!-- 1:1 -->
                <button type="button"
                        @click="setRatio(1, '1:1 (Vuông)')"
                        :class="selectedRatioKey === '1:1' ? 'bg-pink-600 text-white shadow-md shadow-pink-600/30' : 'bg-white/5 text-neutral-300 hover:bg-white/10 hover:text-white'"
                        class="px-3 py-1 rounded-lg text-xs font-bold transition flex items-center gap-1 cursor-pointer">
                    <span>1:1 (Vuông)</span>
                </button>

                <!-- 3:4 -->
                <button type="button"
                        @click="setRatio(3/4, '3:4 (Bìa sách dọc)')"
                        :class="selectedRatioKey === '3:4' ? 'bg-pink-600 text-white shadow-md shadow-pink-600/30' : 'bg-white/5 text-neutral-300 hover:bg-white/10 hover:text-white'"
                        class="px-3 py-1 rounded-lg text-xs font-bold transition flex items-center gap-1 cursor-pointer">
                    <span>3:4 (Bìa A4)</span>
                </button>

                <!-- 2:3 -->
                <button type="button"
                        @click="setRatio(2/3, '2:3 (Bìa giáo trình)')"
                        :class="selectedRatioKey === '2:3' ? 'bg-pink-600 text-white shadow-md shadow-pink-600/30' : 'bg-white/5 text-neutral-300 hover:bg-white/10 hover:text-white'"
                        class="px-3 py-1 rounded-lg text-xs font-bold transition flex items-center gap-1 cursor-pointer">
                    <span>2:3 (Giáo trình)</span>
                </button>
            </div>

            <!-- Modal Crop Canvas Area -->
            <div class="relative bg-[#0d0d10] p-4 flex-1 flex items-center justify-center min-h-[320px] max-h-[55vh] overflow-hidden w-full select-none">
                <div class="w-full h-full flex items-center justify-center max-h-[52vh]">
                    <img id="document-crop-target-image"
                         src=""
                         alt="Cắt ảnh bìa tài liệu"
                         class="max-w-full max-h-[50vh] block">
                </div>
            </div>

            <!-- Toolbar Controls (Zoom, Rotate, Flip, Reset) -->
            <div class="px-6 py-2.5 bg-neutral-900 border-t border-white/5 flex flex-wrap items-center justify-between gap-2.5 shrink-0">
                <div class="flex items-center gap-1.5 flex-wrap">
                    <!-- Zoom -->
                    <button type="button"
                            @click="zoom(0.1)"
                            title="Phóng to ảnh"
                            class="px-2.5 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-xs font-bold text-white transition flex items-center gap-1 cursor-pointer">
                        <span>+ Phóng to</span>
                    </button>
                    <button type="button"
                            @click="zoom(-0.1)"
                            title="Thu nhỏ ảnh"
                            class="px-2.5 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-xs font-bold text-white transition flex items-center gap-1 cursor-pointer">
                        <span>- Thu nhỏ</span>
                    </button>

                    <!-- Rotate -->
                    <button type="button"
                            @click="rotate(-90)"
                            title="Xoay trái 90°"
                            class="px-2.5 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-xs font-bold text-white transition flex items-center gap-1 cursor-pointer">
                        <span>↺ Xoay trái</span>
                    </button>
                    <button type="button"
                            @click="rotate(90)"
                            title="Xoay phải 90°"
                            class="px-2.5 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-xs font-bold text-white transition flex items-center gap-1 cursor-pointer">
                        <span>↻ Xoay phải</span>
                    </button>

                    <!-- Flip -->
                    <button type="button"
                            @click="flipX()"
                            title="Lật ảnh nằm ngang"
                            class="px-2.5 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-xs font-bold text-white transition flex items-center gap-1 cursor-pointer">
                        <span>⇄ Lật ngang</span>
                    </button>
                    <button type="button"
                            @click="flipY()"
                            title="Lật ảnh thẳng đứng"
                            class="px-2.5 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-xs font-bold text-white transition flex items-center gap-1 cursor-pointer">
                        <span>⇅ Lật dọc</span>
                    </button>

                    <!-- Reset -->
                    <button type="button"
                            @click="resetCrop()"
                            title="Đặt lại ảnh về trạng thái ban đầu"
                            class="px-2.5 py-1.5 rounded-lg bg-white/5 hover:bg-white/15 text-xs font-bold text-neutral-300 transition cursor-pointer">
                        <span>⟲ Đặt lại</span>
                    </button>
                </div>

                <div class="text-[11px] text-neutral-400 italic hidden sm:block">
                    Kéo chuột hoặc lăn chuột để phóng to/thu nhỏ khung cắt
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="px-6 py-3.5 border-t border-white/10 bg-neutral-950 flex items-center justify-between shrink-0">
                <button type="button"
                        @click="closeCropModal()"
                        class="px-4 py-2 rounded-xl border border-white/15 text-neutral-300 hover:text-white hover:bg-white/10 text-xs font-bold uppercase tracking-wider transition cursor-pointer">
                    Hủy bỏ
                </button>

                <button type="button"
                        @click="applyCroppedImage()"
                        class="px-6 py-2.5 rounded-xl bg-gradient-to-r from-pink-600 to-rose-600 hover:from-pink-500 hover:to-rose-500 text-white text-xs font-extrabold uppercase tracking-wider shadow-lg shadow-pink-600/30 transition flex items-center gap-2 cursor-pointer border-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                    </svg>
                    <span>Áp dụng cắt ảnh</span>
                </button>
            </div>

        </div>
    </div>

</div>
