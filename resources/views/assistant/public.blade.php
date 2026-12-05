@extends('layouts.app')

@section('title', 'Asisten AI')

@section('content')
    <section id="hero-section" class="relative overflow-hidden bg-[#274636] pt-32 pb-20 text-white">
        <div class="absolute inset-0 opacity-[0.08]" aria-hidden="true" style="background-image: repeating-linear-gradient(135deg, transparent, transparent 26px, #f3e8c9 27px, transparent 28px);"></div>
        <div class="relative max-w-7xl mx-auto px-6 sm:px-8">
            <div class="max-w-3xl">
                <p class="text-sm text-[#dec28b]">Arsip dan informasi yayasan</p>
                <h1 class="mt-3 font-serif text-4xl md:text-5xl leading-tight text-[#fbf6e9]">Ruang bertanya TIMGRAVID</h1>
                <p class="mt-5 max-w-2xl text-sm md:text-base leading-7 text-[#e1e7dc]">Tanyakan sejarah Timbanganten, catatan makam, dan tautan keluarga terverifikasi yang telah disetujui yayasan untuk dibagikan.</p>
            </div>
        </div>
    </section>

    <section class="relative -mt-10 pb-20 px-4 sm:px-6">
        <div class="max-w-7xl mx-auto">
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
            <p class="mt-4 max-w-3xl text-sm leading-relaxed text-[#686b5e]">Jawaban AI dapat keliru. Gunakan tautan sumber untuk memeriksa informasi dan hubungi yayasan untuk konfirmasi resmi.</p>
        </div>
    </section>
@endsection
