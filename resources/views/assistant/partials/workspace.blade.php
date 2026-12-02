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
    x-data="{ mobileSidebarOpen: false }"
    @close-assistant-mobile-sidebar.window="mobileSidebarOpen = false"
    class="{{ $isFullScreen ? 'relative w-full h-full min-h-0 flex-1 grid grid-cols-1 lg:grid-cols-[280px_minmax(0,1fr)] bg-white overflow-hidden' : 'grid grid-cols-1 lg:grid-cols-[248px_minmax(0,1fr)] bg-white border border-[#d9d5ca] shadow-[0_24px_80px_rgba(26,46,35,0.13)] min-h-[640px] overflow-hidden' }}"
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
            class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs z-40 lg:hidden"
            x-cloak
        ></div>
    @endif

    <!-- ASIDE / RIWAYAT (MOBILE SLIDE-OVER + DESKTOP STATIC) -->
    <aside
        class="{{ $isFullScreen ? 'fixed inset-y-0 left-0 z-50 w-72 lg:static lg:w-full lg:min-w-0 lg:translate-x-0 h-full min-h-0 flex flex-col border-r border-slate-200 bg-white lg:bg-slate-50/70 shadow-2xl lg:shadow-none transition-transform duration-200 ease-in-out overflow-hidden' : 'border-b lg:border-b-0 lg:border-r border-[#e7e1d4] bg-[#f5f2e9] flex flex-col min-w-0' }}"
        @if($isFullScreen) :class="mobileSidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'" @endif
    >
        @if($isFullScreen)
            <!-- Mobile Header Drawer with Close Button -->
            <div class="lg:hidden flex items-center justify-between p-4 border-b border-slate-200 bg-slate-50">
                <span class="font-bold text-sm text-slate-800">Riwayat Percakapan</span>
                <button type="button" @click="mobileSidebarOpen = false" class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-200/60 transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
        @endif

        <div class="{{ $isFullScreen ? 'p-4 border-b border-slate-200 bg-white/50' : 'p-5 border-b border-[#e7e1d4]' }}">
            <button type="button" data-new-chat class="{{ $isFullScreen ? 'w-full inline-flex justify-center items-center gap-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white px-4 py-2.5 text-xs font-bold transition shadow-sm active:scale-95' : 'w-full inline-flex justify-center items-center gap-2 rounded-sm bg-[#274636] text-white px-4 py-3 text-sm font-semibold hover:bg-[#1d382a] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#a17d43]' }}">
                @if($isFullScreen)
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                @else
                    <span aria-hidden="true">＋</span>
                @endif
                Percakapan baru
            </button>
        </div>

        <div class="{{ $isFullScreen ? 'px-4 pt-3 pb-1.5 flex items-center justify-between gap-3' : 'px-5 pt-5 pb-2 flex items-center justify-between gap-3' }}">
            <h2 class="{{ $isFullScreen ? 'text-xs font-bold uppercase tracking-wider text-slate-500' : 'font-serif text-lg text-[#274636]' }}">Riwayat</h2>
            <button type="button" data-clear-all-history class="hidden text-[11px] font-semibold text-rose-600 hover:text-rose-700 hover:underline transition" title="Hapus semua percakapan">Hapus Semua</button>
            @if(!$isFullScreen)
                <button type="button" data-clear-chat class="hidden text-xs text-[#7d4942] hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#a17d43]">Hapus</button>
            @endif
        </div>

        <p data-history-empty class="{{ $isFullScreen ? 'px-4 py-3 text-xs leading-relaxed text-slate-400' : 'px-5 pb-5 text-xs leading-relaxed text-[#686b5e]' }}">Percakapan Anda akan tersimpan di sini pada sesi ini.</p>

        <nav data-history-list aria-label="Riwayat percakapan" class="{{ $isFullScreen ? 'px-3 pb-3 space-y-1 flex-1 min-h-0 overflow-y-auto assistant-scroll' : 'px-3 pb-4 space-y-1 max-h-64 lg:max-h-[430px] overflow-y-auto assistant-scroll' }}"></nav>

        <div class="{{ $isFullScreen ? 'mt-auto px-4 py-3 border-t border-slate-200 text-[11px] leading-relaxed text-slate-400 bg-white/40' : 'mt-auto px-5 py-4 border-t border-[#e7e1d4] text-[11px] leading-relaxed text-[#686b5e]' }}">
            Riwayat hanya dapat dibuka oleh pemilik sesi ini.
        </div>
    </aside>

    <!-- SECTION CHAT UTAMA -->
    <section class="min-w-0 min-h-0 flex flex-col {{ $isFullScreen ? 'h-full bg-white overflow-hidden' : '' }}" aria-label="Percakapan dengan Asisten AI">

        @if($isFullScreen)
            <!-- SIMPLIFIED HEADER (UNTUK INTERNAL ADMIN FIT TO SCREEN) -->
            <header class="px-4 sm:px-6 py-3 border-b border-slate-200 bg-white flex items-center justify-between shrink-0 gap-3">
                <div class="flex items-center gap-2.5 sm:gap-3 min-w-0">
                    <!-- Mobile Hamburger Button to Toggle History Drawer -->
                    <button type="button" @click="mobileSidebarOpen = true" class="lg:hidden inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-xl transition shadow-2xs shrink-0" title="Buka Riwayat Percakapan">
                        <svg class="w-4 h-4 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        <span class="hidden xs:inline">Riwayat</span>
                    </button>

                    <div class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-[#274636] text-[#f4e8c8] flex items-center justify-center font-bold text-sm sm:text-base shadow-sm font-serif shrink-0">
                        T
                    </div>
                    <div class="min-w-0 truncate">
                        <div class="flex items-center gap-2">
                            <h1 class="font-serif font-bold text-sm sm:text-base text-slate-800 leading-none truncate">Asisten AI</h1>
                            <span class="hidden sm:inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200 shrink-0">
                                {{ $audienceLabel }}
                            </span>
                        </div>
                        <p class="text-[11px] text-slate-400 mt-1 leading-none truncate hidden sm:block">Rujukan pengetahuan artikel terbit & operasional makam</p>
                    </div>
                </div>

                <!-- ACTIONS: HAPUS CHAT INI & PANDUAN PRIVASI -->
                <div class="flex items-center gap-2 sm:gap-3 shrink-0" x-data="{ openNotice: false }">
                    <!-- Tombol Hapus Chat Aktif (Tampil otomatis saat percakapan dibuka) -->
                    <button type="button" data-clear-chat class="hidden inline-flex items-center gap-1.5 px-2.5 sm:px-3 py-1.5 text-xs font-semibold text-rose-700 hover:text-rose-800 bg-rose-50 hover:bg-rose-100 rounded-xl border border-rose-200 transition shadow-2xs" title="Hapus percakapan saat ini">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                        <span class="hidden sm:inline">Hapus Chat</span>
                    </button>

                    <!-- Popover Panduan Privasi -->
                    <div class="relative">
                        <button type="button" @click="openNotice = !openNotice" class="inline-flex items-center gap-1.5 px-2.5 sm:px-3 py-1.5 text-xs font-medium text-slate-600 hover:text-slate-900 bg-slate-50 hover:bg-slate-100 rounded-xl border border-slate-200 transition shadow-2xs">
                            <svg class="w-3.5 h-3.5 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            <span class="hidden sm:inline">Panduan & Privasi</span>
                        </button>
                        <div x-show="openNotice" @click.away="openNotice = false" x-cloak class="absolute right-0 top-full mt-2 w-72 sm:w-96 p-4 rounded-2xl bg-white border border-slate-200 shadow-xl z-50 text-xs text-slate-600 leading-relaxed">
                            <div class="flex items-center justify-between pb-2 mb-2 border-b border-slate-100">
                                <span class="font-bold text-slate-800">Kebijakan Privasi Asisten</span>
                                <button type="button" @click="openNotice = false" class="text-slate-400 hover:text-slate-600 font-bold">&times;</button>
                            </div>
                            <p>{{ $privacyNotice }}</p>
                        </div>
                    </div>

                    <!-- ELEMEN STATUS TERSEMBUNYI UNTUK KOMPATIBILITAS ASSISTANT.JS (TEKS 'Siap menerima pertanyaan' DIHAPUS DARI TAMPILAN) -->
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
            <header class="px-5 sm:px-8 py-5 border-b border-[#e7e1d4] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <p class="text-xs tracking-wide text-[#7b765f]">{{ $audienceLabel }}</p>
                    <h2 class="font-serif text-2xl text-[#274636] mt-1">{{ $conversationTitle }}</h2>
                </div>
                <div data-assistant-status role="status" class="inline-flex items-center gap-2 text-xs font-semibold text-[#486b52]">
                    <span data-status-dot class="w-2 h-2 rounded-full bg-[#73936b]"></span>
                    {{ $assistantEnabled ? 'Siap menerima pertanyaan' : 'Layanan belum diaktifkan' }}
                </div>
            </header>

            <div class="px-5 sm:px-8 py-4 bg-[#faf9f5] border-b border-[#e7e1d4] text-xs leading-relaxed text-[#5f6258]">
                {{ $privacyNotice }}
            </div>
        @endif

        <!-- TRANSCRIPT PESAN -->
        <div data-transcript aria-live="polite" aria-relevant="additions text" class="{{ $isFullScreen ? 'flex-1 min-h-0 px-4 sm:px-8 py-5 space-y-5 overflow-y-auto assistant-scroll' : 'flex-1 px-5 sm:px-8 py-7 space-y-6 overflow-y-auto assistant-scroll min-h-[330px] max-h-[58vh] lg:max-h-[520px]' }}">
            <article data-welcome class="max-w-2xl">
                <div class="flex gap-3 items-start">
                    <span class="shrink-0 w-8 h-8 rounded-lg flex items-center justify-center bg-[#274636] text-[#f4e8c8] font-serif text-sm font-bold shadow-2xs" aria-hidden="true">T</span>
                    <div class="bg-slate-50 border border-slate-200/80 rounded-2xl rounded-tl-xs p-4 text-sm leading-relaxed text-slate-700 shadow-2xs">
                        <p class="text-xs font-bold text-emerald-800 mb-1 flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                            Asisten TIMGRAVID
                        </p>
                        <p class="text-sm leading-relaxed text-slate-700">{{ $welcomeMessage }}</p>
                    </div>
                </div>
            </article>
        </div>

        <!-- FORM INPUT & SUGGESTED PROMPTS -->
        <div class="{{ $isFullScreen ? 'px-4 sm:px-8 pb-3 sm:pb-4 pt-2 border-t border-slate-100 bg-white shrink-0' : 'px-5 sm:px-8 pb-5' }}">
            <div data-prompts class="flex flex-wrap gap-1.5 sm:gap-2 mb-2 sm:mb-3">
                @foreach($suggestedPrompts as $prompt)
                    <button type="button" data-prompt="{{ $prompt }}" class="{{ $isFullScreen ? 'rounded-full border border-slate-200 bg-slate-50 hover:bg-slate-100 hover:border-slate-300 px-3 py-1 sm:px-3.5 sm:py-1.5 text-xs text-slate-700 transition active:scale-95 flex items-center gap-1.5 shadow-2xs' : 'rounded-sm border border-[#d9d5ca] bg-[#fbfaf6] px-3 py-2 text-xs text-[#425b46] hover:border-[#a17d43] hover:bg-[#f5f2e9] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#a17d43]' }}">
                        @if($isFullScreen)
                            <svg class="w-3 h-3 text-[#a17d43] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                        @endif
                        <span class="truncate max-w-[240px] sm:max-w-none">{{ $prompt }}</span>
                    </button>
                @endforeach
            </div>

            <form data-chat-form data-no-global-loading class="{{ $isFullScreen ? 'rounded-2xl border border-slate-300 bg-white focus-within:border-slate-800 focus-within:ring-2 focus-within:ring-slate-800/10 shadow-sm transition overflow-hidden' : 'border border-[#c9c8bc] bg-white focus-within:border-[#58765c] focus-within:ring-1 focus-within:ring-[#58765c]' }}">
                <label for="assistant-message" class="sr-only">Tulis pertanyaan</label>
                <textarea id="assistant-message" data-message-input rows="2" maxlength="2000" placeholder="Tulis pertanyaan Anda seputar sejarah atau operasional..." class="{{ $isFullScreen ? 'block w-full resize-none min-h-[48px] sm:min-h-[52px] max-h-32 border-0 bg-transparent px-3 sm:px-4 pt-2.5 sm:pt-3 text-sm leading-relaxed text-slate-800 placeholder:text-slate-400 focus:ring-0 focus:outline-none' : 'block w-full resize-y min-h-[72px] border-0 bg-transparent px-4 pt-4 text-sm leading-relaxed text-[#252a25] placeholder:text-[#888b80] focus:ring-0' }}" {{ $assistantEnabled ? '' : 'disabled' }}></textarea>
                <div class="flex items-center justify-between gap-3 px-3 sm:px-3.5 pb-2 pt-1">
                    <p class="text-[11px] text-slate-400 hidden sm:block">Tekan <kbd class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px] border border-slate-200">Enter</kbd> untuk kirim, <kbd class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[10px] border border-slate-200">Shift+Enter</kbd> baris baru</p>
                    <div class="flex items-center gap-2 sm:gap-3 ml-auto">
                        <span data-character-count class="text-[11px] font-mono text-slate-400">0/2000</span>
                        <button type="submit" data-send-button class="{{ $isFullScreen ? 'inline-flex items-center gap-1.5 bg-slate-800 hover:bg-slate-900 text-white px-3.5 py-1.5 sm:px-4 sm:py-2 rounded-xl text-xs font-bold transition shadow-sm active:scale-95 disabled:cursor-not-allowed disabled:opacity-50' : 'min-w-24 bg-[#274636] text-white px-4 py-2.5 text-xs font-bold hover:bg-[#1d382a] disabled:cursor-not-allowed disabled:opacity-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#a17d43]' }}" {{ $assistantEnabled ? '' : 'disabled' }}>
                            <span>Kirim</span>
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
                        </button>
                    </div>
                </div>
            </form>
            <p data-error role="alert" class="hidden mt-2 text-xs text-rose-600 font-semibold"></p>

            @if($isFullScreen)
                <p class="text-[10px] sm:text-[11px] text-center text-slate-400 mt-2 truncate">
                    Pertanyaan operasional bersifat baca-saja. Jangan masukkan data pribadi (NIK, kontak, alamat, atau rincian pembayaran).
                </p>
            @endif
        </div>
    </section>
</div>

<style>
    /* Subtle unobtrusive scrollbar for assistant sidebar & transcript */
    .assistant-scroll {
        scrollbar-width: thin;
        scrollbar-color: transparent transparent;
        overscroll-behavior: contain;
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
</style>

@if($isFullScreen)
    <style>
        /* Scoped modern styles for Assistant bubbles and history */
        [data-assistant-chat] [data-transcript] article[data-role="user"] > div > span {
            border-radius: 9999px !important;
            background-color: #f1f5f9 !important;
            color: #334155 !important;
            font-weight: 700 !important;
            font-size: 11px !important;
        }
        [data-assistant-chat] [data-transcript] article[data-role="user"] > div > div {
            border-radius: 1.25rem !important;
            border-top-right-radius: 0.25rem !important;
            background-color: #1e293b !important;
            color: #ffffff !important;
            padding: 0.75rem 1.15rem !important;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05) !important;
        }
        [data-assistant-chat] [data-transcript] article[data-role="user"] > div > div p {
            color: #ffffff !important;
        }
        [data-assistant-chat] [data-transcript] article[data-role="assistant"] {
            max-width: 48rem !important;
        }
        [data-assistant-chat] [data-transcript] article[data-role="assistant"] > div > span {
            border-radius: 0.75rem !important;
            background-color: #274636 !important;
            color: #f4e8c8 !important;
            box-shadow: 0 2px 4px rgba(0,0,0,0.06) !important;
        }
        [data-assistant-chat] [data-transcript] article[data-role="assistant"] > div > div {
            background-color: #f8fafc !important;
            border: 1px solid #e2e8f0 !important;
            border-radius: 1.25rem !important;
            border-top-left-radius: 0.25rem !important;
            padding: 1rem 1.25rem !important;
            box-shadow: 0 1px 3px rgba(0,0,0,0.02) !important;
        }
        [data-assistant-chat] [data-transcript] article[data-role="assistant"] > div > div > p:first-child {
            color: #274636 !important;
            font-weight: 700 !important;
        }
    </style>
@endif
