<?php

namespace Tests\Feature\Assistant;

use App\Models\HistoricalArticle;
use App\Services\Assistant\KnowledgeSearch;
use App\Services\Assistant\SensitiveDataRedactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KnowledgeSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_searches_published_articles_and_excludes_unpublished_drafts(): void
    {
        $published = HistoricalArticle::create([
            'title' => 'Arsitektur Gapura Lama',
            'slug' => 'arsitektur-gapura-lama-search',
            'summary' => 'Gapura bersejarah dengan gaya klasik.',
            'content' => 'Bangunan ini memadukan gaya klasik dan filosofi Sunda.',
            'category' => 'Sejarah',
            'is_published' => true,
            'is_featured' => false,
        ]);

        HistoricalArticle::create([
            'title' => 'Arsitektur Gapura Draft',
            'slug' => 'arsitektur-gapura-draft-search',
            'summary' => 'Draft yang tidak boleh menjadi sumber.',
            'content' => 'Informasi rahasia draft.',
            'category' => 'Sejarah',
            'is_published' => false,
            'is_featured' => false,
        ]);

        $passages = (new KnowledgeSearch(new SensitiveDataRedactor()))->search('arsitektur gapura');

        $this->assertCount(1, $passages);
        $this->assertSame('article', $passages[0]['payload']['source_type']);
        $this->assertSame((string) $published->id, $passages[0]['payload']['source_id']);
        $this->assertStringContainsString('Arsitektur Gapura Lama', $passages[0]['payload']['text']);
        $this->assertStringNotContainsString('Informasi rahasia draft', $passages[0]['payload']['text']);
    }
}
