@php
    $isFullScreen = $isFullScreen ?? false;
@endphp

<div
    data-assistant-chat
    data-enabled="{{ $assistantEnabled ? 'true' : 'false' }}"
    data-chat-url="{{ $chatUrl }}"
    data-history-url="{{ $historyUrl }}"
    data-conversation-url="{{ $conversationUrl }}"
    data-delete-url="{{ $deleteUrl }}"
    data-csrf="{{ csrf_token() }}"
    x-data="{
        mobileSidebarOpen: false,
        desktopSidebarOpen: (() => {
            try {
                const saved = localStorage.getItem('timgravid_assistant_sidebar');
                return saved === null ? true : saved === 'true';
            } catch {
                return true;
            }
        })(),
        toggleDesktopSidebar() {
            this.desktopSidebarOpen = !this.desktopSidebarOpen;
            try {
                localStorage.setItem('timgravid_assistant_sidebar', String(this.desktopSidebarOpen));
            } catch {}
        }
    }"
    @close-assistant-mobile-sidebar.window="mobileSidebarOpen = false"
    class="{{ $isFullScreen ? 'relative w-full h-full min-h-0 flex-1 flex bg-white overflow-hidden' : 'relative flex flex-1 min-h-0 bg-white border border-[#d9d5ca] shadow-[0_24px_80px_rgba(26,46,35,0.13)] overflow-hidden rounded-xl' }}"
