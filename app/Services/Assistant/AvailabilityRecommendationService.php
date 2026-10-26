<?php

namespace App\Services\Assistant;

use App\Models\GraveBlock;
use App\Models\Location;
use App\Models\Order;
use App\Services\GraveBlockStackingPolicy;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class AvailabilityRecommendationService
{
    private const MAX_LOCATIONS = 3;

    private const BLOCKS_PER_LOCATION = 5;

    public function suggestForFamily(Order $referenceOrder, array $familyOrders): array
    {
        $orderIds = collect([$referenceOrder, ...$familyOrders])
            ->filter(fn ($order): bool => $order instanceof Order)
            ->pluck('id')
            ->filter()
            ->unique()
            ->values();
        $orders = Order::query()
            ->whereIn('id', $orderIds)
            ->whereNotNull('burial_date')
            ->where('status', '!=', 'cancelled')
            ->get(['id', 'customer_id', 'block_id', 'burial_date', 'status']);

        $familyBlockIds = $orders->pluck('block_id')->filter()->unique()->values();
        $blocksById = $familyBlockIds->isEmpty()
            ? collect()
            : GraveBlock::query()
                ->whereIn('id', $familyBlockIds)
                ->with('location:code,name')
                ->get(['id', 'location_code', 'status'])
                ->keyBy('id');

        $catalog = Location::query()->orderBy('name')->get(['code', 'name'])->keyBy('code');
        $ordersByLocation = $orders->filter(fn (Order $order): bool => $blocksById->has($order->block_id))
            ->groupBy(fn (Order $order): string => (string) $blocksById->get($order->block_id)->location_code);

        $history = $ordersByLocation->map(function (Collection $locationOrders, string $locationCode) use ($blocksById, $catalog): array {
            $blockIds = $locationOrders->pluck('block_id')->unique()->sort()->values();
            $blockEntries = $blockIds->map(function (string $blockId) use ($blocksById): array {
                $block = $blocksById->get($blockId);

                return [
                    'id' => $block->id,
                    'status' => $block->status,
                    'status_label' => $this->blockStatusLabel($block->status),
                ];
            });
            $latestBurialAt = $locationOrders->map(fn (Order $order) => $order->burial_date?->toDateString())
                ->filter()
                ->sortDesc()
                ->first();

            return [
                'location_code' => $locationCode,
                'location_name' => $catalog->get($locationCode)?->name ?? 'Lokasi tidak diketahui',
                'burial_count' => $locationOrders->count(),
                'latest_burial_at' => $latestBurialAt,
                'blocks' => $blockEntries->all(),
            ];
        })->sort(function (array $left, array $right): int {
            return ($right['burial_count'] <=> $left['burial_count'])
                ?: strcmp((string) $right['latest_burial_at'], (string) $left['latest_burial_at'])
                ?: strcmp($left['location_name'], $right['location_name']);
        })->values();

        $availableCounts = GraveBlock::query()
            ->where('status', 'available')
            ->select('location_code')
            ->selectRaw('COUNT(*) AS available_count')
            ->groupBy('location_code')
            ->get()
            ->keyBy('location_code');

        $familyLocationCodes = $history->pluck('location_code')->all();
        $preferredLocations = $history->filter(fn (array $item): bool => (int) ($availableCounts->get($item['location_code'])?->available_count ?? 0) > 0)
            ->map(fn (array $item): array => [
                'location_code' => $item['location_code'],
                'location_name' => $item['location_name'],
                'reason' => 'family_history',
                'burial_count' => $item['burial_count'],
                'available_count' => (int) $availableCounts->get($item['location_code'])->available_count,
            ]);

        $alternatives = $catalog->filter(fn (Location $location): bool => ! in_array($location->code, $familyLocationCodes, true)
                && (int) ($availableCounts->get($location->code)?->available_count ?? 0) > 0)
            ->map(fn (Location $location): array => [
                'location_code' => $location->code,
                'location_name' => $location->name,
                'reason' => 'alternative',
                'burial_count' => 0,
                'available_count' => (int) $availableCounts->get($location->code)->available_count,
            ])
            ->sort(function (array $left, array $right): int {
                return ($right['available_count'] <=> $left['available_count'])
                    ?: strcmp($left['location_name'], $right['location_name']);
            })
            ->values();

        $recommendationLocations = $preferredLocations->concat($alternatives)
            ->take(self::MAX_LOCATIONS)
            ->values();

        $recommendations = $recommendationLocations->map(function (array $location): array {
            $blocks = GraveBlock::query()
                ->where('location_code', $location['location_code'])
                ->where('status', 'available')
                ->orderBy('id')
                ->limit(self::BLOCKS_PER_LOCATION)
                ->get(['id', 'location_code', 'status']);

            return [...$location, 'blocks' => $blocks];
        });

        $stackingCandidates = $this->stackingCandidates($referenceOrder, $blocksById);

        return [
            'checked_at' => now(),
            'history' => $history->all(),
            'recommendations' => $recommendations->all(),
            'stacking_candidates' => $stackingCandidates,
        ];
    }

    private function stackingCandidates(Order $referenceOrder, Collection $familyBlocks): array
    {
        $blockIds = $familyBlocks->filter(fn (GraveBlock $block): bool => in_array($block->status, ['occupied_1', 'occupied_2'], true))
            ->keys()
            ->values();

        if ($blockIds->isEmpty() || ! $referenceOrder->customer_id) {
            return [];
        }

        $activeCounts = Order::query()
            ->whereIn('block_id', $blockIds)
            ->where('status', 'active')
            ->whereNotNull('burial_date')
            ->select('block_id')
            ->selectRaw('COUNT(*) AS active_burial_count')
            ->selectRaw('MAX(burial_date) AS latest_burial_at')
            ->groupBy('block_id')
            ->get()
            ->keyBy('block_id');

        $sameOwnerCounts = Order::query()
            ->whereIn('block_id', $blockIds)
            ->where('customer_id', $referenceOrder->customer_id)
            ->where('status', 'active')
            ->select('block_id')
            ->selectRaw('COUNT(*) AS active_owner_count')
            ->groupBy('block_id')
            ->get()
            ->keyBy('block_id');

        $minimumLatestBurialAt = now()->subYears(GraveBlockStackingPolicy::MINIMUM_YEARS_BETWEEN_BURIALS)->toDateString();

        return $familyBlocks->map(function (GraveBlock $block) use ($activeCounts, $sameOwnerCounts, $minimumLatestBurialAt): ?array {
            $statusCapacity = $block->status === 'occupied_1' ? 1 : 2;
            $active = $activeCounts->get($block->id);
            $sameOwner = $sameOwnerCounts->get($block->id);

            if (! $active
                || (int) $active->active_burial_count !== $statusCapacity
                || (int) $active->active_burial_count >= GraveBlockStackingPolicy::MAX_BURIALS_PER_BLOCK
                || ! $sameOwner
                || (int) $sameOwner->active_owner_count !== (int) $active->active_burial_count
                || ! $active->latest_burial_at
                || Carbon::parse($active->latest_burial_at)->toDateString() > $minimumLatestBurialAt) {
                return null;
            }

            return [
                'block_id' => $block->id,
                'location_name' => $block->location?->name ?? 'Lokasi tidak diketahui',
                'active_burial_count' => (int) $active->active_burial_count,
                'remaining_capacity' => GraveBlockStackingPolicy::MAX_BURIALS_PER_BLOCK - (int) $active->active_burial_count,
                'latest_burial_at' => Carbon::parse($active->latest_burial_at)->toDateString(),
                'requires_staff_verification' => true,
            ];
        })->filter()->values()->all();
    }

    private function blockStatusLabel(string $status): string
    {
        return match ($status) {
            'available' => 'tersedia',
            'reserved' => 'dipesan',
            'occupied_1' => 'terisi satu lapis',
            'occupied_2' => 'terisi dua lapis',
            'occupied_3' => 'penuh/tertutup',
            default => 'status belum diketahui',
        };
    }
}
