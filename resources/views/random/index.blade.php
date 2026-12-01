<x-app-layout>
    <x-slot name="title">Random Picker - Đua Vịt Gọi Tên Ngẫu Nhiên | Ctrl C+V</x-slot>

    @push('styles')
    <style>
        .random-page {
            background-color: #0b0b0f !important;
            color: #f4f4f5 !important;
            min-height: calc(100vh - 4.0625rem);
            background-image:
                radial-gradient(circle at 50% 0%, rgba(255, 42, 133, 0.12) 0%, transparent 60%),
                radial-gradient(circle at 85% 85%, rgba(6, 182, 212, 0.08) 0%, transparent 55%),
                linear-gradient(to right, rgba(255, 255, 255, 0.02) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(255, 255, 255, 0.02) 1px, transparent 1px);
            background-size: 100% 100%, 100% 100%, 36px 36px, 36px 36px;
        }

        .neon-border-pink {
            border-color: rgba(255, 42, 133, 0.45);
            box-shadow: 0 0 15px rgba(255, 42, 133, 0.2);
        }

        .neon-glow-pink {
            text-shadow: 0 0 12px rgba(255, 42, 133, 0.7);
        }

        .theater-mode {
            position: fixed !important;
            inset: 0 !important;
            z-index: 99999 !important;
            width: 100vw !important;
            height: 100vh !important;
            background: #06070a !important;
            padding: 0 !important;
            margin: 0 !important;
            border-radius: 0 !important;
            border: none !important;
        }

        /* Custom Scrollbar for Student List */
        .custom-scroll::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }
        .custom-scroll::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, 0.03);
            border-radius: 999px;
        }
        .custom-scroll::-webkit-scrollbar-thumb {
            background: rgba(255, 42, 133, 0.35);
            border-radius: 999px;
        }
        .custom-scroll::-webkit-scrollbar-thumb:hover {
            background: rgba(255, 42, 133, 0.65);
        }
    </style>
    @endpush

    <div class="random-page py-6 sm:py-8 px-3 sm:px-6 lg:px-8 selection:bg-pink-500 selection:text-white"
         x-data="randomPickerApp(@js([
            'sampleStudents' => $sampleStudents,
            'teacherCourses' => $teacherCourses,
            'clawImages' => [
                asset('images/claw/plush-1.jpg'),
                asset('images/claw/plush-2.jpg'),
                asset('images/claw/plush-3.jpg'),
            ],
            'fishImages' => [
                ['url' => asset('images/fishing/fish-1-catfish.png'), 'facing' => 1],
                ['url' => asset('images/fishing/fish-2-purple.png'), 'facing' => -1],
                ['url' => asset('images/fishing/fish-3-yellow.png'), 'facing' => -1],
                ['url' => asset('images/fishing/fish-4-pink.png'), 'facing' => -1],
                ['url' => asset('images/fishing/fish-5-green.png'), 'facing' => -1],
                ['url' => asset('images/fishing/fish-6-blue.png'), 'facing' => -1],
                ['url' => asset('images/fishing/fish-7-shark.png'), 'facing' => -1],
            ],
         ]))"
         x-init="initApp()"
         @keydown.window="handleWindowKeydown($event)"
         @keyup.window="handleWindowKeyup($event)">

        <div class="max-w-7xl mx-auto space-y-6">

            <!-- ============================================================ -->
            <!-- HEADER BAR                                                   -->
            <!-- ============================================================ -->
            <div class="flex items-center justify-between gap-4 pb-2 border-b border-white/10">
                <div class="flex items-center gap-3.5">
                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-pink-600 via-rose-500 to-amber-400 p-0.5 shadow-lg shadow-pink-600/30 flex items-center justify-center">
                        <div class="w-full h-full bg-[#101017] rounded-[14px] flex items-center justify-center overflow-hidden">
                            <img x-show="activeGameId === 'duck-race'"
                                 src="{{ asset('images/random/duck-icon.jpg') }}"
                                 alt="Đua Vịt"
                                 class="w-full h-full object-cover rounded-[14px]">
                            <img x-show="activeGameId === 'claw-machine'"
                                 src="{{ asset('images/claw/plush-1.jpg') }}"
                                 alt="Gắp Thú"
                                 class="w-full h-full object-cover rounded-[14px]"
                                 style="display: none;">
                            <img x-show="activeGameId === 'fishing'"
                                 src="{{ asset('images/fishing/fish-1-catfish.png') }}"
                                 alt="Câu Cá"
                                 class="w-full h-full object-contain p-1 rounded-[14px] bg-[#07182b]"
                                 style="display: none;">
                        </div>
                    </div>
                    <div>
                        <h1 class="text-2xl sm:text-3xl font-black tracking-tight text-white">
                            <span class="text-transparent bg-clip-text bg-gradient-to-r from-pink-500 via-rose-400 to-amber-400">
                                Random Gọi Tên May Mắn
                            </span>
                        </h1>
                    </div>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- 1. GAME SELECTOR HUB (Bộ chọn trò chơi - Strategy Pattern)   -->
            <!-- ============================================================ -->
            <div class="space-y-2">
                <div class="flex items-center justify-between text-xs font-bold text-neutral-400 uppercase tracking-wider">
                    <span>Chế độ chơi:</span>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <!-- Game 1: Đua Vịt -->
                    <button type="button"
                            @click="switchGame('duck-race')"
                            :class="activeGameId === 'duck-race'
                                ? 'border-pink-500 bg-gradient-to-br from-pink-950/40 via-[#181824] to-[#12121c] shadow-lg shadow-pink-600/20'
                                : 'border-white/10 bg-[#14141b]/70 hover:border-white/25 hover:bg-[#181824]'"
                            class="p-3 sm:px-4 rounded-2xl border-2 transition cursor-pointer flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-amber-400/20 border border-amber-400/40 overflow-hidden shrink-0">
                            <img src="{{ asset('images/random/duck-icon.jpg') }}"
                                 alt="Đua Vịt"
                                 class="w-full h-full object-cover">
                        </div>
                        <h3 class="text-xs sm:text-sm font-black text-white">Đua Vịt</h3>
                    </button>

                    <!-- Game 2: Gắp Thú -->
                    <button type="button"
                            @click="switchGame('claw-machine')"
                            :class="activeGameId === 'claw-machine'
                                ? 'border-pink-500 bg-gradient-to-br from-pink-950/40 via-[#181824] to-[#12121c] shadow-lg shadow-pink-600/20'
                                : 'border-white/10 bg-[#14141b]/70 hover:border-white/25 hover:bg-[#181824]'"
                            class="p-3 sm:px-4 rounded-2xl border-2 transition cursor-pointer flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-pink-500/15 border border-pink-500/30 overflow-hidden shrink-0">
                            <img src="{{ asset('images/claw/plush-1.jpg') }}"
                                 alt="Gắp Thú"
                                 class="w-full h-full object-cover">
                        </div>
                        <h3 class="text-xs sm:text-sm font-black text-white">Gắp Thú</h3>
                    </button>

                    <!-- Game 3: Câu Cá -->
                    <button type="button"
                            @click="switchGame('fishing')"
                            :class="activeGameId === 'fishing'
                                ? 'border-pink-500 bg-gradient-to-br from-pink-950/40 via-[#181824] to-[#12121c] shadow-lg shadow-pink-600/20'
                                : 'border-white/10 bg-[#14141b]/70 hover:border-white/25 hover:bg-[#181824]'"
                            class="p-3 sm:px-4 rounded-2xl border-2 transition cursor-pointer flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl border border-cyan-400/40 overflow-hidden shrink-0 flex items-center justify-center p-1 bg-[#07182b]">
                            <img src="{{ asset('images/fishing/fish-1-catfish.png') }}"
                                 alt="Câu Cá"
                                 class="w-full h-full object-contain">
                        </div>
                        <h3 class="text-xs sm:text-sm font-black text-white">Câu Cá</h3>
                    </button>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- 2. MAIN ARENA & SIDEBAR CONTROLS                             -->
            <!-- ============================================================ -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

                <!-- Left Column: THE GAME STAGE (Canvas 60FPS) (8 cols) -->
                <div class="lg:col-span-8 space-y-4">

                    <!-- Canvas Wrapper Card (Can enter Theater Mode) -->
                    <div id="game-stage-container"
                         :class="{ 'theater-mode flex flex-col justify-between': isTheater }"
                         class="relative rounded-3xl overflow-hidden border border-white/10 bg-[#0d0e14] shadow-2xl shadow-black/80 transition-all duration-300">

                        <!-- Stage HUD Top Bar -->
                        <div class="px-4 sm:px-5 py-3 bg-[#12131c]/90 border-b border-white/10 flex flex-wrap items-center justify-between gap-3 backdrop-blur-md z-20">
                            <!-- Left: Title & Student Count -->
                            <div class="flex items-center gap-2.5">
                                <span class="text-xs font-black uppercase tracking-wider text-white"
                                      x-text="activeGameId === 'claw-machine' ? 'Máy Gắp Thú Bông' : (activeGameId === 'fishing' ? 'Câu Cá Đại Dương' : 'Trường Đua Sông Vịt')">
                                    Trường Đua Sông Vịt
                                </span>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-pink-600/30 text-pink-300 border border-pink-500/40"
                                      x-text="activeStudents.length + (activeGameId === 'claw-machine' ? ' Thú Bông' : (activeGameId === 'fishing' ? ' Con Cá' : ' Chú Vịt'))">
                                </span>
                            </div>

                            <!-- Center: Fullscreen & Sound Controls -->
                            <div class="flex items-center gap-2">
                                <!-- Sound Button with Monochrome SVG -->
                                <button type="button"
                                        @click="toggleSound()"
                                        class="px-3 py-1.5 rounded-xl text-xs font-bold transition flex items-center gap-1.5 border cursor-pointer"
                                        :class="soundEnabled ? 'bg-white/10 text-white border-white/20 hover:bg-white/15' : 'bg-white/5 text-neutral-400 border-white/10 hover:bg-white/10'"
                                        title="Bật/Tắt âm thanh">
                                    <template x-if="soundEnabled">
                                        <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.536 8.464a5 5 0 010 7.072m2.828-9.9a9 9 0 010 12.728M5.586 15H4a1 1 0 01-1-1v-4a1 1 0 011-1h1.586l4.707-4.707C10.923 3.663 12 4.109 12 5v14c0 .891-1.077 1.337-1.707.707L5.586 15z" />
                                        </svg>
                                    </template>
                                    <template x-if="!soundEnabled">
                                        <svg class="w-4 h-4 text-neutral-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.586 15H4a1 1 0 01-1-1v-4a1 1 0 011-1h1.586l4.707-4.707C10.923 3.663 12 4.109 12 5v14c0 .891-1.077 1.337-1.707.707L5.586 15z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2" />
                                        </svg>
                                    </template>
                                    <span class="hidden sm:inline" x-text="soundEnabled ? 'Âm thanh: Bật' : 'Âm thanh: Tắt'"></span>
                                </button>

                                <!-- Fullscreen / Theater Mode Button with Monochrome SVG -->
                                <button type="button"
                                        @click="toggleTheater()"
                                        class="px-3 py-1.5 rounded-xl text-xs font-bold transition flex items-center gap-1.5 bg-white/10 hover:bg-white/15 text-white border border-white/20 cursor-pointer"
                                        :title="isTheater ? 'Thoát toàn màn hình (Esc)' : 'Phóng to sân khấu ra toàn màn hình máy chiếu'">
                                    <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"/>
                                    </svg>
                                    <span x-text="isTheater ? 'Thu nhỏ' : 'Toàn màn hình'"></span>
                                </button>
                            </div>

                            <!-- Right: Live Countdown Clock (Duck Race & Fishing) -->
                            <div class="flex items-center gap-2">
                                <template x-if="activeGameId === 'fishing' && fishingDepth > 0">
                                    <div class="px-3 py-1.5 rounded-xl bg-cyan-950/70 border border-cyan-500/30 flex items-center gap-1.5">
                                        <span class="text-[11px] font-bold text-cyan-300">Độ sâu:</span>
                                        <span class="font-mono text-xs sm:text-sm font-black text-cyan-200" x-text="Math.round(fishingDepth) + 'm'">0m</span>
                                    </div>
                                </template>
                                <template x-if="activeGameId === 'duck-race' || (activeGameId === 'fishing' && !['casting', 'sinking', 'biting', 'done'].includes(fishingPhase))">
                                    <div class="px-3.5 py-1.5 rounded-xl bg-black/60 border border-white/10 flex items-center gap-2">
                                        <svg class="w-4 h-4 text-amber-400 animate-spin" style="animation-duration: 4s;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                        </svg>
                                        <span class="font-mono text-sm sm:text-base font-black text-amber-300"
                                              x-text="formatTimeLeft(raceTimeLeft)">
                                            00:15
                                        </span>
                                    </div>
                                </template>


                            </div>
                        </div>

                        <!-- CANVAS ARENA -->
                        <div class="relative w-full aspect-[16/9] min-h-[380px] sm:min-h-[460px] bg-[#071322] overflow-hidden flex items-center justify-center select-none"
                             :class="{ 'flex-1 !aspect-auto !min-h-0': isTheater }">
                            
                            <!-- The Main Canvas -->
                            <canvas id="duckRaceCanvas" class="w-full h-full block"
                                    :class="activeGameId === 'claw-machine' && clawPhase === 'aiming' ? 'cursor-pointer' : 'cursor-crosshair'"></canvas>

                            <!-- Big Countdown Overlay (3 - 2 - 1 - GO!) -->
                            <div x-show="countdownText"
                                 x-transition.scale
                                 class="absolute inset-0 flex items-center justify-center pointer-events-none z-30"
                                 style="display: none;">
                                <div class="text-center">
                                    <div class="text-6xl sm:text-8xl font-black text-transparent bg-clip-text bg-gradient-to-b from-amber-200 via-pink-400 to-rose-600 drop-shadow-[0_10px_20px_rgba(255,42,133,0.8)] animate-bounce font-mono"
                                         x-text="countdownText">
                                    </div>
                                    <div class="text-xs sm:text-sm font-extrabold uppercase tracking-widest text-white/80 mt-2">
                                        Chuẩn bị xuất phát!
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Stage Bottom Action Bar -->
                        <div class="px-5 py-3.5 bg-[#12131c] border-t border-white/10 flex flex-wrap items-center justify-between gap-3 z-20">
                            <!-- Duck Race Bottom Controls -->
                            <template x-if="activeGameId === 'duck-race'">
                                <div class="w-full flex flex-wrap items-center justify-between gap-3">
                                    <div class="flex items-center gap-2.5 flex-wrap">
                                        <!-- Start Race Button -->
                                        <button type="button"
                                                @click="startRace()"
                                                :disabled="isRacing || activeStudents.length === 0"
                                                :class="isRacing || activeStudents.length === 0 ? 'opacity-40 cursor-not-allowed bg-neutral-800 text-neutral-500' : 'bg-gradient-to-r from-pink-600 to-rose-600 hover:from-pink-500 hover:to-rose-500 text-white shadow-lg shadow-pink-600/30 hover:scale-105 active:scale-95 cursor-pointer'"
                                                class="px-5 py-2.5 rounded-xl text-xs sm:text-sm font-black uppercase tracking-wider transition flex items-center gap-2 border-0">
                                            <svg class="w-4 h-4 fill-current" viewBox="0 0 20 20">
                                                <path d="M4 4l12 6-12 6V4z"/>
                                            </svg>
                                            <span>Bắt đầu đua ngay (Space)</span>
                                        </button>

                                        <!-- Pause / Resume Button -->
                                        <button type="button"
                                                @click="togglePause()"
                                                :disabled="!isRacing"
                                                :class="!isRacing ? 'opacity-30 cursor-not-allowed' : 'hover:bg-white/15 cursor-pointer'"
                                                class="px-3.5 py-2.5 rounded-xl text-xs font-bold bg-white/10 text-white border border-white/10 transition flex items-center gap-1.5">
                                            <span x-text="isPaused ? '▶ Tiếp tục' : '⏸ Tạm dừng'"></span>
                                        </button>

                                        <!-- Restart Button -->
                                        <button type="button"
                                                @click="restartRace()"
                                                class="px-3.5 py-2.5 rounded-xl text-xs font-bold bg-white/5 hover:bg-white/10 text-neutral-300 hover:text-white border border-white/10 transition flex items-center gap-1.5 cursor-pointer"
                                                title="Đưa các chú vịt về vạch xuất phát">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                            </svg>
                                            <span>Đua lại</span>
                                        </button>
                                    </div>

                                    <div class="flex items-center gap-3 text-xs text-neutral-400">
                                        <div class="hidden sm:flex items-center gap-1.5">
                                            <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                                            <span>Thời gian: <strong class="text-white" x-text="raceDuration + ' giây'"></strong></span>
                                        </div>
                                        <div class="flex items-center gap-1.5">
                                            <span class="w-2 h-2 rounded-full bg-pink-500"></span>
                                            <span>Tham gia: <strong class="text-pink-400" x-text="activeStudents.length"></strong></span>
                                        </div>
                                    </div>
                                </div>
                            </template>

                            <!-- Claw Machine Bottom Controls -->
                            <template x-if="activeGameId === 'claw-machine'">
                                <div class="w-full flex flex-wrap items-center justify-between gap-3">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <!-- Phase: Idle -> Start Button -->
                                        <template x-if="clawPhase === 'idle'">
                                            <button type="button"
                                                    @click="startRace()"
                                                    :disabled="activeStudents.length === 0"
                                                    :class="activeStudents.length === 0 ? 'opacity-40 cursor-not-allowed bg-neutral-800 text-neutral-500' : 'bg-gradient-to-r from-pink-600 to-rose-600 hover:from-pink-500 hover:to-rose-500 text-white shadow-lg shadow-pink-600/30 hover:scale-105 active:scale-95 cursor-pointer'"
                                                    class="px-5 py-2.5 rounded-xl text-xs sm:text-sm font-black uppercase tracking-wider transition flex items-center gap-2 border-0">
                                                <svg class="w-4 h-4 fill-current" viewBox="0 0 20 20">
                                                    <path d="M4 4l12 6-12 6V4z"/>
                                                </svg>
                                                <span>Bắt đầu Gắp Thú (Space)</span>
                                            </button>
                                        </template>

                                        <!-- Phase: Aiming -> Arcade Left / Grab / Right / Reshuffle -->
                                        <template x-if="clawPhase === 'aiming'">
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <button type="button"
                                                        @mousedown.prevent="startClawMove(-1)"
                                                        @mouseup.prevent="stopClawMove()"
                                                        @mouseleave="stopClawMove()"
                                                        @touchstart.prevent="startClawMove(-1)"
                                                        @touchend.prevent="stopClawMove()"
                                                        class="px-3.5 py-2.5 rounded-xl text-xs font-black bg-white/10 hover:bg-white/20 active:bg-pink-600/30 text-white border border-white/15 transition flex items-center gap-1.5 cursor-pointer select-none">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"/>
                                                    </svg>
                                                    <span>Trái (←)</span>
                                                </button>

                                                <button type="button"
                                                        @click="triggerClawDrop()"
                                                        class="px-5 py-2.5 rounded-xl text-xs sm:text-sm font-black uppercase tracking-wider bg-gradient-to-r from-pink-600 to-rose-600 hover:from-pink-500 hover:to-rose-500 text-white shadow-lg shadow-pink-600/30 hover:scale-105 active:scale-95 transition flex items-center gap-2 cursor-pointer border-0">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 14l-7 7m0 0l-7-7m7 7V3"/>
                                                    </svg>
                                                    <span>Thả Cần Gắp! (Space)</span>
                                                </button>

                                                <button type="button"
                                                        @mousedown.prevent="startClawMove(1)"
                                                        @mouseup.prevent="stopClawMove()"
                                                        @mouseleave="stopClawMove()"
                                                        @touchstart.prevent="startClawMove(1)"
                                                        @touchend.prevent="stopClawMove()"
                                                        class="px-3.5 py-2.5 rounded-xl text-xs font-black bg-white/10 hover:bg-white/20 active:bg-pink-600/30 text-white border border-white/15 transition flex items-center gap-1.5 cursor-pointer select-none">
                                                    <span>Phải (→)</span>
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/>
                                                    </svg>
                                                </button>

                                                <button type="button"
                                                        @click="reshuffleClawBox()"
                                                        class="px-3 py-2.5 rounded-xl text-xs font-bold bg-white/5 hover:bg-white/15 text-neutral-200 border border-white/10 transition flex items-center gap-1.5 cursor-pointer"
                                                        title="Xáo trộn lại vị trí trong hộp">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                                                    </svg>
                                                    <span>Trộn lại</span>
                                                </button>
                                            </div>
                                        </template>

                                        <!-- Reset Button (shown anytime after idle) -->
                                        <template x-if="clawPhase !== 'idle'">
                                            <button type="button"
                                                    @click="restartRace()"
                                                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold bg-white/5 hover:bg-white/10 text-neutral-300 hover:text-white border border-white/10 transition flex items-center gap-1.5 cursor-pointer">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                                </svg>
                                                <span>Chơi lại</span>
                                            </button>
                                        </template>
                                    </div>

                                    <div class="flex items-center gap-3 text-xs text-neutral-400">
                                        <span class="hidden md:inline text-[11px] text-neutral-400"
                                              x-show="clawPhase === 'aiming'">
                                            Click vào hộp để di chuyển cần • Space để thả
                                        </span>
                                        <div class="flex items-center gap-1.5">
                                            <span class="w-2 h-2 rounded-full bg-pink-500"></span>
                                            <span>Tham gia: <strong class="text-pink-400" x-text="activeStudents.length"></strong></span>
                                        </div>
                                    </div>
                                </div>
                            </template>

                            <!-- Fishing Game Bottom Controls -->
                            <template x-if="activeGameId === 'fishing'">
                                <div class="w-full flex flex-wrap items-center justify-between gap-3">
                                    <div class="flex items-center gap-2.5 flex-wrap">
                                        <!-- Hold-to-Charge & Release-to-Cast Button -->
                                        <template x-if="fishingPhase === 'idle' || fishingPhase === 'charging'">
                                            <button type="button"
                                                    @mousedown.prevent="startFishingCharge()"
                                                    @mouseup.prevent="releaseFishingCast()"
                                                    @mouseleave="fishingPhase === 'charging' && releaseFishingCast()"
                                                    @touchstart.prevent="startFishingCharge()"
                                                    @touchend.prevent="releaseFishingCast()"
                                                    :disabled="activeStudents.length === 0"
                                                    :class="activeStudents.length === 0
                                                        ? 'opacity-40 cursor-not-allowed bg-neutral-800 text-neutral-500'
                                                        : (fishingPhase === 'charging'
                                                            ? 'bg-sky-950 border border-sky-400 text-white shadow-lg shadow-sky-500/40 scale-105 cursor-pointer'
                                                            : 'bg-sky-500 hover:bg-sky-400 text-white shadow-lg shadow-sky-500/30 hover:scale-105 active:scale-95 cursor-pointer')"
                                                    class="relative overflow-hidden px-5 py-2.5 rounded-xl text-xs sm:text-sm font-black uppercase tracking-wider transition flex items-center gap-2 select-none">
                                                <span x-show="fishingPhase === 'charging'"
                                                      class="absolute inset-y-0 left-0 bg-sky-400/90 transition-none"
                                                      :style="'width: ' + Math.round(fishingPower * 100) + '%'"></span>
                                                <span class="relative z-10 flex items-center gap-2">
                                                    <span>🎣</span>
                                                    <span x-text="fishingPhase === 'charging' ? ('Đang kéo lực: ' + Math.round(fishingPower * 100) + '% — Thả để ném!') : 'Giữ để kéo lực ném (Hold / Space)'"></span>
                                                </span>
                                            </button>
                                        </template>

                                        <template x-if="fishingPhase !== 'idle' && fishingPhase !== 'charging'">
                                            <div class="px-4 py-2.5 rounded-xl bg-cyan-950/60 border border-cyan-500/30 text-xs font-black text-cyan-200 flex items-center gap-2">
                                                <span class="w-2 h-2 rounded-full bg-cyan-400 animate-ping"></span>
                                                <span x-text="fishingPhase === 'casting' ? 'Đang tung dây câu...' : (fishingPhase === 'sinking' ? 'Mồi đang chìm sâu (' + Math.round(fishingDepth) + 'm)...' : '🎣 Cá đã cắn câu!')"></span>
                                            </div>
                                        </template>

                                        <!-- Reset Button -->
                                        <button type="button"
                                                @click="restartRace()"
                                                x-show="fishingPhase !== 'idle' && fishingPhase !== 'charging'"
                                                class="px-3.5 py-2.5 rounded-xl text-xs font-bold bg-white/5 hover:bg-white/10 text-neutral-300 hover:text-white border border-white/10 transition flex items-center gap-1.5 cursor-pointer">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                            </svg>
                                            <span>Câu lại</span>
                                        </button>
                                    </div>

                                    <div class="flex items-center gap-3 text-xs text-neutral-400">
                                        <div class="hidden sm:flex items-center gap-1.5"
                                             x-show="fishingPhase === 'idle' || fishingPhase === 'charging'">
                                            <span class="w-2 h-2 rounded-full bg-sky-400"></span>
                                            <span>Thời gian chìm: <strong class="text-white" x-text="raceDuration + ' giây'"></strong></span>
                                        </div>
                                        <div class="flex items-center gap-1.5">
                                            <span class="w-2 h-2 rounded-full bg-pink-500"></span>
                                            <span>Tham gia: <strong class="text-pink-400" x-text="activeStudents.length"></strong></span>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>

                    </div>

                    <!-- History Log Card under Game Stage -->
                    <div class="rounded-3xl border border-white/10 bg-[#12131c] p-5 shadow-xl space-y-3">
                        <div class="flex items-center justify-between border-b border-white/10 pb-3">
                            <div class="flex items-center gap-2">
                                <span class="text-lg">📜</span>
                                <h3 class="text-sm font-black uppercase tracking-wider text-white">
                                    Nhật ký gọi tên phiên học này
                                </h3>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-white/10 text-neutral-300"
                                      x-text="historyLog.length + ' lượt đã gọi'">
                                </span>
                            </div>

                            <div class="flex items-center gap-2">
                                <button type="button"
                                        @click="copyHistory()"
                                        :disabled="historyLog.length === 0"
                                        :class="historyLog.length === 0 ? 'opacity-40 cursor-not-allowed' : 'hover:bg-white/15 cursor-pointer'"
                                        class="px-2.5 py-1 rounded-lg text-xs font-bold bg-white/10 text-neutral-300 hover:text-white transition flex items-center gap-1">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3"/>
                                    </svg>
                                    <span x-text="copySuccess ? 'Đã sao chép!' : 'Copy danh sách'"></span>
                                </button>

                                <button type="button"
                                        @click="clearHistory()"
                                        :disabled="historyLog.length === 0"
                                        :class="historyLog.length === 0 ? 'opacity-40 cursor-not-allowed' : 'hover:bg-rose-500/20 text-rose-400 cursor-pointer'"
                                        class="px-2.5 py-1 rounded-lg text-xs font-bold bg-white/5 transition">
                                    Xóa lịch sử
                                </button>
                            </div>
                        </div>

                        <!-- History List / Chips -->
                        <div class="custom-scroll max-h-[140px] overflow-y-auto pr-1">
                            <template x-if="historyLog.length > 0">
                                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2">
                                    <template x-for="(entry, idx) in historyLog" :key="idx">
                                        <div class="px-3 py-2 rounded-xl bg-black/40 border border-white/5 flex items-center justify-between gap-2">
                                            <div class="flex items-center gap-2 truncate">
                                                <span class="w-5 h-5 rounded-md bg-amber-400/20 text-amber-400 text-[10px] font-black flex items-center justify-center shrink-0"
                                                      x-text="'#' + (historyLog.length - idx)">
                                                </span>
                                                <span class="text-xs font-bold text-white truncate" x-text="entry.name"></span>
                                            </div>
                                            <span class="text-[10px] text-neutral-500 font-mono shrink-0" x-text="entry.time"></span>
                                        </div>
                                    </template>
                                </div>
                            </template>
                            <template x-if="historyLog.length === 0">
                                <p class="text-xs text-neutral-500 italic py-2 text-center">
                                    Chưa có học sinh nào được gọi. Nhấn Bắt đầu để tìm người chiến thắng!
                                </p>
                            </template>
                        </div>
                    </div>

                </div>

                <!-- Right Column: LIST MANAGEMENT & CONFIGURATION (4 cols) -->
                <div class="lg:col-span-4 space-y-5">

                    <!-- Card: Cấu hình trận đấu -->
                    <div class="rounded-3xl border border-white/10 bg-[#12131c] p-5 shadow-xl space-y-4">
                        <div class="flex items-center justify-between border-b border-white/10 pb-3">
                            <h3 class="text-xs font-black uppercase tracking-wider text-white flex items-center gap-2">
                                <span class="w-2 h-2 rounded-full bg-pink-500"></span>
                                <span x-text="activeGameId === 'duck-race' ? 'Cấu hình thời gian & Luật' : (activeGameId === 'fishing' ? 'Cấu hình Câu Cá & Luật' : 'Luật chơi Gắp Thú')">Cấu hình thời gian & Luật</span>
                            </h3>
                            <span x-show="activeGameId === 'duck-race' || activeGameId === 'fishing'" class="text-[11px] font-bold text-amber-400" x-text="raceDuration + ' giây'"></span>
                        </div>

                        <!-- Duration Selector (Slider + Quick Buttons - Duck Race & Fishing) -->
                        <div class="space-y-2" x-show="activeGameId === 'duck-race' || activeGameId === 'fishing'">
                            <label class="block text-xs font-bold text-neutral-300"
                                   x-text="activeGameId === 'fishing' ? 'Thời gian mồi chìm (giây):' : 'Thời gian cuộc đua (giây):'">
                                Thời gian cuộc đua (giây):
                            </label>
                            
                            <!-- Quick Buttons -->
                            <div class="grid grid-cols-5 gap-1.5">
                                <template x-for="sec in [5, 10, 15, 30, 60]" :key="sec">
                                    <button type="button"
                                            @click="raceDuration = sec"
                                            :class="raceDuration === sec ? 'bg-pink-600 text-white shadow-md shadow-pink-600/30' : 'bg-white/5 text-neutral-300 hover:bg-white/10'"
                                            class="py-1.5 rounded-lg text-xs font-bold transition text-center cursor-pointer"
                                            x-text="sec + 's'">
                                    </button>
                                </template>
                            </div>

                            <!-- Slider -->
                            <div class="flex items-center gap-3 pt-1">
                                <input type="range"
                                       min="3"
                                       max="120"
                                       step="1"
                                       x-model.number="raceDuration"
                                       class="w-full accent-pink-500 cursor-pointer">
                                <span class="text-xs font-mono font-bold text-white w-9 text-right" x-text="raceDuration + 's'"></span>
                            </div>
                        </div>

                        <!-- Auto Exclude Option -->
                        <div class="space-y-2.5" :class="(activeGameId === 'duck-race' || activeGameId === 'fishing') ? 'pt-2 border-t border-white/5' : ''">
                            <label class="flex items-start gap-2.5 cursor-pointer group">
                                <input type="checkbox"
                                       x-model="autoExcludeWinner"
                                       class="mt-0.5 rounded border-neutral-700 bg-neutral-900 text-pink-600 focus:ring-pink-500 focus:ring-offset-0 cursor-pointer">
                                <div class="text-xs">
                                    <span class="font-bold text-white group-hover:text-pink-300 transition">Tự động loại học sinh đã trúng</span>
                                    <p class="text-[11px] text-neutral-400 mt-0.5 leading-snug">
                                        Không gọi lại học sinh đã thắng ở các lượt tiếp theo.
                                    </p>
                                </div>
                            </label>

                            <!-- Excluded Counter & Restore Button -->
                            <div class="flex items-center justify-between text-xs pt-1" x-show="excludedStudentsCount > 0">
                                <span class="text-neutral-400">
                                    Đã loại: <strong class="text-rose-400" x-text="excludedStudentsCount + ' bạn'"></strong>
                                </span>
                                <button type="button"
                                        @click="restoreAllExcluded()"
                                        class="text-xs font-bold text-pink-400 hover:text-pink-300 underline cursor-pointer">
                                    Khôi phục tất cả
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Card: Quản lý danh sách học sinh -->
                    <div class="rounded-3xl border border-white/10 bg-[#12131c] p-5 shadow-xl space-y-4">
                        <div class="flex items-center justify-between border-b border-white/10 pb-3">
                            <div>
                                <h3 class="text-xs font-black uppercase tracking-wider text-white flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full bg-cyan-400"></span>
                                    <span>Danh sách học sinh</span>
                                </h3>
                            </div>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-black bg-cyan-500/15 text-cyan-400 border border-cyan-500/30"
                                  x-text="'Tham gia: ' + activeStudents.length + '/' + totalStudentsCount">
                            </span>
                        </div>

                        <!-- Database Course Selector (If teacher has courses) -->
                        <template x-if="teacherCourses && teacherCourses.length > 0">
                            <div class="p-3 rounded-2xl bg-white/5 border border-white/10 space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <label class="block text-[11px] font-bold text-neutral-300 uppercase tracking-wider">
                                        🏫 Tải từ lớp học của bạn:
                                    </label>
                                    <span class="text-[10px] text-neutral-400 font-semibold"
                                          x-text="filteredTeacherCourses().length + ' / ' + teacherCourses.length"></span>
                                </div>
                                <input type="text"
                                       x-model="courseSearchQuery"
                                       placeholder="Tìm tên khóa học..."
                                       class="w-full px-3 py-1.5 rounded-xl bg-neutral-900 border border-white/15 text-xs text-white placeholder-neutral-500 focus:border-pink-500 focus:outline-none">
                                <select @change="loadFromCourse($event.target.value)"
                                        class="w-full px-3 py-1.5 rounded-xl bg-neutral-900 border border-white/15 text-xs font-semibold text-white focus:border-pink-500 cursor-pointer">
                                    <option value="">-- Chọn khóa học để lấy danh sách --</option>
                                    <template x-for="course in filteredTeacherCourses()" :key="course.id">
                                        <option :value="course.id" x-text="course.title + ' (' + course.students.length + ' bạn)'"></option>
                                    </template>
                                </select>
                            </div>
                        </template>

                        <!-- Textarea Input (One name per line) -->
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between">
                                <label class="text-[11px] font-bold text-neutral-400 uppercase tracking-wider">
                                    Nhập tên (Mỗi dòng 1 bạn):
                                </label>
                                <button type="button"
                                        @click="loadSampleData()"
                                        class="text-[11px] font-bold text-pink-400 hover:text-pink-300 underline cursor-pointer">
                                    + Dữ liệu mẫu (20 bạn)
                                </button>
                            </div>

                            <textarea x-model="rawStudentsText"
                                      @focus="isEditingList = true"
                                      @blur="isEditingList = false; parseStudentsList()"
                                      rows="6"
                                      placeholder="Nguyễn Văn A&#10;Trần Thị B&#10;Lê Hoàng C..."
                                      class="custom-scroll w-full p-3 rounded-2xl bg-[#090a0f] border border-white/10 text-xs sm:text-sm font-medium text-white placeholder-neutral-600 focus:border-pink-500 focus:ring-1 focus:ring-pink-500 transition leading-relaxed"></textarea>
                        </div>

                        <!-- Action Bar for list -->
                        <div class="flex items-center justify-between gap-2 pt-1 flex-wrap">
                            <div class="flex items-center gap-1.5">
                                <!-- Shuffle -->
                                <button type="button"
                                        @click="shuffleStudents()"
                                        title="Xáo trộn ngẫu nhiên thứ tự danh sách"
                                        class="px-2.5 py-1.5 rounded-xl text-xs font-bold bg-white/5 hover:bg-white/10 text-neutral-300 hover:text-white border border-white/10 transition flex items-center gap-1.5 cursor-pointer">
                                    <svg class="w-3.5 h-3.5 text-neutral-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4" />
                                    </svg>
                                    <span>Xáo trộn</span>
                                </button>
                            </div>

                            <!-- Clear all -->
                            <button type="button"
                                    @click="clearAllStudents()"
                                    class="px-2.5 py-1.5 rounded-xl text-xs font-bold text-rose-400 hover:bg-rose-500/15 transition cursor-pointer">
                                Xóa tất cả
                            </button>
                        </div>

                        <!-- Interactive Student Chips (Click to toggle Active/Vắng mặt) -->
                        <div class="pt-2 border-t border-white/5 space-y-1.5">
                            <div class="flex items-center justify-between text-[11px] text-neutral-400">
                                <span>Thẻ điểm danh (Bấm để Tắt/Bật khi vắng):</span>
                            </div>

                            <div class="custom-scroll max-h-[170px] overflow-y-auto flex flex-wrap gap-1.5 p-1">
                                <template x-for="st in students" :key="st.id">
                                    <button type="button"
                                            @click="toggleStudentActive(st.id)"
                                            :class="{
                                                'bg-pink-600/20 border-pink-500/40 text-pink-300': st.active && !st.excluded,
                                                'bg-rose-950/40 border-rose-500/30 text-rose-400 line-through opacity-70': st.excluded,
                                                'bg-white/5 border-white/10 text-neutral-500 line-through opacity-40': !st.active && !st.excluded
                                            }"
                                            class="px-2.5 py-1 rounded-xl text-xs font-bold border transition flex items-center gap-1.5 cursor-pointer">
                                        <span x-text="st.name"></span>
                                        <span class="text-[9px]" x-text="st.excluded ? '(Đã gọi)' : (!st.active ? '(Vắng)' : '')"></span>
                                    </button>
                                </template>
                            </div>
                        </div>

                    </div>

                </div>

            </div>

        </div>

        <!-- ============================================================ -->
        <!-- 3. WINNER CELEBRATION MODAL (Popup Vinh Danh)                -->
        <!-- ============================================================ -->
        <div x-show="showWinnerModal"
             x-transition.opacity
             class="fixed inset-0 z-[999999] bg-black/85 backdrop-blur-md flex items-center justify-center p-4 overflow-y-auto"
             style="display: none;">

            <!-- Winner Celebration Canvas for Confetti -->
            <canvas id="confettiCanvas" class="fixed inset-0 pointer-events-none z-[1000000]"></canvas>

            <div @click.away="showWinnerModal = false"
                 class="relative bg-gradient-to-b from-[#181824] via-[#12121a] to-[#0a0a0f] border-2 border-pink-500/60 rounded-3xl w-full max-w-lg shadow-[0_0_60px_rgba(255,42,133,0.4)] p-6 sm:p-8 text-center text-white space-y-6 z-[1000001] my-auto">

                <!-- Close Button -->
                <button type="button"
                        @click="showWinnerModal = false"
                        class="absolute top-4 right-4 text-neutral-400 hover:text-white text-2xl leading-none p-1 cursor-pointer">
                    &times;
                </button>

                <!-- Winner Crown / Mascot Header -->
                <div class="space-y-3">
                    <div class="relative inline-block">
                        <div class="w-24 h-24 sm:w-28 sm:h-28 rounded-full bg-gradient-to-tr from-amber-400 via-pink-500 to-rose-600 p-1 mx-auto shadow-2xl shadow-pink-500/40 animate-pulse">
                            <div class="w-full h-full rounded-full bg-[#101018] flex items-center justify-center text-5xl sm:text-6xl overflow-hidden">
                                <template x-if="currentWinner && currentWinner.imageUrl">
                                    <img :src="currentWinner.imageUrl"
                                         :alt="currentWinner.name"
                                         :class="activeGameId === 'fishing' ? 'w-full h-full object-contain p-2 bg-[#07182b]' : 'w-full h-full object-cover'">
                                </template>
                                <template x-if="!currentWinner || !currentWinner.imageUrl">
                                    <img src="{{ asset('images/random/duck-icon.jpg') }}"
                                         alt="Đua Vịt"
                                         class="w-full h-full object-cover">
                                </template>
                            </div>
                        </div>
                        <span class="absolute -top-3 left-1/2 -translate-x-1/2 text-3xl animate-bounce">
                            👑
                        </span>
                    </div>

                    <div class="space-y-1">
                        <span class="px-3 py-1 rounded-full text-xs font-black uppercase tracking-widest bg-pink-600/30 text-pink-300 border border-pink-500/50"
                              x-text="activeGameId === 'fishing' ? '🎣 ĐÃ CÂU TRÚNG CÁ LỚN! 🎣' : (activeGameId === 'claw-machine' ? '🎉 GẮP TRÚNG THÚ BÔNG! 🎉' : '🎉 CHIẾN THẮNG CUỘC ĐUA! 🎉')">
                        </span>
                        <h2 class="text-xs sm:text-sm font-bold text-neutral-400 mt-2">
                            Chúc mừng bạn học sinh may mắn:
                        </h2>
                    </div>
                </div>

                <!-- HUGE WINNER NAME -->
                <div class="py-4 px-3 rounded-2xl bg-white/5 border border-pink-500/30 shadow-inner">
                    <div class="text-3xl sm:text-4xl font-black text-transparent bg-clip-text bg-gradient-to-r from-amber-300 via-pink-400 to-rose-500 drop-shadow-lg"
                         x-text="currentWinner ? currentWinner.name : ''">
                    </div>
                    <p class="text-xs text-neutral-400 font-semibold mt-1"
                       x-text="currentWinner && currentWinner.winMessage ? currentWinner.winMessage : 'Đã bứt phá xuất sắc chạm vạch đích đầu tiên!'">
                    </p>
                </div>

                <!-- 3 Action Buttons -->
                <div class="space-y-2.5 pt-2">
                    <!-- Option 1: Play next (Keep current list) -->
                    <button type="button"
                            @click="playNextRound(false)"
                            class="w-full py-3 rounded-xl bg-gradient-to-r from-pink-600 to-rose-600 hover:from-pink-500 hover:to-rose-500 text-white text-xs sm:text-sm font-black uppercase tracking-wider shadow-lg shadow-pink-600/30 transition flex items-center justify-center gap-2 cursor-pointer border-0">
                        <svg class="w-4 h-4 fill-current text-white" viewBox="0 0 20 20">
                            <path d="M4 4l12 6-12 6V4z"/>
                        </svg>
                        <span>Chơi lượt tiếp (Giữ nguyên danh sách)</span>
                    </button>

                    <!-- Option 2: Exclude winner & play next -->
                    <button type="button"
                            @click="playNextRound(true)"
                            class="w-full py-3 rounded-xl bg-white/10 hover:bg-white/20 text-white text-xs sm:text-sm font-bold tracking-wider border border-white/20 transition flex items-center justify-center gap-2 cursor-pointer">
                        <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7a4 4 0 11-8 0 4 4 0 018 0zM9 14a6 6 0 00-6 6v1h12v-1a6 6 0 00-6-6zM21 12h-6"/>
                        </svg>
                        <span>Loại bạn này & Chơi lượt tiếp</span>
                    </button>

                    <!-- Option 3: Close modal -->
                    <button type="button"
                            @click="showWinnerModal = false"
                            class="w-full py-2 text-xs font-bold text-neutral-400 hover:text-white transition cursor-pointer">
                        Đóng cửa sổ
                    </button>
                </div>

            </div>

        </div>

    </div>

    <!-- ============================================================ -->
    <!-- 4. CORE ENGINE & AUDIO SYNTH (Web Audio API + Canvas 60FPS)  -->
    <!-- ============================================================ -->
    @push('scripts')
    <script>
        /**
         * ============================================================
         * WEB AUDIO SYNTHESIZER (Pure Web Audio API - ZERO MP3 Files)
         * ============================================================
         */
        class WebAudioSynth {
            constructor() {
                this.ctx = null;
                this.enabled = true;
                this.bgmTimer = null;
            }

            init() {
                if (!this.ctx) {
                    const AudioContext = window.AudioContext || window.webkitAudioContext;
                    if (AudioContext) {
                        this.ctx = new AudioContext();
                    }
                }
                if (this.ctx && this.ctx.state === 'suspended') {
                    this.ctx.resume();
                }
            }

            // Short countdown beep (880Hz) or Go beep (1760Hz)
            playBeep(isHigh = false) {
                if (!this.enabled) return;
                this.init();
                if (!this.ctx) return;

                const osc = this.ctx.createOscillator();
                const gain = this.ctx.createGain();
                const now = this.ctx.currentTime;

                osc.type = 'sine';
                osc.frequency.setValueAtTime(isHigh ? 1760 : 880, now);

                gain.gain.setValueAtTime(0.3, now);
                gain.gain.exponentialRampToValueAtTime(0.001, now + (isHigh ? 0.35 : 0.15));

                osc.connect(gain);
                gain.connect(this.ctx.destination);

                osc.start(now);
                osc.stop(now + (isHigh ? 0.35 : 0.15));
            }

            // Starting whistle
            playWhistle() {
                if (!this.enabled) return;
                this.init();
                if (!this.ctx) return;

                const now = this.ctx.currentTime;
                const osc = this.ctx.createOscillator();
                const gain = this.ctx.createGain();

                osc.type = 'triangle';
                osc.frequency.setValueAtTime(2400, now);
                osc.frequency.exponentialRampToValueAtTime(3200, now + 0.15);
                osc.frequency.setValueAtTime(2800, now + 0.25);

                gain.gain.setValueAtTime(0.25, now);
                gain.gain.exponentialRampToValueAtTime(0.01, now + 0.45);

                osc.connect(gain);
                gain.connect(this.ctx.destination);

                osc.start(now);
                osc.stop(now + 0.45);
            }

            // Cute Duck Quack sound
            playQuack() {
                if (!this.enabled) return;
                this.init();
                if (!this.ctx) return;

                const now = this.ctx.currentTime;

                const makeOneQuack = (startTime) => {
                    const osc = this.ctx.createOscillator();
                    const filter = this.ctx.createBiquadFilter();
                    const gain = this.ctx.createGain();

                    osc.type = 'sawtooth';
                    osc.frequency.setValueAtTime(360, startTime);
                    osc.frequency.exponentialRampToValueAtTime(220, startTime + 0.12);

                    filter.type = 'bandpass';
                    filter.frequency.setValueAtTime(900, startTime);
                    filter.Q.setValueAtTime(4, startTime);

                    gain.gain.setValueAtTime(0.18, startTime);
                    gain.gain.exponentialRampToValueAtTime(0.01, startTime + 0.14);

                    osc.connect(filter);
                    filter.connect(gain);
                    gain.connect(this.ctx.destination);

                    osc.start(startTime);
                    osc.stop(startTime + 0.14);
                };

                makeOneQuack(now);
                makeOneQuack(now + 0.12);
            }

            // Upbeat BGM loop during race
            startBgm() {
                if (!this.enabled) return;
                this.init();
                if (!this.ctx) return;
                this.stopBgm();

                let step = 0;
                const notes = [220, 261.6, 293.7, 329.6, 392, 440, 523.3];

                this.bgmTimer = setInterval(() => {
                    if (!this.enabled || !this.ctx) return;
                    const now = this.ctx.currentTime;
                    const osc = this.ctx.createOscillator();
                    const gain = this.ctx.createGain();

                    const freq = notes[step % notes.length];
                    osc.type = 'triangle';
                    osc.frequency.setValueAtTime(freq, now);

                    gain.gain.setValueAtTime(0.04, now);
                    gain.gain.exponentialRampToValueAtTime(0.001, now + 0.18);

                    osc.connect(gain);
                    gain.connect(this.ctx.destination);

                    osc.start(now);
                    osc.stop(now + 0.18);
                    step++;
                }, 220);
            }

            stopBgm() {
                if (this.bgmTimer) {
                    clearInterval(this.bgmTimer);
                    this.bgmTimer = null;
                }
            }

            // Victory Fanfare Chord
            playVictoryFanfare() {
                if (!this.enabled) return;
                this.init();
                if (!this.ctx) return;
                this.stopBgm();

                const now = this.ctx.currentTime;
                const chordNotes = [523.25, 659.25, 783.99, 1046.5]; // C5, E5, G5, C6

                chordNotes.forEach((freq, idx) => {
                    const osc = this.ctx.createOscillator();
                    const gain = this.ctx.createGain();
                    const startTime = now + idx * 0.08;

                    osc.type = 'triangle';
                    osc.frequency.setValueAtTime(freq, startTime);

                    gain.gain.setValueAtTime(0.2, startTime);
                    gain.gain.exponentialRampToValueAtTime(0.001, startTime + 1.2);

                    osc.connect(gain);
                    gain.connect(this.ctx.destination);

                    osc.start(startTime);
                    osc.stop(startTime + 1.2);
                });
            }

            // Cute Pop sound (Claw listing / morph)
            playPop(pitch = 620) {
                if (!this.enabled) return;
                this.init();
                if (!this.ctx) return;

                const now = this.ctx.currentTime;
                const osc = this.ctx.createOscillator();
                const gain = this.ctx.createGain();

                osc.type = 'sine';
                osc.frequency.setValueAtTime(pitch, now);
                osc.frequency.exponentialRampToValueAtTime(pitch * 1.45, now + 0.07);

                gain.gain.setValueAtTime(0.16, now);
                gain.gain.exponentialRampToValueAtTime(0.001, now + 0.09);

                osc.connect(gain);
                gain.connect(this.ctx.destination);
                osc.start(now);
                osc.stop(now + 0.09);
            }

            // Shuffle rattle tick
            playShuffleTick() {
                if (!this.enabled) return;
                this.init();
                if (!this.ctx) return;

                const now = this.ctx.currentTime;
                const osc = this.ctx.createOscillator();
                const gain = this.ctx.createGain();

                osc.type = 'square';
                osc.frequency.setValueAtTime(180 + Math.random() * 140, now);

                gain.gain.setValueAtTime(0.04, now);
                gain.gain.exponentialRampToValueAtTime(0.001, now + 0.04);

                osc.connect(gain);
                gain.connect(this.ctx.destination);
                osc.start(now);
                osc.stop(now + 0.04);
            }

            // Claw descending motor glide
            playClawDrop() {
                if (!this.enabled) return;
                this.init();
                if (!this.ctx) return;

                const now = this.ctx.currentTime;
                const osc = this.ctx.createOscillator();
                const gain = this.ctx.createGain();

                osc.type = 'triangle';
                osc.frequency.setValueAtTime(520, now);
                osc.frequency.exponentialRampToValueAtTime(210, now + 0.45);

                gain.gain.setValueAtTime(0.14, now);
                gain.gain.exponentialRampToValueAtTime(0.001, now + 0.48);

                osc.connect(gain);
                gain.connect(this.ctx.destination);
                osc.start(now);
                osc.stop(now + 0.48);
            }

            // Mechanical clamp snap
            playClawClamp() {
                if (!this.enabled) return;
                this.init();
                if (!this.ctx) return;

                const now = this.ctx.currentTime;
                const osc = this.ctx.createOscillator();
                const gain = this.ctx.createGain();

                osc.type = 'sawtooth';
                osc.frequency.setValueAtTime(280, now);
                osc.frequency.exponentialRampToValueAtTime(95, now + 0.09);

                gain.gain.setValueAtTime(0.22, now);
                gain.gain.exponentialRampToValueAtTime(0.001, now + 0.11);

                osc.connect(gain);
                gain.connect(this.ctx.destination);
                osc.start(now);
                osc.stop(now + 0.11);
            }

            // Rising crane lift winch
            playClawLift() {
                if (!this.enabled) return;
                this.init();
                if (!this.ctx) return;

                const now = this.ctx.currentTime;
                const osc = this.ctx.createOscillator();
                const gain = this.ctx.createGain();

                osc.type = 'triangle';
                osc.frequency.setValueAtTime(220, now);
                osc.frequency.exponentialRampToValueAtTime(640, now + 0.55);

                gain.gain.setValueAtTime(0.14, now);
                gain.gain.exponentialRampToValueAtTime(0.001, now + 0.6);

                osc.connect(gain);
                gain.connect(this.ctx.destination);
                osc.start(now);
                osc.stop(now + 0.6);
            }

            // Fishing rod cast whoosh
            playCastWhoosh() {
                if (!this.enabled) return;
                this.init();
                if (!this.ctx) return;

                const now = this.ctx.currentTime;
                const osc = this.ctx.createOscillator();
                const gain = this.ctx.createGain();

                osc.type = 'sine';
                osc.frequency.setValueAtTime(240, now);
                osc.frequency.exponentialRampToValueAtTime(760, now + 0.14);
                osc.frequency.exponentialRampToValueAtTime(180, now + 0.34);

                gain.gain.setValueAtTime(0.01, now);
                gain.gain.linearRampToValueAtTime(0.18, now + 0.10);
                gain.gain.exponentialRampToValueAtTime(0.001, now + 0.36);

                osc.connect(gain);
                gain.connect(this.ctx.destination);
                osc.start(now);
                osc.stop(now + 0.36);
            }

            // Water splash bubble sound when lure hits surface
            playSplash() {
                if (!this.enabled) return;
                this.init();
                if (!this.ctx) return;

                const now = this.ctx.currentTime;
                const bufferSize = this.ctx.sampleRate * 0.25;
                const buffer = this.ctx.createBuffer(1, bufferSize, this.ctx.sampleRate);
                const data = buffer.getChannelData(0);
                for (let i = 0; i < bufferSize; i++) {
                    data[i] = (Math.random() * 2 - 1) * Math.exp(-i / (this.ctx.sampleRate * 0.06));
                }

                const noise = this.ctx.createBufferSource();
                noise.buffer = buffer;

                const filter = this.ctx.createBiquadFilter();
                filter.type = 'bandpass';
                filter.frequency.setValueAtTime(700, now);
                filter.frequency.exponentialRampToValueAtTime(260, now + 0.24);

                const gain = this.ctx.createGain();
                gain.gain.setValueAtTime(0.24, now);
                gain.gain.exponentialRampToValueAtTime(0.001, now + 0.25);

                noise.connect(filter);
                filter.connect(gain);
                gain.connect(this.ctx.destination);
                noise.start(now);

                // Bloop undertone
                const osc = this.ctx.createOscillator();
                const oscGain = this.ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(280, now);
                osc.frequency.exponentialRampToValueAtTime(520, now + 0.12);
                oscGain.gain.setValueAtTime(0.15, now);
                oscGain.gain.exponentialRampToValueAtTime(0.001, now + 0.14);
                osc.connect(oscGain);
                oscGain.connect(this.ctx.destination);
                osc.start(now);
                osc.stop(now + 0.14);
            }

            // Exciting bite chime when caught fish strikes the hook
            playFishBite() {
                if (!this.enabled) return;
                this.init();
                if (!this.ctx) return;

                const now = this.ctx.currentTime;
                [520, 780, 1040].forEach((freq, idx) => {
                    const osc = this.ctx.createOscillator();
                    const gain = this.ctx.createGain();
                    const t = now + idx * 0.07;

                    osc.type = 'triangle';
                    osc.frequency.setValueAtTime(freq, t);

                    gain.gain.setValueAtTime(0.2, t);
                    gain.gain.exponentialRampToValueAtTime(0.001, t + 0.22);

                    osc.connect(gain);
                    gain.connect(this.ctx.destination);
                    osc.start(t);
                    osc.stop(t + 0.22);
                });
            }
        }

        /**
         * ============================================================
         * BASE PICKER GAME & GAME REGISTRY (Strategy Pattern)
         * ============================================================
         */
        class BasePickerGame {
            constructor(canvas, options = {}) {
                this.canvas = canvas;
                this.ctx = canvas.getContext('2d');
                this.options = options;
                this.sound = options.sound || null;
                this.isRunning = false;
                this.isPaused = false;
                this.updateCallback = null;
                this.finishCallback = null;
            }

            init(students, config) { throw new Error('init() must be implemented'); }
            start() { throw new Error('start() must be implemented'); }
            pause() { this.isPaused = true; }
            resume() { this.isPaused = false; }
            restart() { throw new Error('restart() must be implemented'); }
            destroy() { this.isRunning = false; }
            dispose() { this.destroy(); }
            onUpdate(cb) { this.updateCallback = cb; }
            onFinish(cb) { this.finishCallback = cb; }
        }

        const GameRegistry = {
            games: {},
            register(id, meta, gameClass) {
                this.games[id] = { meta, gameClass };
            },
            create(id, canvas, options) {
                if (!this.games[id]) throw new Error(`Game ${id} not found`);
                return new this.games[id].gameClass(canvas, options);
            }
        };

        /**
         * ============================================================
         * GAME #1: DUCK RACE ENGINE (Canvas 60FPS + Water Waves + Hats)
         * ============================================================
         */
        class DuckRaceGame extends BasePickerGame {
            constructor(canvas, options = {}) {
                super(canvas, options);
                this.students = [];
                this.duration = 15;
                this.elapsed = 0;
                this.ducks = [];
                this.winner = null;
                this.animId = null;
                this.lastTime = 0;
                this.waveOffset = 0;
                this.bubbles = [];
                this.hasFinished = false;
                this.timeScale = 1.0;
                this.slowMoTimer = 0;

                this.initResizeHandler();
            }

            initResizeHandler() {
                this.resizeCanvas();
                this.boundResize = () => {
                    this.resizeCanvas();
                    this.render();
                };
                window.addEventListener('resize', this.boundResize);
            }

            dispose() {
                this.destroy();
                if (this.boundResize) {
                    window.removeEventListener('resize', this.boundResize);
                    this.boundResize = null;
                }
            }

            resizeCanvas() {
                const rect = this.canvas.getBoundingClientRect();
                const dpr = window.devicePixelRatio || 1;
                this.width = rect.width;
                this.height = rect.height;

                this.canvas.width = Math.floor(rect.width * dpr);
                this.canvas.height = Math.floor(rect.height * dpr);

                this.ctx.resetTransform?.();
                this.ctx.scale(dpr, dpr);
            }

            setDuration(seconds) {
                this.duration = Math.max(3, Number(seconds) || 15);
            }

            init(students, config = {}) {
                this.resizeCanvas();
                this.students = students.filter(s => s.active && !s.excluded);
                this.duration = config.duration || 15;
                this.elapsed = 0;
                this.hasFinished = false;
                this.timeScale = 1.0;
                this.slowMoTimer = 0;

                // Fair crypto random winner selection upfront
                const randArr = new Uint32Array(1);
                window.crypto.getRandomValues(randArr);
                const winnerIndex = randArr[0] % Math.max(1, this.students.length);
                this.winner = this.students[winnerIndex];

                // Hat/Accessory list
                const hatTypes = ['crown', 'grad', 'tophat', 'shades', 'pirate', 'party', 'chef', 'headset'];

                // Setup ducks in vertical lanes
                const count = this.students.length;
                const riverTop = 40;
                const riverBottom = this.height - 40;
                const riverHeight = Math.max(100, riverBottom - riverTop);
                const laneHeight = count > 1 ? riverHeight / count : riverHeight / 2;

                this.ducks = this.students.map((st, i) => {
                    const isWinner = (st.id === this.winner.id);
                    const baseVel = 1.0 / this.duration;
                    const initSpeed = 0.90 + Math.random() * 0.20;
                    const goalProgress = isWinner
                        ? 1.0
                        : Math.max(0.87, 0.96 - ((st.id % 5) * 0.015) - Math.random() * 0.02);

                    return {
                        id: st.id,
                        name: st.name,
                        isWinner: isWinner,
                        hat: st.hat || hatTypes[i % hatTypes.length],
                        x: 60, // Aligned with track startX for smooth launch
                        y: riverTop + laneHeight * (i + 0.5),
                        laneY: riverTop + laneHeight * (i + 0.5),
                        baseY: riverTop + laneHeight * (i + 0.5),
                        bobOffset: Math.random() * Math.PI * 2,
                        phaseSeed: Math.random() * Math.PI * 2,
                        waveFreq: 1.8 + Math.random() * 1.0,
                        progress: 0,
                        goalProgress: goalProgress,
                        currentSpeed: initSpeed,
                        targetSpeed: initSpeed,
                        velocity: baseVel * initSpeed,
                        surgeTimer: Math.random() * 1.4 + 0.6,
                        isSurging: false,
                        wingAngle: 0,
                    };
                });
                this.lastUiUpdateTime = 0;

                // Init background water bubbles
                this.bubbles = [];
                for (let i = 0; i < 35; i++) {
                    this.bubbles.push({
                        x: Math.random() * this.width,
                        y: 35 + Math.random() * (this.height - 70),
                        r: Math.random() * 3 + 1,
                        speed: Math.random() * 2 + 1.5,
                        opacity: Math.random() * 0.4 + 0.2
                    });
                }

                this.render();
            }

            start() {
                this.isRunning = true;
                this.isPaused = false;
                this.lastTime = performance.now();
                this.lastUiUpdateTime = 0;
                if (this.sound) this.sound.startBgm();

                this.loop(this.lastTime);
            }

            resume() {
                this.isPaused = false;
                this.lastTime = performance.now();
            }

            restart() {
                this.destroy();
                this.init(this.students, { duration: this.duration });
            }

            destroy() {
                this.isRunning = false;
                if (this.animId) {
                    cancelAnimationFrame(this.animId);
                    this.animId = null;
                }
                if (this.finishTimeout) {
                    clearTimeout(this.finishTimeout);
                    this.finishTimeout = null;
                }
                if (this.sound) this.sound.stopBgm();
            }

            loop(timestamp) {
                if (!this.isRunning) return;

                const dt = Math.min(Math.max((timestamp - this.lastTime) / 1000, 0), 0.05);
                this.lastTime = timestamp;

                if (!this.isPaused) {
                    this.update(dt * this.timeScale);
                }

                this.render();

                if (this.isRunning) {
                    this.animId = requestAnimationFrame((t) => this.loop(t));
                }
            }

            update(dt) {
                this.elapsed += dt;
                this.waveOffset += dt * 45;

                // Animate background water bubbles
                this.bubbles.forEach(b => {
                    b.x -= b.speed * (dt * 60);
                    if (b.x < 0) {
                        b.x = this.width + Math.random() * 40;
                        b.y = 35 + Math.random() * (this.height - 70);
                    }
                });

                const startX = 60;
                const finishX = this.width * 0.88;
                const trackLength = Math.max(100, finishX - startX);
                const normTime = Math.min(this.elapsed / this.duration, 1.0);
                const baseRate = 1.0 / this.duration;

                if (this.hasFinished) {
                    // Continue gentle slow-mo glide after finish without freezing abruptly
                    this.ducks.forEach(duck => {
                        duck.wingAngle = Math.sin(this.elapsed * 12 + duck.id) * 0.4;
                        duck.y = duck.baseY + Math.sin(this.elapsed * 4 + duck.bobOffset) * 4;
                        duck.progress = Math.min(1.03, duck.progress + duck.velocity * 0.45 * dt);
                        duck.x = startX + duck.progress * trackLength;
                    });
                    return;
                }

                const sprintStart = 0.72;
                const remainingTime = Math.max(dt, this.duration - this.elapsed);

                // Smooth velocity-integrated forward motion (eliminates sudden jumps & mid-race stalls)
                this.ducks.forEach(duck => {
                    duck.wingAngle = Math.sin(this.elapsed * 12 + duck.id) * 0.4;
                    duck.y = duck.baseY + Math.sin(this.elapsed * 4 + duck.bobOffset) * 4;

                    if (normTime < sprintStart) {
                        duck.surgeTimer -= dt;
                        if (duck.surgeTimer <= 0) {
                            duck.isSurging = Math.random() > 0.48;
                            duck.targetSpeed = duck.isSurging
                                ? (1.16 + Math.random() * 0.24)
                                : (0.74 + Math.random() * 0.22);
                            duck.surgeTimer = 1.1 + Math.random() * 1.4;

                            if (duck.isSurging && Math.random() > 0.70 && this.sound) {
                                this.sound.playQuack();
                            }
                        }

                        // Soft pack balancing so ducks overtake smoothly without abrupt jumps
                        let desiredSpeed = duck.targetSpeed;
                        const deltaAhead = duck.progress - normTime;
                        if (deltaAhead > 0.08) {
                            desiredSpeed = Math.min(desiredSpeed, 0.78);
                        } else if (deltaAhead < -0.08) {
                            desiredSpeed = Math.max(desiredSpeed, 1.24);
                        }

                        if (duck.progress > 0.68) {
                            desiredSpeed *= Math.max(0.45, (0.82 - duck.progress) / 0.14);
                        }

                        duck.currentSpeed += (desiredSpeed - duck.currentSpeed) * Math.min(1, dt * 3.5);
                        const waveFactor = 1.0 + 0.12 * Math.sin(this.elapsed * duck.waveFreq + duck.phaseSeed);
                        const targetVel = baseRate * duck.currentSpeed * waveFactor;
                        duck.velocity += (targetVel - duck.velocity) * Math.min(1, dt * 8.0);

                        const minVel = baseRate * 0.40;
                        duck.progress = Math.min(0.82, duck.progress + Math.max(minVel, duck.velocity) * dt);
                    } else {
                        // Final sprint: smoothly converge velocity toward each duck's finish target
                        if (duck.isWinner) {
                            duck.isSurging = true;
                        } else if (duck.surgeTimer > 0) {
                            duck.surgeTimer -= dt;
                            if (duck.surgeTimer <= 0) {
                                duck.isSurging = Math.random() > 0.65;
                                duck.surgeTimer = 1.0;
                            }
                        }

                        const sprintProgress = (normTime - sprintStart) / (1.0 - sprintStart);
                        const neededVel = Math.max(0.002, (duck.goalProgress - duck.progress) / remainingTime);
                        const subtleWave = 1.0 + (1.0 - sprintProgress) * 0.06 * Math.sin(this.elapsed * duck.waveFreq + duck.phaseSeed);
                        const targetVel = Math.max(0.002, neededVel * subtleWave);
                        const blendSpeed = Math.min(1, dt * (6.0 + sprintProgress * 20.0));
                        duck.velocity += (targetVel - duck.velocity) * blendSpeed;

                        duck.progress = Math.min(duck.goalProgress, Math.max(duck.progress, duck.progress + duck.velocity * dt));
                    }

                    duck.x = startX + duck.progress * trackLength;
                });

                // Throttle Alpine DOM leaderboard updates (~10Hz) to prevent GC/DOM layout frame stutters
                const nowMs = performance.now();
                if (this.updateCallback && (normTime >= 1.0 || (nowMs - this.lastUiUpdateTime) >= 100)) {
                    this.lastUiUpdateTime = nowMs;
                    const sorted = [...this.ducks].sort((a, b) => b.progress - a.progress);
                    const timeLeft = Math.max(0, this.duration - this.elapsed);
                    this.updateCallback(normTime, timeLeft, sorted);
                }

                // Check finish condition
                if (normTime >= 1.0 && !this.hasFinished) {
                    this.ducks.forEach(duck => {
                        if (duck.isWinner) {
                            duck.progress = 1.0;
                            duck.x = startX + trackLength;
                        }
                    });
                    const finalSorted = [...this.ducks].sort((a, b) => (b.isWinner ? 1 : 0) - (a.isWinner ? 1 : 0) || b.progress - a.progress);

                    this.hasFinished = true;
                    this.timeScale = 0.3; // Slow-motion dramatic effect

                    this.finishTimeout = setTimeout(() => {
                        this.destroy();
                        if (this.sound) this.sound.playVictoryFanfare();
                        if (this.finishCallback) {
                            this.finishCallback(this.winner, finalSorted);
                        }
                    }, 600);
                }
            }

            render() {
                const ctx = this.ctx;
                const w = this.width;
                const h = this.height;

                ctx.clearRect(0, 0, w, h);

                // 1. Draw River Water Gradient
                const riverGrad = ctx.createLinearGradient(0, 0, 0, h);
                riverGrad.addColorStop(0, '#031b2e');
                riverGrad.addColorStop(0.5, '#062d47');
                riverGrad.addColorStop(1, '#031b2e');
                ctx.fillStyle = riverGrad;
                ctx.fillRect(0, 0, w, h);

                // 2. Animated Wave Ripples
                ctx.save();
                ctx.strokeStyle = 'rgba(6, 182, 212, 0.12)';
                ctx.lineWidth = 2;
                for (let y = 30; y < h - 20; y += 32) {
                    ctx.beginPath();
                    for (let x = 0; x < w; x += 15) {
                        const waveY = y + Math.sin((x + this.waveOffset) * 0.02) * 5;
                        if (x === 0) ctx.moveTo(x, waveY);
                        else ctx.lineTo(x, waveY);
                    }
                    ctx.stroke();
                }
                ctx.restore();

                // 3. Water Bubbles (Foam floating backward)
                ctx.save();
                this.bubbles.forEach(b => {
                    ctx.fillStyle = `rgba(255, 255, 255, ${b.opacity})`;
                    ctx.beginPath();
                    ctx.arc(b.x, b.y, b.r, 0, Math.PI * 2);
                    ctx.fill();
                });
                ctx.restore();

                // 4. River Banks (Top & Bottom Shoreline)
                ctx.fillStyle = '#0a0d14';
                ctx.fillRect(0, 0, w, 24);
                ctx.fillRect(0, h - 24, w, 24);

                // Shoreline neon borders
                ctx.strokeStyle = '#06b6d4';
                ctx.lineWidth = 2;
                ctx.beginPath();
                ctx.moveTo(0, 24);
                ctx.lineTo(w, 24);
                ctx.stroke();

                ctx.strokeStyle = '#ec4899';
                ctx.beginPath();
                ctx.moveTo(0, h - 24);
                ctx.lineTo(w, h - 24);
                ctx.stroke();

                // 5. Distance Milestone Markers (25%, 50%, 75%)
                const startX = 60;
                const finishX = w * 0.88;
                const trackLen = finishX - startX;

                [0.25, 0.50, 0.75].forEach(pct => {
                    const markX = startX + trackLen * pct;
                    ctx.save();
                    ctx.strokeStyle = 'rgba(255, 255, 255, 0.12)';
                    ctx.setLineDash([4, 6]);
                    ctx.beginPath();
                    ctx.moveTo(markX, 24);
                    ctx.lineTo(markX, h - 24);
                    ctx.stroke();

                    // Marker Pill
                    ctx.fillStyle = 'rgba(15, 23, 42, 0.85)';
                    ctx.strokeStyle = 'rgba(255, 255, 255, 0.2)';
                    ctx.setLineDash([]);
                    ctx.lineWidth = 1;
                    this.roundRect(ctx, markX - 16, 28, 32, 16, 4, true, true);

                    ctx.fillStyle = '#94a3b8';
                    ctx.font = 'bold 9px sans-serif';
                    ctx.textAlign = 'center';
                    ctx.fillText(`${pct * 100}%`, markX, 40);
                    ctx.restore();
                });

                // 6. Finish Line (Checkered Banner & Post)
                ctx.save();
                const checkerWidth = 14;
                const sqSize = 8;
                const sqCount = Math.floor((h - 48) / sqSize);

                for (let row = 0; row < sqCount; row++) {
                    for (let col = 0; col < 2; col++) {
                        ctx.fillStyle = ((row + col) % 2 === 0) ? '#ffffff' : '#090a0f';
                        ctx.fillRect(finishX + col * (checkerWidth / 2), 24 + row * sqSize, checkerWidth / 2, sqSize);
                    }
                }

                // Checkered Banner Top Tag
                ctx.fillStyle = '#ec4899';
                this.roundRect(ctx, finishX - 18, 4, 50, 18, 4, true, false);
                ctx.fillStyle = '#ffffff';
                ctx.font = 'black 10px sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText('ĐÍCH', finishX + 7, 17);
                ctx.restore();

                // 7. Draw Ducks (sorted by Y so lower ducks overlap upper naturally)
                const sortedByY = [...this.ducks].sort((a, b) => a.y - b.y);
                sortedByY.forEach(duck => {
                    this.drawDuck(ctx, duck);
                });
            }

            drawDuck(ctx, duck) {
                const x = duck.x;
                const y = duck.y;

                ctx.save();

                // A. Turbo Jet Splash when surging
                if (duck.isSurging) {
                    ctx.save();
                    ctx.fillStyle = 'rgba(255, 42, 133, 0.4)';
                    ctx.beginPath();
                    ctx.arc(x - 22, y + 2, 8, 0, Math.PI * 2);
                    ctx.fill();

                    // Spark flame
                    ctx.fillStyle = '#fde047';
                    ctx.beginPath();
                    ctx.arc(x - 26, y + 2, 4, 0, Math.PI * 2);
                    ctx.fill();
                    ctx.restore();
                }

                // B. Water Wake Ripples under duck
                ctx.fillStyle = 'rgba(255, 255, 255, 0.25)';
                ctx.beginPath();
                ctx.ellipse(x - 12, y + 9, 14, 4, 0, 0, Math.PI * 2);
                ctx.fill();

                // C. Duck Body (Chubby yellow gradient)
                const bodyGrad = ctx.createRadialGradient(x - 2, y + 2, 2, x, y, 16);
                bodyGrad.addColorStop(0, '#fef08a');
                bodyGrad.addColorStop(0.7, '#facc15');
                bodyGrad.addColorStop(1, '#eab308');

                ctx.fillStyle = bodyGrad;
                ctx.beginPath();
                ctx.ellipse(x, y + 2, 15, 12, 0, 0, Math.PI * 2);
                ctx.fill();

                // D. Cute Wing (flapping)
                ctx.save();
                ctx.translate(x - 4, y + 2);
                ctx.rotate(duck.wingAngle);
                ctx.fillStyle = '#eab308';
                ctx.beginPath();
                ctx.ellipse(0, 0, 9, 5, -0.2, 0, Math.PI * 2);
                ctx.fill();
                ctx.restore();

                // E. Duck Head
                ctx.fillStyle = bodyGrad;
                ctx.beginPath();
                ctx.arc(x + 10, y - 6, 9, 0, Math.PI * 2);
                ctx.fill();

                // F. Orange Beak
                ctx.fillStyle = '#ea580c';
                ctx.beginPath();
                ctx.moveTo(x + 16, y - 8);
                ctx.lineTo(x + 24, y - 5);
                ctx.lineTo(x + 16, y - 2);
                ctx.closePath();
                ctx.fill();

                // G. Cartoon Eye with shine
                ctx.fillStyle = '#090a0f';
                ctx.beginPath();
                ctx.arc(x + 13, y - 8, 2.5, 0, Math.PI * 2);
                ctx.fill();

                ctx.fillStyle = '#ffffff';
                ctx.beginPath();
                ctx.arc(x + 14, y - 9, 1, 0, Math.PI * 2);
                ctx.fill();

                // H. Accessories / Hats
                this.drawHat(ctx, x + 9, y - 14, duck.hat);

                // I. Anti-overlap Name Pill Badge
                this.drawNameBadge(ctx, x, y - 22, duck.name);

                ctx.restore();
            }

            drawHat(ctx, x, y, type) {
                ctx.save();
                switch (type) {
                    case 'crown':
                        // Golden Crown
                        ctx.fillStyle = '#fbbf24';
                        ctx.beginPath();
                        ctx.moveTo(x - 6, y + 2);
                        ctx.lineTo(x - 8, y - 6);
                        ctx.lineTo(x - 2, y - 2);
                        ctx.lineTo(x, y - 8);
                        ctx.lineTo(x + 2, y - 2);
                        ctx.lineTo(x + 8, y - 6);
                        ctx.lineTo(x + 6, y + 2);
                        ctx.closePath();
                        ctx.fill();
                        break;
                    case 'grad':
                        // Graduation Cap
                        ctx.fillStyle = '#1e1b4b';
                        ctx.beginPath();
                        ctx.moveTo(x, y - 6);
                        ctx.lineTo(x + 10, y - 1);
                        ctx.lineTo(x, y + 4);
                        ctx.lineTo(x - 10, y - 1);
                        ctx.closePath();
                        ctx.fill();
                        // Tassel
                        ctx.strokeStyle = '#f59e0b';
                        ctx.lineWidth = 1.5;
                        ctx.beginPath();
                        ctx.moveTo(x, y - 1);
                        ctx.lineTo(x + 9, y + 4);
                        ctx.stroke();
                        break;
                    case 'tophat':
                        // Magician Top Hat
                        ctx.fillStyle = '#18181b';
                        ctx.fillRect(x - 8, y + 1, 16, 3);
                        ctx.fillRect(x - 5, y - 7, 10, 8);
                        ctx.fillStyle = '#e11d48';
                        ctx.fillRect(x - 5, y - 1, 10, 2);
                        break;
                    case 'shades':
                        // Sunglasses
                        ctx.fillStyle = '#0f172a';
                        this.roundRect(ctx, x - 1, y + 6, 8, 5, 2, true, false);
                        this.roundRect(ctx, x + 8, y + 6, 7, 5, 2, true, false);
                        break;
                    case 'pirate':
                        // Pirate Bandana
                        ctx.fillStyle = '#b91c1c';
                        ctx.beginPath();
                        ctx.arc(x + 1, y + 3, 7, Math.PI, 0);
                        ctx.fill();
                        break;
                    case 'party':
                        // Party Cone Hat
                        ctx.fillStyle = '#ec4899';
                        ctx.beginPath();
                        ctx.moveTo(x, y - 9);
                        ctx.lineTo(x + 5, y + 2);
                        ctx.lineTo(x - 5, y + 2);
                        ctx.closePath();
                        ctx.fill();
                        break;
                    default:
                        // Default tiny bow or flower
                        ctx.fillStyle = '#f43f5e';
                        ctx.beginPath();
                        ctx.arc(x, y + 1, 3, 0, Math.PI * 2);
                        ctx.fill();
                        break;
                }
                ctx.restore();
            }

            drawNameBadge(ctx, x, y, name) {
                ctx.save();
                ctx.font = 'bold 10px sans-serif';
                const textWidth = ctx.measureText(name).width;
                const pillWidth = Math.max(textWidth + 12, 38);
                const pillHeight = 16;
                const pillX = x - pillWidth / 2;
                const pillY = y - pillHeight / 2;

                // Pill Background
                ctx.fillStyle = 'rgba(10, 14, 23, 0.92)';
                ctx.strokeStyle = 'rgba(255, 42, 133, 0.6)';
                ctx.lineWidth = 1;
                this.roundRect(ctx, pillX, pillY, pillWidth, pillHeight, 8, true, true);

                // Student Name Text
                ctx.fillStyle = '#ffffff';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillText(name, x, y + 1);

                ctx.restore();
            }

            roundRect(ctx, x, y, width, height, radius, fill, stroke) {
                ctx.beginPath();
                ctx.moveTo(x + radius, y);
                ctx.lineTo(x + width - radius, y);
                ctx.quadraticCurveTo(x + width, y, x + width, y + radius);
                ctx.lineTo(x + width, y + height - radius);
                ctx.quadraticCurveTo(x + width, y + height, x + width - radius, y + height);
                ctx.lineTo(x + radius, y + height);
                ctx.quadraticCurveTo(x, y + height, x, y + height - radius);
                ctx.lineTo(x, y + radius);
                ctx.quadraticCurveTo(x, y, x + radius, y);
                ctx.closePath();
                if (fill) ctx.fill();
                if (stroke) ctx.stroke();
            }
        }

        // Register Game #1 in Strategy Registry
        GameRegistry.register('duck-race', {
            title: 'Đua Vịt',
            icon: '🦆',
            status: 'ready'
        }, DuckRaceGame);

        /**
         * ============================================================
         * GAME #2: CLAW MACHINE ENGINE (Gắp Thú Bông - Canvas 60FPS)
         * ============================================================
         */
        class ClawMachineGame extends BasePickerGame {
            constructor(canvas, options = {}) {
                super(canvas, options);
                this.students = [];
                this.tokens = [];
                this.sparks = [];
                this.imageUrls = options.clawImages || [
                    '/images/claw/plush-1.jpg',
                    '/images/claw/plush-2.jpg',
                    '/images/claw/plush-3.jpg',
                ];
                this.images = this.imageUrls.map((url) => {
                    const img = new Image();
                    img._loaded = false;
                    img.onload = () => {
                        img._loaded = true;
                        this.render();
                    };
                    img.src = url;
                    return img;
                });

                this.phase = 'idle'; // idle | listing | morphing | shuffling | aiming | dropping | clamping | lifting | revealing
                this.phaseElapsed = 0;
                this.globalTime = 0;
                this.animId = null;
                this.lastTime = 0;
                this.shuffleTickCooldown = 0;

                // Claw gantry state
                this.clawX = 300;
                this.clawY = 64;
                this.clawOpen = 0.7; // 0 = closed, 1 = wide open
                this.moveDir = 0; // -1 left, 0 stop, 1 right
                this.pointerTargetX = null;
                this.isDraggingPointer = false;
                this.grabTarget = null;
                this.revealedWinner = null;
                this.flipPopPlayed = false;
                this.hidePopPlayed = false;
                this.revealWinPlayed = false;
                this.finishNotified = false;

                this.bindEvents();
            }

            bindEvents() {
                this.resizeCanvas();
                this.clawX = this.width / 2;

                this.boundResize = () => {
                    const prevW = this.width || 1;
                    this.resizeCanvas();
                    this.clawX = Math.max(52, Math.min(this.width - 52, (this.clawX / prevW) * this.width));
                    this.recomputeLayoutsOnResize();
                    this.render();
                };

                const getCanvasX = (e) => {
                    const rect = this.canvas.getBoundingClientRect();
                    return Math.max(52, Math.min(this.width - 52, e.clientX - rect.left));
                };

                this.boundPointerDown = (e) => {
                    if (this.phase !== 'aiming') return;
                    this.isDraggingPointer = true;
                    this.pointerTargetX = getCanvasX(e);
                };

                this.boundPointerMove = (e) => {
                    if (!this.isDraggingPointer || this.phase !== 'aiming') return;
                    this.pointerTargetX = getCanvasX(e);
                };

                this.boundPointerUp = () => {
                    this.isDraggingPointer = false;
                };

                this.boundDblClick = (e) => {
                    if (this.phase !== 'aiming') return;
                    this.clawX = getCanvasX(e);
                    this.dropClaw();
                };

                window.addEventListener('resize', this.boundResize);
                this.canvas.addEventListener('pointerdown', this.boundPointerDown);
                window.addEventListener('pointermove', this.boundPointerMove);
                window.addEventListener('pointerup', this.boundPointerUp);
                this.canvas.addEventListener('dblclick', this.boundDblClick);
            }

            dispose() {
                this.destroy();
                if (this.boundResize) window.removeEventListener('resize', this.boundResize);
                if (this.boundPointerDown) this.canvas.removeEventListener('pointerdown', this.boundPointerDown);
                if (this.boundPointerMove) window.removeEventListener('pointermove', this.boundPointerMove);
                if (this.boundPointerUp) window.removeEventListener('pointerup', this.boundPointerUp);
                if (this.boundDblClick) this.canvas.removeEventListener('dblclick', this.boundDblClick);
            }

            resizeCanvas() {
                const rect = this.canvas.getBoundingClientRect();
                const dpr = window.devicePixelRatio || 1;
                this.width = Math.max(300, rect.width);
                this.height = Math.max(240, rect.height);

                this.canvas.width = Math.floor(this.width * dpr);
                this.canvas.height = Math.floor(this.height * dpr);

                this.ctx.resetTransform?.();
                this.ctx.scale(dpr, dpr);
            }

            cryptoRandInt(max) {
                if (max <= 1) return 0;
                const arr = new Uint32Array(1);
                window.crypto.getRandomValues(arr);
                return arr[0] % max;
            }

            cryptoShuffleArray(arr) {
                const copy = [...arr];
                for (let i = copy.length - 1; i > 0; i--) {
                    const j = this.cryptoRandInt(i + 1);
                    [copy[i], copy[j]] = [copy[j], copy[i]];
                }
                return copy;
            }

            init(students) {
                this.resizeCanvas();
                this.students = students.filter(s => s.active && !s.excluded);
                this.phase = 'idle';
                this.phaseElapsed = 0;
                this.sparks = [];
                this.grabTarget = null;
                this.revealedWinner = null;
                this.moveDir = 0;
                this.pointerTargetX = null;
                this.clawX = this.width / 2;
                this.clawY = 66;
                this.clawOpen = 0.7;
                this.finishNotified = false;

                this.buildTokens();
                this.layoutIdlePit();
                this.emitUpdate();
                this.render();
            }

            buildTokens() {
                const accentPalette = ['#ff2a85', '#06b6d4', '#fbbf24'];
                this.tokens = this.students.map((st, i) => {
                    const imgIdx = this.cryptoRandInt(3);
                    return {
                        student: st,
                        seqNumber: i + 1,
                        imageIdx: imgIdx,
                        borderColor: accentPalette[imgIdx],
                        x: this.width / 2,
                        y: this.height * 0.7,
                        vx: 0,
                        vy: 0,
                        angle: 0,
                        vAngle: 0,
                        gridX: 0,
                        gridY: 0,
                        restX: 0,
                        restY: 0,
                        restAngle: 0,
                        zOrder: i,
                        radius: 26,
                        cardW: 110,
                        cardH: 40,
                        scale: 1,
                        morphFlip: 0,
                        nameAlpha: 1,
                        numberScale: 0,
                    };
                });
            }

            computePitRadius() {
                const n = Math.max(1, this.tokens.length);
                const base = Math.min(this.width, this.height) * (n <= 10 ? 0.088 : n <= 22 ? 0.072 : n <= 40 ? 0.058 : 0.046);
                return Math.max(18, Math.min(38, base));
            }

            computeGridPositions() {
                const n = this.tokens.length;
                if (n === 0) return;

                const padX = 28;
                const topY = 82;
                const bottomY = this.height - 26;
                const areaW = Math.max(120, this.width - padX * 2);
                const areaH = Math.max(100, bottomY - topY);

                const cols = n === 1 ? 1 : Math.max(2, Math.min(8, Math.ceil(Math.sqrt(n * (areaW / areaH)))));
                const rows = Math.ceil(n / cols);
                const cellW = areaW / cols;
                const cellH = areaH / rows;
                const tokenR = Math.max(15, Math.min(34, Math.min(cellW, cellH) * 0.31));
                const cardW = Math.max(58, Math.min(cellW - 8, 152));
                const cardH = Math.max(24, Math.min(cellH - 8, 48));

                this.tokens.forEach((t, idx) => {
                    const row = Math.floor(idx / cols);
                    const col = idx % cols;
                    const itemsInRow = (row === rows - 1 && n % cols !== 0) ? (n % cols) : cols;
                    const rowOffset = (areaW - itemsInRow * cellW) / 2;

                    t.gridX = padX + rowOffset + col * cellW + cellW / 2;
                    t.gridY = topY + row * cellH + cellH / 2;
                    t.radius = tokenR;
                    t.cardW = cardW;
                    t.cardH = cardH;
                });
            }

            assignShuffledPitTargets() {
                const n = this.tokens.length;
                if (n === 0) return;

                const pitR = this.computePitRadius();
                const minX = 46 + pitR;
                const maxX = this.width - 46 - pitR;
                const pitTopY = Math.max(120, this.height * 0.54) + pitR;
                const pitBottomY = this.height - 24 - pitR;
                const usableW = Math.max(20, maxX - minX);
                const usableH = Math.max(20, pitBottomY - pitTopY);

                const shuffledIndices = this.cryptoShuffleArray([...Array(n).keys()]);
                const zOrders = this.cryptoShuffleArray([...Array(n).keys()]);

                this.tokens.forEach((t, idx) => {
                    const slot = shuffledIndices[idx];
                    const frac = n === 1 ? 0.5 : slot / (n - 1);
                    const jitterX = (this.cryptoRandInt(100) / 100 - 0.5) * Math.min(28, usableW / Math.max(2, n));
                    const rowBand = (slot % 3) / 2;
                    const jitterY = (this.cryptoRandInt(100) / 100 - 0.5) * usableH * 0.36;

                    t.restX = Math.max(minX, Math.min(maxX, minX + frac * usableW + jitterX));
                    t.restY = Math.max(pitTopY, Math.min(pitBottomY, pitTopY + rowBand * usableH * 0.72 + jitterY));
                    t.restAngle = ((this.cryptoRandInt(100) / 100) - 0.5) * 0.45;
                    t.zOrder = zOrders[idx];
                    t.pitR = pitR;
                });

                // Relaxation passes so numbers stay clear while maintaining messy overlap feel
                const minDist = pitR * 1.45;
                for (let pass = 0; pass < 4; pass++) {
                    for (let i = 0; i < n; i++) {
                        for (let j = i + 1; j < n; j++) {
                            const a = this.tokens[i];
                            const b = this.tokens[j];
                            const dx = b.restX - a.restX;
                            const dy = b.restY - a.restY;
                            const dist = Math.hypot(dx, dy) || 1;
                            if (dist < minDist) {
                                const push = (minDist - dist) * 0.35;
                                const nx = dx / dist;
                                const ny = dy / dist;
                                a.restX = Math.max(minX, Math.min(maxX, a.restX - nx * push));
                                a.restY = Math.max(pitTopY, Math.min(pitBottomY, a.restY - ny * push));
                                b.restX = Math.max(minX, Math.min(maxX, b.restX + nx * push));
                                b.restY = Math.max(pitTopY, Math.min(pitBottomY, b.restY + ny * push));
                            }
                        }
                    }
                }
            }

            layoutIdlePit() {
                this.assignShuffledPitTargets();
                this.tokens.forEach((t) => {
                    t.x = t.restX;
                    t.y = t.restY;
                    t.angle = t.restAngle;
                    t.radius = t.pitR || this.computePitRadius();
                    t.nameAlpha = 0;
                    t.numberScale = 1;
                });
            }

            start() {
                if (this.tokens.length === 0) return;
                this.destroy();
                this.buildTokens();
                this.computeGridPositions();
                this.assignShuffledPitTargets();

                this.isRunning = true;
                this.isPaused = false;
                this.phase = 'listing';
                this.phaseElapsed = 0;
                this.flipPopPlayed = false;
                this.hidePopPlayed = false;
                this.revealWinPlayed = false;
                this.finishNotified = false;
                this.grabTarget = null;
                this.revealedWinner = null;
                this.sparks = [];
                this.clawX = this.width / 2;
                this.clawY = 66;
                this.clawOpen = 0.7;

                this.tokens.forEach((t) => {
                    t.x = t.gridX;
                    t.y = t.gridY;
                    t.angle = 0;
                    t.nameAlpha = 1;
                    t.numberScale = 0;
                    t.morphFlip = 0;
                });

                if (this.sound) this.sound.playPop(540);
                this.emitUpdate();

                this.lastTime = performance.now();
                this.loop(this.lastTime);
            }

            reshuffle() {
                if (this.phase !== 'aiming') return;
                this.assignShuffledPitTargets();
                this.phase = 'shuffling';
                this.phaseElapsed = 0;
                this.launchShufflePhysics();
                this.emitUpdate();
            }

            launchShufflePhysics() {
                const pitTopY = Math.max(120, this.height * 0.54);
                this.tokens.forEach((t) => {
                    t.vx = (this.cryptoRandInt(200) - 100) * 6.5;
                    t.vy = -180 - this.cryptoRandInt(260);
                    t.vAngle = ((this.cryptoRandInt(100) / 100) - 0.5) * 14;
                    t.radius = t.pitR || this.computePitRadius();
                    t.y = Math.min(this.height - 28 - t.radius, Math.max(pitTopY, t.y));
                });
            }

            setMoveDirection(dir) {
                this.moveDir = dir;
                if (dir !== 0) {
                    this.pointerTargetX = null;
                }
            }

            dropClaw() {
                if (this.phase !== 'aiming' || this.tokens.length === 0) return;

                // Pick closest plushie under the claw horizontally
                const pitTopY = Math.max(120, this.height * 0.54);
                let best = this.tokens[0];
                let bestScore = Infinity;

                for (const t of this.tokens) {
                    const dx = Math.abs(t.x - this.clawX);
                    const score = dx + (t.y - pitTopY) * 0.08;
                    if (score < bestScore) {
                        bestScore = score;
                        best = t;
                    }
                }

                this.grabTarget = best;
                // Truly random winner independent of whichever plushie or cosmetic number was grabbed
                if (this.students.length > 0) {
                    const winnerIdx = this.cryptoRandInt(this.students.length);
                    this.revealedWinner = this.students[winnerIdx];
                }
                this.moveDir = 0;
                this.pointerTargetX = null;
                this.phase = 'dropping';
                this.phaseElapsed = 0;
                this.clawOpen = 1.0;

                if (this.sound) this.sound.playClawDrop();
                this.emitUpdate();
            }

            restart() {
                this.destroy();
                this.init(this.students);
            }

            destroy() {
                this.isRunning = false;
                if (this.animId) {
                    cancelAnimationFrame(this.animId);
                    this.animId = null;
                }
            }

            recomputeLayoutsOnResize() {
                if (this.phase === 'idle') {
                    this.layoutIdlePit();
                } else if (this.phase === 'listing' || this.phase === 'morphing') {
                    this.computeGridPositions();
                    this.tokens.forEach((t) => {
                        t.x = t.gridX;
                        t.y = t.gridY;
                    });
                } else {
                    this.assignShuffledPitTargets();
                    this.tokens.forEach((t) => {
                        if (t !== this.grabTarget) {
                            t.x = t.restX;
                            t.y = t.restY;
                            t.radius = t.pitR || this.computePitRadius();
                        }
                    });
                }
            }

            emitUpdate() {
                if (this.updateCallback) {
                    this.updateCallback(0, 0, [], { phase: this.phase });
                }
            }

            loop(timestamp) {
                if (!this.isRunning) return;
                const dt = Math.min((timestamp - this.lastTime) / 1000, 0.05);
                this.lastTime = timestamp;

                if (!this.isPaused) {
                    this.update(dt);
                }

                this.render();

                if (this.isRunning) {
                    this.animId = requestAnimationFrame((t) => this.loop(t));
                }
            }

            update(dt) {
                this.globalTime += dt;
                this.phaseElapsed += dt;

                // Animate burst sparks
                this.sparks = this.sparks.filter((s) => {
                    s.x += s.vx * dt;
                    s.y += s.vy * dt;
                    s.vy += 320 * dt;
                    s.alpha -= dt * 1.4;
                    return s.alpha > 0;
                });

                switch (this.phase) {
                    case 'listing': {
                        const dur = 1.5;
                        const p = Math.min(1, this.phaseElapsed / dur);
                        this.tokens.forEach((t, i) => {
                            const delay = (i / Math.max(1, this.tokens.length)) * 0.35;
                            const local = Math.max(0, Math.min(1, (this.phaseElapsed - delay) / 0.25));
                            t.scale = local < 1 ? (0.4 + 0.6 * Math.sin(local * Math.PI * 0.5)) : 1;
                        });

                        if (p >= 1) {
                            this.phase = 'morphing';
                            this.phaseElapsed = 0;
                            if (this.sound) this.sound.playPop(720);
                            this.emitUpdate();
                        }
                        break;
                    }

                    case 'morphing': {
                        const dur = 2.2;
                        const p = Math.min(1, this.phaseElapsed / dur);

                        // Subphase 1 (0 -> 0.5): Flip name card into Meme Image + Name + Number
                        // Subphase 2 (0.5 -> 1.0): Hide Name leaving Meme Image + Sequential Number
                        if (p < 0.5) {
                            const sub = p / 0.5;
                            this.tokens.forEach((t) => {
                                t.morphFlip = sub;
                                t.nameAlpha = 1;
                                t.numberScale = sub > 0.45 ? Math.min(1, (sub - 0.45) / 0.55) : 0;
                            });
                        } else {
                            if (!this.hidePopPlayed) {
                                this.hidePopPlayed = true;
                                if (this.sound) this.sound.playPop(920);
                            }
                            const sub = (p - 0.5) / 0.5;
                            this.tokens.forEach((t) => {
                                t.morphFlip = 1;
                                t.nameAlpha = Math.max(0, 1 - sub * 1.6);
                                t.numberScale = 1 + Math.sin(sub * Math.PI) * 0.18;
                            });
                        }

                        if (p >= 1) {
                            this.phase = 'shuffling';
                            this.phaseElapsed = 0;
                            this.launchShufflePhysics();
                            this.emitUpdate();
                        }
                        break;
                    }

                    case 'shuffling': {
                        const dur = 1.9;
                        const p = Math.min(1, this.phaseElapsed / dur);
                        const pitR = this.computePitRadius();
                        const minX = 46 + pitR;
                        const maxX = this.width - 46 - pitR;
                        const pitTopY = Math.max(120, this.height * 0.54) + pitR;
                        const pitBottomY = this.height - 24 - pitR;

                        this.shuffleTickCooldown -= dt;
                        if (p < 0.72 && this.shuffleTickCooldown <= 0) {
                            this.shuffleTickCooldown = 0.13;
                            if (this.sound) this.sound.playShuffleTick();
                        }

                        if (p < 0.65) {
                            // Wild tumbling inside pit
                            const swirl = Math.sin(this.globalTime * 14) * 520;
                            this.tokens.forEach((t) => {
                                t.vy += 980 * dt;
                                t.vx += (swirl * 0.35) * dt;
                                t.x += t.vx * dt;
                                t.y += t.vy * dt;
                                t.angle += t.vAngle * dt;

                                if (t.x < minX) {
                                    t.x = minX;
                                    t.vx = Math.abs(t.vx) * 0.85 + 80;
                                } else if (t.x > maxX) {
                                    t.x = maxX;
                                    t.vx = -Math.abs(t.vx) * 0.85 - 80;
                                }
                                if (t.y < pitTopY) {
                                    t.y = pitTopY;
                                    t.vy = Math.abs(t.vy) * 0.65;
                                } else if (t.y > pitBottomY) {
                                    t.y = pitBottomY;
                                    t.vy = -Math.abs(t.vy) * 0.72 - 110;
                                }
                            });
                        } else {
                            // Spring settle to randomized resting targets
                            const easeRate = 1 - Math.pow(0.001, dt);
                            this.tokens.forEach((t) => {
                                t.x += (t.restX - t.x) * Math.min(1, easeRate * 1.8);
                                t.y += (t.restY - t.y) * Math.min(1, easeRate * 1.8);
                                t.angle += (t.restAngle - t.angle) * Math.min(1, easeRate * 1.8);
                            });
                        }

                        if (p >= 1) {
                            this.tokens.forEach((t) => {
                                t.x = t.restX;
                                t.y = t.restY;
                                t.angle = t.restAngle;
                                t.numberScale = 1;
                            });
                            this.phase = 'aiming';
                            this.phaseElapsed = 0;
                            if (this.sound) this.sound.playBeep(true);
                            this.emitUpdate();
                        }
                        break;
                    }

                    case 'aiming': {
                        const speed = 460;
                        if (this.moveDir !== 0) {
                            this.clawX += this.moveDir * speed * dt;
                        } else if (this.pointerTargetX !== null) {
                            const dx = this.pointerTargetX - this.clawX;
                            if (Math.abs(dx) < 3) {
                                this.clawX = this.pointerTargetX;
                                this.pointerTargetX = null;
                            } else {
                                this.clawX += Math.sign(dx) * Math.min(Math.abs(dx), speed * 1.35 * dt);
                            }
                        }
                        this.clawX = Math.max(52, Math.min(this.width - 52, this.clawX));
                        this.clawY = 66 + Math.sin(this.globalTime * 3) * 2;
                        this.clawOpen = 0.72 + Math.sin(this.globalTime * 4) * 0.06;
                        break;
                    }

                    case 'dropping': {
                        if (!this.grabTarget) {
                            this.phase = 'aiming';
                            break;
                        }
                        const targetX = this.grabTarget.x;
                        const targetY = this.grabTarget.y - this.grabTarget.radius * 0.45;
                        const alignDx = targetX - this.clawX;
                        this.clawX += alignDx * Math.min(1, dt * 10);

                        this.clawY += 340 * dt;
                        this.clawOpen = Math.min(1.0, this.clawOpen + dt * 2.5);

                        if (this.clawY >= targetY) {
                            this.clawY = targetY;
                            this.clawX = targetX;
                            this.phase = 'clamping';
                            this.phaseElapsed = 0;

                            // Push immediate neighbors slightly for tactile feedback
                            this.tokens.forEach((t) => {
                                if (t !== this.grabTarget) {
                                    const d = Math.hypot(t.x - targetX, t.y - this.grabTarget.y);
                                    if (d < t.radius * 2.6 && d > 0) {
                                        t.x += ((t.x - targetX) / d) * 6;
                                    }
                                }
                            });

                            if (this.sound) this.sound.playClawClamp();
                            this.emitUpdate();
                        }
                        break;
                    }

                    case 'clamping': {
                        const dur = 0.32;
                        const p = Math.min(1, this.phaseElapsed / dur);
                        this.clawOpen = Math.max(0.15, 1.0 - p * 0.85);
                        if (p >= 1) {
                            this.phase = 'lifting';
                            this.phaseElapsed = 0;
                            if (this.sound) this.sound.playClawLift();
                            this.emitUpdate();
                        }
                        break;
                    }

                    case 'lifting': {
                        const liftStopY = 92;
                        this.clawY -= 240 * dt;
                        if (this.grabTarget) {
                            this.grabTarget.x = this.clawX + Math.sin(this.globalTime * 10) * 3;
                            this.grabTarget.y = this.clawY + this.grabTarget.radius * 0.72;
                            this.grabTarget.angle = Math.sin(this.globalTime * 10) * 0.1;
                        }

                        if (this.clawY <= liftStopY) {
                            this.clawY = liftStopY;
                            this.phase = 'revealing';
                            this.phaseElapsed = 0;
                            this.emitUpdate();
                        }
                        break;
                    }

                    case 'revealing': {
                        const dur = 1.25;
                        const p = Math.min(1, this.phaseElapsed / dur);
                        if (this.grabTarget) {
                            const cx = this.width / 2;
                            const cy = this.height * 0.45;
                            this.grabTarget.x += (cx - this.grabTarget.x) * Math.min(1, dt * 7);
                            this.grabTarget.y += (cy - this.grabTarget.y) * Math.min(1, dt * 7);
                            this.grabTarget.angle = p < 0.3 ? Math.sin(this.globalTime * 35) * 0.14 : 0;

                            if (p >= 0.3 && !this.revealWinPlayed) {
                                this.revealWinPlayed = true;
                                if (this.sound) this.sound.playVictoryFanfare();
                                const colors = ['#ec4899', '#fbbf24', '#06b6d4', '#ffffff'];
                                for (let i = 0; i < 48; i++) {
                                    const ang = Math.random() * Math.PI * 2;
                                    const spd = 120 + Math.random() * 240;
                                    this.sparks.push({
                                        x: cx,
                                        y: cy,
                                        vx: Math.cos(ang) * spd,
                                        vy: Math.sin(ang) * spd - 60,
                                        color: colors[i % colors.length],
                                        size: 3 + Math.random() * 4,
                                        alpha: 1,
                                    });
                                }
                            }
                        }

                        if (p >= 1 && !this.finishNotified) {
                            this.finishNotified = true;
                            this.destroy();
                            if (this.finishCallback && this.grabTarget) {
                                const target = this.grabTarget;
                                const winnerStudent = this.revealedWinner || target.student;
                                const winnerPayload = {
                                    ...winnerStudent,
                                    imageUrl: this.imageUrls[target.imageIdx],
                                    seqNumber: target.seqNumber,
                                    winMessage: `Đã được cần gắp may mắn chọn trúng! (Thú gắp số #${target.seqNumber})`,
                                };
                                this.finishCallback(winnerPayload, [winnerPayload]);
                            }
                        }
                        break;
                    }
                }
            }

            render() {
                const ctx = this.ctx;
                const w = this.width;
                const h = this.height;
                ctx.clearRect(0, 0, w, h);

                // 1. Arcade Interior Backdrop
                const bgGrad = ctx.createLinearGradient(0, 0, 0, h);
                bgGrad.addColorStop(0, '#090b14');
                bgGrad.addColorStop(0.6, '#11162a');
                bgGrad.addColorStop(1, '#080b14');
                ctx.fillStyle = bgGrad;
                ctx.fillRect(0, 0, w, h);

                // Subtle neon cyber grid in cabinet background
                ctx.save();
                ctx.strokeStyle = 'rgba(255, 42, 133, 0.06)';
                ctx.lineWidth = 1;
                for (let gx = 0; gx < w; gx += 42) {
                    ctx.beginPath();
                    ctx.moveTo(gx, 38);
                    ctx.lineTo(gx, h - 18);
                    ctx.stroke();
                }
                for (let gy = 38; gy < h - 18; gy += 42) {
                    ctx.beginPath();
                    ctx.moveTo(0, gy);
                    ctx.lineTo(w, gy);
                    ctx.stroke();
                }
                ctx.restore();

                // 2. Plushie Pit Floor / Box Zone (during idle, shuffling, aiming, grab phases)
                const pitTopY = Math.max(120, h * 0.54);
                if (['idle', 'shuffling', 'aiming', 'dropping', 'clamping', 'lifting', 'revealing'].includes(this.phase)) {
                    ctx.save();
                    const pitGrad = ctx.createLinearGradient(0, pitTopY, 0, h);
                    pitGrad.addColorStop(0, 'rgba(6, 182, 212, 0.06)');
                    pitGrad.addColorStop(1, 'rgba(255, 42, 133, 0.14)');
                    ctx.fillStyle = pitGrad;
                    ctx.fillRect(24, pitTopY, w - 48, h - pitTopY - 16);

                    // Box rim
                    ctx.strokeStyle = 'rgba(6, 182, 212, 0.35)';
                    ctx.lineWidth = 2;
                    this.roundRect(ctx, 24, pitTopY, w - 48, h - pitTopY - 16, 14, false, true);
                    ctx.restore();
                }

                // 3. Laser Aim Line + Highlight Closest Token when aiming
                let aimedToken = null;
                if (this.phase === 'aiming' && this.tokens.length > 0) {
                    let bestScore = Infinity;
                    for (const t of this.tokens) {
                        const dx = Math.abs(t.x - this.clawX);
                        const score = dx + (t.y - pitTopY) * 0.08;
                        if (score < bestScore) {
                            bestScore = score;
                            aimedToken = t;
                        }
                    }

                    ctx.save();
                    ctx.strokeStyle = 'rgba(255, 42, 133, 0.45)';
                    ctx.setLineDash([5, 5]);
                    ctx.lineWidth = 2;
                    ctx.beginPath();
                    ctx.moveTo(this.clawX, this.clawY + 18);
                    ctx.lineTo(this.clawX, aimedToken ? aimedToken.y : h - 22);
                    ctx.stroke();
                    ctx.restore();
                }

                // 4. Draw Tokens according to active phase
                if (this.tokens.length === 0) {
                    ctx.save();
                    ctx.fillStyle = '#94a3b8';
                    ctx.font = 'bold 14px sans-serif';
                    ctx.textAlign = 'center';
                    ctx.fillText('Hãy nhập danh sách học sinh để bắt đầu chơi Gắp Thú!', w / 2, h / 2);
                    ctx.restore();
                } else if (this.phase === 'listing') {
                    this.tokens.forEach((t) => this.drawNameCard(ctx, t));
                } else if (this.phase === 'morphing') {
                    this.tokens.forEach((t) => {
                        if (t.morphFlip < 0.25) {
                            this.drawNameCard(ctx, t, Math.max(0.05, Math.abs(Math.cos(t.morphFlip * 2 * Math.PI))));
                        } else {
                            const flipScale = t.morphFlip < 0.5
                                ? Math.max(0.05, Math.abs(Math.cos(t.morphFlip * 2 * Math.PI)))
                                : 1;
                            this.drawPlushToken(ctx, t, flipScale, false);
                        }
                    });
                } else {
                    const ordered = [...this.tokens]
                        .filter((t) => !(this.phase === 'revealing' && t === this.grabTarget))
                        .sort((a, b) => a.zOrder - b.zOrder);

                    ordered.forEach((t) => {
                        const isAimed = (t === aimedToken);
                        this.drawPlushToken(ctx, t, 1, isAimed);
                    });
                }

                // 5. Mechanical Rail & Claw Gantry (Always visible for arcade identity)
                this.drawClawAssembly(ctx, w);

                // 6. Phase 5 Reveal Spotlight Overlay
                if (this.phase === 'revealing' && this.grabTarget) {
                    this.drawRevealSpotlight(ctx, w, h, this.grabTarget);
                }

                // 7. Sparks Overlay
                ctx.save();
                this.sparks.forEach((s) => {
                    ctx.globalAlpha = Math.max(0, s.alpha);
                    ctx.fillStyle = s.color;
                    ctx.beginPath();
                    ctx.arc(s.x, s.y, s.size, 0, Math.PI * 2);
                    ctx.fill();
                });
                ctx.restore();

                // 8. Arcade Cabinet Outer Trim + Glass Reflection + Status Pill
                this.drawCabinetOverlay(ctx, w, h);
            }

            drawNameCard(ctx, t, scaleX = 1) {
                ctx.save();
                ctx.translate(t.gridX, t.gridY);
                ctx.scale(scaleX * t.scale, t.scale);

                const cw = t.cardW;
                const ch = t.cardH;

                ctx.fillStyle = '#15192b';
                ctx.strokeStyle = 'rgba(255, 42, 133, 0.7)';
                ctx.lineWidth = 1.5;
                this.roundRect(ctx, -cw / 2, -ch / 2, cw, ch, 10, true, true);

                ctx.fillStyle = '#ffffff';
                const fontSize = cw < 85 ? 10 : 12;
                ctx.font = `bold ${fontSize}px sans-serif`;
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillText(this.fitText(ctx, t.student.name, cw - 14), 0, 1);

                ctx.restore();
            }

            drawPlushToken(ctx, t, scaleX = 1, isHighlighted = false) {
                ctx.save();
                ctx.translate(t.x, t.y);
                ctx.rotate(t.angle);
                ctx.scale(scaleX * t.scale, t.scale);

                const r = t.radius;

                // Highlight ring when targeted by claw
                if (isHighlighted) {
                    ctx.save();
                    ctx.strokeStyle = '#ff2a85';
                    ctx.lineWidth = 3;
                    ctx.shadowColor = '#ff2a85';
                    ctx.shadowBlur = 14;
                    ctx.beginPath();
                    ctx.arc(0, 0, r + 5, 0, Math.PI * 2);
                    ctx.stroke();
                    ctx.restore();
                }

                // Soft drop shadow
                ctx.fillStyle = 'rgba(0, 0, 0, 0.45)';
                ctx.beginPath();
                ctx.arc(2, 4, r, 0, Math.PI * 2);
                ctx.fill();

                // Clipped Circular Meme Plushie Image
                const img = this.images[t.imageIdx];
                ctx.save();
                ctx.beginPath();
                ctx.arc(0, 0, r, 0, Math.PI * 2);
                ctx.clip();

                if (img && img._loaded && img.naturalWidth > 0) {
                    const sSize = Math.min(img.naturalWidth, img.naturalHeight);
                    const sx = (img.naturalWidth - sSize) / 2;
                    const sy = (img.naturalHeight - sSize) / 2;
                    ctx.drawImage(img, sx, sy, sSize, sSize, -r, -r, r * 2, r * 2);
                } else {
                    ctx.fillStyle = '#1f2937';
                    ctx.fillRect(-r, -r, r * 2, r * 2);
                }
                ctx.restore();

                // Neon ring border
                ctx.strokeStyle = isHighlighted ? '#ffffff' : t.borderColor;
                ctx.lineWidth = isHighlighted ? 3 : 2;
                ctx.beginPath();
                ctx.arc(0, 0, r, 0, Math.PI * 2);
                ctx.stroke();

                // Number Pill ON TOP of the image ("có thêm số ở trên hình")
                if (t.numberScale > 0.05) {
                    ctx.save();
                    const ns = t.numberScale;
                    ctx.translate(0, -r + 2);
                    ctx.scale(ns, ns);

                    const label = String(t.seqNumber);
                    const fontSize = r <= 20 ? 9 : 11;
                    ctx.font = `900 ${fontSize}px sans-serif`;
                    const bw = Math.max(18, ctx.measureText(label).width + 10);
                    const bh = fontSize + 6;

                    ctx.fillStyle = '#090b14';
                    ctx.strokeStyle = isHighlighted ? '#fbbf24' : '#ff2a85';
                    ctx.lineWidth = 1.5;
                    this.roundRect(ctx, -bw / 2, -bh / 2, bw, bh, 7, true, true);

                    ctx.fillStyle = isHighlighted ? '#fde047' : '#ffffff';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    ctx.fillText(label, 0, 0.5);
                    ctx.restore();
                }

                // Visible Student Name Pill during first half of Morph (before hidden!)
                if (t.nameAlpha > 0.02) {
                    ctx.save();
                    ctx.globalAlpha = t.nameAlpha;
                    ctx.font = 'bold 10px sans-serif';
                    const txt = this.fitText(ctx, t.student.name, Math.max(70, r * 2.6));
                    const tw = Math.max(44, ctx.measureText(txt).width + 12);

                    ctx.fillStyle = 'rgba(9, 11, 20, 0.92)';
                    ctx.strokeStyle = 'rgba(255, 255, 255, 0.25)';
                    ctx.lineWidth = 1;
                    this.roundRect(ctx, -tw / 2, r + 3, tw, 16, 7, true, true);

                    ctx.fillStyle = '#ffffff';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    ctx.fillText(txt, 0, r + 11.5);
                    ctx.restore();
                }

                ctx.restore();
            }

            drawClawAssembly(ctx, w) {
                ctx.save();

                // Top Gantry Track Rail
                ctx.fillStyle = '#181c2e';
                ctx.fillRect(0, 0, w, 34);
                ctx.strokeStyle = 'rgba(255, 42, 133, 0.5)';
                ctx.lineWidth = 2;
                ctx.beginPath();
                ctx.moveTo(0, 34);
                ctx.lineTo(w, 34);
                ctx.stroke();

                // Track slots
                ctx.fillStyle = 'rgba(255, 255, 255, 0.1)';
                for (let sx = 24; sx < w - 24; sx += 28) {
                    ctx.fillRect(sx, 14, 14, 5);
                }

                // Motorized Trolley Box
                ctx.fillStyle = '#272c47';
                ctx.strokeStyle = '#ff2a85';
                ctx.lineWidth = 2;
                this.roundRect(ctx, this.clawX - 24, 6, 48, 24, 6, true, true);

                // Trolley Status LED
                ctx.fillStyle = this.phase === 'aiming' ? '#22d3ee' : '#ff2a85';
                ctx.beginPath();
                ctx.arc(this.clawX, 18, 4.5, 0, Math.PI * 2);
                ctx.fill();

                // Steel Suspension Cable
                ctx.strokeStyle = '#cbd5e1';
                ctx.lineWidth = 2.5;
                ctx.beginPath();
                ctx.moveTo(this.clawX, 30);
                ctx.lineTo(this.clawX, this.clawY - 8);
                ctx.stroke();

                // Articulated Mechanical Claw Prongs
                ctx.translate(this.clawX, this.clawY);
                const openAngle = 0.25 + this.clawOpen * 0.62;

                [-1, 1].forEach((side) => {
                    ctx.save();
                    ctx.scale(side, 1);
                    ctx.rotate(openAngle);

                    ctx.strokeStyle = '#e2e8f0';
                    ctx.lineWidth = 4;
                    ctx.lineCap = 'round';
                    ctx.lineJoin = 'round';
                    ctx.beginPath();
                    ctx.moveTo(0, 0);
                    ctx.lineTo(14, 14);
                    ctx.lineTo(6, 28);
                    ctx.stroke();

                    // Claw tip rubber pad
                    ctx.fillStyle = '#ff2a85';
                    ctx.beginPath();
                    ctx.arc(6, 28, 3, 0, Math.PI * 2);
                    ctx.fill();
                    ctx.restore();
                });

                // Center Claw Pivot Hub
                ctx.fillStyle = '#1e293b';
                ctx.strokeStyle = '#38bdf8';
                ctx.lineWidth = 2;
                ctx.beginPath();
                ctx.arc(0, -2, 8, 0, Math.PI * 2);
                ctx.fill();
                ctx.stroke();

                ctx.restore();
            }

            drawRevealSpotlight(ctx, w, h, target) {
                ctx.save();
                ctx.fillStyle = 'rgba(6, 7, 13, 0.72)';
                ctx.fillRect(0, 0, w, h);

                const cx = target.x;
                const cy = target.y;
                const p = Math.min(1, this.phaseElapsed / 1.25);

                // Rotating sunburst light rays behind prize
                ctx.save();
                ctx.translate(cx, cy);
                ctx.rotate(this.globalTime * 0.9);
                for (let i = 0; i < 12; i++) {
                    ctx.rotate((Math.PI * 2) / 12);
                    ctx.fillStyle = i % 2 === 0 ? 'rgba(255, 42, 133, 0.16)' : 'rgba(251, 191, 36, 0.14)';
                    ctx.beginPath();
                    ctx.moveTo(0, 0);
                    ctx.lineTo(-22, -260);
                    ctx.lineTo(22, -260);
                    ctx.closePath();
                    ctx.fill();
                }
                ctx.restore();

                // Zoomed caught plushie token
                const bigRadius = Math.min(72, h * 0.17) * Math.min(1, 0.55 + p * 0.9);
                const previewToken = {
                    ...target,
                    radius: bigRadius,
                    angle: target.angle,
                    nameAlpha: 0,
                    numberScale: 1.15,
                    scale: 1,
                };
                this.drawPlushToken(ctx, previewToken, 1, true);

                // Dramatic Name Reveal Banner once unlocked (p >= 0.3)
                if (p >= 0.28) {
                    const revealScale = Math.min(1, (p - 0.28) / 0.2);
                    ctx.save();
                    ctx.translate(cx, cy + bigRadius + 34);
                    ctx.scale(revealScale, revealScale);

                    const winnerStudent = this.revealedWinner || target.student;
                    const nameText = winnerStudent.name;
                    ctx.font = '900 20px sans-serif';
                    const bw = Math.max(200, ctx.measureText(nameText).width + 44);

                    ctx.fillStyle = '#0f1221';
                    ctx.strokeStyle = '#ff2a85';
                    ctx.lineWidth = 2.5;
                    ctx.shadowColor = 'rgba(255, 42, 133, 0.7)';
                    ctx.shadowBlur = 18;
                    this.roundRect(ctx, -bw / 2, -22, bw, 44, 14, true, true);

                    ctx.shadowBlur = 0;
                    ctx.fillStyle = '#fde047';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    ctx.fillText(nameText, 0, 1);
                    ctx.restore();
                }

                ctx.restore();
            }

            drawCabinetOverlay(ctx, w, h) {
                ctx.save();

                // Diagonal Glass Reflection Sheen
                const sheen = ctx.createLinearGradient(0, 0, w * 0.45, h * 0.8);
                sheen.addColorStop(0, 'rgba(255, 255, 255, 0.04)');
                sheen.addColorStop(0.5, 'rgba(255, 255, 255, 0.0)');
                ctx.fillStyle = sheen;
                ctx.fillRect(0, 34, w, h - 34);

                // Phase Floating Instruction Banner
                const msgMap = {
                    idle: this.tokens.length > 0 ? 'Nhấn "Bắt đầu Gắp Thú" để hiển thị danh sách & chơi!' : '',
                    listing: '1. Danh sách tham gia',
                    morphing: this.phaseElapsed < 1.1 ? '2. Biến hình thành thú bông ngẫu nhiên' : '3. Ẩn tên & đánh số thứ tự',
                    shuffling: '4. Đang xáo trộn ngẫu nhiên trong hộp...',
                    aiming: '5. Điều khiển cần gắp (◀ ▶ hoặc Click) & Thả để chọn!',
                };
                const bannerMsg = msgMap[this.phase];
                if (bannerMsg) {
                    ctx.font = 'bold 11px sans-serif';
                    const tw = ctx.measureText(bannerMsg).width + 26;
                    ctx.fillStyle = 'rgba(9, 11, 20, 0.82)';
                    ctx.strokeStyle = 'rgba(255, 42, 133, 0.45)';
                    ctx.lineWidth = 1;
                    this.roundRect(ctx, (w - tw) / 2, 42, tw, 24, 12, true, true);

                    ctx.fillStyle = '#f8fafc';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    ctx.fillText(bannerMsg, w / 2, 54.5);
                }

                ctx.restore();
            }

            fitText(ctx, text, maxW) {
                if (ctx.measureText(text).width <= maxW) return text;
                let trimmed = text;
                while (trimmed.length > 1 && ctx.measureText(trimmed + '…').width > maxW) {
                    trimmed = trimmed.slice(0, -1);
                }
                return trimmed + '…';
            }

            roundRect(ctx, x, y, width, height, radius, fill, stroke) {
                ctx.beginPath();
                ctx.moveTo(x + radius, y);
                ctx.lineTo(x + width - radius, y);
                ctx.quadraticCurveTo(x + width, y, x + width, y + radius);
                ctx.lineTo(x + width, y + height - radius);
                ctx.quadraticCurveTo(x + width, y + height, x + width - radius, y + height);
                ctx.lineTo(x + radius, y + height);
                ctx.quadraticCurveTo(x, y + height, x, y + height - radius);
                ctx.lineTo(x, y + radius);
                ctx.quadraticCurveTo(x, y, x + radius, y);
                ctx.closePath();
                if (fill) ctx.fill();
                if (stroke) ctx.stroke();
            }
        }

        GameRegistry.register('claw-machine', {
            title: 'Gắp Thú',
            icon: '🧸',
            status: 'ready'
        }, ClawMachineGame);

        /**
         * ============================================================
         * GAME #3: DEEP-SEA FISHING ENGINE (Câu Cá - Hold Power & Deep Abyss)
         * ============================================================
         */
        class FishingGame extends BasePickerGame {
            constructor(canvas, options = {}) {
                super(canvas, options);
                this.students = [];
                this.duration = 15;
                this.phase = 'idle'; // idle | charging | casting | sinking | biting | done
                this.phaseElapsed = 0;
                this.sinkElapsed = 0;
                this.globalTime = 0;
                this.animId = null;
                this.lastTime = 0;
                this.lastUiUpdateTime = 0;

                // Power cast & camera depth state
                this.chargePower = 0;
                this.chargeDir = 1;
                this.castPower = 0.65;
                this.cameraWorldY = 0;
                this.maxWorldY = 2000;
                this.maxDepthMeters = 150;
                this.depthMeters = 0;
                this.isPointerHolding = false;

                // World entities
                this.fishes = [];
                this.bubbles = [];
                this.plankton = [];
                this.droplets = [];
                this.biteRings = [];
                this.winner = null;
                this.winnerFish = null;
                this.landingX = 360;
                this.hookX = 360;
                this.hookScreenY = 160;
                this.castStartX = 120;
                this.castStartY = 80;
                this.castPosX = 120;
                this.castPosY = 80;
                this.finishNotified = false;

                const rawFishList = options.fishImages || [
                    { url: '/images/fishing/fish-1-catfish.png', facing: 1 },
                    { url: '/images/fishing/fish-2-purple.png', facing: -1 },
                    { url: '/images/fishing/fish-3-yellow.png', facing: -1 },
                    { url: '/images/fishing/fish-4-pink.png', facing: -1 },
                    { url: '/images/fishing/fish-5-green.png', facing: -1 },
                    { url: '/images/fishing/fish-6-blue.png', facing: -1 },
                    { url: '/images/fishing/fish-7-shark.png', facing: -1 },
                ];

                this.fishSprites = rawFishList.map((cfg) => {
                    const img = new Image();
                    const sprite = {
                        url: cfg.url,
                        facing: cfg.facing || -1,
                        img,
                        loaded: false,
                    };
                    img.onload = () => {
                        sprite.loaded = true;
                    };
                    img.src = cfg.url;
                    return sprite;
                });

                this.bindEvents();
            }

            bindEvents() {
                this.resizeCanvas();

                this.boundResize = () => {
                    this.resizeCanvas();
                    this.render();
                };

                this.boundPointerDown = (e) => {
                    if (e.button !== undefined && e.button !== 0) return;
                    if (this.phase === 'idle') {
                        this.isPointerHolding = true;
                        this.startCharge();
                    }
                };

                this.boundPointerUp = () => {
                    if (this.isPointerHolding) {
                        this.isPointerHolding = false;
                        this.releaseCast();
                    }
                };

                window.addEventListener('resize', this.boundResize);
                this.canvas.addEventListener('pointerdown', this.boundPointerDown);
                window.addEventListener('pointerup', this.boundPointerUp);
                window.addEventListener('pointercancel', this.boundPointerUp);
            }

            dispose() {
                this.destroy();
                if (this.boundResize) window.removeEventListener('resize', this.boundResize);
                if (this.boundPointerDown) this.canvas.removeEventListener('pointerdown', this.boundPointerDown);
                if (this.boundPointerUp) {
                    window.removeEventListener('pointerup', this.boundPointerUp);
                    window.removeEventListener('pointercancel', this.boundPointerUp);
                }
            }

            resizeCanvas() {
                const rect = this.canvas.getBoundingClientRect();
                const dpr = window.devicePixelRatio || 1;
                this.width = Math.max(300, rect.width);
                this.height = Math.max(240, rect.height);

                this.canvas.width = Math.floor(this.width * dpr);
                this.canvas.height = Math.floor(this.height * dpr);

                this.ctx.resetTransform?.();
                this.ctx.scale(dpr, dpr);
            }

            setDuration(seconds) {
                this.duration = Math.max(3, Number(seconds) || 15);
                this.notifyUi(true);
            }

            cryptoRandInt(max) {
                if (max <= 1) return 0;
                const arr = new Uint32Array(1);
                window.crypto.getRandomValues(arr);
                return arr[0] % max;
            }

            cryptoShuffleArray(arr) {
                const copy = [...arr];
                for (let i = copy.length - 1; i > 0; i--) {
                    const j = this.cryptoRandInt(i + 1);
                    [copy[i], copy[j]] = [copy[j], copy[i]];
                }
                return copy;
            }

            getSurfaceY() {
                return Math.round(this.height * 0.32);
            }

            init(students, config = {}) {
                this.resizeCanvas();
                this.students = students.filter(s => s.active && !s.excluded);
                this.duration = Math.max(3, config.duration || this.duration || 15);
                this.phase = 'idle';
                this.phaseElapsed = 0;
                this.sinkElapsed = 0;
                this.chargePower = 0;
                this.chargeDir = 1;
                this.castPower = 0.65;
                this.cameraWorldY = 0;
                this.depthMeters = 0;
                this.maxWorldY = Math.max(900, this.duration * 135);
                this.maxDepthMeters = Math.round(70 + this.duration * 3.5);
                this.isPointerHolding = false;
                this.finishNotified = false;
                this.droplets = [];
                this.biteRings = [];

                const surfaceY = this.getSurfaceY();
                this.landingX = this.width * 0.56;
                this.hookX = this.landingX;
                this.hookScreenY = surfaceY;

                // Cryptographically fair random student selection for the final catch
                if (this.students.length > 0) {
                    const winIdx = this.cryptoRandInt(this.students.length);
                    this.winner = this.students[winIdx];
                } else {
                    this.winner = null;
                }

                // Populate underwater fish sprites across depths using uploaded sprites & student names
                const shuffledStudents = this.students.length > 0
                    ? this.cryptoShuffleArray(this.students)
                    : [{ id: 0, name: 'Cá May Mắn' }];

                this.fishes = [];
                const totalFishCount = Math.max(18, Math.min(34, Math.max(shuffledStudents.length, 12) + 8));
                const maxSpawnWorldY = this.maxWorldY + this.height * 0.9;

                for (let i = 0; i < totalFishCount; i++) {
                    const student = shuffledStudents[i % shuffledStudents.length];
                    const sprite = this.fishSprites[i % this.fishSprites.length];
                    const dir = (i % 2 === 0) ? 1 : -1;
                    const worldY = (i < 4)
                        ? surfaceY + 48 + i * ((this.height - surfaceY - 70) / 4.2)
                        : surfaceY + 60 + ((i - 3) / Math.max(1, totalFishCount - 3)) * (maxSpawnWorldY - surfaceY - 90);
                    const isMemeLarge = sprite.url.includes('catfish') || sprite.url.includes('shark');
                    const baseSize = isMemeLarge ? (80 + Math.random() * 24) : (62 + Math.random() * 22);

                    this.fishes.push({
                        student,
                        sprite,
                        dir,
                        worldX: Math.random() * this.width,
                        worldY,
                        baseWorldY: worldY,
                        speed: 38 + Math.random() * 58,
                        baseWidth: baseSize,
                        bobPhase: Math.random() * Math.PI * 2,
                        bobAmp: 4 + Math.random() * 7,
                        isWinnerFish: false,
                    });
                }

                // Prepare dedicated winner fish that swims in smoothly to bite right as sinking ends
                const winSpriteIdx = this.cryptoRandInt(this.fishSprites.length);
                const winSprite = this.fishSprites[winSpriteIdx];
                const finalHookScreenY = this.height * 0.56;
                const biteWorldY = this.maxWorldY + finalHookScreenY;
                const winIsMeme = winSprite.url.includes('catfish') || winSprite.url.includes('shark');
                const approachDir = this.cryptoRandInt(2) === 0 ? 1 : -1;

                this.winnerFish = {
                    student: this.winner || { id: 0, name: 'Người Chiến Thắng' },
                    sprite: winSprite,
                    dir: approachDir,
                    worldX: approachDir > 0 ? -120 : this.width + 120,
                    worldY: biteWorldY,
                    baseWorldY: biteWorldY,
                    speed: 0,
                    baseWidth: winIsMeme ? 96 : 82,
                    bobPhase: 0,
                    bobAmp: 4,
                    isWinnerFish: true,
                    approachDir,
                };

                // Ambient rising water bubbles
                this.bubbles = [];
                for (let i = 0; i < 36; i++) {
                    this.bubbles.push({
                        x: Math.random() * this.width,
                        y: surfaceY + Math.random() * (this.height - surfaceY),
                        r: 1.5 + Math.random() * 3.5,
                        vy: 28 + Math.random() * 44,
                        opacity: 0.18 + Math.random() * 0.35,
                    });
                }

                // Deep-sea bioluminescent plankton specks
                this.plankton = [];
                for (let i = 0; i < 42; i++) {
                    this.plankton.push({
                        x: Math.random() * this.width,
                        y: Math.random() * this.height,
                        r: 1 + Math.random() * 2.2,
                        phase: Math.random() * Math.PI * 2,
                        color: i % 3 === 0 ? '#38bdf8' : (i % 3 === 1 ? '#f472b6' : '#a7f3d0'),
                    });
                }

                this.notifyUi(true);
                this.startLoop();
            }

            startLoop() {
                this.isRunning = true;
                this.isPaused = false;
                if (this.animId) {
                    cancelAnimationFrame(this.animId);
                    this.animId = null;
                }
                this.lastTime = performance.now();
                this.loop(this.lastTime);
            }

            start() {
                if (this.phase === 'idle') {
                    this.startCharge();
                }
            }

            startCharge() {
                if (this.phase !== 'idle' || this.students.length === 0) return;
                this.phase = 'charging';
                this.phaseElapsed = 0;
                this.chargePower = 0.12;
                this.chargeDir = 1;
                if (this.sound) this.sound.init();
                this.notifyUi(true);
            }

            releaseCast() {
                if (this.phase !== 'charging') return;

                this.castPower = Math.max(0.25, Math.min(1.0, this.chargePower));
                this.maxDepthMeters = Math.round(55 + this.castPower * 125 + this.duration * 2.5);
                this.maxWorldY = Math.max(900, this.duration * (120 + this.castPower * 45));

                // Re-place fishes evenly along updated maxWorldY depth span
                const surfaceY = this.getSurfaceY();
                const maxSpawnWorldY = this.maxWorldY + this.height * 0.85;
                this.fishes.forEach((f, i) => {
                    if (i >= 4) {
                        f.worldY = surfaceY + 70 + ((i - 3) / Math.max(1, this.fishes.length - 3)) * (maxSpawnWorldY - surfaceY - 100);
                        f.baseWorldY = f.worldY;
                    }
                });

                const finalHookScreenY = this.height * 0.56;
                if (this.winnerFish) {
                    this.winnerFish.baseWorldY = this.maxWorldY + finalHookScreenY;
                    this.winnerFish.worldY = this.winnerFish.baseWorldY;
                }

                // Calculate launch arc from bent rod tip -> water landing X
                const rodTip = this.getRodTipPosition(this.castPower);
                this.castStartX = rodTip.x;
                this.castStartY = rodTip.y;
                this.castPosX = rodTip.x;
                this.castPosY = rodTip.y;
                this.landingX = this.width * (0.38 + this.castPower * 0.46);
                this.hookX = this.landingX;

                if (this.winnerFish) {
                    this.winnerFish.worldX = this.winnerFish.approachDir > 0 ? -120 : this.width + 120;
                }

                this.phase = 'casting';
                this.phaseElapsed = 0;
                if (this.sound) {
                    this.sound.playCastWhoosh();
                }
                this.notifyUi(true);
            }

            getRodTipPosition(bendPower = 0) {
                const boatX = this.width * 0.14;
                const surfaceY = this.getSurfaceY();
                const rodBaseX = boatX + 18;
                const rodBaseY = surfaceY - 30;
                const tipX = rodBaseX + 54 - bendPower * 32;
                const tipY = rodBaseY - 46 - bendPower * 12;
                return { baseX: rodBaseX, baseY: rodBaseY, x: tipX, y: tipY };
            }

            restart() {
                this.destroy();
                this.init(this.students, { duration: this.duration });
            }

            destroy() {
                this.isRunning = false;
                if (this.animId) {
                    cancelAnimationFrame(this.animId);
                    this.animId = null;
                }
                if (this.sound) this.sound.stopBgm();
            }

            loop(timestamp) {
                if (!this.isRunning) return;

                const dt = Math.min(Math.max((timestamp - this.lastTime) / 1000, 0), 0.05);
                this.lastTime = timestamp;

                if (!this.isPaused) {
                    this.update(dt);
                }

                this.render();

                if (this.isRunning) {
                    this.animId = requestAnimationFrame((t) => this.loop(t));
                }
            }

            update(dt) {
                this.globalTime += dt;
                this.phaseElapsed += dt;
                const surfaceY = this.getSurfaceY();

                // Update horizontal swimming fish sprites
                this.fishes.forEach((fish) => {
                    fish.worldX += fish.dir * fish.speed * dt;
                    fish.worldY = fish.baseWorldY + Math.sin(this.globalTime * 2.4 + fish.bobPhase) * fish.bobAmp;

                    if (fish.dir > 0 && fish.worldX > this.width + 110) {
                        fish.worldX = -110;
                    } else if (fish.dir < 0 && fish.worldX < -110) {
                        fish.worldX = this.width + 110;
                    }
                });

                // Update rising bubbles
                this.bubbles.forEach((b) => {
                    b.y -= b.vy * dt;
                    if (this.phase === 'sinking') {
                        b.y -= (this.maxWorldY / this.duration) * 0.35 * dt;
                    }
                    const minBubbleY = this.cameraWorldY < surfaceY ? surfaceY + 8 - this.cameraWorldY : -10;
                    if (b.y < minBubbleY) {
                        b.y = this.height + 10 + Math.random() * 20;
                        b.x = Math.random() * this.width;
                    }
                });

                // Update water splash droplets
                for (let i = this.droplets.length - 1; i >= 0; i--) {
                    const d = this.droplets[i];
                    d.x += d.vx * dt;
                    d.y += d.vy * dt;
                    d.vy += 420 * dt;
                    d.life -= dt;
                    if (d.life <= 0) {
                        this.droplets.splice(i, 1);
                    }
                }

                // Update expanding bite shockwaves
                for (let i = this.biteRings.length - 1; i >= 0; i--) {
                    const r = this.biteRings[i];
                    r.radius += 165 * dt;
                    r.alpha -= 1.15 * dt;
                    if (r.alpha <= 0) {
                        this.biteRings.splice(i, 1);
                    }
                }

                if (this.phase === 'charging') {
                    this.chargePower += this.chargeDir * dt * 0.92;
                    if (this.chargePower >= 1.0) {
                        this.chargePower = 1.0;
                        this.chargeDir = -1;
                    } else if (this.chargePower <= 0.15) {
                        this.chargePower = 0.15;
                        this.chargeDir = 1;
                    }
                    this.notifyUi(false);
                    return;
                }

                if (this.phase === 'casting') {
                    const castDur = 0.65;
                    const t = Math.min(1, this.phaseElapsed / castDur);
                    const arcPeak = 75 + this.castPower * 85;
                    this.castPosX = this.castStartX + (this.landingX - this.castStartX) * t;
                    this.castPosY = this.castStartY + (surfaceY - this.castStartY) * t - Math.sin(Math.PI * t) * arcPeak;

                    if (t >= 1) {
                        this.phase = 'sinking';
                        this.phaseElapsed = 0;
                        this.sinkElapsed = 0;
                        this.hookScreenY = surfaceY;
                        this.hookX = this.landingX;

                        // Spawn splash droplets & ring
                        for (let i = 0; i < 16; i++) {
                            const angle = -Math.PI * (0.15 + Math.random() * 0.7);
                            const spd = 90 + Math.random() * 140;
                            this.droplets.push({
                                x: this.landingX,
                                y: surfaceY,
                                vx: Math.cos(angle) * spd,
                                vy: Math.sin(angle) * spd,
                                r: 2 + Math.random() * 3,
                                life: 0.45 + Math.random() * 0.25,
                            });
                        }
                        this.biteRings.push({ x: this.landingX, y: surfaceY, radius: 8, alpha: 0.9, color: '#e0f2fe' });

                        if (this.sound) {
                            this.sound.playSplash();
                            this.sound.startBgm();
                        }
                        this.notifyUi(true);
                    }
                    return;
                }

                if (this.phase === 'sinking') {
                    this.sinkElapsed = Math.min(this.duration, this.sinkElapsed + dt);
                    const normSink = this.sinkElapsed / this.duration;

                    this.cameraWorldY = normSink * this.maxWorldY;
                    this.depthMeters = normSink * this.maxDepthMeters;

                    // Lower hook into center-stage view smoothly
                    const targetHookScreenY = this.height * 0.56;
                    const lowerT = Math.min(1, this.sinkElapsed / 0.9);
                    this.hookScreenY = surfaceY + (targetHookScreenY - surfaceY) * (1 - Math.pow(1 - lowerT, 2));
                    this.hookX = this.landingX + Math.sin(this.globalTime * 2.1) * 16;

                    // Guide the winner fish in smoothly during final 28% so it strikes right at 00:00
                    if (this.winnerFish && normSink >= 0.72) {
                        const approachT = Math.min(1, (normSink - 0.72) / 0.28);
                        const easedApproach = 1 - Math.pow(1 - approachT, 2);
                        const startX = this.winnerFish.approachDir > 0 ? -90 : this.width + 90;
                        const mouthOffset = this.winnerFish.approachDir * (this.winnerFish.baseWidth * 0.36);
                        const targetX = this.hookX - mouthOffset;

                        this.winnerFish.worldX = startX + (targetX - startX) * easedApproach;
                        this.winnerFish.worldY = this.cameraWorldY + this.hookScreenY + Math.sin(this.globalTime * 5) * 3;
                    }

                    this.notifyUi(false);

                    if (this.sinkElapsed >= this.duration) {
                        this.phase = 'biting';
                        this.phaseElapsed = 0;
                        this.depthMeters = this.maxDepthMeters;
                        this.biteRings.push({ x: this.hookX, y: this.hookScreenY, radius: 10, alpha: 1.0, color: '#ff2a85' });
                        this.biteRings.push({ x: this.hookX, y: this.hookScreenY, radius: 22, alpha: 0.9, color: '#fde047' });

                        if (this.sound) {
                            this.sound.stopBgm();
                            this.sound.playFishBite();
                        }
                        this.notifyUi(true);
                    }
                    return;
                }

                if (this.phase === 'biting') {
                    // Winner fish wiggles dramatically on the hook before winner modal pops up
                    if (this.winnerFish) {
                        const wiggleY = Math.sin(this.globalTime * 26) * 5;
                        const pullUp = Math.min(1, this.phaseElapsed / 1.05) * 28;
                        this.hookScreenY = this.height * 0.56 - pullUp + wiggleY * 0.4;
                        const mouthOffset = this.winnerFish.approachDir * (this.winnerFish.baseWidth * 0.36);
                        this.winnerFish.worldX = this.hookX - mouthOffset;
                        this.winnerFish.worldY = this.cameraWorldY + this.hookScreenY + wiggleY;
                    }

                    if (this.phaseElapsed >= 1.1 && !this.finishNotified) {
                        this.finishNotified = true;
                        this.phase = 'done';
                        if (this.sound) {
                            this.sound.playVictoryFanfare();
                        }
                        if (this.finishCallback && this.winnerFish) {
                            const caughtDepth = Math.max(1, Math.round(this.maxDepthMeters));
                            this.finishCallback({
                                ...this.winnerFish.student,
                                imageUrl: this.winnerFish.sprite.url,
                                winMessage: `Đã cắn câu ở độ sâu ${caughtDepth}m! 🎣`,
                            }, []);
                        }
                    }
                }
            }

            notifyUi(force = false) {
                const nowMs = performance.now();
                if (!this.updateCallback) return;
                const intervalMs = this.phase === 'charging' ? 30 : 90;
                if (!force && (nowMs - this.lastUiUpdateTime) < intervalMs) return;

                this.lastUiUpdateTime = nowMs;
                const timeLeft = (this.phase === 'sinking')
                    ? Math.max(0, this.duration - this.sinkElapsed)
                    : (this.phase === 'biting' || this.phase === 'done' ? 0 : this.duration);

                this.updateCallback(
                    this.sinkElapsed / Math.max(1, this.duration),
                    timeLeft,
                    [],
                    {
                        phase: this.phase,
                        power: this.phase === 'charging' ? this.chargePower : this.castPower,
                        depth: this.depthMeters,
                    }
                );
            }

            lerpColor(c1, c2, t) {
                const clamped = Math.max(0, Math.min(1, t));
                const r = Math.round(c1[0] + (c2[0] - c1[0]) * clamped);
                const g = Math.round(c1[1] + (c2[1] - c1[1]) * clamped);
                const b = Math.round(c1[2] + (c2[2] - c1[2]) * clamped);
                return `rgb(${r}, ${g}, ${b})`;
            }

            render() {
                const ctx = this.ctx;
                const w = this.width;
                const h = this.height;
                const surfaceY = this.getSurfaceY();
                const depthRatio = Math.max(0, Math.min(1, this.cameraWorldY / Math.max(1, this.maxWorldY)));

                ctx.clearRect(0, 0, w, h);

                // 1. Dynamic Abyss Ocean Gradient (gets darker smoothly with depthRatio)
                const topWaterColor = depthRatio < 0.5
                    ? this.lerpColor([14, 116, 184], [4, 34, 64], depthRatio * 2)
                    : this.lerpColor([4, 34, 64], [1, 5, 13], (depthRatio - 0.5) * 2);
                const bottomWaterColor = depthRatio < 0.5
                    ? this.lerpColor([6, 68, 118], [2, 17, 34], depthRatio * 2)
                    : this.lerpColor([2, 17, 34], [0, 2, 6], (depthRatio - 0.5) * 2);

                const oceanGrad = ctx.createLinearGradient(0, 0, 0, h);
                oceanGrad.addColorStop(0, topWaterColor);
                oceanGrad.addColorStop(1, bottomWaterColor);
                ctx.fillStyle = oceanGrad;
                ctx.fillRect(0, 0, w, h);

                // 2. Sunlight Rays near surface (fade out completely as bait enters deep water)
                const sunAlpha = Math.max(0, 1 - depthRatio * 2.1);
                if (sunAlpha > 0.02) {
                    ctx.save();
                    for (let i = 0; i < 4; i++) {
                        const rayX = w * (0.2 + i * 0.22) + Math.sin(this.globalTime * 0.6 + i) * 18;
                        const rayGrad = ctx.createLinearGradient(rayX, 0, rayX + 40, h * 0.85);
                        rayGrad.addColorStop(0, `rgba(125, 211, 252, ${0.14 * sunAlpha})`);
                        rayGrad.addColorStop(1, 'rgba(125, 211, 252, 0)');
                        ctx.fillStyle = rayGrad;
                        ctx.beginPath();
                        ctx.moveTo(rayX - 24, 0);
                        ctx.lineTo(rayX + 34, 0);
                        ctx.lineTo(rayX + 120, h);
                        ctx.lineTo(rayX - 10, h);
                        ctx.closePath();
                        ctx.fill();
                    }
                    ctx.restore();
                }

                // 3. Sky & Fishing Boat Scene (scrolls smoothly upward off-screen as hook sinks)
                const surfaceScreenY = surfaceY - this.cameraWorldY;
                if (surfaceScreenY > -140) {
                    ctx.save();
                    // Evening Sky above water
                    if (surfaceScreenY > 0) {
                        const skyGrad = ctx.createLinearGradient(0, 0, 0, surfaceScreenY);
                        skyGrad.addColorStop(0, '#0f172a');
                        skyGrad.addColorStop(0.65, '#1e293b');
                        skyGrad.addColorStop(1, '#312e81');
                        ctx.fillStyle = skyGrad;
                        ctx.fillRect(0, 0, w, surfaceScreenY + 4);

                        // Moon & Twinkling Stars
                        ctx.fillStyle = 'rgba(254, 240, 138, 0.9)';
                        ctx.beginPath();
                        ctx.arc(w * 0.82, Math.max(28, surfaceScreenY * 0.34), 18, 0, Math.PI * 2);
                        ctx.fill();

                        for (let s = 0; s < 16; s++) {
                            const sx = ((s * 97) % Math.max(100, w - 40)) + 20;
                            const sy = ((s * 43) % Math.max(30, surfaceScreenY - 20)) + 10;
                            const twinkle = 0.35 + 0.5 * Math.sin(this.globalTime * 2.5 + s);
                            ctx.fillStyle = `rgba(255, 255, 255, ${twinkle})`;
                            ctx.fillRect(sx, sy, 2, 2);
                        }
                    }

                    // Water Surface Wave Crest
                    ctx.fillStyle = '#0ea5e9';
                    ctx.beginPath();
                    ctx.moveTo(0, surfaceScreenY);
                    for (let x = 0; x <= w; x += 20) {
                        const wy = surfaceScreenY + Math.sin(x * 0.03 + this.globalTime * 3) * 3.5;
                        ctx.lineTo(x, wy);
                    }
                    ctx.lineTo(w, surfaceScreenY + 12);
                    ctx.lineTo(0, surfaceScreenY + 12);
                    ctx.closePath();
                    ctx.fillStyle = 'rgba(56, 189, 248, 0.35)';
                    ctx.fill();

                    // Wooden Fishing Boat & Angler
                    const boatX = w * 0.14;
                    const boatBob = Math.sin(this.globalTime * 2.5) * 2.5;
                    const by = surfaceScreenY + boatBob;

                    // Boat hull
                    ctx.fillStyle = '#78350f';
                    ctx.strokeStyle = '#d97706';
                    ctx.lineWidth = 2;
                    ctx.beginPath();
                    ctx.moveTo(boatX - 42, by - 4);
                    ctx.lineTo(boatX + 46, by - 4);
                    ctx.lineTo(boatX + 32, by + 13);
                    ctx.lineTo(boatX - 28, by + 13);
                    ctx.closePath();
                    ctx.fill();
                    ctx.stroke();

                    // Angler silhouette
                    ctx.fillStyle = '#0f172a';
                    ctx.beginPath();
                    ctx.roundRect?.(boatX - 4, by - 32, 18, 28, 6);
                    if (!ctx.roundRect) ctx.fillRect(boatX - 4, by - 32, 18, 28);
                    ctx.fill();
                    // Straw hat & head
                    ctx.fillStyle = '#fde68a';
                    ctx.beginPath();
                    ctx.arc(boatX + 5, by - 38, 8, 0, Math.PI * 2);
                    ctx.fill();
                    ctx.fillStyle = '#d97706';
                    ctx.beginPath();
                    ctx.ellipse(boatX + 5, by - 43, 15, 4, -0.08, 0, Math.PI * 2);
                    ctx.fill();

                    // Curved Fishing Rod
                    const bend = this.phase === 'charging'
                        ? this.chargePower
                        : (this.phase === 'biting' ? 0.85 : 0.15);
                    const rodBaseX = boatX + 18;
                    const rodBaseY = by - 22;
                    const tipX = rodBaseX + 54 - (this.phase === 'charging' ? bend * 32 : 0);
                    const tipY = rodBaseY - 46 - (this.phase === 'charging' ? bend * 10 : -bend * 8);

                    ctx.strokeStyle = '#fbbf24';
                    ctx.lineWidth = 3;
                    ctx.lineCap = 'round';
                    ctx.beginPath();
                    ctx.moveTo(rodBaseX, rodBaseY);
                    ctx.quadraticCurveTo(rodBaseX + 26, rodBaseY - 38, tipX, tipY);
                    ctx.stroke();

                    // Aiming trajectory preview while charging
                    if (this.phase === 'charging') {
                        const previewLandX = w * (0.38 + this.chargePower * 0.46);
                        const arcPeak = 75 + this.chargePower * 85;
                        ctx.save();
                        ctx.strokeStyle = 'rgba(250, 204, 21, 0.55)';
                        ctx.lineWidth = 2;
                        ctx.setLineDash([6, 6]);
                        ctx.beginPath();
                        for (let s = 0; s <= 18; s++) {
                            const t = s / 18;
                            const px = tipX + (previewLandX - tipX) * t;
                            const py = tipY + (surfaceScreenY - tipY) * t - Math.sin(Math.PI * t) * arcPeak;
                            if (s === 0) ctx.moveTo(px, py);
                            else ctx.lineTo(px, py);
                        }
                        ctx.stroke();
                        ctx.restore();
                    }

                    ctx.restore();
                }

                // 4. Deep-sea Bioluminescent Plankton Particles
                if (depthRatio > 0.25) {
                    const pAlphaBase = Math.min(1, (depthRatio - 0.25) / 0.45) * 0.65;
                    ctx.save();
                    this.plankton.forEach((p) => {
                        const glow = 0.4 + 0.6 * Math.sin(this.globalTime * 3 + p.phase);
                        ctx.globalAlpha = pAlphaBase * glow;
                        ctx.fillStyle = p.color;
                        ctx.beginPath();
                        ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2);
                        ctx.fill();
                    });
                    ctx.restore();
                }

                // 5. Rising Bubbles
                ctx.save();
                this.bubbles.forEach((b) => {
                    ctx.fillStyle = `rgba(224, 242, 254, ${b.opacity * (1 - depthRatio * 0.4)})`;
                    ctx.beginPath();
                    ctx.arc(b.x, b.y, b.r, 0, Math.PI * 2);
                    ctx.fill();
                });
                ctx.restore();

                // 6. Depth Scale Markers on Left Edge
                if (this.phase === 'sinking' || this.phase === 'biting') {
                    ctx.save();
                    const pxPerMeter = this.maxWorldY / Math.max(1, this.maxDepthMeters);
                    const startMeter = Math.floor(this.cameraWorldY / pxPerMeter / 20) * 20;
                    ctx.font = 'bold 10px monospace';
                    ctx.textAlign = 'left';
                    for (let m = Math.max(20, startMeter); m <= this.maxDepthMeters + 20; m += 20) {
                        const sy = m * pxPerMeter + surfaceY - this.cameraWorldY;
                        if (sy > 20 && sy < h - 10) {
                            ctx.strokeStyle = 'rgba(148, 163, 184, 0.22)';
                            ctx.beginPath();
                            ctx.moveTo(8, sy);
                            ctx.lineTo(24, sy);
                            ctx.stroke();
                            ctx.fillStyle = 'rgba(148, 163, 184, 0.65)';
                            ctx.fillText(`${m}m`, 28, sy + 3);
                        }
                    }
                    ctx.restore();
                }

                // 7. Swimming Fish Sprites + Student Name Tags
                this.fishes.forEach((fish) => {
                    const screenY = fish.worldY - this.cameraWorldY;
                    if (screenY > -90 && screenY < h + 90) {
                        this.drawFishSprite(ctx, fish, fish.worldX, screenY, 1.0);
                    }
                });

                // Draw Approaching Winner Fish during final 28% / Biting
                if (this.winnerFish && ((this.phase === 'sinking' && (this.sinkElapsed / this.duration) >= 0.70) || this.phase === 'biting' || this.phase === 'done')) {
                    const winScreenY = this.winnerFish.worldY - this.cameraWorldY;
                    this.drawFishSprite(ctx, this.winnerFish, this.winnerFish.worldX, winScreenY, 1.0, this.phase === 'biting');
                }

                // 8. Abyssal Darkness Vignette + Lure Spotlight (surrounding gets darker deeper down)
                const spotlightX = (this.phase === 'sinking' || this.phase === 'biting' || this.phase === 'done')
                    ? this.hookX
                    : (this.phase === 'casting' ? this.castPosX : w * 0.5);
                const spotlightY = (this.phase === 'sinking' || this.phase === 'biting' || this.phase === 'done')
                    ? this.hookScreenY
                    : (this.phase === 'casting' ? this.castPosY : h * 0.55);

                const outerDarkAlpha = Math.min(0.90, 0.04 + depthRatio * 0.86);
                const innerLightRadius = 46 + (1 - depthRatio) * 60;
                const outerRadius = Math.max(w, h) * (0.85 - depthRatio * 0.36);

                const darkGrad = ctx.createRadialGradient(spotlightX, spotlightY, innerLightRadius, spotlightX, spotlightY, outerRadius);
                darkGrad.addColorStop(0, 'rgba(56, 189, 248, 0.04)');
                darkGrad.addColorStop(0.45, `rgba(2, 10, 22, ${outerDarkAlpha * 0.55})`);
                darkGrad.addColorStop(1, `rgba(1, 3, 9, ${outerDarkAlpha})`);
                ctx.fillStyle = darkGrad;
                ctx.fillRect(0, 0, w, h);

                // 9. Draw Fishing Line + Lure + Hook + Splash Droplets + Bite Rings ON TOP
                if (this.phase === 'casting') {
                    const rodTip = this.getRodTipPosition(this.castPower);
                    ctx.save();
                    ctx.strokeStyle = 'rgba(226, 232, 240, 0.85)';
                    ctx.lineWidth = 1.6;
                    ctx.beginPath();
                    ctx.moveTo(rodTip.x, rodTip.y + Math.sin(this.globalTime * 2.5) * 2.5);
                    ctx.quadraticCurveTo((rodTip.x + this.castPosX) / 2, Math.min(rodTip.y, this.castPosY) - 24, this.castPosX, this.castPosY);
                    ctx.stroke();
                    this.drawLureAndHook(ctx, this.castPosX, this.castPosY, 0.3);
                    ctx.restore();
                } else if (this.phase === 'sinking' || this.phase === 'biting' || this.phase === 'done') {
                    ctx.save();
                    // Line goes up to visible surface or top of viewport
                    const lineTopY = Math.max(0, surfaceScreenY - 12);
                    const lineTopX = surfaceScreenY > 0 ? this.landingX : this.landingX;
                    ctx.strokeStyle = `rgba(226, 232, 240, ${0.75 - depthRatio * 0.25})`;
                    ctx.lineWidth = 1.8;
                    ctx.beginPath();
                    ctx.moveTo(lineTopX, lineTopY);
                    ctx.quadraticCurveTo((lineTopX + this.hookX) / 2 + 8, (lineTopY + this.hookScreenY) / 2, this.hookX, this.hookScreenY - 10);
                    ctx.stroke();

                    this.drawLureAndHook(ctx, this.hookX, this.hookScreenY, depthRatio);
                    ctx.restore();
                }

                // Splash droplets
                ctx.save();
                this.droplets.forEach((d) => {
                    ctx.fillStyle = `rgba(224, 242, 254, ${Math.min(1, d.life * 2)})`;
                    ctx.beginPath();
                    ctx.arc(d.x, d.y, d.r, 0, Math.PI * 2);
                    ctx.fill();
                });
                ctx.restore();

                // Bite shockwave rings + "CẮN CÂU!" banner
                this.biteRings.forEach((r) => {
                    ctx.save();
                    ctx.strokeStyle = r.color || '#ff2a85';
                    ctx.globalAlpha = Math.max(0, r.alpha);
                    ctx.lineWidth = 3;
                    ctx.beginPath();
                    ctx.arc(r.x, r.y, r.radius, 0, Math.PI * 2);
                    ctx.stroke();
                    ctx.restore();
                });

                if (this.phase === 'biting' && this.winnerFish) {
                    ctx.save();
                    const pulse = 1 + Math.sin(this.globalTime * 22) * 0.08;
                    ctx.translate(this.hookX, Math.max(58, this.hookScreenY - 72));
                    ctx.scale(pulse, pulse);
                    ctx.font = '900 18px sans-serif';
                    const label = `🎣 CẮN CÂU: ${this.winnerFish.student.name}!`;
                    const bw = Math.max(190, ctx.measureText(label).width + 36);
                    ctx.fillStyle = 'rgba(15, 23, 42, 0.92)';
                    ctx.strokeStyle = '#ff2a85';
                    ctx.lineWidth = 2.5;
                    this.roundRect(ctx, -bw / 2, -18, bw, 36, 12, true, true);
                    ctx.fillStyle = '#fde047';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    ctx.fillText(label, 0, 1);
                    ctx.restore();
                }

                // 10. Top Power Gauge Bar HUD (visible while charging or prompt when idle)
                if (this.phase === 'charging') {
                    this.drawPowerGauge(ctx, w, h);
                } else if (this.phase === 'idle' && this.students.length > 0) {
                    ctx.save();
                    const msg = 'Nhấn giữ chuột vào mặt nước (hoặc Space) để kéo thanh lực ném câu!';
                    ctx.font = 'bold 12px sans-serif';
                    const tw = ctx.measureText(msg).width + 28;
                    ctx.fillStyle = 'rgba(9, 13, 24, 0.82)';
                    ctx.strokeStyle = 'rgba(56, 189, 248, 0.5)';
                    ctx.lineWidth = 1.2;
                    this.roundRect(ctx, (w - tw) / 2, 16, tw, 28, 12, true, true);
                    ctx.fillStyle = '#e0f2fe';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    ctx.fillText(msg, w / 2, 30);
                    ctx.restore();
                }
            }

            drawFishSprite(ctx, fish, x, y, alpha = 1.0, highlight = false) {
                ctx.save();
                ctx.globalAlpha = alpha;
                ctx.translate(x, y);

                if (highlight) {
                    ctx.shadowColor = '#ff2a85';
                    ctx.shadowBlur = 18;
                }

                const sprite = fish.sprite;
                if (sprite && sprite.loaded && sprite.img.naturalWidth > 0) {
                    const aspect = sprite.img.naturalHeight / sprite.img.naturalWidth;
                    const drawW = fish.baseWidth;
                    const drawH = drawW * aspect;

                    ctx.save();
                    // Flip sprite horizontally if sprite's natural facing differs from swim direction
                    const scaleX = fish.dir * (sprite.facing || -1);
                    ctx.scale(scaleX, 1);
                    ctx.drawImage(sprite.img, -drawW / 2, -drawH / 2, drawW, drawH);
                    ctx.restore();

                    // Floating Student Name Pill below fish
                    ctx.shadowBlur = 0;
                    const nameText = this.fitText(ctx, fish.student.name, 135);
                    ctx.font = highlight ? '900 12px sans-serif' : '700 10px sans-serif';
                    const tw = Math.max(44, ctx.measureText(nameText).width + 14);
                    const pillY = drawH / 2 + 12;

                    ctx.fillStyle = highlight ? 'rgba(236, 72, 153, 0.92)' : 'rgba(6, 12, 24, 0.78)';
                    ctx.strokeStyle = highlight ? '#fde047' : 'rgba(56, 189, 248, 0.45)';
                    ctx.lineWidth = highlight ? 1.8 : 1;
                    this.roundRect(ctx, -tw / 2, pillY - 9, tw, 18, 6, true, true);

                    ctx.fillStyle = highlight ? '#ffffff' : '#e0f2fe';
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    ctx.fillText(nameText, 0, pillY);
                } else {
                    // Graceful vector fallback while image decodes
                    ctx.fillStyle = '#38bdf8';
                    ctx.beginPath();
                    ctx.ellipse(0, 0, 22, 13, 0, 0, Math.PI * 2);
                    ctx.fill();
                }

                ctx.restore();
            }

            drawLureAndHook(ctx, x, y, depthRatio) {
                ctx.save();
                ctx.translate(x, y);

                // Soft glowing bait halo in dark deep water
                const glowRadius = 26 + depthRatio * 24;
                const halo = ctx.createRadialGradient(0, 0, 2, 0, 0, glowRadius);
                halo.addColorStop(0, `rgba(250, 204, 21, ${0.45 + depthRatio * 0.35})`);
                halo.addColorStop(0.5, `rgba(56, 189, 248, ${0.22 + depthRatio * 0.25})`);
                halo.addColorStop(1, 'rgba(56, 189, 248, 0)');
                ctx.fillStyle = halo;
                ctx.beginPath();
                ctx.arc(0, 0, glowRadius, 0, Math.PI * 2);
                ctx.fill();

                // Sinker bead
                ctx.fillStyle = '#f43f5e';
                ctx.strokeStyle = '#ffffff';
                ctx.lineWidth = 1.5;
                ctx.beginPath();
                ctx.arc(0, -10, 5, 0, Math.PI * 2);
                ctx.fill();
                ctx.stroke();

                // Steel J-Hook
                ctx.strokeStyle = '#e2e8f0';
                ctx.lineWidth = 2.4;
                ctx.lineCap = 'round';
                ctx.beginPath();
                ctx.moveTo(0, -5);
                ctx.lineTo(0, 6);
                ctx.arc(-5, 6, 5, 0, Math.PI, false);
                ctx.stroke();

                // Bright worm/glowing bait dot on hook tip
                ctx.fillStyle = '#fde047';
                ctx.beginPath();
                ctx.arc(-10, 4, 3.5, 0, Math.PI * 2);
                ctx.fill();

                ctx.restore();
            }

            drawPowerGauge(ctx, w, h) {
                ctx.save();
                const barW = Math.min(320, w * 0.56);
                const barH = 22;
                const bx = (w - barW) / 2;
                const by = 22;

                // Outer frame
                ctx.fillStyle = 'rgba(9, 13, 24, 0.90)';
                ctx.strokeStyle = 'rgba(56, 189, 248, 0.55)';
                ctx.lineWidth = 2;
                this.roundRect(ctx, bx - 6, by - 6, barW + 12, barH + 34, 12, true, true);

                // Inner track
                ctx.fillStyle = '#1e293b';
                this.roundRect(ctx, bx, by, barW, barH, 8, true, false);

                // Active power fill (single bright sky-blue)
                const fillW = Math.max(8, barW * this.chargePower);
                ctx.fillStyle = '#38bdf8';
                this.roundRect(ctx, bx, by, fillW, barH, 8, true, false);

                // Text readout
                ctx.fillStyle = '#ffffff';
                ctx.font = '900 11px sans-serif';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillText(`🎣 LỰC NÉM: ${Math.round(this.chargePower * 100)}% — THẢ RA ĐỂ QUĂNG CÂU!`, w / 2, by + barH + 14);
                ctx.restore();
            }

            fitText(ctx, text, maxW) {
                if (ctx.measureText(text).width <= maxW) return text;
                let trimmed = text;
                while (trimmed.length > 1 && ctx.measureText(trimmed + '…').width > maxW) {
                    trimmed = trimmed.slice(0, -1);
                }
                return trimmed + '…';
            }

            roundRect(ctx, x, y, width, height, radius, fill, stroke) {
                ctx.beginPath();
                ctx.moveTo(x + radius, y);
                ctx.lineTo(x + width - radius, y);
                ctx.quadraticCurveTo(x + width, y, x + width, y + radius);
                ctx.lineTo(x + width, y + height - radius);
                ctx.quadraticCurveTo(x + width, y + height, x + width - radius, y + height);
                ctx.lineTo(x + radius, y + height);
                ctx.quadraticCurveTo(x, y + height, x, y + height - radius);
                ctx.lineTo(x, y + radius);
                ctx.quadraticCurveTo(x, y, x + radius, y);
                ctx.closePath();
                if (fill) ctx.fill();
                if (stroke) ctx.stroke();
            }
        }

        GameRegistry.register('fishing', {
            title: 'Câu Cá',
            icon: '🎣',
            status: 'ready'
        }, FishingGame);

        /**
         * ============================================================
         * CONFETTI BURST ENGINE (Pure Canvas)
         * ============================================================
         */
        class ConfettiEngine {
            constructor(canvasId) {
                this.canvas = document.getElementById(canvasId);
                this.ctx = this.canvas ? this.canvas.getContext('2d') : null;
                this.particles = [];
                this.active = false;
            }

            burst() {
                if (!this.canvas || !this.ctx) return;
                this.canvas.width = window.innerWidth;
                this.canvas.height = window.innerHeight;
                this.particles = [];
                this.active = true;

                const colors = ['#ec4899', '#f43f5e', '#fbbf24', '#38bdf8', '#a855f7', '#ffffff'];
                for (let i = 0; i < 180; i++) {
                    this.particles.push({
                        x: this.canvas.width / 2,
                        y: this.canvas.height / 2,
                        vx: (Math.random() - 0.5) * 16,
                        vy: (Math.random() - 0.8) * 18,
                        size: Math.random() * 8 + 4,
                        color: colors[Math.floor(Math.random() * colors.length)],
                        rot: Math.random() * 360,
                        rotSpeed: (Math.random() - 0.5) * 8,
                        alpha: 1.0,
                    });
                }

                this.animate();
            }

            animate() {
                if (!this.active || !this.ctx) return;
                this.ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);

                let alive = 0;
                this.particles.forEach(p => {
                    p.x += p.vx;
                    p.y += p.vy;
                    p.vy += 0.35; // gravity
                    p.rot += p.rotSpeed;
                    p.alpha -= 0.007;

                    if (p.alpha > 0) {
                        alive++;
                        this.ctx.save();
                        this.ctx.translate(p.x, p.y);
                        this.ctx.rotate((p.rot * Math.PI) / 180);
                        this.ctx.globalAlpha = Math.max(0, p.alpha);
                        this.ctx.fillStyle = p.color;
                        this.ctx.fillRect(-p.size / 2, -p.size / 2, p.size, p.size * 0.6);
                        this.ctx.restore();
                    }
                });

                if (alive > 0) {
                    requestAnimationFrame(() => this.animate());
                } else {
                    this.active = false;
                    this.ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);
                }
            }
        }

        /**
         * ============================================================
         * ALPINES JS APPLICATION ORCHESTRATOR
         * ============================================================
         */
        function randomPickerApp(config) {
            return {
                sampleStudents: config.sampleStudents || [],
                teacherCourses: config.teacherCourses || [],
                courseSearchQuery: '',
                clawImages: config.clawImages || [
                    '/images/claw/plush-1.jpg',
                    '/images/claw/plush-2.jpg',
                    '/images/claw/plush-3.jpg',
                ],
                fishImages: config.fishImages || [
                    { url: '/images/fishing/fish-1-catfish.png', facing: 1 },
                    { url: '/images/fishing/fish-2-purple.png', facing: -1 },
                    { url: '/images/fishing/fish-3-yellow.png', facing: -1 },
                    { url: '/images/fishing/fish-4-pink.png', facing: -1 },
                    { url: '/images/fishing/fish-5-green.png', facing: -1 },
                    { url: '/images/fishing/fish-6-blue.png', facing: -1 },
                    { url: '/images/fishing/fish-7-shark.png', facing: -1 },
                ],
                activeGameId: 'duck-race',
                clawPhase: 'idle',
                fishingPhase: 'idle',
                fishingPower: 0,
                fishingDepth: 0,
                rawStudentsText: '',
                students: [],
                raceDuration: 15,
                raceTimeLeft: 15,
                autoExcludeWinner: true,
                soundEnabled: true,
                isTheater: false,
                isRacing: false,
                isPaused: false,
                isEditingList: false,
                countdownText: '',
                isCountingDown: false,
                countdownTimerId: null,
                countdownRemainingMs: 0,
                hasPlayedBeep3: false,
                hasPlayedBeep2: false,
                hasPlayedBeep1: false,
                hasPlayedGo: false,
                currentWinner: null,
                showWinnerModal: false,
                liveLeaderboard: [],
                historyLog: [],
                copySuccess: false,

                // Engines
                soundSynth: null,
                gameEngine: null,
                confetti: null,

                initApp() {
                    this.soundSynth = new WebAudioSynth();
                    this.confetti = new ConfettiEngine('confettiCanvas');

                    // Load saved list from LocalStorage or default sample
                    const saved = localStorage.getItem('lms_random_students');
                    if (saved && saved.trim().length > 0) {
                        this.rawStudentsText = saved;
                    } else {
                        this.rawStudentsText = this.sampleStudents.join('\n');
                    }
                    this.parseStudentsList();

                    // Load history if exists
                    const savedHistory = localStorage.getItem('lms_random_history');
                    if (savedHistory) {
                        try {
                            this.historyLog = JSON.parse(savedHistory) || [];
                        } catch (e) {
                            this.historyLog = [];
                        }
                    }

                    // Watch duration changes while idle so countdown badge & engine match immediately
                    this.$watch('raceDuration', (val) => {
                        const sec = Math.max(3, Number(val) || 15);
                        if (!this.isRacing) {
                            this.raceTimeLeft = sec;
                            this.gameEngine?.setDuration?.(sec);
                        }
                    });

                    // Init Game Stage on NextTick
                    this.$nextTick(() => {
                        this.initGameCanvas();
                    });
                },

                get clawPhaseLabel() {
                    const labels = {
                        idle: 'Sẵn sàng',
                        listing: 'Hiện danh sách',
                        morphing: 'Biến hình & Ẩn tên',
                        shuffling: 'Đang trộn hộp',
                        aiming: 'Điều khiển & Gắp',
                        dropping: 'Đang hạ cần...',
                        clamping: 'Đang kẹp thú...',
                        lifting: 'Đang kéo lên...',
                        revealing: 'Mở kết quả!',
                    };
                    return labels[this.clawPhase] || 'Sẵn sàng';
                },

                switchGame(gameId) {
                    if (this.activeGameId === gameId) return;
                    this.clearCountdown();
                    this.isRacing = false;
                    this.isPaused = false;
                    this.clawPhase = 'idle';
                    this.fishingPhase = 'idle';
                    this.fishingPower = 0;
                    this.fishingDepth = 0;
                    this.raceTimeLeft = this.raceDuration;

                    if (this.gameEngine) {
                        this.gameEngine.dispose?.();
                        this.gameEngine = null;
                    }
                    if (this.soundSynth) {
                        this.soundSynth.stopBgm();
                    }

                    this.activeGameId = gameId;
                    this.$nextTick(() => {
                        this.initGameCanvas();
                    });
                },

                initGameCanvas() {
                    const canvas = document.getElementById('duckRaceCanvas');
                    if (!canvas) return;

                    if (this.gameEngine) {
                        this.gameEngine.dispose?.();
                    }

                    this.gameEngine = GameRegistry.create(this.activeGameId, canvas, {
                        sound: this.soundSynth,
                        clawImages: this.clawImages,
                        fishImages: this.fishImages,
                    });

                    this.gameEngine.onUpdate((progress, timeLeft, leaderboard, meta = {}) => {
                        if (this.activeGameId === 'duck-race') {
                            this.raceTimeLeft = timeLeft;
                            this.liveLeaderboard = leaderboard;
                        } else if (this.activeGameId === 'claw-machine' && meta.phase) {
                            this.clawPhase = meta.phase;
                        } else if (this.activeGameId === 'fishing') {
                            this.raceTimeLeft = timeLeft;
                            if (meta.phase) {
                                this.fishingPhase = meta.phase;
                                this.isRacing = ['charging', 'casting', 'sinking', 'biting'].includes(meta.phase);
                            }
                            if (meta.power !== undefined) {
                                this.fishingPower = meta.power;
                            }
                            if (meta.depth !== undefined) {
                                this.fishingDepth = meta.depth;
                            }
                        }
                    });

                    this.gameEngine.onFinish((winner, ranking) => {
                        this.isRacing = false;
                        if (this.activeGameId === 'claw-machine') {
                            this.clawPhase = 'idle';
                        } else if (this.activeGameId === 'fishing') {
                            this.fishingPhase = 'idle';
                        }
                        this.currentWinner = winner;
                        this.recordHistory(winner);
                        this.showWinnerModal = true;
                        this.$nextTick(() => {
                            if (this.confetti) this.confetti.burst();
                        });
                    });

                    this.gameEngine.init(this.students, { duration: this.raceDuration });
                },

                // Intermediate hook for loading from external source / database
                loadStudentsFromSource(source) {
                    if (Array.isArray(source)) {
                        this.rawStudentsText = source.join('\n');
                        this.parseStudentsList();
                    }
                },

                filteredTeacherCourses() {
                    const q = (this.courseSearchQuery || '').trim().toLowerCase();
                    if (!q) {
                        return this.teacherCourses.slice(0, 50);
                    }
                    return this.teacherCourses
                        .filter(c => (c.title || '').toLowerCase().includes(q))
                        .slice(0, 50);
                },

                loadFromCourse(courseId) {
                    if (!courseId) return;
                    const course = this.teacherCourses.find(c => String(c.id) === String(courseId));
                    if (course && course.students) {
                        this.loadStudentsFromSource(course.students);
                    }
                },

                loadSampleData() {
                    this.loadStudentsFromSource(this.sampleStudents);
                },

                parseStudentsList() {
                    const lines = this.rawStudentsText.split('\n');
                    const hatIcons = ['👑', '🎓', '🎩', '🕶️', '🏴‍☠️', '🥳', '🧑‍🍳', '🎧'];

                    const cleanList = [];
                    lines.forEach((line, i) => {
                        const trimmed = line.trim();
                        if (trimmed.length > 0) {
                            cleanList.push({
                                id: i + 1,
                                name: trimmed,
                                active: true,
                                excluded: false,
                                hatIcon: hatIcons[i % hatIcons.length],
                            });
                        }
                    });

                    this.students = cleanList;
                    localStorage.setItem('lms_random_students', this.rawStudentsText);

                    if (this.gameEngine && !this.isRacing) {
                        this.gameEngine.init(this.students, { duration: this.raceDuration });
                    }
                },

                get activeStudents() {
                    return this.students.filter(s => s.active && !s.excluded);
                },

                get totalStudentsCount() {
                    return this.students.length;
                },

                get excludedStudentsCount() {
                    return this.students.filter(s => s.excluded).length;
                },

                toggleStudentActive(id) {
                    const st = this.students.find(s => s.id === id);
                    if (st) {
                        st.active = !st.active;
                        if (this.gameEngine && !this.isRacing) {
                            this.gameEngine.init(this.students, { duration: this.raceDuration });
                        }
                    }
                },

                restoreAllExcluded() {
                    this.students.forEach(s => s.excluded = false);
                    if (this.gameEngine && !this.isRacing) {
                        this.gameEngine.init(this.students, { duration: this.raceDuration });
                    }
                },

                shuffleStudents() {
                    const activeArr = [...this.students];
                    for (let i = activeArr.length - 1; i > 0; i--) {
                        const j = Math.floor(Math.random() * (i + 1));
                        [activeArr[i], activeArr[j]] = [activeArr[j], activeArr[i]];
                    }
                    this.rawStudentsText = activeArr.map(s => s.name).join('\n');
                    this.parseStudentsList();
                },

                sortStudents() {
                    const sorted = [...this.students].sort((a, b) => a.name.localeCompare(b.name, 'vi'));
                    this.rawStudentsText = sorted.map(s => s.name).join('\n');
                    this.parseStudentsList();
                },

                clearAllStudents() {
                    if (confirm('Bạn có chắc chắn muốn xóa toàn bộ danh sách học sinh?')) {
                        this.rawStudentsText = '';
                        this.parseStudentsList();
                    }
                },

                toggleSound() {
                    this.soundEnabled = !this.soundEnabled;
                    if (this.soundSynth) {
                        this.soundSynth.enabled = this.soundEnabled;
                        if (!this.soundEnabled) this.soundSynth.stopBgm();
                    }
                },

                toggleTheater() {
                    this.isTheater = !this.isTheater;
                    this.$nextTick(() => {
                        if (this.gameEngine) this.gameEngine.resizeCanvas();
                    });
                },

                isTypingElement() {
                    const tag = document.activeElement?.tagName;
                    return ['INPUT', 'TEXTAREA', 'SELECT'].includes(tag);
                },

                handleWindowKeydown(e) {
                    if (e.key === 'Escape' && this.isTheater) {
                        this.toggleTheater();
                        return;
                    }
                    if (this.isTypingElement() || this.isEditingList || this.showWinnerModal) return;

                    if (e.code === 'Space') {
                        e.preventDefault();
                        this.handleSpacePress(e);
                        return;
                    }

                    if (this.activeGameId === 'claw-machine' && this.clawPhase === 'aiming') {
                        if (e.key === 'ArrowLeft' || e.key === 'a' || e.key === 'A') {
                            e.preventDefault();
                            this.startClawMove(-1);
                        } else if (e.key === 'ArrowRight' || e.key === 'd' || e.key === 'D') {
                            e.preventDefault();
                            this.startClawMove(1);
                        } else if (e.key === 'ArrowDown' || e.key === 'Enter') {
                            e.preventDefault();
                            this.triggerClawDrop();
                        }
                    }
                },

                handleWindowKeyup(e) {
                    if (this.activeGameId === 'fishing' && e.code === 'Space' && this.fishingPhase === 'charging') {
                        e.preventDefault();
                        this.releaseFishingCast();
                        return;
                    }
                    if (this.activeGameId !== 'claw-machine') return;
                    if (['ArrowLeft', 'ArrowRight', 'a', 'A', 'd', 'D'].includes(e.key)) {
                        this.stopClawMove();
                    }
                },

                handleSpacePress(e) {
                    if (this.activeGameId === 'claw-machine') {
                        if (this.clawPhase === 'idle') {
                            this.startRace();
                        } else if (this.clawPhase === 'aiming') {
                            this.triggerClawDrop();
                        }
                        return;
                    }

                    if (this.activeGameId === 'fishing') {
                        if (!e.repeat && this.fishingPhase === 'idle') {
                            this.startFishingCharge();
                        }
                        return;
                    }

                    if (!this.isRacing) {
                        this.startRace();
                    } else {
                        this.togglePause();
                    }
                },

                startFishingCharge() {
                    if (this.activeGameId === 'fishing' && this.activeStudents.length > 0 && this.gameEngine?.startCharge) {
                        this.gameEngine.startCharge();
                    }
                },

                releaseFishingCast() {
                    if (this.activeGameId === 'fishing' && this.gameEngine?.releaseCast) {
                        this.gameEngine.releaseCast();
                    }
                },

                startClawMove(dir) {
                    if (this.activeGameId === 'claw-machine' && this.gameEngine?.setMoveDirection) {
                        this.gameEngine.setMoveDirection(dir);
                    }
                },

                stopClawMove() {
                    if (this.activeGameId === 'claw-machine' && this.gameEngine?.setMoveDirection) {
                        this.gameEngine.setMoveDirection(0);
                    }
                },

                triggerClawDrop() {
                    if (this.activeGameId === 'claw-machine' && this.gameEngine?.dropClaw) {
                        this.gameEngine.dropClaw();
                    }
                },

                reshuffleClawBox() {
                    if (this.activeGameId === 'claw-machine' && this.gameEngine?.reshuffle) {
                        this.gameEngine.reshuffle();
                    }
                },

                clearCountdown() {
                    this.isCountingDown = false;
                    if (this.countdownTimerId) {
                        cancelAnimationFrame(this.countdownTimerId);
                        this.countdownTimerId = null;
                    }
                    this.countdownRemainingMs = 0;
                    this.countdownText = '';
                    this.hasPlayedBeep3 = false;
                    this.hasPlayedBeep2 = false;
                    this.hasPlayedBeep1 = false;
                    this.hasPlayedGo = false;
                },

                startCountdown() {
                    this.clearCountdown();
                    this.isCountingDown = true;
                    this.countdownRemainingMs = 3000;

                    this.countdownText = '3';
                    if (this.soundSynth) this.soundSynth.playBeep(false);
                    this.hasPlayedBeep3 = true;

                    let lastTime = performance.now();

                    const tick = (now) => {
                        if (!this.isRacing || !this.isCountingDown) return;

                        const dt = now - lastTime;
                        lastTime = now;

                        if (!this.isPaused) {
                            this.countdownRemainingMs -= dt;

                            if (this.countdownRemainingMs > 2000) {
                                this.countdownText = '3';
                            } else if (this.countdownRemainingMs > 1000) {
                                this.countdownText = '2';
                                if (!this.hasPlayedBeep2) {
                                    this.hasPlayedBeep2 = true;
                                    if (this.soundSynth) this.soundSynth.playBeep(false);
                                }
                            } else if (this.countdownRemainingMs > 300) {
                                this.countdownText = '1';
                                if (!this.hasPlayedBeep1) {
                                    this.hasPlayedBeep1 = true;
                                    if (this.soundSynth) this.soundSynth.playBeep(false);
                                }
                            } else if (this.countdownRemainingMs > 0) {
                                this.countdownText = 'XUẤT PHÁT!';
                                if (!this.hasPlayedGo) {
                                    this.hasPlayedGo = true;
                                    if (this.soundSynth) {
                                        this.soundSynth.playBeep(true);
                                        this.soundSynth.playWhistle();
                                    }
                                }
                            } else {
                                // Countdown finished successfully, launch race!
                                this.isCountingDown = false;
                                this.countdownText = '';
                                if (this.gameEngine) {
                                    this.gameEngine.start();
                                }
                                return;
                            }
                        }

                        this.countdownTimerId = requestAnimationFrame(tick);
                    };

                    this.countdownTimerId = requestAnimationFrame(tick);
                },

                startRace() {
                    if (this.isRacing || this.activeStudents.length === 0) return;

                    this.showWinnerModal = false;
                    this.isRacing = true;
                    this.isPaused = false;
                    this.raceTimeLeft = this.raceDuration;

                    if (this.gameEngine) {
                        this.gameEngine.init(this.students, { duration: this.raceDuration });
                    }

                    if (this.activeGameId === 'claw-machine') {
                        if (this.gameEngine) {
                            this.gameEngine.start();
                        }
                        return;
                    }

                    this.startCountdown();
                },

                togglePause() {
                    if (!this.isRacing) return;
                    this.isPaused = !this.isPaused;

                    if (this.isPaused) {
                        if (this.gameEngine && !this.isCountingDown) {
                            this.gameEngine.pause();
                        }
                        if (this.soundSynth) {
                            this.soundSynth.stopBgm();
                        }
                    } else {
                        if (this.gameEngine && !this.isCountingDown) {
                            this.gameEngine.resume();
                        }
                        if (this.soundSynth && !this.isCountingDown) {
                            this.soundSynth.startBgm();
                        }
                    }
                },

                restartRace() {
                    this.clearCountdown();
                    this.isRacing = false;
                    this.isPaused = false;
                    this.clawPhase = 'idle';
                    this.fishingPhase = 'idle';
                    this.fishingPower = 0;
                    this.fishingDepth = 0;
                    this.countdownText = '';
                    this.raceTimeLeft = this.raceDuration;
                    if (this.gameEngine) {
                        this.gameEngine.restart();
                    }
                    if (this.soundSynth) {
                        this.soundSynth.stopBgm();
                    }
                },

                playNextRound(excludeCurrentWinner = false) {
                    this.clearCountdown();
                    this.isRacing = false;
                    if (excludeCurrentWinner && this.currentWinner) {
                        const target = this.students.find(s => s.id === this.currentWinner.id);
                        if (target) target.excluded = true;
                    } else if (this.autoExcludeWinner && this.currentWinner) {
                        const target = this.students.find(s => s.id === this.currentWinner.id);
                        if (target) target.excluded = true;
                    }

                    this.showWinnerModal = false;
                    if (this.activeGameId === 'fishing') {
                        this.restartRace();
                        return;
                    }
                    this.startRace();
                },

                recordHistory(winner) {
                    const now = new Date();
                    const timeStr = now.toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
                    this.historyLog.unshift({
                        name: winner.name,
                        time: timeStr,
                    });
                    localStorage.setItem('lms_random_history', JSON.stringify(this.historyLog));
                },

                copyHistory() {
                    if (this.historyLog.length === 0) return;
                    const text = this.historyLog.map((h, i) => `${i + 1}. ${h.name} (${h.time})`).join('\n');
                    navigator.clipboard.writeText(text).then(() => {
                        this.copySuccess = true;
                        setTimeout(() => this.copySuccess = false, 2500);
                    });
                },

                clearHistory() {
                    if (confirm('Bạn có chắc muốn xóa lịch sử gọi tên phiên này?')) {
                        this.historyLog = [];
                        localStorage.removeItem('lms_random_history');
                    }
                },

                formatTimeLeft(seconds) {
                    const s = Math.ceil(seconds);
                    const m = Math.floor(s / 60);
                    const remS = s % 60;
                    return String(m).padStart(2, '0') + ':' + String(remS).padStart(2, '0');
                }
            };
        }
    </script>
    @endpush
</x-app-layout>