>
    <!-- BACKDROP MOBILE DRAWER -->
    @if($isFullScreen)
        <div
            x-show="mobileSidebarOpen"
            @click="mobileSidebarOpen = false"
            x-transition:enter="transition-opacity ease-linear duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition-opacity ease-linear duration-200"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs z-40 lg:hidden"
            x-cloak
        ></div>
    @endif

    @if(!$isFullScreen)
        <div data-history-backdrop class="hidden absolute inset-0 bg-slate-900/50 z-20 lg:hidden"></div>
    @endif

    <!-- ASIDE / RIWAYAT (MOBILE SLIDE-OVER + DESKTOP COLLAPSIBLE) -->
    <aside
        @if(!$isFullScreen) id="public-assistant-history" data-public-history @endif
        class="{{ $isFullScreen ? 'fixed inset-y-0 left-0 z-50 w-[85vw] max-w-72 lg:static h-full min-h-0 flex flex-col border-r border-slate-200/80 bg-slate-50/90 shadow-2xl lg:shadow-none transition-all duration-200 ease-in-out overflow-hidden shrink-0' : 'hidden lg:flex absolute lg:static inset-y-0 left-0 z-30 w-[85%] max-w-[260px] lg:w-[260px] shrink-0 flex-col min-h-0 border-r border-[#e7e1d4] bg-[#f5f2e9]' }}"
        @if($isFullScreen)
            :class="[
                mobileSidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
                desktopSidebarOpen ? 'lg:w-72 lg:border-r' : 'lg:w-0 lg:border-r-0'
            ]"
        @endif
    >
        @if(!$isFullScreen)
            <div class="lg:hidden flex items-center justify-between px-4 py-3 border-b border-[#e7e1d4] bg-white/80 shrink-0">
                <span class="font-serif font-bold text-sm text-[#274636]">Riwayat Percakapan</span>
                <button type="button" data-compact-action="true" data-history-close class="inline-flex items-center justify-center w-8 h-8 rounded-lg text-slate-500 hover:text-[#274636] hover:bg-[#ece8dc] transition cursor-pointer" aria-label="Tutup riwayat">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
        @endif
        @if($isFullScreen)
            <!-- Mobile Header Drawer with Close Button -->
            <div class="lg:hidden flex items-center justify-between px-4 py-3.5 border-b border-slate-200/80 bg-white">
                <span class="font-bold text-sm text-slate-800">Riwayat Percakapan</span>
                <button type="button" data-compact-action="true" @click="mobileSidebarOpen = false" class="inline-flex items-center justify-center w-8 h-8 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition cursor-pointer" aria-label="Tutup riwayat">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
        @endif

        <div class="{{ $isFullScreen ? 'p-3.5 border-b border-slate-200/80 bg-white/70 shrink-0' : 'p-4 border-b border-[#e7e1d4] shrink-0' }}">
            <button type="button" data-new-chat class="{{ $isFullScreen ? 'w-full inline-flex justify-center items-center gap-2 rounded-xl bg-[#274636] hover:bg-[#1e382b] text-white px-3.5 py-2.5 text-xs font-semibold transition shadow-xs active:scale-[0.98] cursor-pointer' : 'w-full inline-flex justify-center items-center gap-2 rounded-lg bg-[#274636] text-white px-4 py-2.5 text-sm font-semibold hover:bg-[#1d382a] transition cursor-pointer focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#a17d43]' }}">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                <span>Percakapan baru</span>
            </button>
        </div>

        <div class="{{ $isFullScreen ? 'px-4 pt-3.5 pb-2 flex items-center justify-between gap-2 shrink-0' : 'px-4 pt-4 pb-2 flex items-center justify-between gap-2 shrink-0' }}">
            <div class="flex items-center gap-2 min-w-0">
                <h2 class="{{ $isFullScreen ? 'text-[11px] font-bold uppercase tracking-wider text-slate-500' : 'font-serif text-base font-semibold text-[#274636]' }}">Riwayat</h2>
                <span data-history-count class="hidden inline-flex items-center justify-center px-1.5 py-0.5 text-[10px] font-bold rounded-full {{ $isFullScreen ? 'bg-slate-200/80 text-slate-600' : 'bg-[#e7e1d4] text-[#425b46]' }}">0</span>
            </div>
            @if(!$isFullScreen)
                <button type="button" data-clear-chat class="hidden text-xs text-[#7d4942] hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#a17d43]">Hapus</button>
            @endif
        </div>

        <p data-history-empty class="{{ $isFullScreen ? 'px-4 py-3 text-xs leading-relaxed text-slate-400' : 'px-4 pb-5 text-xs leading-relaxed text-[#686b5e]' }}">Percakapan Anda akan tersimpan di sini pada sesi ini.</p>

        <nav data-history-list aria-label="Riwayat percakapan" class="{{ $isFullScreen ? 'px-2.5 pb-3 space-y-1 flex-1 min-h-0 overflow-y-auto assistant-scroll' : 'px-2.5 pb-4 space-y-1 flex-1 min-h-0 overflow-y-auto assistant-scroll' }}"></nav>

        <div class="{{ $isFullScreen ? 'mt-auto p-3 border-t border-slate-200/80 bg-white/70 shrink-0 space-y-2.5' : 'mt-auto px-4 py-3.5 border-t border-[#e7e1d4] space-y-2.5 shrink-0' }}">
            <button type="button" data-clear-all-history class="hidden w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 rounded-xl text-xs font-semibold text-rose-600 hover:text-rose-700 bg-white hover:bg-rose-50 border border-slate-200/90 hover:border-rose-200 transition shadow-2xs cursor-pointer" title="Hapus semua percakapan">
                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                <span>Hapus semua riwayat</span>
            </button>
            <div class="flex items-center gap-2 text-[11px] leading-relaxed {{ $isFullScreen ? 'text-slate-400 px-1' : 'text-[#686b5e]' }}">
                @if($isFullScreen)
                    <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                @endif
                <span>Riwayat hanya dapat dibuka oleh pemilik sesi ini.</span>
            </div>
        </div>
    </aside>

    <!-- SECTION CHAT UTAMA -->
    <section class="flex-1 min-w-0 min-h-0 flex flex-col {{ $isFullScreen ? 'h-full bg-[#fcfcfd] overflow-hidden' : '' }}" aria-label="Percakapan dengan Asisten AI">

        @if($isFullScreen)
            <!-- HEADER CHAT AKTIF (JUDUL PERCAKAPAN + INLINE EDIT) -->
            <header class="px-4 sm:px-6 py-2.5 border-b border-slate-200/80 bg-white flex items-center justify-between shrink-0 gap-3">
                <div class="flex items-center gap-2 min-w-0 flex-1">
                    <!-- Mobile Toggle Riwayat -->
                    <button type="button" data-compact-action="true" @click="mobileSidebarOpen = true" class="lg:hidden inline-flex items-center justify-center gap-1.5 h-9 px-3 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg transition cursor-pointer shrink-0" title="Buka Riwayat Percakapan">
                        <svg class="w-4 h-4 text-slate-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h10M4 18h14"></path></svg>
                        <span>Riwayat</span>
                    </button>

                    <!-- Desktop Collapse/Expand Riwayat -->
                    <button type="button" @click="toggleDesktopSidebar()" class="hidden lg:inline-flex items-center justify-center w-8 h-8 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-slate-100 border border-transparent hover:border-slate-200/80 transition cursor-pointer shrink-0" :title="desktopSidebarOpen ? 'Sembunyikan panel riwayat' : 'Tampilkan panel riwayat'" aria-label="Toggle panel riwayat">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
                    </button>

                    <!-- Judul Percakapan Aktif + Inline Edit -->
                    <div data-chat-title-display class="flex items-center gap-1.5 min-w-0">
                        <h2 data-chat-title class="text-sm font-semibold text-slate-800 truncate" title="Percakapan Baru">Percakapan Baru</h2>
                        <button type="button" data-compact-action="true" data-edit-chat-title class="hidden inline-flex items-center justify-center w-8 h-8 rounded-lg text-slate-400 hover:text-[#274636] hover:bg-slate-100 transition shrink-0 cursor-pointer" title="Ubah judul percakapan" aria-label="Ubah judul percakapan">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg>
                        </button>
                    </div>

                    <form data-chat-title-form data-no-global-loading class="hidden flex items-center gap-1.5 min-w-0 flex-1 max-w-md">
                        <input type="text" data-chat-title-input maxlength="120" class="w-full min-w-0 rounded-lg border border-[#274636]/50 bg-white px-2.5 py-1 text-sm font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-[#274636]/20 focus:border-[#274636]" placeholder="Judul percakapan..." />
                        <button type="submit" class="px-2.5 py-1 rounded-lg bg-[#274636] hover:bg-[#1e382b] text-white text-xs font-semibold transition shrink-0 cursor-pointer">Simpan</button>
                        <button type="button" data-chat-title-cancel class="px-2 py-1 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-slate-100 text-xs font-medium transition shrink-0 cursor-pointer">Batal</button>
                    </form>
                </div>

                <!-- ACTIONS -->
                <div class="flex items-center gap-2 shrink-0" x-data="{ openNotice: false }">
                    <button type="button" data-clear-chat class="hidden inline-flex items-center gap-1.5 px-2.5 sm:px-3 py-1.5 text-xs font-semibold text-rose-700 hover:text-rose-800 bg-rose-50 hover:bg-rose-100 rounded-lg border border-rose-200/80 transition cursor-pointer" title="Hapus percakapan saat ini">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                        <span class="hidden sm:inline">Hapus Chat</span>
                    </button>

                    <!-- Popover Panduan Privasi -->
                    <div class="relative">
                        <button type="button" data-compact-action="true" @click="openNotice = !openNotice" aria-label="Panduan dan privasi" class="inline-flex items-center justify-center gap-1.5 w-9 h-9 sm:w-auto sm:px-3 text-xs font-medium text-slate-600 hover:text-slate-900 bg-slate-50 hover:bg-slate-100 rounded-lg border border-slate-200/80 transition cursor-pointer">
                            <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            <span class="hidden sm:inline">Panduan &amp; Privasi</span>
                        </button>
                        <div x-show="openNotice" @click.away="openNotice = false" x-transition.opacity.duration.150ms x-cloak class="absolute right-0 top-full mt-2 w-72 sm:w-96 p-4 rounded-2xl bg-white border border-slate-200 shadow-xl z-50 text-xs text-slate-600 leading-relaxed">
                            <div class="flex items-center justify-between pb-2 mb-2 border-b border-slate-100">
                                <span class="font-bold text-slate-800">Kebijakan Privasi Asisten</span>
                                <button type="button" data-compact-action="true" @click="openNotice = false" aria-label="Tutup panduan privasi" class="inline-flex items-center justify-center w-7 h-7 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 font-bold text-sm leading-none cursor-pointer">&times;</button>
                            </div>
                            <p>{{ $privacyNotice }}</p>
                        </div>
                    </div>

                    <div class="hidden">
                        <div data-assistant-status role="status">
                            <span data-status-dot></span>
                            <span>{{ $assistantEnabled ? '' : 'Layanan belum diaktifkan' }}</span>
                        </div>
                    </div>
                </div>
            </header>
        @else
            <!-- HEADER STANDAR (UNTUK PUBLIK) -->
            <header class="px-3 sm:px-6 py-2.5 border-b border-[#e7e1d4] bg-white flex items-center justify-between gap-2 sm:gap-3 shrink-0">
                <div class="flex items-center gap-2.5 min-w-0 flex-1">
                    <button type="button" data-history-toggle aria-controls="public-assistant-history" aria-expanded="false" class="lg:hidden shrink-0 inline-flex items-center justify-center gap-1.5 rounded-lg border border-[#d9d5ca] bg-[#faf9f5] hover:bg-[#f1eee5] px-3 py-2 text-xs font-semibold text-[#274636] whitespace-nowrap transition cursor-pointer">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h10"/></svg>
                        <span>Riwayat</span>
                    </button>
                    <div class="min-w-0 flex-1">
                        <p class="hidden sm:block text-xs tracking-wide text-[#7b765f] truncate">{{ $audienceLabel }}</p>
                        <h2 class="font-serif text-sm sm:text-lg font-semibold text-[#274636] truncate">{{ $conversationTitle }}</h2>
                    </div>
                </div>
                <div data-assistant-status role="status" class="shrink-0 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-50 border border-emerald-200/80 text-xs font-semibold text-[#274636] whitespace-nowrap">
                    <span data-status-dot class="w-2 h-2 shrink-0 rounded-full bg-[#4c8b5e]"></span>
                    <span data-status-label class="hidden sm:inline">{{ $assistantEnabled ? 'Siap menerima pertanyaan' : 'Layanan belum diaktifkan' }}</span>
                    <span data-status-label-short class="sm:hidden">{{ $assistantEnabled ? 'Siap' : 'Nonaktif' }}</span>
                </div>
            </header>

        @endif

        <!-- TRANSCRIPT PESAN -->
        <div data-transcript-scroll class="flex-1 min-h-0 overflow-y-auto assistant-scroll">
            @if(!$isFullScreen)
                <details class="group bg-[#faf9f5] border-b border-[#e7e1d4]">
                    <summary class="px-3.5 sm:px-6 py-2 text-xs font-medium text-[#5f6258] flex items-center justify-between gap-2 cursor-pointer select-none list-none">
                        <span class="truncate">Panduan privasi: Jangan masukkan NIK atau data pribadi</span>
                        <svg class="w-4 h-4 shrink-0 text-[#7b765f] transition-transform group-open:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </summary>
                    <div class="px-3.5 sm:px-6 pb-2.5 text-xs leading-relaxed text-[#5f6258]">{{ $privacyNotice }}</div>
                </details>
            @endif
            <div data-transcript aria-live="polite" aria-relevant="additions text" class="{{ $isFullScreen ? 'w-full px-3 sm:px-6 lg:px-8 py-4 sm:py-6 space-y-4 sm:space-y-5' : 'px-3.5 sm:px-6 py-4 sm:py-6 space-y-4 sm:space-y-5' }}">
                <article data-welcome class="{{ $isFullScreen ? 'w-full' : 'w-full' }}">
                    @if($isFullScreen)
                        <div class="rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-6 shadow-2xs">
                            <div class="flex items-start gap-3 sm:gap-3.5">
                                <span class="shrink-0 w-9 h-9 sm:w-10 sm:h-10 rounded-xl flex items-center justify-center bg-[#274636] text-[#f4e8c8] font-serif text-sm sm:text-base font-bold shadow-xs" aria-hidden="true">T</span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-2 mb-1.5">
                                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                        <p class="text-xs font-bold text-[#274636] tracking-wide">Asisten TIMGRAVID</p>
                                    </div>
                                    <p class="text-sm leading-relaxed text-slate-700">{{ $welcomeMessage }}</p>
                                </div>
                            </div>
                        </div>
                    @else
                        <div class="flex gap-3 items-start">
                            <span class="shrink-0 w-8 h-8 rounded-lg flex items-center justify-center bg-[#274636] text-[#f4e8c8] font-serif text-sm font-bold shadow-2xs" aria-hidden="true">T</span>
                            <div class="bg-[#faf9f5] border border-[#e7e1d4] rounded-2xl rounded-tl-xs p-4 text-sm leading-relaxed text-slate-700">
                                <p class="text-xs font-bold text-[#274636] mb-1 flex items-center gap-1.5">
                                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                    Asisten TIMGRAVID
                                </p>
                                <p class="text-sm leading-relaxed text-slate-700">{{ $welcomeMessage }}</p>
                            </div>
                        </div>
                    @endif
                </article>
            </div>
        </div>

        <!-- FORM INPUT & SUGGESTED PROMPTS -->
        <div class="{{ $isFullScreen ? 'px-3 sm:px-6 lg:px-8 pb-3 sm:pb-4 pt-2 border-t border-slate-200/70 bg-white/95 backdrop-blur-xs shrink-0 max-h-[60%] sm:max-h-[70%] flex flex-col' : 'px-3 sm:px-6 pb-2.5 pt-2 border-t border-[#e7e1d4] bg-white shrink-0 max-h-[52%] sm:max-h-[55%] flex flex-col' }}">
            <div class="w-full min-h-0 flex flex-col">
                @if(count($suggestedPrompts) > 0)
                    <div data-prompts-toggle class="sm:hidden mb-2 flex items-center justify-between">
                        <button
                            type="button"
                            data-compact-action="true"
                            data-prompts-toggle-btn
                            aria-expanded="false"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border border-slate-200 bg-slate-50 text-xs font-semibold text-[#274636] hover:bg-slate-100 transition cursor-pointer"
                        >
                            <svg class="w-3.5 h-3.5 text-[#a17d43] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                            <span>Contoh pertanyaan ({{ count($suggestedPrompts) }})</span>
                            <svg data-prompts-chevron class="w-3.5 h-3.5 text-slate-400 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                        </button>
                    </div>
                @endif

                <div data-prompts class="flex flex-wrap gap-1.5 sm:gap-2 mb-2 sm:mb-2.5 max-h-36 sm:max-h-none min-h-0 overflow-y-auto assistant-scroll">
                    @foreach($suggestedPrompts as $prompt)
                        <button type="button" data-prompt="{{ $prompt }}" class="{{ $isFullScreen ? 'group max-w-full rounded-xl border border-slate-200/90 bg-slate-50/80 hover:bg-[#274636]/5 hover:border-[#274636]/30 px-3 py-1.5 text-left text-xs text-slate-700 hover:text-[#274636] transition active:scale-[0.98] flex items-center gap-1.5 cursor-pointer' : 'max-w-full rounded-lg border border-[#d9d5ca] bg-[#fbfaf6] px-3 py-1.5 text-left text-xs text-[#425b46] hover:border-[#a17d43] hover:bg-[#f5f2e9] transition cursor-pointer focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#a17d43]' }}">
                            @if($isFullScreen)
                                <svg class="w-3 h-3 text-[#a17d43] group-hover:text-[#274636] shrink-0 transition" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                            @endif
                            <span class="break-words">{{ $prompt }}</span>
                        </button>
                    @endforeach
                </div>

                <form data-chat-form data-no-global-loading class="{{ $isFullScreen ? 'rounded-2xl border border-slate-300/90 bg-white focus-within:border-[#274636] focus-within:ring-2 focus-within:ring-[#274636]/15 shadow-xs transition overflow-hidden shrink-0' : 'rounded-xl border border-[#c9c8bc] bg-white focus-within:border-[#274636] focus-within:ring-2 focus-within:ring-[#274636]/15 overflow-hidden shrink-0' }}">
                    <label for="assistant-message" class="sr-only">Tulis pertanyaan</label>
                    <textarea id="assistant-message" data-message-input rows="2" maxlength="2000" placeholder="{{ $isFullScreen ? 'Tulis pertanyaan seputar sejarah atau operasional...' : 'Tulis pertanyaan seputar sejarah atau makam...' }}" class="{{ $isFullScreen ? 'block w-full resize-none min-h-[42px] sm:min-h-[48px] max-h-28 border-0 bg-transparent px-3.5 sm:px-4 pt-2.5 pb-1 text-base sm:text-sm leading-relaxed text-slate-800 placeholder:text-slate-400 focus:ring-0 focus:outline-none' : 'block w-full resize-none min-h-[42px] sm:min-h-[60px] max-h-28 border-0 bg-transparent px-3.5 sm:px-4 pt-2.5 pb-1 text-base sm:text-sm leading-relaxed text-[#252a25] placeholder:text-[#888b80] focus:ring-0 focus:outline-none' }}" {{ $assistantEnabled ? '' : 'disabled' }}></textarea>
                    <div class="flex items-center justify-between gap-3 px-3.5 pb-2 pt-1">
                        <p class="text-[11px] text-slate-400 hidden sm:block">Tekan <kbd class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px] border border-slate-200">Enter</kbd> kirim &middot; <kbd class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px] border border-slate-200">Shift+Enter</kbd> baris baru</p>
                        <div class="flex items-center gap-2.5 ml-auto">
                            <span data-character-count class="text-[11px] font-mono text-slate-400">0/2000</span>
                            <button type="submit" data-send-button class="{{ $isFullScreen ? 'inline-flex items-center gap-1.5 bg-[#274636] hover:bg-[#1e382b] text-white px-4 py-1.5 rounded-xl text-xs font-semibold transition shadow-xs active:scale-95 disabled:cursor-not-allowed disabled:opacity-50 cursor-pointer' : 'inline-flex items-center justify-center gap-1.5 min-w-24 rounded-lg bg-[#274636] text-white px-4 py-2 text-xs font-semibold hover:bg-[#1d382a] transition disabled:cursor-not-allowed disabled:opacity-50 cursor-pointer focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#a17d43]' }}" {{ $assistantEnabled ? '' : 'disabled' }}>
                                <span data-send-label>Kirim</span>
                                <svg data-send-icon class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
                            </button>
                        </div>
                    </div>
                </form>
                <p data-error role="alert" class="hidden mt-2 text-xs text-rose-600 font-semibold"></p>

                @if($isFullScreen)
                    <p class="hidden sm:block text-xs text-center text-slate-400 mt-2">
                        Pertanyaan operasional bersifat baca-saja. Jangan masukkan data pribadi (NIK, kontak, alamat, atau rincian pembayaran).
                    </p>
                @endif
            </div>
        </div>
    </section>
