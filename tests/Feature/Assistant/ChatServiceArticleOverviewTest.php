<?php

namespace Tests\Feature\Assistant;

use App\Models\HistoricalArticle;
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

class ChatServiceArticleOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_overview_uses_only_published_article_sources_without_vector_search(): void
    {
        config([
            'assistant.enabled' => true,
            'assistant.qdrant.internal_collection' => 'internal_article_overview_test',
            'assistant.qdrant.public_collection' => 'public_article_overview_test',
            'assistant.qdrant.result_limit' => 5,
            'assistant.qdrant.score_threshold' => 0.5,
            'assistant.chat.providers.internal' => 'ollama',
        ]);

        $published = HistoricalArticle::create([
            'title' => 'Arsitektur Gapura Lama',
            'slug' => 'arsitektur-gapura-lama',
            'summary' => 'Gapura lama dibangun pada tahun 1920.',
            'content' => 'Bangunan ini memadukan gaya klasik dan filosofi Sunda.',
            'category' => 'Sejarah',
            'is_published' => true,
            'is_featured' => false,
        ]);

        HistoricalArticle::create([
            'title' => 'Draft tidak diterbitkan',
            'slug' => 'draft-tidak-diterbitkan',
            'summary' => 'Informasi draft yang tidak boleh masuk ke jawaban.',
            'content' => 'Konten draft.',
            'category' => 'Sejarah',
            'is_published' => false,
            'is_featured' => false,
        ]);

        $ollama = $this->createMock(OllamaClient::class);
        $ollama->expects($this->never())->method('embed');
        $ollama->expects($this->once())
            ->method('chat')
            ->with($this->callback(function (array $messages): bool {
                $systemMessage = (string) ($messages[0]['content'] ?? '');

                return str_contains($systemMessage, 'Arsitektur Gapura Lama')
                    && str_contains($systemMessage, 'Gapura lama dibangun pada tahun 1920.')
                    && ! str_contains($systemMessage, 'Draft tidak diterbitkan')
                    && ! str_contains($systemMessage, 'Informasi draft');
            }))
            ->willReturn('Gapura lama dibangun pada tahun 1920 [1].');

        $qdrant = $this->createMock(QdrantClient::class);
        $qdrant->expects($this->never())->method('search');

        $service = new ChatService(
            $ollama,
            new AssistantChatRouter($ollama, $this->createMock(DeepSeekClient::class)),
            $qdrant,
            new SensitiveDataRedactor(),
            $this->createMock(FamilyGraphService::class),
            $this->createMock(AvailabilityRecommendationService::class),
        );

        $reply = $service->reply('Ringkas artikel sejarah yang tersedia', 'internal', new User(['role' => 'super_admin']));

        $this->assertSame('Gapura lama dibangun pada tahun 1920 [1].', $reply['answer']);
        $this->assertCount(1, $reply['sources']);
        $this->assertSame('Arsitektur Gapura Lama', $reply['sources'][0]['title']);
        $this->assertSame((string) $published->id, $reply['sources'][0]['source_id']);
        $this->assertSame('article', $reply['sources'][0]['source_type']);
    }
}
