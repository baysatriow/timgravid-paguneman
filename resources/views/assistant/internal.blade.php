@extends('layouts.admin')

@section('title', 'Asisten AI')
@section('main_class', 'p-0 overflow-hidden flex flex-col')

@section('content')
    @php
        $role = Auth::user()->role;
        $chatTemplates = [
            'super_admin' => [
                'privacyNotice' => 'Super admin dapat memeriksa artikel, hubungan keluarga terverifikasi, ketersediaan blok, pesanan, penanggung jawab, dan perpanjangan secara baca saja. Biaya OpenAI tersedia di menu Biaya OpenAI, bukan melalui chat. Data pribadi dan rincian pembayaran tidak ditampilkan.',
                'welcomeMessage' => 'Saya membantu kebutuhan super admin: mencari sumber TIMGRAVID dan memeriksa data operasional secara langsung tanpa mengubahnya. Untuk biaya penggunaan OpenAI, buka menu Biaya OpenAI.',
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
                'privacyNotice' => 'Admin dapat membaca status blok, pesanan, penanggung jawab, perpanjangan, dan hubungan keluarga terverifikasi. Chat tidak mengubah data. NIK, kontak, alamat, dokumen, catatan pemeriksaan, dan rincian pembayaran tidak ditampilkan.',
                'welcomeMessage' => 'Saya membantu pekerjaan operasional dengan rekap dari data aplikasi. Anda dapat mengecek blok, pesanan, penanggung jawab, perpanjangan, serta hubungan keluarga terverifikasi.',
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
                'privacyNotice' => 'Approver dapat membaca ringkasan pesanan, penanggung jawab, dan perpanjangan sebagai konteks kerja. Chat tidak memeriksa atau memutuskan tagihan, dan tidak menampilkan NIK, kontak, alamat, maupun rincian pembayaran.',
                'welcomeMessage' => 'Saya membantu mencari sumber TIMGRAVID dan memberi ringkasan data pesanan, penanggung jawab, serta perpanjangan. Pemeriksaan dan keputusan tagihan tetap dilakukan melalui menu Verifikasi Tagihan.',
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
                'privacyNotice' => 'Pengawas dapat memantau status blok, pesanan, penanggung jawab, dan perpanjangan secara baca saja. NIK, kontak, alamat, dokumen, catatan pemeriksaan, serta rincian pembayaran tidak ditampilkan.',
                'welcomeMessage' => 'Saya membantu pemantauan dengan ringkasan langsung dari data TIMGRAVID. Pemeriksaan hanya membaca data dan tidak mengubahnya.',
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

    <div class="flex-1 min-h-0 h-[calc(100dvh-5rem)] lg:h-auto flex flex-col overflow-hidden bg-white">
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