</div>

<style>
    [data-assistant-chat] button:not([data-compact-action]),
    [data-assistant-chat] input {
        min-width: 44px;
        min-height: 44px;
    }
    [data-assistant-chat] button[data-compact-action] {
        min-width: 28px;
        min-height: 28px;
    }
    [data-assistant-chat] :is(.text-xs, [class~="text-[10px]"], [class~="text-[11px]"], [class~="text-[12px]"]) {
        font-size: 0.875rem;
        line-height: 1.25rem;
    }
    /* Subtle unobtrusive scrollbar for assistant sidebar & transcript */
    .assistant-scroll {
        scrollbar-width: thin;
        scrollbar-color: transparent transparent;
        overscroll-behavior: contain;
        -webkit-overflow-scrolling: touch;
        touch-action: pan-y;
    }
    .assistant-scroll:hover {
        scrollbar-color: rgba(148, 163, 184, 0.45) transparent;
    }
    .assistant-scroll::-webkit-scrollbar {
        width: 5px;
    }
    .assistant-scroll::-webkit-scrollbar-track {
        background: transparent;
    }
    .assistant-scroll::-webkit-scrollbar-thumb {
        background-color: transparent;
        border-radius: 9999px;
    }
    .assistant-scroll:hover::-webkit-scrollbar-thumb {
        background-color: rgba(148, 163, 184, 0.45);
    }
    @keyframes assistant-dot-pulse {
        0%, 80%, 100% { opacity: 0.25; transform: scale(0.85); }
        40% { opacity: 1; transform: scale(1); }
    }
    .assistant-thinking-dot {
        display: inline-block;
        width: 6px;
        height: 6px;
        border-radius: 9999px;
        background-color: #274636;
        animation: assistant-dot-pulse 1.2s infinite ease-in-out;
    }
    .assistant-thinking-dot:nth-child(2) { animation-delay: 0.2s; }
    .assistant-thinking-dot:nth-child(3) { animation-delay: 0.4s; }
