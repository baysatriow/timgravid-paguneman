<div
    data-assistant-chat
    data-enabled="{{ $assistantEnabled ? 'true' : 'false' }}"
    data-chat-url="{{ $chatUrl }}"
    data-history-url="{{ $historyUrl }}"
    data-conversation-url="{{ $conversationUrl }}"
    data-delete-url="{{ $deleteUrl }}"
    data-csrf="{{ csrf_token() }}"
    class="grid grid-cols-1 lg:grid-cols-[248px_minmax(0,1fr)] bg-white border border-[#d9d5ca] shadow-[0_24px_80px_rgba(26,46,35,0.13)] min-h-[640px] overflow-hidden"
>
    <aside class="border-b lg:border-b-0 lg:border-r border-[#e7e1d4] bg-[#f5f2e9] flex flex-col">
        <div class="p-5 border-b border-[#e7e1d4]">
            <button type="button" data-new-chat class="w-full inline-flex justify-center items-center gap-2 rounded-sm bg-[#274636] text-white px-4 py-3 text-sm font-semibold hover:bg-[#1d382a] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#a17d43]">
                <span aria-hidden="true">＋</span>
                Percakapan baru
            </button>
        </div>
        <div class="px-5 pt-5 pb-2 flex items-center justify-between gap-3">
            <h2 class="font-serif text-lg text-[#274636]">Riwayat</h2>
            <button type="button" data-clear-chat class="hidden text-xs text-[#7d4942] hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#a17d43]">Hapus</button>
        </div>
        <p data-history-empty class="px-5 pb-5 text-xs leading-relaxed text-[#686b5e]">Percakapan Anda akan tersimpan di sini pada sesi ini.</p>
        <nav data-history-list aria-label="Riwayat percakapan" class="px-3 pb-4 space-y-1 max-h-64 lg:max-h-[430px] overflow-y-auto"></nav>
        <div class="mt-auto px-5 py-4 border-t border-[#e7e1d4] text-[11px] leading-relaxed text-[#686b5e]">
            Riwayat hanya dapat dibuka oleh pemilik sesi ini.
        </div>
    </aside>

    <section class="min-w-0 flex flex-col" aria-label="Percakapan dengan Asisten AI">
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

        <div data-transcript aria-live="polite" aria-relevant="additions text" class="flex-1 px-5 sm:px-8 py-7 space-y-6 overflow-y-auto min-h-[330px] max-h-[58vh] lg:max-h-[520px]">
            <article data-welcome class="max-w-2xl">
                <div class="flex gap-3 items-start">
                    <span class="shrink-0 w-9 h-9 flex items-center justify-center bg-[#274636] text-[#f4e8c8] font-serif text-lg" aria-hidden="true">T</span>
                    <div>
                        <p class="text-xs font-semibold text-[#647263] mb-2">Asisten TIMGRAVID</p>
                        <p class="text-sm leading-7 text-[#343a32]">{{ $welcomeMessage }}</p>
                    </div>
                </div>
            </article>
        </div>

        <div class="px-5 sm:px-8 pb-5">
            <div data-prompts class="flex flex-wrap gap-2 mb-4">
                @foreach($suggestedPrompts as $prompt)
                    <button type="button" data-prompt="{{ $prompt }}" class="rounded-sm border border-[#d9d5ca] bg-[#fbfaf6] px-3 py-2 text-xs text-[#425b46] hover:border-[#a17d43] hover:bg-[#f5f2e9] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#a17d43]">{{ $prompt }}</button>
                @endforeach
            </div>
            <form data-chat-form data-no-global-loading class="border border-[#c9c8bc] bg-white focus-within:border-[#58765c] focus-within:ring-1 focus-within:ring-[#58765c]">
                <label for="assistant-message" class="sr-only">Tulis pertanyaan</label>
                <textarea id="assistant-message" data-message-input rows="2" maxlength="2000" placeholder="Tulis pertanyaan Anda…" class="block w-full resize-y min-h-[72px] border-0 bg-transparent px-4 pt-4 text-sm leading-relaxed text-[#252a25] placeholder:text-[#888b80] focus:ring-0" {{ $assistantEnabled ? '' : 'disabled' }}></textarea>
                <div class="flex items-center justify-between gap-3 px-3 pb-3">
                    <p class="text-[11px] text-[#77796f]">Tekan Enter untuk mengirim, Shift + Enter untuk baris baru.</p>
                    <div class="flex items-center gap-3">
                        <span data-character-count class="text-[11px] text-[#888b80]">0/2000</span>
                        <button type="submit" data-send-button class="min-w-24 bg-[#274636] text-white px-4 py-2.5 text-xs font-bold hover:bg-[#1d382a] disabled:cursor-not-allowed disabled:opacity-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#a17d43]" {{ $assistantEnabled ? '' : 'disabled' }}>Kirim</button>
                    </div>
                </div>
            </form>
            <p data-error role="alert" class="hidden mt-3 text-sm text-[#8d3d35]"></p>
        </div>
    </section>
</div>
