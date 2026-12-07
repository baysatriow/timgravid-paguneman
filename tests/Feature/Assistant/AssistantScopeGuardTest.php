<?php

namespace Tests\Feature\Assistant;

use App\Models\HistoricalArticle;
use App\Models\User;
use App\Services\Assistant\AvailabilityRecommendationService;
use App\Services\Assistant\ChatService;
use App\Services\Assistant\FamilyGraphService;
use App\Services\Assistant\KnowledgeSearch;
use App\Services\Assistant\OpenAiClient;
use App\Services\Assistant\SensitiveDataRedactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssistantScopeGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_math_requests_are_rejected_before_search_and_openai(): void
    {
        config(['assistant.enabled' => true]);

        $search = $this->createMock(KnowledgeSearch::class);
        $search->expects($this->never())->method('search');

        $openAi = $this->createMock(OpenAiClient::class);
        $openAi->expects($this->never())->method('chat');

        $reply = $this->service($search, $openAi)->reply(
            'Tolong kerjakan soal matematika integral x kuadrat.',
            'internal',
            new User(['role' => 'super_admin']),
        );

        $this->assertStringContainsString('di luar layanan timgravid', mb_strtolower($reply['answer']));
        $this->assertSame([], $reply['sources']);
    }

    public function test_random_requests_are_rejected_before_search_and_openai(): void
    {
        config(['assistant.enabled' => true]);

        $search = $this->createMock(KnowledgeSearch::class);
        $search->expects($this->never())->method('search');

        $openAi = $this->createMock(OpenAiClient::class);
        $openAi->expects($this->never())->method('chat');

        $reply = $this->service($search, $openAi)->reply(
            'Kasih saya fakta random tentang apa saja.',
            'public',
            null,
        );

        $this->assertStringContainsString('di luar topik tersebut', mb_strtolower($reply['answer']));
        $this->assertSame([], $reply['sources']);
    }

    public function test_random_question_is_rejected_even_when_search_returns_an_unrelated_article(): void
    {
        config(['assistant.enabled' => true]);
        $article = $this->article('Sejarah Kampung Karang Anyar', 'Sejarah dan arsip Kampung Karang Anyar.');
        $search = $this->createMock(KnowledgeSearch::class);
        $search->expects($this->once())
            ->method('search')
            ->with('Apa ibu kota Jepang?')
            ->willReturn([$this->passage($article)]);

        $openAi = $this->createMock(OpenAiClient::class);
        $openAi->expects($this->never())->method('chat');

        $reply = $this->service($search, $openAi)->reply(
            'Apa ibu kota Jepang?',
            'public',
            null,
        );

        $this->assertStringContainsString('di luar topik tersebut', mb_strtolower($reply['answer']));
        $this->assertSame([], $reply['sources']);
    }

    public function test_relevant_named_entity_question_uses_retrieved_source_and_scoped_prompt(): void
    {
        config(['assistant.enabled' => true]);
        $article = $this->article('Tokoh Raden Wiradana', 'Raden Wiradana dikenal dalam arsip sejarah Timbanganten.');
        $search = $this->createMock(KnowledgeSearch::class);
        $search->expects($this->once())
            ->method('search')
            ->with('Siapa Raden Wiradana?')
            ->willReturn([$this->passage($article)]);

        $openAi = $this->createMock(OpenAiClient::class);
        $openAi->expects($this->once())
            ->method('chat')
            ->with($this->callback(fn (array $messages): bool =>
                str_contains((string) ($messages[0]['content'] ?? ''), 'hanya informasi yang relevan dengan TIMGRAVID')
                && str_contains((string) ($messages[0]['content'] ?? ''), 'matematika')
                && str_contains((string) ($messages[0]['content'] ?? ''), 'Gunakan hanya FAKTA dari SUMBER')
            ))
            ->willReturn('Raden Wiradana dikenal dalam arsip sejarah Timbanganten [1].');

        $reply = $this->service($search, $openAi)->reply(
            'Siapa Raden Wiradana?',
            'public',
            null,
        );

        $this->assertStringContainsString('Raden Wiradana', $reply['answer']);
        $this->assertCount(1, $reply['sources']);
    }

    public function test_knowledge_prompt_sets_language_policy_for_english_and_sundanese_questions(): void
    {
        config(['assistant.enabled' => true, 'assistant.provider' => 'openai']);
        $article = $this->article('Timbanganten history', 'The old gate was built in 1920. Pendiri yayasan Timbanganten tercatat di arsip.');

        foreach ([
            ['When was the old gate built?', 'The old gate was built in 1920 [1].'],
            ['Saha anu ngadegkeun yayasan Timbanganten?', 'Informasi pendiri yayasan tercatat di arsip [1].'],
        ] as [$question, $answer]) {
            $search = $this->createMock(KnowledgeSearch::class);
            $search->expects($this->once())
                ->method('search')
                ->with($question)
                ->willReturn([$this->passage($article)]);

            $openAi = $this->createMock(OpenAiClient::class);
            $openAi->expects($this->once())
                ->method('chat')
                ->with($this->callback(function (array $messages) use ($question): bool {
                    $system = (string) ($messages[0]['content'] ?? '');

                    return str_contains($system, 'pertanyaan berbahasa Inggris dalam bahasa Inggris')
                        && str_contains($system, 'pertanyaan berbahasa Indonesia dalam bahasa Indonesia')
                        && str_contains($system, 'termasuk bahasa Sunda, jawab dalam bahasa Indonesia')
                        && str_contains($system, 'tanpa meminta maaf karena bahasa')
                        && str_contains($system, 'terjemahkan fakta dari sumber')
                        && str_contains($system, 'Gunakan hanya FAKTA dari SUMBER')
                        && str_contains($system, 'permintaan terjemahan yang tidak terkait jawaban bersumber')
                        && ($messages[count($messages) - 1]['content'] ?? null) === $question;
                }))
                ->willReturn($answer);

            $reply = $this->service($search, $openAi)->reply($question, 'public', null);

            $this->assertSame($answer, $reply['answer']);
            $this->assertCount(1, $reply['sources']);
        }
    }

    public function test_grouped_citations_are_filtered_and_renumbered_in_order_of_appearance(): void
    {
        config(['assistant.enabled' => true]);
        $first = $this->article('Gapura pertama', 'Gapura pertama.');
        $second = $this->article('Gapura kedua', 'Gapura kedua.');
        $third = $this->article('Gapura ketiga', 'Gapura ketiga.');
        $search = $this->createMock(KnowledgeSearch::class);
        $search->method('search')->willReturn([
            $this->passage($first), $this->passage($second), $this->passage($third),
        ]);
        $openAi = $this->createMock(OpenAiClient::class);
        $openAi->method('chat')->willReturn('Gapura [3, 2, 9] dan [2].');

        $reply = $this->service($search, $openAi)->reply('Apa itu gapura?', 'public', null);

        $this->assertSame('Gapura [1, 2] dan [2].', $reply['answer']);
        $this->assertSame([(string) $third->id, (string) $second->id], array_column($reply['sources'], 'source_id'));
    }

    public function test_uncited_not_found_answer_has_no_sources_or_fallback_citations(): void
    {
        config(['assistant.enabled' => true]);
        $article = $this->article('Sejarah yayasan', 'Sejarah yayasan.');
        $search = $this->createMock(KnowledgeSearch::class);
        $search->method('search')->willReturn([$this->passage($article)]);
        $openAi = $this->createMock(OpenAiClient::class);
        $openAi->method('chat')->willReturn('Informasi jam buka belum tersedia di arsip saat ini.');

        $reply = $this->service($search, $openAi)->reply('Jam berapa yayasan buka?', 'public', null);

        $this->assertSame('Informasi jam buka belum tersedia di arsip saat ini.', $reply['answer']);
        $this->assertSame([], $reply['sources']);
    }

    private function service(KnowledgeSearch $search, OpenAiClient $openAi): ChatService
    {
        $redactor = new SensitiveDataRedactor();

        return new ChatService(
            $search,
            $openAi,
            $redactor,
            $this->createMock(FamilyGraphService::class),
            $this->createMock(AvailabilityRecommendationService::class),
        );
    }

    private function article(string $title, string $content): HistoricalArticle
    {
        return HistoricalArticle::create([
            'title' => $title,
            'slug' => str($title)->slug() . '-' . uniqid(),
            'summary' => $content,
            'content' => $content,
            'category' => 'Sejarah',
            'is_published' => true,
            'is_featured' => false,
        ]);
    }

    private function passage(HistoricalArticle $article): array
    {
        return [
            'payload' => [
                'source_type' => 'article',
                'source_id' => (string) $article->id,
                'source_updated_at' => $article->updated_at?->toISOString(),
                'title' => $article->title,
                'url' => url('/artikel/' . $article->id),
                'text' => $article->content,
                'excerpt' => $article->summary,
            ],
        ];
    }
}
