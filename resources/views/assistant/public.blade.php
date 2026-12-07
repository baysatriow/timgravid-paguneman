@extends('layouts.app')

@section('title', 'Asisten AI')

@section('content')
    <div data-public-assistant-page class="h-[100dvh] min-h-[480px] flex flex-col">
        <section id="hero-section" class="relative shrink-0 overflow-hidden bg-[#274636] pt-20 sm:pt-24 md:pt-28 pb-2.5 sm:pb-3 text-white">
            <div class="absolute inset-0 opacity-[0.08]" aria-hidden="true" style="background-image: repeating-linear-gradient(135deg, transparent, transparent 26px, #f3e8c9 27px, transparent 28px);"></div>
            <div class="relative max-w-7xl mx-auto px-4 sm:px-8">
                <div class="max-w-3xl">
                    <h1 class="font-serif text-lg sm:text-xl md:text-2xl leading-tight text-[#fbf6e9]">Ruang bertanya TIMGRAVID</h1>
                    <p class="hidden md:block mt-1 text-sm text-[#e1e7dc]">Tanyakan sejarah Timbanganten, catatan makam, dan tautan keluarga terverifikasi yang telah disetujui yayasan untuk dibagikan.</p>
                </div>
            </div>
        </section>

        <section class="relative flex-1 min-h-0 py-2 sm:py-3 px-2 sm:px-6">
            <div class="max-w-7xl mx-auto h-full flex flex-col">
                @include('assistant.partials.workspace', [
                    'assistantEnabled' => $assistantEnabled,
                    'audienceLabel' => 'Layanan informasi publik',
                    'conversationTitle' => 'Tanya tentang sejarah dan makam',
                    'privacyNotice' => 'Jangan masukkan NIK, nomor telepon, alamat, atau informasi pribadi. Hubungan keluarga hanya ditampilkan dari tautan terverifikasi jika semua catatan makam terkait disetujui yayasan. Status blok dan data operasional tetap terbatas untuk staf.',
                    'welcomeMessage' => 'Saya membantu mencari artikel sejarah, catatan makam, dan tautan keluarga terverifikasi yang telah disetujui yayasan. Jika sumbernya tidak cukup, saya akan menyampaikannya.',
                    'suggestedPrompts' => ['Ceritakan sejarah Timbanganten', 'Hubungan keluarga dari [nama lengkap]?', 'Apa saja sumber sejarah yang tersedia?'],
                    'chatUrl' => route('assistant.public.chat'),
                    'historyUrl' => route('assistant.public.history'),
                    'conversationUrl' => url('/asisten-ai/history'),
                    'deleteUrl' => url('/asisten-ai/history'),
                ])
            </div>
        </section>
    </div>
    <p class="max-w-7xl mx-auto px-4 sm:px-6 py-3 text-sm leading-relaxed text-[#686b5e]">Jawaban AI dapat keliru. Gunakan tautan sumber untuk memeriksa informasi dan hubungi yayasan untuk konfirmasi resmi.</p>
@endsection
