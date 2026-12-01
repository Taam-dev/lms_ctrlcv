@php
    $solvedCount = $solvedChallengesCount ?? $user->solvedChallengesCount();
    $requiredCount = $requiredChallengesCount ?? \App\Models\User::GLOW_FRAME_REQUIRED_CHALLENGES;
    $isUnlocked = $solvedCount >= $requiredCount;
    $currentFrame = old('avatar_frame', $user->avatar_frame ?? 'none');
    if (! $isUnlocked && $currentFrame === 'glow') {
        $currentFrame = 'none';
    }
    $presetColors = [
        ['hex' => '#ec4899', 'name' => 'Hồng Neon'],
        ['hex' => '#22d3ee', 'name' => 'Xanh Cyan'],
        ['hex' => '#a855f7', 'name' => 'Tím Violet'],
        ['hex' => '#10b981', 'name' => 'Xanh Emerald'],
        ['hex' => '#f59e0b', 'name' => 'Vàng Hổ Phách'],
        ['hex' => '#3b82f6', 'name' => 'Xanh Dương'],
        ['hex' => '#ef4444', 'name' => 'Đỏ Ruby'],
    ];
@endphp

<div id="avatar-frame" x-show="avatarTab === 'frame'" x-cloak class="space-y-4">
    @if(session('status') === 'avatar-frame-updated')
        <div class="p-3 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold">
            Đã cập nhật khung viền avatar thành công! Hiệu ứng mới đang hiển thị đồng bộ trên toàn nền tảng.
        </div>
    @endif

    @if($errors->has('avatar_frame') || $errors->has('avatar_frame_color'))
        <div class="p-3 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-bold">
            {{ $errors->first('avatar_frame') ?: $errors->first('avatar_frame_color') }}
        </div>
    @endif

    <!-- Challenge Required Alert when clicking locked glow frame -->
    <div x-show="lockedAlert"
         x-cloak
         class="p-3.5 rounded-2xl bg-amber-50 border border-amber-300 text-amber-900 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <div class="w-8 h-8 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"/>
                </svg>
            </div>
            <div class="text-xs">
                <div class="font-black text-amber-950">Bạn cần hoàn thành 5 Challenge thì mới được mở khóa viền phát sáng này!</div>
                <div class="text-amber-800 mt-0.5">Tiến độ hiện tại: <strong>{{ min($solvedCount, $requiredCount) }}/{{ $requiredCount }} Challenge</strong>.</div>
            </div>
        </div>
        <a href="{{ route('challenges.index') }}"
           class="px-3.5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-black transition shrink-0 text-center">
            Làm Challenge ngay &rarr;
        </a>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <!-- Frame 1: Default (No Border) -->
        <div @click="selectDefault()"
             role="button"
             tabindex="0"
             :class="selectedFrame === 'none' ? 'border-pink-600 bg-white ring-2 ring-pink-500/20 shadow-sm' : 'border-slate-200 bg-white hover:border-slate-300'"
             class="relative p-4 rounded-2xl border-2 cursor-pointer transition flex flex-col justify-between gap-3">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <h3 class="text-sm font-black text-slate-900">Mặc định (Không viền)</h3>
                        @if($currentFrame === 'none')
                            <span class="px-2 py-0.5 rounded-full bg-neutral-900 text-white text-[10px] font-bold">Đang dùng</span>
                        @endif
                    </div>
                    <p class="text-[11px] text-slate-500 mt-0.5">Ảnh đại diện gọn gàng nguyên bản không có viền phát sáng.</p>
                </div>
                <span x-show="selectedFrame === 'none'" class="px-2 py-0.5 rounded-full bg-pink-600 text-white text-[10px] font-black shrink-0">
                    Đã chọn
                </span>
            </div>

            <div class="py-4 rounded-xl bg-slate-100 flex items-center justify-center">
                <template x-if="previewUrl && !removeAvatar">
                    <img :src="previewUrl" alt="{{ $user->name }}" class="w-16 h-16 rounded-full object-cover">
                </template>
                <template x-if="!previewUrl || removeAvatar">
                    <div class="w-16 h-16 rounded-full bg-pink-600 text-white flex items-center justify-center font-black text-xl">
                        {{ strtoupper(mb_substr($user->name, 0, 1, 'UTF-8')) }}
                    </div>
                </template>
            </div>

            <div class="text-[11px] font-bold text-emerald-600">Có sẵn miễn phí cho mọi tài khoản</div>
        </div>

        <!-- Frame 2: Custom Color Glow Frame (Unlock at 5 Challenges) -->
        <div @click="selectGlow()"
             role="button"
             tabindex="0"
             :class="selectedFrame === 'glow' ? 'border-pink-500 ring-2 ring-pink-500/30 shadow-lg' : 'border-neutral-800 hover:border-pink-500/60'"
             class="relative p-4 rounded-2xl border-2 bg-neutral-900 cursor-pointer transition flex flex-col justify-between gap-3 overflow-hidden text-white">

            <div class="flex items-start justify-between gap-2">
                <div>
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <h3 class="text-sm font-black text-white">Viền Glow Phát Sáng</h3>
                        @if($currentFrame === 'glow' && $isUnlocked)
                            <span class="px-2 py-0.5 rounded-full bg-pink-600 text-white text-[10px] font-bold">Đang dùng</span>
                        @endif
                    </div>
                    <p class="text-[11px] text-neutral-400 mt-0.5">
                        Phát sáng tùy chỉnh màu ở khóa học, đánh giá, tài liệu &amp; hồ sơ.
                    </p>
                </div>

                @if($isUnlocked)
                    <span class="px-2 py-0.5 rounded-full bg-emerald-600 text-white text-[10px] font-black shrink-0">
                        Đã mở khóa
                    </span>
                @else
                    <span class="px-2 py-0.5 rounded-full bg-amber-500 text-neutral-950 text-[10px] font-black shrink-0">
                        {{ min($solvedCount, $requiredCount) }}/{{ $requiredCount }} Challenge
                    </span>
                @endif
            </div>

            <!-- Glow Preview Box -->
            <div class="relative py-5 rounded-xl bg-neutral-950 border border-neutral-800 flex flex-col items-center justify-center gap-2">
                <template x-if="previewUrl && !removeAvatar">
                    <img :src="previewUrl"
                         alt="{{ $user->name }}"
                         :style="`border: 2.5px solid ${selectedColor}; box-shadow: 0 0 0 2px ${selectedColor}44, 0 0 14px ${selectedColor}, 0 0 26px ${selectedColor}99;`"
                         class="w-16 h-16 rounded-full object-cover transition-all duration-200 {{ ! $isUnlocked ? 'opacity-40' : '' }}">
                </template>
                <template x-if="!previewUrl || removeAvatar">
                    <div :style="`border: 2.5px solid ${selectedColor}; box-shadow: 0 0 0 2px ${selectedColor}44, 0 0 14px ${selectedColor}, 0 0 26px ${selectedColor}99;`"
                         class="w-16 h-16 rounded-full bg-pink-600 text-white flex items-center justify-center font-black text-xl transition-all duration-200 {{ ! $isUnlocked ? 'opacity-40' : '' }}">
                        {{ strtoupper(mb_substr($user->name, 0, 1, 'UTF-8')) }}
                    </div>
                </template>

                @if(! $isUnlocked)
                    <!-- Center Achievement Sparkle/Key Emblem Overlay (Replaces Padlock) -->
                    <div class="absolute inset-0 bg-neutral-950/70 flex flex-col items-center justify-center gap-1.5 rounded-xl px-3 text-center"
                         data-avatar-lock="true"
                         title="Cần hoàn thành 5 Challenge để mở khóa">
                        <div class="w-10 h-10 rounded-full bg-neutral-900 border border-amber-400/60 text-amber-400 flex items-center justify-center shadow-lg">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/>
                            </svg>
                        </div>
                        <span class="text-[11px] font-extrabold text-amber-300">Hoàn thành 5 Challenge để mở khóa</span>
                    </div>
                @endif
            </div>

            <!-- Color Picker -->
            <div class="space-y-1.5" @click.stop>
                <div class="flex items-center justify-between text-[11px]">
                    <span class="font-bold text-neutral-300">Tùy chỉnh màu phát sáng:</span>
                    <span class="font-mono text-neutral-400" x-text="selectedColor"></span>
                </div>

                <div class="flex flex-wrap items-center gap-1.5">
                    @foreach($presetColors as $preset)
                        <button type="button"
                                @click="if (isUnlocked) { selectedColor = '{{ $preset['hex'] }}'; selectedFrame = 'glow'; } else { lockedAlert = true; }"
                                title="{{ $preset['name'] }}"
                                style="background-color: {{ $preset['hex'] }};"
                                :class="selectedColor.toLowerCase() === '{{ $preset['hex'] }}' ? 'ring-2 ring-white ring-offset-2 ring-offset-neutral-900 scale-110' : 'opacity-80 hover:opacity-100'"
                                class="w-5 h-5 rounded-full transition {{ ! $isUnlocked ? 'cursor-not-allowed opacity-50' : '' }}"></button>
                    @endforeach

                    <label class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-neutral-800 hover:bg-neutral-700 border border-neutral-700 text-[11px] font-bold text-white cursor-pointer ml-auto">
                        <span>Màu riêng</span>
                        <input type="color"
                               x-model="selectedColor"
                               @input="if (isUnlocked) { selectedFrame = 'glow'; } else { lockedAlert = true; }"
                               :disabled="!isUnlocked"
                               class="w-4 h-4 rounded cursor-pointer bg-transparent border-0 p-0">
                    </label>
                </div>
            </div>
        </div>
    </div>

    <div class="flex items-center justify-end gap-3 pt-1">
        <button type="submit"
                form="avatar-frame-form"
                class="px-5 py-2 bg-pink-600 hover:bg-pink-700 text-white text-xs font-black rounded-xl shadow-sm transition">
            Lưu cài đặt viền Avatar
        </button>
    </div>
</div>