</style>

@if($isFullScreen)
    <style>
        /* Scoped modern styles for Assistant bubbles */
        [data-assistant-chat] [data-transcript] article[data-role="user"] > div > span {
            border-radius: 9999px !important;
            background-color: #e2e8f0 !important;
            color: #334155 !important;
            font-weight: 700 !important;
            font-size: 12px !important;
        }
        [data-assistant-chat] [data-transcript] article[data-role="user"] > div > div {
            border-radius: 1.15rem !important;
            border-top-right-radius: 0.25rem !important;
            background-color: #274636 !important;
            color: #ffffff !important;
            padding: 0.7rem 1.05rem !important;
            box-shadow: 0 1px 3px rgba(39, 70, 54, 0.14) !important;
        }
        [data-assistant-chat] [data-transcript] article[data-role="user"] > div > div p {
            color: #ffffff !important;
        }
        [data-assistant-chat] [data-transcript] article[data-role="assistant"] {
            max-width: 100% !important;
        }
        [data-assistant-chat] [data-transcript] article[data-role="assistant"] > div > span {
            border-radius: 0.75rem !important;
            background-color: #274636 !important;
            color: #f4e8c8 !important;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08) !important;
        }
        [data-assistant-chat] [data-transcript] article[data-role="assistant"] > div > div {
            background-color: #ffffff !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 1.15rem !important;
            border-top-left-radius: 0.25rem !important;
            padding: 0.95rem 1.15rem !important;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03) !important;
        }
    </style>
@endif
