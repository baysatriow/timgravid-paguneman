@extends('layouts.admin')

@section('title', 'Asisten AI')
@section('main_class', 'p-0 overflow-hidden flex flex-col h-[calc(100dvh-4rem)] sm:h-[calc(100dvh-5rem)] lg:h-auto')

@section('header_left')
    <div class="flex items-center gap-3 min-w-0">
        <div class="w-9 h-9 rounded-xl bg-[#274636] text-[#f4e8c8] flex items-center justify-center font-bold text-base shadow-xs font-serif shrink-0">
            T
        </div>
        <div class="min-w-0">
            <div class="flex items-center gap-2">
                <h1 class="font-serif font-bold text-base text-slate-800 leading-none truncate">Asisten AI</h1>
                <span class="hidden sm:inline-flex items-center px-2 py-0.5 rounded-full text-sm font-semibold bg-emerald-50 text-emerald-800 border border-emerald-200/80 shrink-0 capitalize">
                    Ruang kerja {{ str_replace('_', ' ', Auth::user()->role) }}
                </span>
            </div>
            <p class="text-sm text-slate-400 mt-1 leading-none truncate hidden sm:block">Rujukan artikel sejarah terbit &amp; operasional makam</p>
        </div>
    </div>
@endsection

@section('content')
    @php
        $role = Auth::user()->role;
        $chatTemplates = [
            'super_admin' => [
                'privacyNotice' => 'Asisten ini hanya membantu melihat ringkasan informasi artikel, hubungan keluarga terverifikasi, blok makam, pesanan, penanggung jawab, dan perpanjangan tanpa mengubah data apa pun. Informasi sensitif seperti NIK, kontak, alamat, dan rincian pembayaran tetap dijaga kerahasiaannya.',
                'welcomeMessage' => 'Halo! Saya siap membantu Anda mencari arsip sejarah TIMGRAVID serta mengecek ringkasan data operasional seperti blok makam, pesanan, penanggung jawab, dan perpanjangan.',
                'suggestedPrompts' => [
                    'Apa saja yang bisa dilakukan?',
                    'Rekap status blok makam per lokasi',
                    'Ringkasan data pesanan',
                    'Ringkasan penanggung jawab',
                    'Ringkasan pengajuan perpanjangan',
                    'Periksa hubungan keluarga untuk [nama lengkap]',
                    'Ada blok tersedia di lokasi keluarga [nama lengkap]?',
                ],
            ],
            'admin' => [
                'privacyNotice' => 'Asisten ini membantu melihat ringkasan blok makam, pesanan, penanggung jawab, perpanjangan, dan hubungan keluarga terverifikasi tanpa mengubah data. Informasi sensitif seperti NIK, kontak, alamat, dokumen, dan rincian pembayaran tidak ditampilkan.',
                'welcomeMessage' => 'Halo! Saya siap membantu pekerjaan operasional Anda dengan ringkasan data blok makam, pesanan, penanggung jawab, perpanjangan, dan hubungan keluarga terverifikasi.',
                'suggestedPrompts' => [
                    'Apa saja yang bisa dilakukan?',
                    'Rekap status blok makam per lokasi',
                    'Ringkasan data pesanan',
                    'Ringkasan penanggung jawab',
                    'Ringkasan pengajuan perpanjangan',
                    'Periksa hubungan keluarga untuk [nama lengkap]',
                    'Ada blok tersedia di lokasi keluarga [nama lengkap]?',
                ],
            ],
            'approver' => [
                'privacyNotice' => 'Asisten ini membantu melihat ringkasan pesanan, penanggung jawab, dan perpanjangan untuk mendukung pekerjaan Anda. Proses verifikasi tagihan tetap dilakukan di menu Verifikasi Tagihan, dan data sensitif seperti NIK, kontak, alamat, serta rincian pembayaran tidak ditampilkan.',
                'welcomeMessage' => 'Halo! Saya siap membantu mencari arsip TIMGRAVID serta ringkasan pesanan, penanggung jawab, dan perpanjangan. Untuk keputusan tagihan, silakan gunakan menu Verifikasi Tagihan.',
                'suggestedPrompts' => [
                    'Apa saja yang bisa dilakukan?',
                    'Ringkasan data pesanan',
                    'Status pesanan ID [nomor]',
                    'Ringkasan penanggung jawab',
                    'Status perpanjangan ID [nomor]',
                    'Ringkas artikel sejarah yang tersedia',
                ],
            ],
            'pengawas' => [
                'privacyNotice' => 'Asisten ini membantu memantau ringkasan blok makam, pesanan, penanggung jawab, dan perpanjangan tanpa mengubah data. Informasi sensitif seperti NIK, kontak, alamat, dokumen, dan rincian pembayaran tidak ditampilkan.',
                'welcomeMessage' => 'Halo! Saya siap membantu pemantauan Anda dengan ringkasan data blok makam, pesanan, penanggung jawab, perpanjangan, dan artikel sejarah TIMGRAVID.',
                'suggestedPrompts' => [
                    'Apa saja yang bisa dilakukan?',
                    'Rekap status blok makam per lokasi',
                    'Daftar blok tersedia di [nama lokasi]',
                    'Ringkasan data pesanan',
                    'Ringkasan penanggung jawab',
                    'Ringkasan pengajuan perpanjangan',
                    'Ringkas artikel sejarah yang tersedia',
                ],
            ],
        ];

        $chatTemplate = $chatTemplates[$role] ?? [
            'privacyNotice' => 'Akses Anda terbatas pada pengetahuan publik dan sumber yang disetujui.',
            'welcomeMessage' => 'Saya mencari sumber TIMGRAVID yang tersedia untuk role Anda.',
            'suggestedPrompts' => ['Ringkas artikel sejarah yang tersedia', 'Sumber apa yang dapat digunakan asisten?'],
        ];
    @endphp

    <div class="flex-1 min-h-0 h-[calc(100dvh-4rem)] sm:h-[calc(100dvh-5rem)] lg:h-auto flex flex-col overflow-hidden bg-white">
        @include('assistant.partials.workspace', [
            'isFullScreen' => true,
            'assistantEnabled' => $assistantEnabled,
            'audienceLabel' => 'Ruang kerja ' . str_replace('_', ' ', Auth::user()->role),
            'conversationTitle' => 'Asisten AI',
            'privacyNotice' => $chatTemplate['privacyNotice'],
            'welcomeMessage' => $assistantEnabled
                ? $chatTemplate['welcomeMessage']
                : 'Layanan AI belum diaktifkan. Petugas sistem perlu mengonfigurasi kunci API AI sebelum percakapan tersedia.',
            'suggestedPrompts' => $chatTemplate['suggestedPrompts'],
            'chatUrl' => route('assistant.internal.chat'),
            'historyUrl' => route('assistant.internal.history'),
            'conversationUrl' => url('/app/asisten-ai/history'),
            'deleteUrl' => url('/app/asisten-ai/history'),
        ])
    </div>
@endsection
