<?php

namespace Tests\Feature\Assistant;

use App\Models\HistoricalArticle;
use App\Models\User;
use App\Services\Assistant\AvailabilityRecommendationService;
use App\Services\Assistant\ChatService;
use App\Services\Assistant\FamilyGraphService;
use App\Services\Assistant\KnowledgeSearch;
use App\Services\Assistant\OpenAiClient;
use App\Services\Assistant\OpenAiCompatibleClient;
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
            'assistant.search.result_limit' => 5,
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

        $openAi = $this->createMock(OpenAiClient::class);
        $openAi->expects($this->once())
            ->method('chat')
            ->with($this->callback(function (array $messages): bool {
                $systemMessage = (string) ($messages[0]['content'] ?? '');

                return str_contains($systemMessage, 'Arsitektur Gapura Lama')
                    && str_contains($systemMessage, 'Gapura lama dibangun pada tahun 1920.')
                    && ! str_contains($systemMessage, 'Draft tidak diterbitkan')
                    && ! str_contains($systemMessage, 'Informasi draft');
            }))
            ->willReturn('Gapura lama dibangun pada tahun 1920 [1].');

        $service = new ChatService(
            new KnowledgeSearch(new SensitiveDataRedactor()),
            $openAi,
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

    public function test_openai_compatible_provider_uses_the_adapter_for_grounded_replies(): void
    {
        config([
            'assistant.enabled' => true,
            'assistant.provider' => 'openai_compatible',
        ]);

        HistoricalArticle::create([
            'title' => 'Sejarah Gapura Lama',
            'slug' => 'sejarah-gapura-lama',
            'summary' => 'Gapura lama dibangun pada tahun 1920.',
            'content' => 'Sumber sejarah gapura.',
            'category' => 'Sejarah',
            'is_published' => true,
            'is_featured' => false,
        ]);

        $compatible = $this->createMock(OpenAiCompatibleClient::class);
        $compatible->expects($this->once())
            ->method('chat')
            ->willReturn('Gapura lama dibangun pada tahun 1920 [1].');
        $this->app->instance(OpenAiCompatibleClient::class, $compatible);

        $openAi = $this->createMock(OpenAiClient::class);
        $openAi->expects($this->never())->method('chat');

        $service = new ChatService(
            new KnowledgeSearch(new SensitiveDataRedactor()),
            $openAi,
            new SensitiveDataRedactor(),
            $this->createMock(FamilyGraphService::class),
            $this->createMock(AvailabilityRecommendationService::class),
        );

        $reply = $service->reply('Ringkas artikel sejarah yang tersedia', 'internal', new User(['role' => 'super_admin']));

        $this->assertSame('Gapura lama dibangun pada tahun 1920 [1].', $reply['answer']);
        $this->assertCount(1, $reply['sources']);
    }
}
