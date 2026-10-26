<?php

namespace App\Services\Assistant;

use App\Models\Customer;
use App\Models\GraveBlock;
use App\Models\GraveRenewal;
use App\Models\Location;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;

class OperationalDataReader
{
    public function answer(string $intent, string $message): string
    {
        return match ($intent) {
            'block_status' => $this->blockStatus($message),
            'orders' => $this->orders($message),
            'customers' => $this->customers($message),
            'renewals' => $this->renewals($message),
            default => 'Permintaan data operasional tidak dikenali.',
        };
    }

    private function blockStatus(string $message): string
    {
        if (preg_match('/\b([A-Z]{2}-[A-Z0-9]{1,7})\b/iu', $message, $match)) {
            $block = GraveBlock::query()->with('location')->find(strtoupper($match[1]));

            if (! $block) {
                return 'Blok ' . strtoupper($match[1]) . ' tidak ditemukan pada data saat ini.';
            }

            return 'Status blok ' . $block->id . ' di ' . ($block->location?->name ?? 'lokasi tidak diketahui')
                . ': ' . $this->blockStatusLabel($block->status) . '. Pemeriksaan dilakukan pada ' . now()->format('d-m-Y H:i') . '.';
        }

        $locations = Location::query()->orderBy('name')->get(['code', 'name']);
        $requestedLocation = $locations->first(function (Location $location) use ($message): bool {
            return mb_stripos($message, $location->name) !== false;
        });

        $counts = GraveBlock::query()
            ->select('location_code', 'status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('location_code', 'status')
            ->get()
            ->groupBy('location_code');

        $locations = $requestedLocation ? collect([$requestedLocation]) : $locations;

        if ($locations->isEmpty()) {
            return 'Belum ada data lokasi atau blok makam untuk diperiksa.';
        }

        $wantsAvailableIds = preg_match('/\b(?:daftar|sebutkan|mana(?:\s+(?:saja|aja|yang))?)\b/iu', $message) === 1;
        $lines = [];

        foreach ($locations as $location) {
            $statuses = array_fill_keys(['available', 'reserved', 'occupied_1', 'occupied_2', 'occupied_3'], 0);

            foreach ($counts->get($location->code, collect()) as $row) {
                $statuses[$row->status] = (int) $row->total;
            }

            $total = array_sum($statuses);
            $lines[] = $location->name . ': total ' . $total
                . ', tersedia ' . $statuses['available']
                . ', dipesan ' . $statuses['reserved']
                . ', terisi satu lapis ' . $statuses['occupied_1']
                . ', terisi dua lapis ' . $statuses['occupied_2']
                . ', penuh/tertutup ' . $statuses['occupied_3'] . '.';

            if ($wantsAvailableIds && $statuses['available'] > 0) {
                $ids = GraveBlock::query()
                    ->where('location_code', $location->code)
                    ->where('status', 'available')
                    ->orderBy('id')
                    ->limit(21)
                    ->pluck('id');
                $shown = $ids->take(20);
                $suffix = $statuses['available'] > $shown->count() ? ' (20 pertama ditampilkan).' : '.';
                $lines[] = 'Blok tersedia di ' . $location->name . ': ' . $shown->implode(', ') . $suffix;
            }
        }

        return 'Rekap status blok dibaca langsung dari database pada ' . now()->format('d-m-Y H:i') . ":\n"
            . implode("\n", $lines);
    }

    private function orders(string $message): string
    {
        $orderId = $this->orderId($message);
        $name = $this->lookupName($message, '/\b(?:almarhum(?:ah)?|atas\s+nama|bernama)\s*[:=]?\s*(.+?)(?=[?.!,;]|$)/iu');
        $order = $orderId !== null
            ? Order::query()
                ->select(['id', 'block_id', 'deceased_name', 'burial_date', 'status', 'maintenance_expired_at'])
                ->with(['block:id,location_code,status', 'block.location:code,name'])
                ->find($orderId)
            : ($name ? $this->findUniqueOrderByName($name) : null);

        if ($orderId !== null && ! $order) {
            return 'Pesanan #' . $orderId . ' tidak ditemukan.';
        }

        if ($name && ! $order) {
            return 'Nama almarhum tersebut tidak menghasilkan satu pesanan unik. Periksa ejaan atau gunakan nomor pesanan.';
        }

        if ($order) {
            $order->loadMissing('block.location');
            $burial = $order->burial_date?->format('d-m-Y') ?? 'belum dimakamkan (pemesanan)';
            $location = $order->block?->location?->name ?? 'lokasi tidak diketahui';
            $expiry = $order->maintenance_expired_at?->format('d-m-Y') ?? 'belum tercatat';

            return 'Pesanan #' . $order->id . ' untuk ' . $order->deceased_name
                . ': status ' . $this->orderStatusLabel($order->status)
                . '; blok ' . $order->block_id . ' di ' . $location
                . '; tanggal pemakaman ' . $burial
                . '; masa pemeliharaan sampai ' . $expiry . '.';
        }

        $statusCounts = Order::query()
            ->select('status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('status')
            ->get()
            ->map(fn ($row) => $this->orderStatusLabel($row->status) . ' ' . (int) $row->total)
            ->implode(', ');
        $activeBookings = Order::query()->where('status', 'active')->whereNull('burial_date')->count();
        $activeBurials = Order::query()->where('status', 'active')->whereNotNull('burial_date')->count();

        return 'Rekap pesanan saat ini: ' . ($statusCounts ?: 'belum ada pesanan')
            . '. Dari pesanan aktif, ' . $activeBookings . ' masih berupa pemesanan dan '
            . $activeBurials . ' sudah memiliki tanggal pemakaman.';
    }

    private function customers(string $message): string
    {
        $customerId = $this->customerId($message);
        $name = $this->lookupName($message, '/\b(?:atas\s+nama|bernama|nama)\s*[:=]?\s*(.+?)(?=[?.!,;]|$)/iu');
        $customer = $customerId !== null
            ? $this->findCustomerById($customerId)
            : ($name ? $this->findUniqueCustomerByName($name) : null);

        if ($customerId !== null && ! $customer) {
            return 'Data penanggung jawab #' . $customerId . ' tidak ditemukan.';
        }

        if ($name && ! $customer) {
            return 'Nama tersebut tidak menghasilkan satu data penanggung jawab unik. Periksa ejaan atau gunakan ID penanggung jawab.';
        }

        if ($customer) {
            return 'Penanggung jawab #' . $customer->id . ', ' . $customer->name
                . ', tercatat memiliki ' . $customer->orders_count . ' pesanan ('
                . $customer->active_orders_count . ' aktif). NIK, kontak, alamat, dan kontak darurat tidak ditampilkan.';
        }

        $total = Customer::query()->count();
        $withOrders = Customer::query()->has('orders')->count();
        $withActiveOrders = Customer::query()
            ->whereHas('orders', fn (Builder $query) => $query->where('status', 'active'))
            ->count();
        $withoutOrders = Customer::query()->doesntHave('orders')->count();

        return 'Rekap penanggung jawab: ' . $total . ' data; ' . $withOrders . ' memiliki pesanan, '
            . $withActiveOrders . ' memiliki pesanan aktif, dan ' . $withoutOrders
            . ' belum memiliki pesanan. Rincian NIK, nomor telepon, email, alamat, serta kontak darurat tidak dibaca atau ditampilkan oleh asisten.';
    }

    private function renewals(string $message): string
    {
        $renewalId = $this->renewalId($message);
        $name = $this->lookupName($message, '/\b(?:almarhum(?:ah)?|atas\s+nama|bernama)\s*[:=]?\s*(.+?)(?=[?.!,;]|$)/iu');
        $renewals = $renewalId !== null || $name || $this->orderId($message) !== null
            ? $this->findRenewals($message)
            : collect();

        if ($renewalId !== null && $renewals->isEmpty()) {
            return 'Pengajuan perpanjangan #' . $renewalId . ' tidak ditemukan.';
        }

        if ($name && $renewals->isEmpty()) {
            return 'Tidak ditemukan pengajuan perpanjangan untuk nama almarhum tersebut.';
        }

        if ($this->orderId($message) !== null && $renewals->isEmpty()) {
            return 'Tidak ditemukan pengajuan perpanjangan untuk pesanan #' . $this->orderId($message) . '.';
        }

        if ($renewals->isNotEmpty()) {
            if ($renewals->count() > 5) {
                return 'Ditemukan lebih dari lima pengajuan yang cocok. Sebutkan ID pengajuan atau nama almarhum yang lebih lengkap agar hasilnya tidak ambigu.';
            }

            return $renewals->map(function (GraveRenewal $renewal): string {
                $renewal->loadMissing('order.block.location');
                $order = $renewal->order;
                $location = $order?->block?->location?->name ?? 'lokasi tidak diketahui';
                $expiry = $order?->maintenance_expired_at?->format('d-m-Y') ?? 'belum tercatat';

                return 'Pengajuan #' . $renewal->id . ' untuk ' . ($order?->deceased_name ?? 'pesanan #' . $renewal->order_id)
                    . ': status ' . $this->renewalStatusLabel($renewal->status)
                    . ', pemeriksaan ' . $this->inspectionStatusLabel($renewal->inspection_status)
                    . ', blok ' . ($order?->block_id ?? 'tidak tercatat') . ' di ' . $location
                    . ', diajukan ' . $renewal->created_at?->format('d-m-Y')
                    . ', masa pemeliharaan sampai ' . $expiry . '.';
            })->implode("\n");
        }

        $requestCounts = GraveRenewal::query()
            ->select('status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('status')
            ->get()
            ->map(fn ($row) => $this->renewalStatusLabel($row->status) . ' ' . (int) $row->total)
            ->implode(', ');
        $inspectionCounts = GraveRenewal::query()
            ->select('inspection_status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('inspection_status')
            ->get()
            ->map(fn ($row) => $this->inspectionStatusLabel($row->inspection_status) . ' ' . (int) $row->total)
            ->implode(', ');

        return 'Rekap perpanjangan: status pengajuan — ' . ($requestCounts ?: 'belum ada pengajuan')
            . '; status pemeriksaan — ' . ($inspectionCounts ?: 'belum ada pemeriksaan')
            . '. Asisten tidak membaca lampiran, catatan pemeriksaan, atau rincian tagihan.';
    }

    private function orderId(string $message): ?int
    {
        if (preg_match('/\b(?:pesanan|order)\s*(?:(?:nomor|no\.?|id)\s*)?#?\s*(\d{1,10})\b/iu', $message, $match)) {
            return (int) $match[1];
        }

        return null;
    }

    private function findUniqueOrderByName(string $name): ?Order
    {
        $matches = Order::query()
            ->select(['id', 'block_id', 'deceased_name', 'burial_date', 'status', 'maintenance_expired_at'])
            ->with(['block:id,location_code,status', 'block.location:code,name'])
            ->whereRaw('LOWER(deceased_name) LIKE ?', ['%' . mb_strtolower($name) . '%'])
            ->orderBy('id')
            ->limit(2)
            ->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    private function customerId(string $message): ?int
    {
        if (preg_match('/\b(?:id\s+(?:penanggung\s+jawab|customer|pj)|(?:penanggung\s+jawab|customer|pj)\s*(?:(?:nomor|no\.?|id)\s*)?)\s*#?(\d{1,10})\b/iu', $message, $match)) {
            return (int) $match[1];
        }

        return null;
    }

    private function findCustomerById(int $id): ?Customer
    {
        return Customer::query()
            ->whereKey($id)
            ->select(['id', 'name'])
            ->withCount('orders')
            ->withCount(['orders as active_orders_count' => fn (Builder $query) => $query->where('status', 'active')])
            ->first();
    }

    private function findUniqueCustomerByName(string $name): ?Customer
    {
        $matches = Customer::query()
            ->select(['id', 'name'])
            ->withCount('orders')
            ->withCount(['orders as active_orders_count' => fn (Builder $query) => $query->where('status', 'active')])
            ->whereRaw('LOWER(name) LIKE ?', ['%' . mb_strtolower($name) . '%'])
            ->orderBy('name')
            ->limit(2)
            ->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    private function findRenewals(string $message)
    {
        if (preg_match('/\b(?:perpanjangan(?:\s+makam)?|renewal)\s*(?:(?:nomor|no\.?|id)\s*)?#?\s*(\d{1,10})\b/iu', $message, $match)) {
            return $this->renewalQuery()->whereKey((int) $match[1])->get();
        }

        if (preg_match('/\b(?:pesanan|order)\s*(?:(?:nomor|no\.?|id)\s*)?#?\s*(\d{1,10})\b/iu', $message, $match)) {
            return $this->renewalQuery()
                ->where('order_id', (int) $match[1])
                ->orderByDesc('id')
                ->limit(6)
                ->get();
        }

        $name = $this->lookupName($message, '/\b(?:almarhum(?:ah)?|atas\s+nama|bernama)\s*[:=]?\s*(.+?)(?=[?.!,;]|$)/iu');

        if (! $name) {
            return collect();
        }

        return $this->renewalQuery()
            ->whereHas('order', fn (Builder $query) => $query
                ->whereRaw('LOWER(deceased_name) LIKE ?', ['%' . mb_strtolower($name) . '%']))
            ->orderByDesc('id')
            ->limit(6)
            ->get();
    }

    private function renewalQuery(): Builder
    {
        return GraveRenewal::query()
            ->select(['id', 'order_id', 'inspection_status', 'status', 'created_at'])
            ->with([
                'order:id,block_id,deceased_name,maintenance_expired_at',
                'order.block:id,location_code,status',
                'order.block.location:code,name',
            ]);
    }

    private function renewalId(string $message): ?int
    {
        if (preg_match('/\b(?:perpanjangan(?:\s+makam)?|renewal)\s*(?:(?:nomor|no\.?|id)\s*)?#?\s*(\d{1,10})\b/iu', $message, $match)) {
            return (int) $match[1];
        }

        return null;
    }

    private function lookupName(string $message, string $pattern): ?string
    {
        if (! preg_match($pattern, $message, $match)) {
            return null;
        }

        $name = trim(preg_replace('/\s+(?:untuk|yang|dan)\s+.*$/iu', '', $match[1]) ?? $match[1], " \t\n\r\0\x0B:='\"");
        $name = preg_replace('/^(?:bapak|ibu|pak|bu)\s+/iu', '', $name) ?? $name;

        return mb_strlen($name) >= 3 ? $name : null;
    }

    private function blockStatusLabel(string $status): string
    {
        return match ($status) {
            'available' => 'tersedia/kosong',
            'reserved' => 'dipesan',
            'occupied_1' => 'terisi satu lapis',
            'occupied_2' => 'terisi dua lapis',
            'occupied_3' => 'penuh/tertutup',
            default => 'status tidak dikenal',
        };
    }

    private function orderStatusLabel(string $status): string
    {
        return match ($status) {
            'active' => 'aktif',
            'cancelled' => 'dibatalkan',
            'completed' => 'selesai',
            default => $status,
        };
    }

    private function renewalStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'menunggu keputusan',
            'approved' => 'disetujui',
            'rejected' => 'ditolak',
            default => $status,
        };
    }

    private function inspectionStatusLabel(string $status): string
    {
        return match ($status) {
            'pending' => 'belum diperiksa',
            'layak' => 'layak',
            'tidak_layak' => 'tidak layak',
            default => $status,
        };
    }
}
