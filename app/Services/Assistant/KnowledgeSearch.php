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
        'beliau', 'ceritakan', 'dia', 'jelaskan', 'mereka', 'mohon', 'siapakah', 'tolong',
        'about', 'and', 'are', 'did', 'for', 'from', 'how', 'in', 'is', 'it', 'of', 'tell', 'that',
        'the', 'they', 'this', 'to', 'was', 'were', 'what', 'when', 'where', 'who', 'with',
    ];

    /** ChatService sends at most this many characters of each source to the model. */
    private const PASSAGE_LENGTH = 1000;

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

        return array_slice($this->rank($graveRecords, $articles, $terms), 0, $limit);
    }

    /**
     * Orders passages by how many query terms they match. Ties alternate between
     * record types so that one type cannot crowd out the other.
     */
    private function rank(array $graveRecords, array $articles, array $terms): array
    {
        $ranked = [];

        foreach ([$graveRecords, $articles] as $type => $passages) {
            foreach ($passages as $position => $passage) {
                $text = mb_strtolower($passage['payload']['title'] . ' ' . $passage['payload']['text']);
                $matches = count(array_filter($terms, static fn (string $term): bool => str_contains($text, $term)));
                $ranked[] = ['key' => [-$matches, $position, $type], 'passage' => $passage];
            }
        }

        usort($ranked, static fn (array $a, array $b): int => $a['key'] <=> $b['key']);

        return array_column($ranked, 'passage');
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
        $heading = collect([$article->title, $article->category, mb_substr($this->plainText((string) $article->summary), 0, 250)])
            ->filter(fn ($value) => is_string($value) && trim($value) !== '')
            ->implode("\n\n");
        // Keep the whole passage within the prompt limit so the matching part is never cut off.
        $excerptLength = max(400, self::PASSAGE_LENGTH - mb_strlen($heading) - 4);
        $excerpt = $this->matchingExcerpt(
            $this->plainText(implode(' ', [(string) $article->summary, (string) $article->content])),
            $query,
            $excerptLength,
        );
        $text = $this->redactor->redact(trim($heading . "\n\n" . $excerpt));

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
        $score = implode(' + ', array_fill(0, count($terms), '(CASE WHEN deceased_name LIKE ? THEN 1 ELSE 0 END)'));
        $scoreBindings = array_map(static fn (string $term): string => '%' . $term . '%', $terms);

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
            ->orderByRaw($score . ' DESC', $scoreBindings)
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
        // "arsiteknya" must also find "arsitek".
        $terms = array_map(
            static fn (string $term): string => preg_replace('/(?<=\p{L}{4})nya$/u', '', $term) ?? $term,
            $terms,
        );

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

    /**
     * Picks the window that covers the most query terms. Terms that are rare in the
     * text weigh more, so a word repeated from the title does not decide the result.
     */
    private function matchingExcerpt(string $text, string $query, int $length): string
    {
        if (mb_strlen($text) <= $length) {
            return $text;
        }

        $length -= 2;
        $lead = intdiv($length, 4);
        $positions = $this->termPositions(mb_strtolower($text), $this->terms($query));
        $start = 0;
        $bestScore = 0.0;

        foreach (array_unique(array_merge([0], ...array_values($positions))) as $position) {
            $candidate = max(0, $position - $lead);
            $score = 0.0;

            foreach ($positions as $term => $termPositions) {
                $lastStart = $candidate + $length - mb_strlen((string) $term);

                foreach ($termPositions as $termPosition) {
                    if ($termPosition >= $candidate && $termPosition <= $lastStart) {
                        $score += 1 / count($termPositions);
                        break;
                    }
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $start = $candidate;
            }
        }

        return ($start > 0 ? '…' : '')
            . mb_substr($text, $start, $length)
            . ($start + $length < mb_strlen($text) ? '…' : '');
    }

    private function termPositions(string $text, array $terms): array
    {
        $positions = [];

        foreach ($terms as $term) {
            $offset = 0;

            while (count($positions[$term] ?? []) < 50 && ($found = mb_strpos($text, $term, $offset)) !== false) {
                $positions[$term][] = $found;
                $offset = $found + mb_strlen($term);
            }
        }

        return $positions;
    }
}
