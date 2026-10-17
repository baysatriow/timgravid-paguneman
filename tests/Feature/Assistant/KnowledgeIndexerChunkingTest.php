<?php

namespace Tests\Feature\Assistant;

use App\Models\HistoricalArticle;
use App\Services\Assistant\KnowledgeIndexer;
use App\Services\Assistant\OllamaClient;
use App\Services\Assistant\QdrantClient;
use App\Services\Assistant\SensitiveDataRedactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KnowledgeIndexerChunkingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_short_article_produces_one_embedding_per_audience(): void
    {
        config([
            'assistant.qdrant.public_collection' => 'public_chunking_test',
            'assistant.qdrant.internal_collection' => 'internal_chunking_test',
            'assistant.qdrant.vector_size' => 1024,
            'assistant.index.chunk_size' => 1600,
            'assistant.index.chunk_overlap' => 200,
            'assistant.ollama.embedding_model' => 'qwen3-embedding:0.6b',
        ]);

        HistoricalArticle::create([
            'title' => 'Artikel sejarah uji',
            'slug' => 'artikel-sejarah-uji',
            'summary' => str_repeat('Fakta sejarah yang sudah diverifikasi. ', 8),
            'content' => str_repeat('Informasi ini tersedia untuk publik. ', 5),
            'category' => 'Sejarah',
            'is_published' => true,
            'is_featured' => false,
        ]);

        $ollama = $this->createMock(OllamaClient::class);
        $ollama->expects($this->exactly(2))
            ->method('embed')
            ->willReturn(array_fill(0, 1024, 0.1));

        $qdrant = $this->createMock(QdrantClient::class);
        $qdrant->expects($this->exactly(2))->method('ensureCollection');
        $qdrant->expects($this->exactly(2))
            ->method('scroll')
            ->willReturn(['points' => [], 'next_page_offset' => null]);
        $qdrant->expects($this->exactly(2))->method('upsert');
        $qdrant->expects($this->exactly(2))->method('delete');

        $indexer = new KnowledgeIndexer($ollama, $qdrant, new SensitiveDataRedactor());
        $result = $indexer->sync();

        $this->assertSame(1, $result['public_chunks']);
        $this->assertSame(1, $result['internal_chunks']);
    }
}
