<?php

namespace App\Services\Assistant;

use App\Models\GraveBlock;
use App\Models\Order;

class AvailabilityRecommendationService
{
    public function suggest(Order $familyOrder): array
    {
        $familyOrder->loadMissing('block.location');
        $location = $familyOrder->block?->location;

        if (! $location) {
            return [
                'location' => null,
                'blocks' => [],
                'checked_at' => now(),
                'family_order' => $familyOrder,
            ];
        }

        return [
            'location' => $location,
            'blocks' => GraveBlock::query()
                ->where('location_code', $location->code)
                ->where('status', 'available')
                ->orderBy('id')
                ->limit(5)
                ->get(['id', 'location_code', 'status']),
            'checked_at' => now(),
            'family_order' => $familyOrder,
        ];
    }
}
