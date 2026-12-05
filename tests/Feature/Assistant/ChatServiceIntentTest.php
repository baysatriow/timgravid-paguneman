<?php

namespace Tests\Feature\Assistant;

use App\Models\User;
use App\Services\Assistant\AvailabilityRecommendationService;
use App\Services\Assistant\ChatService;
use App\Services\Assistant\FamilyGraphService;
use App\Services\Assistant\KnowledgeSearch;
use App\Services\Assistant\OpenAiClient;
use App\Services\Assistant\SensitiveDataRedactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatServiceIntentTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_general_question_with_tersedia_uses_knowledge_search(): void
    {
        config([
            'assistant.enabled' => true,
            'assistant.search.result_limit' => 5,
        ]);

        $openAi = $this->createMock(OpenAiClient::class);
        $openAi->expects($this->never())->method('chat');

        $familyGraph = $this->createMock(FamilyGraphService::class);
        $familyGraph->expects($this->never())->method('trace');
        $availability = $this->createMock(AvailabilityRecommendationService::class);
        $availability->expects($this->never())->method('suggestForFamily');

        $service = new ChatService(
            new KnowledgeSearch(new SensitiveDataRedactor()),
            $openAi,
            new SensitiveDataRedactor(),
            $familyGraph,
            $availability,
        );
        $operator = new User(['role' => 'super_admin']);

        $reply = $service->reply('Informasi apa yang tersedia tentang pendiri Timbanganten?', 'internal', $operator);

        $this->assertSame(
            'Saya belum menemukan sumber TIMGRAVID yang cukup untuk menjawab pertanyaan ini. Silakan coba pertanyaan lain atau hubungi petugas.',
            $reply['answer'],
        );
    }

    /**
     * @dataProvider staffRoutingProvider
     */
    public function test_staff_routing_is_unchanged(string $question, string $intent): void
    {
        $service = new ChatService(
            new KnowledgeSearch(new SensitiveDataRedactor()),
            $this->createMock(OpenAiClient::class),
            new SensitiveDataRedactor(),
            $this->createMock(FamilyGraphService::class),
            $this->createMock(AvailabilityRecommendationService::class),
        );
        $method = new \ReflectionMethod($service, 'intent');
        $method->setAccessible(true);

        $this->assertSame($intent, $method->invoke($service, $question));
    }

    public static function staffRoutingProvider(): array
    {
        return [
            ['Tahun berapa gapura makam dibangun?', 'general'],
            ['Gerbang makam itu umurnya sudah berapa tahun?', 'general'],
            ['Di blok mana beliau dimakamkan?', 'general'],
            ['Apa saja yang dapat diceritakan tentang gapura lama?', 'general'],
            ['Berapa jumlah blok makam?', 'block_status'],
            ['Ada berapa blok yang tersedia?', 'block_status'],
            ['Blok mana yang masih kosong?', 'block_status'],
            ['Tampilkan status blok A', 'block_status'],
            ['Apa saja yang bisa kamu lakukan?', 'capabilities'],
        ];
    }
}
