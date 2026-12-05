<?php

namespace App\Services\Assistant;

use App\Models\HistoricalArticle;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;

class KnowledgeSearch
{
    private const STOPWORDS = [
        'ada', 'adalah', 'agar', 'akan', 'apa', 'apakah', 'atau', 'bagaimana', 'bagi', 'bahwa',
        'berapa', 'bisa', 'cara', 'dalam', 'dan', 'dari', 'dengan', 'di', 'dimana', 'ini', 'itu',
        'jadi', 'juga', 'kapan', 'ke', 'kepada', 'mana', 'maupun', 'oleh', 'pada', 'sebagai', 'seperti', 'siapa',
        'sudah', 'tentang', 'tersebut', 'tidak', 'untuk', 'yang',
    ];

    public function __construct(private readonly SensitiveDataRedactor $redactor)
    {
    }

    /**
     * Search only material approved for public use. Staff-only records are not
     * sent to the external model; operational questions remain deterministic.
     */
    public function search(string $query): array
    {
        $limit = max(1, min(10, (int) config('assistant.search.result_limit', 5)));
        $terms = $this->terms($query);

        if ($terms === []) {
            return [];
        }

        $graveRecords = $this->approvedGravePassages($query, $terms, $limit);
        $articles = $this->articlePassages($query, $terms, $limit);

        return array_slice([...$graveRecords, ...$articles], 0, $limit);
    }

    private function articlePassages(string $query, array $terms, int $limit): array
    {
        $articles = HistoricalArticle::query()->where('is_published', true);

        $this->whereArticleTerms($articles, $terms);

        $scores = [];
        $bindings = [];
        foreach ($terms as $term) {
            $scores[] = '(CASE WHEN title LIKE ? OR summary LIKE ? OR category LIKE ? OR content LIKE ? THEN 1 ELSE 0 END)';
            array_push($bindings, ...array_fill(0, 4, '%' . $term . '%'));
        }

        return $articles->orderByRaw(implode(' + ', $scores) . ' DESC', $bindings)
            ->orderByDesc('updated_at')
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->map(fn (HistoricalArticle $article): array => $this->articlePassage($article, $query))
            ->all();
    }

    private function whereArticleTerms(Builder $query, array $terms): void
    {
        $query->where(function (Builder $matches) use ($terms): void {
            foreach ($terms as $term) {
                $pattern = '%' . $term . '%';
                $matches->orWhere('title', 'like', $pattern)
                    ->orWhere('summary', 'like', $pattern)
                    ->orWhere('category', 'like', $pattern)
                    ->orWhere('content', 'like', $pattern);
            }
        });
    }

    private function articlePassage(HistoricalArticle $article, string $query): array
    {
        $content = collect([$article->title, $article->category, $article->summary, $article->content])
            ->filter(fn ($value) => is_string($value) && trim($value) !== '')
            ->implode("\n\n");
        $plainText = $this->plainText($content);
        $excerpt = $this->matchingExcerpt($plainText, $query);
        $text = $this->redactor->redact(collect([$article->title, $article->category, $article->summary, $excerpt])
            ->filter(fn ($value) => is_string($value) && trim($value) !== '')
            ->implode("\n\n"));

        return [
            'payload' => [
                'source_type' => 'article',
                'source_id' => (string) $article->id,
                'source_updated_at' => $article->updated_at?->toISOString(),
                'title' => $this->redactor->redact($article->title),
                'url' => url('/artikel/' . $article->id),
                'text' => $text,
                'excerpt' => mb_substr($text, 0, 280),
            ],
        ];
    }

    private function approvedGravePassages(string $query, array $terms, int $limit): array
    {
        $orders = Order::query()
            ->where('assistant_public_approved', true)
            ->whereNotNull('burial_date')
            ->where('status', '!=', 'cancelled')
            ->where(function (Builder $matches) use ($terms): void {
                foreach ($terms as $term) {
                    $matches->orWhere('deceased_name', 'like', '%' . $term . '%');
                }
            })
            ->with(['block.location'])
            ->orderByRaw('CASE WHEN LOWER(deceased_name) = ? THEN 0 ELSE 1 END', [mb_strtolower(trim($query))])
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'block_id', 'deceased_name', 'burial_date', 'updated_at']);

        return $orders->map(function (Order $order): array {
            $order->loadMissing('block.location');
            $text = collect([
                'Nama almarhum: ' . $order->deceased_name,
                'Tanggal pemakaman: ' . $order->burial_date?->format('d-m-Y'),
                'Lokasi: ' . $order->block?->location?->name,
                'Blok: ' . $order->block_id,
            ])->filter(fn ($value) => is_string($value) && trim($value) !== '')
                ->implode("\n");
            $text = $this->redactor->redact($text);

            return [
                'payload' => [
                    'source_type' => 'grave_record',
                    'source_id' => (string) $order->id,
                    'source_updated_at' => $order->updated_at?->toISOString(),
                    'title' => $this->redactor->redact('Catatan makam: ' . $order->deceased_name),
                    'url' => route('assistant.public.source.grave', $order->id),
                    'text' => $text,
                    'excerpt' => mb_substr($text, 0, 280),
                ],
            ];
        })->all();
    }

    private function terms(string $query): array
    {
        $terms = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_unique(array_filter(
            $terms,
            static fn (string $term): bool => mb_strlen($term) >= 2 && ! in_array($term, self::STOPWORDS, true),
        ))), 0, 8);
    }

    private function plainText(string $content): string
    {
        $withBoundaries = preg_replace(
            '/<\s*\/?\s*(?:p|br|li|div|h[1-6]|tr|td|blockquote|section)\b[^>]*>/iu',
            ' ',
            $content,
        ) ?? $content;
        $plainText = html_entity_decode(strip_tags($withBoundaries), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plainText = preg_replace('/[\p{Z}\s]+/u', ' ', $plainText) ?? $plainText;

        return $this->redactor->redact(trim($plainText));
    }

    private function matchingExcerpt(string $text, string $query): string
    {
        $length = 1000;
        $position = false;

        foreach ($this->terms($query) as $term) {
            $position = mb_stripos($text, $term);
            if ($position !== false) {
                break;
            }
        }

        if ($position === false || mb_strlen($text) <= $length) {
            return mb_substr($text, 0, $length);
        }

        $start = max(0, $position - 250);
        $excerpt = mb_substr($text, $start, $length);

        return ($start > 0 ? '…' : '') . $excerpt . ($start + $length < mb_strlen($text) ? '…' : '');
    }
}
