<section class="bg-white p-8 rounded-xl border border-slate-200 shadow-sm space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4 border-b border-slate-100 pb-5">
        <div>
            <h2 class="text-xl font-bold text-slate-800">Asisten AI: data keluarga</h2>
            <p class="text-sm text-slate-500 mt-1">Hubungan di sini dimasukkan dan diverifikasi petugas. Kolom hubungan bebas pada data lama tidak dipakai.</p>
        </div>
        <span class="text-xs font-bold px-3 py-1.5 rounded-full {{ $order->assistant_public_approved ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
            {{ $order->assistant_public_approved ? 'Disetujui untuk publik' : 'Internal saja' }}
        </span>
    </div>

    <form action="{{ route('orders.assistant-publication', $order) }}" method="POST" class="rounded-xl bg-slate-50 border border-slate-200 p-5 space-y-4">
        @csrf
        @method('PATCH')
        <div>
            <h3 class="font-bold text-slate-800">Persetujuan publikasi informasi makam</h3>
            <p class="text-xs text-slate-500 mt-1">Nama, tanggal pemakaman, lokasi, dan blok dapat dipakai pada jawaban asisten publik setelah yayasan menyetujui. Relasi keluarga publik hanya ditampilkan jika setiap catatan makam yang terhubung juga disetujui.</p>
        </div>
        <input type="hidden" name="approved" value="0">
        <label class="flex items-start gap-3 text-sm text-slate-700">
            <input type="checkbox" name="approved" value="1" class="mt-1 rounded border-slate-300 text-emerald-700 focus:ring-emerald-600" {{ $order->assistant_public_approved ? 'checked' : '' }}>
            <span>Saya menyetujui catatan makam ini digunakan pada asisten publik.</span>
        </label>
        <div class="text-xs text-slate-500">
            @if($order->assistant_public_approved_at)
                Disetujui oleh {{ $order->publicApprover->name ?? 'petugas yang tidak lagi aktif' }} pada {{ $order->assistant_public_approved_at->translatedFormat('d M Y H:i') }}.
            @else
                Belum pernah disetujui.
            @endif
        </div>
        <button type="submit" class="px-4 py-2 rounded-lg bg-slate-800 text-white font-bold text-sm hover:bg-slate-900">Simpan persetujuan</button>
    </form>

    <div class="space-y-3">
        <h3 class="font-bold text-slate-800">Tautan keluarga terverifikasi</h3>
        @forelse($familyLinks as $link)
            @php
                $linkedOrder = (int) $link->order_id === (int) $order->id ? $link->relatedOrder : $link->order;
                $relationshipLabels = [
                    'orang_tua' => 'Orang tua',
                    'anak' => 'Anak',
                    'pasangan' => 'Pasangan',
                    'saudara' => 'Saudara',
                    'kerabat_lain' => 'Kerabat lain',
                ];
            @endphp
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border border-slate-200 rounded-lg p-4">
                <div>
                    <a href="{{ route('orders.show', $linkedOrder) }}" class="font-bold text-slate-800 hover:text-emerald-700">{{ $linkedOrder->deceased_name }}</a>
                    <p class="text-xs text-slate-500 mt-1">
                        {{ $relationshipLabels[$link->relationship_type] ?? $link->relationship_type }}
                        · diverifikasi {{ $link->verifier->name ?? 'petugas' }}
                        {{ $link->verified_at?->translatedFormat('d M Y') }}
                    </p>
                </div>
                <form action="{{ route('orders.family-relationships.destroy', [$order, $link]) }}" method="POST">
                    @csrf
                    @method('DELETE')
                    <button type="submit" data-confirm="Hapus tautan keluarga terverifikasi ini?" class="px-3 py-1.5 border border-red-200 text-red-700 hover:bg-red-50 rounded-lg text-xs font-bold">Hapus tautan</button>
                </form>
            </div>
        @empty
            <p class="text-sm text-slate-500 border border-dashed border-slate-300 rounded-lg p-4">Belum ada tautan keluarga yang diverifikasi.</p>
        @endforelse
    </div>

    <form action="{{ route('orders.family-relationships.store', $order) }}" method="POST" class="grid grid-cols-1 md:grid-cols-[1fr_1fr_auto] gap-3 border-t border-slate-100 pt-5">
        @csrf
        <label class="text-xs font-bold text-slate-600">
            Catatan makam terkait
            <select name="related_order_id" required class="mt-1 w-full rounded-lg border-slate-300 text-sm font-normal">
                <option value="">Pilih makam yang sudah terjadi</option>
                @foreach($relatedOrders as $relatedOrder)
                    <option value="{{ $relatedOrder->id }}">{{ $relatedOrder->deceased_name }} · {{ $relatedOrder->block_id }} · #{{ $relatedOrder->id }}</option>
                @endforeach
            </select>
            @if($relatedOrders->count() >= 500)
                <span class="block mt-1 text-amber-700 font-normal">Daftar dibatasi 500 catatan terbaru berdasarkan nama.</span>
            @endif
        </label>
        <label class="text-xs font-bold text-slate-600">
            Hubungan dari catatan ini
            <select name="relationship_type" required class="mt-1 w-full rounded-lg border-slate-300 text-sm font-normal">
                <option value="">Pilih hubungan</option>
                <option value="orang_tua">Orang tua</option>
                <option value="anak">Anak</option>
                <option value="pasangan">Pasangan</option>
                <option value="saudara">Saudara</option>
                <option value="kerabat_lain">Kerabat lain</option>
            </select>
        </label>
        <button type="submit" class="self-end px-4 py-2.5 rounded-lg bg-emerald-700 text-white text-sm font-bold hover:bg-emerald-800">Verifikasi tautan</button>
    </form>
</section>
