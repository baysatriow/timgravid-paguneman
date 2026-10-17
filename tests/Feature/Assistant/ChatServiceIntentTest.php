<?php

namespace Tests\Feature\Assistant;

use App\Models\User;
use App\Services\Assistant\AvailabilityRecommendationService;
use App\Services\Assistant\AssistantChatRouter;
use App\Services\Assistant\ChatService;
use App\Services\Assistant\DeepSeekClient;
use App\Services\Assistant\FamilyGraphService;
use App\Services\Assistant\OllamaClient;
use App\Services\Assistant\QdrantClient;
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
            'assistant.qdrant.internal_collection' => 'internal_intent_test',
            'assistant.qdrant.public_collection' => 'public_intent_test',
            'assistant.qdrant.result_limit' => 5,
            'assistant.qdrant.score_threshold' => 0.5,
            'assistant.qdrant.vector_size' => 1024,
            'assistant.chat.providers.internal' => 'ollama',
        ]);

        $ollama = $this->createMock(OllamaClient::class);
        $ollama->expects($this->once())
            ->method('embed')
            ->willReturn(array_fill(0, 1024, 0.1));
        $ollama->expects($this->never())->method('chat');

        $qdrant = $this->createMock(QdrantClient::class);
        $qdrant->expects($this->once())
            ->method('search')
            ->with('internal_intent_test', $this->anything(), 5, 0.5)
            ->willReturn([]);

        $familyGraph = $this->createMock(FamilyGraphService::class);
        $familyGraph->expects($this->never())->method('trace');
        $availability = $this->createMock(AvailabilityRecommendationService::class);
        $availability->expects($this->never())->method('suggest');

        $service = new ChatService(
            $ollama,
            new AssistantChatRouter($ollama, $this->createMock(DeepSeekClient::class)),
            $qdrant,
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
