@extends('layouts.admin')

@section('title', 'Asisten AI')

@section('content')
    @php
        $canAskOperational = in_array(Auth::user()->role, ['admin', 'super_admin'], true);
    @endphp
    <section class="max-w-7xl mx-auto space-y-6">
        <header class="border-l-4 border-[#a17d43] pl-5 py-1">
            <p class="text-sm text-slate-500">Tambahan · Asisten berbasis sumber TIMGRAVID</p>
            <h1 class="mt-2 text-3xl font-serif font-bold text-[#274636]">Asisten AI</h1>
            <p class="mt-2 max-w-3xl text-sm leading-relaxed text-slate-600">Jawaban pengetahuan memakai artikel terbit. Admin dan super admin juga dapat memeriksa hubungan keluarga terverifikasi serta saran ketersediaan yang dibaca langsung dari data blok.</p>
        </header>

        @include('assistant.partials.workspace', [
            'assistantEnabled' => $assistantEnabled,
            'audienceLabel' => 'Ruang kerja ' . str_replace('_', ' ', Auth::user()->role),
            'conversationTitle' => 'Apa yang perlu dicari?',
            'privacyNotice' => $canAskOperational
                ? 'Pertanyaan operasional hanya untuk admin dan super admin. Jangan masukkan NIK, kontak, alamat, data darurat, atau rincian pembayaran; asisten tidak memproses data tersebut.'
                : 'Akses Anda terbatas pada pengetahuan publik. Pertanyaan operasional keluarga, ketersediaan blok, identitas, kontak, dan pembayaran memerlukan role admin.',
            'welcomeMessage' => $assistantEnabled
                ? 'Saya mencari jawaban pada sumber TIMGRAVID dan menampilkan rujukannya. Pemeriksaan operasional bersifat baca saja dan tidak mengubah data.'
                : 'Layanan AI belum diaktifkan. Petugas sistem perlu menyiapkan Ollama, Qdrant, dan indeks pengetahuan sebelum percakapan tersedia.',
            'suggestedPrompts' => $canAskOperational
                ? ['Ringkas artikel sejarah yang tersedia', 'Periksa hubungan keluarga untuk [nama lengkap]', 'Ada blok tersedia di lokasi keluarga [nama lengkap]?']
                : ['Ringkas artikel sejarah yang tersedia', 'Sumber apa yang dapat digunakan asisten?'],
            'chatUrl' => route('assistant.internal.chat'),
            'historyUrl' => route('assistant.internal.history'),
            'conversationUrl' => url('/app/asisten-ai/history'),
            'deleteUrl' => url('/app/asisten-ai/history'),
        ])
    </section>
@endsection
