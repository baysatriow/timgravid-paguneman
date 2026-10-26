<?php

namespace Tests\Feature\Assistant;

use App\Models\Customer;
use App\Models\FamilyRelationship;
use App\Models\GraveBlock;
use App\Models\Location;
use App\Models\Order;
use App\Models\User;
use App\Services\Assistant\AvailabilityRecommendationService;
use App\Services\Assistant\ChatService;
use App\Services\Assistant\FamilyGraphService;
use App\Services\Assistant\KnowledgeSearch;
use App\Services\Assistant\OpenAiClient;
use App\Services\Assistant\SensitiveDataRedactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatServicePublicFamilyTest extends TestCase
{
    use RefreshDatabase;

    private User $creator;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        config(['assistant.enabled' => true]);
        $this->creator = User::create([
            'name' => 'Admin Uji',
            'email' => 'assistant-public-family@example.test',
            'password' => 'test-password',
            'role' => 'admin',
        ]);
        Location::create(['code' => 'KA', 'name' => 'Karang Anyar']);
        GraveBlock::create(['id' => 'KA-01', 'location_code' => 'KA', 'status' => 'occupied_1']);
        GraveBlock::create(['id' => 'KA-02', 'location_code' => 'KA', 'status' => 'occupied_1']);
        $this->customer = Customer::create([
            'name' => 'Keluarga Uji',
            'nik' => '3201010101010001',
            'phone_number' => '081234567890',
        ]);
    }

    public function test_public_family_answers_include_only_verified_relationships_between_publicly_approved_records(): void
    {
        $root = $this->order('Siti Aminah', 'KA-01', true);
        $approvedRelative = $this->order('Rina Aminah', 'KA-02', true);
        $privateRelative = $this->order('Dedi Aminah', 'KA-02', false);
        $unverifiedRelative = $this->order('Nina Aminah', 'KA-02', true);

        $this->verifiedRelationship($root, $approvedRelative, 'anak');
        $this->verifiedRelationship($root, $privateRelative, 'anak');
        FamilyRelationship::create([
            'order_id' => $root->id,
            'related_order_id' => $unverifiedRelative->id,
            'relationship_type' => 'saudara',
            'verified_by' => $this->creator->id,
        ]);

        $openAi = $this->createMock(OpenAiClient::class);
        $openAi->expects($this->never())->method('chat');

        $reply = $this->chatService($openAi)->reply(
            'Siapa keluarga dari Siti Aminah?',
            'public',
            null,
        );

        $this->assertStringContainsString('Rina Aminah', $reply['answer']);
        $this->assertStringContainsString('anak', $reply['answer']);
        $this->assertStringNotContainsString('Dedi Aminah', $reply['answer']);
        $this->assertStringNotContainsString('Nina Aminah', $reply['answer']);
        $this->assertSame('Rina Aminah', $reply['sources'][1]['title'] ?? null);
        $this->assertStringContainsString('/sumber-asisten/makam/' . $approvedRelative->id, $reply['sources'][1]['url'] ?? '');
        $this->assertStringNotContainsString('/app/pesanan/', json_encode($reply['sources'], JSON_THROW_ON_ERROR));
    }

    public function test_public_family_search_does_not_reveal_unapproved_root_records(): void
    {
        $root = $this->order('Siti Rahasia', 'KA-01', false);
        $relative = $this->order('Rina Rahasia', 'KA-02', true);
        $this->verifiedRelationship($root, $relative, 'anak');

        $openAi = $this->createMock(OpenAiClient::class);
        $openAi->expects($this->never())->method('chat');

        $reply = $this->chatService($openAi)->reply(
            'Siapa keluarga dari Siti Rahasia?',
            'public',
            null,
        );

        $this->assertStringNotContainsString('Siti Rahasia', $reply['answer']);
        $this->assertStringNotContainsString('Rina Rahasia', $reply['answer']);
        $this->assertSame([], $reply['sources']);
    }

    public function test_internal_availability_uses_family_history_and_current_blocks_without_calling_openai(): void
    {
        GraveBlock::create(['id' => 'KA-03', 'location_code' => 'KA', 'status' => 'available']);
        $root = $this->order('Siti Aminah', 'KA-01', false);
        $relative = $this->order('Rina Aminah', 'KA-02', false);
        $this->verifiedRelationship($root, $relative, 'anak');

        $openAi = $this->createMock(OpenAiClient::class);
        $openAi->expects($this->never())->method('chat');

        $reply = $this->chatService($openAi)->reply(
            'Rekomendasi lokasi makam untuk almarhum Siti Aminah',
            'internal',
            $this->creator,
        );

        $this->assertStringContainsString('Riwayat penggunaan keluarga', $reply['answer']);
        $this->assertStringContainsString('KA-03', $reply['answer']);
        $this->assertStringContainsString('maksimal 3 jenazah', $reply['answer']);
        $this->assertStringContainsString('minimal 3 tahun', $reply['answer']);
        $this->assertStringContainsString('belum merupakan persetujuan penumpukan', $reply['answer']);
    }

    private function chatService(OpenAiClient $openAi): ChatService
    {
        $redactor = new SensitiveDataRedactor();

        return new ChatService(
            new KnowledgeSearch($redactor),
            $openAi,
            $redactor,
            new FamilyGraphService(),
            new AvailabilityRecommendationService(),
        );
    }

    private function order(string $name, string $blockId, bool $publicApproved): Order
    {
        return Order::create([
            'customer_id' => $this->customer->id,
            'block_id' => $blockId,
            'deceased_name' => $name,
            'burial_date' => '1980-01-01',
            'relationship' => 'Keluarga',
            'status' => 'active',
            'created_by' => $this->creator->id,
            'assistant_public_approved' => $publicApproved,
        ]);
    }

    private function verifiedRelationship(Order $from, Order $to, string $type): void
    {
        FamilyRelationship::create([
            'order_id' => $from->id,
            'related_order_id' => $to->id,
            'relationship_type' => $type,
            'verified_by' => $this->creator->id,
            'verified_at' => now(),
        ]);
    }
}
