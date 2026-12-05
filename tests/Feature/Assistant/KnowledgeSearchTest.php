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

    public function test_it_ignores_stopwords_and_ranks_articles_by_matching_terms_before_limiting(): void
    {
        config(['assistant.search.result_limit' => 1]);

        $gate = HistoricalArticle::create([
            'title' => 'Gapura utama',
            'slug' => 'gapura-utama',
            'summary' => 'Gapura utama di pemakaman.',
            'content' => 'Sejarah gapura utama.',
            'category' => 'Sejarah',
            'is_published' => true,
            'is_featured' => false,
        ]);
        HistoricalArticle::create([
            'title' => 'Gapura lain',
            'slug' => 'gapura-lain',
            'summary' => 'Sejarah gapura.',
            'content' => 'Bangunan bersejarah.',
            'category' => 'Sejarah',
            'is_published' => true,
            'is_featured' => false,
        ]);
        HistoricalArticle::create([
            'title' => 'Makam pendiri',
            'slug' => 'makam-pendiri',
            'summary' => 'Makam pendiri di pemakaman.',
            'content' => 'Dibangun di daerah ini.',
            'category' => 'Sejarah',
            'is_published' => true,
            'is_featured' => false,
        ]);

        $search = new KnowledgeSearch(new SensitiveDataRedactor());
        $passages = $search->search('Bagaimana gapura utama di sana?');

        $this->assertCount(1, $passages);
        $this->assertSame((string) $gate->id, $passages[0]['payload']['source_id']);
        $this->assertSame([], $search->search('di dan yang'));

        config(['assistant.search.result_limit' => 5]);
        $passages = $search->search('Apa itu gapura utama di pemakaman?');
        $this->assertSame((string) $gate->id, $passages[0]['payload']['source_id']);
        $this->assertCount(3, $passages);

        $passages = $search->search('Apa itu gapura di sana?');
        $this->assertCount(2, $passages);
        $this->assertNotContains('Makam pendiri', array_column(array_column($passages, 'payload'), 'title'));
    }
}
