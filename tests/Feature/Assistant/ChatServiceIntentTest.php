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
}
