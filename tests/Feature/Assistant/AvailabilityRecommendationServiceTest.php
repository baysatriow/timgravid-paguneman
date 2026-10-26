<?php

namespace Tests\Feature\Assistant;

use App\Models\Customer;
use App\Models\GraveBlock;
use App\Models\Location;
use App\Models\Order;
use App\Models\User;
use App\Services\Assistant\AvailabilityRecommendationService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AvailabilityRecommendationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_recommendations_rank_family_locations_and_only_return_currently_available_blocks(): void
    {
        $creator = User::create([
            'name' => 'Admin Uji',
            'email' => 'assistant-availability@example.test',
            'password' => 'test-password',
            'role' => 'admin',
        ]);
        $customer = Customer::create([
            'name' => 'Keluarga Uji',
            'nik' => '3201010101010001',
            'phone_number' => '081234567890',
        ]);

        Location::create(['code' => 'KA', 'name' => 'Karang Anyar']);
        Location::create(['code' => 'KU', 'name' => 'Kuta']);
        Location::create(['code' => 'DK', 'name' => 'Dalem Kaum']);

        GraveBlock::create(['id' => 'KA-01', 'location_code' => 'KA', 'status' => 'occupied_2']);
        GraveBlock::create(['id' => 'KA-02', 'location_code' => 'KA', 'status' => 'available']);
        GraveBlock::create(['id' => 'KA-03', 'location_code' => 'KA', 'status' => 'reserved']);
        GraveBlock::create(['id' => 'KU-01', 'location_code' => 'KU', 'status' => 'available']);
        GraveBlock::create(['id' => 'DK-01', 'location_code' => 'DK', 'status' => 'occupied_3']);

        $root = $this->burial($creator, $customer, 'Siti Aminah', 'KA-01', '2016-01-01');
        $relative = $this->burial($creator, $customer, 'Rina Aminah', 'KA-01', '2019-01-01');
        $root->load('block.location');
        $relative->load('block.location');

        $familyOrders = [$relative];

        for ($index = 1; $index <= 10; $index++) {
            $extra = $this->burial($creator, $customer, 'Keluarga ' . $index, 'KA-01', '2010-01-01');
            $extra->update(['status' => 'completed']);
            $familyOrders[] = $extra;
        }

        $queryCount = 0;
        DB::listen(function (QueryExecuted $query) use (&$queryCount): void {
            $queryCount++;
        });

        $suggestions = app(AvailabilityRecommendationService::class)
            ->suggestForFamily($root, $familyOrders);

        $this->assertSame('KA', $suggestions['history'][0]['location_code']);
        $this->assertSame(12, $suggestions['history'][0]['burial_count']);
        $this->assertSame('occupied_2', $suggestions['history'][0]['blocks'][0]['status']);

        $this->assertSame(['KA', 'KU'], array_column($suggestions['recommendations'], 'location_code'));
        $this->assertSame(['KA-02'], $suggestions['recommendations'][0]['blocks']->pluck('id')->all());
        $this->assertSame(['KU-01'], $suggestions['recommendations'][1]['blocks']->pluck('id')->all());

        $this->assertSame('KA-01', $suggestions['stacking_candidates'][0]['block_id']);
        $this->assertSame(1, $suggestions['stacking_candidates'][0]['remaining_capacity']);
        $this->assertTrue($suggestions['stacking_candidates'][0]['requires_staff_verification']);
        $this->assertNotContains('KA-03', $suggestions['recommendations'][0]['blocks']->pluck('id')->all());
        $this->assertLessThanOrEqual(10, $queryCount, 'Recommendation queries should stay bounded as family history grows.');
    }

    public function test_stacking_candidate_is_suppressed_when_active_burials_have_different_owners(): void
    {
        $creator = User::create([
            'name' => 'Admin Uji Pemilik',
            'email' => 'assistant-stacking-owner@example.test',
            'password' => 'test-password',
            'role' => 'admin',
        ]);
        $referenceOwner = Customer::create([
            'name' => 'Pemilik Terdaftar',
            'nik' => '3201010101010002',
            'phone_number' => '081234567891',
        ]);
        $otherOwner = Customer::create([
            'name' => 'Pemilik Lain',
            'nik' => '3201010101010003',
            'phone_number' => '081234567892',
        ]);

        Location::create(['code' => 'KA', 'name' => 'Karang Anyar']);
        GraveBlock::create(['id' => 'KA-01', 'location_code' => 'KA', 'status' => 'occupied_2']);

        $referenceOrder = $this->burial($creator, $referenceOwner, 'Siti Aminah', 'KA-01', '2016-01-01');
        $otherOwnerOrder = $this->burial($creator, $otherOwner, 'Dedi Aminah', 'KA-01', '2019-01-01');

        $recommendation = app(AvailabilityRecommendationService::class)
            ->suggestForFamily($referenceOrder, [$otherOwnerOrder]);

        $this->assertSame([], $recommendation['stacking_candidates']);
    }

    private function burial(User $creator, Customer $customer, string $name, string $blockId, string $burialDate): Order
    {
        return Order::create([
            'customer_id' => $customer->id,
            'block_id' => $blockId,
            'deceased_name' => $name,
            'burial_date' => $burialDate,
            'relationship' => 'Keluarga',
            'status' => 'active',
            'created_by' => $creator->id,
        ]);
    }
}
