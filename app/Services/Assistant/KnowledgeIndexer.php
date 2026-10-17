<?php

namespace App\Services\Assistant;

use App\Models\HistoricalArticle;
use App\Models\Order;
use Illuminate\Support\Collection;

class KnowledgeIndexer
{
    public function __construct(
        private readonly OllamaClient $ollama,
        private readonly QdrantClient $qdrant,
        private readonly SensitiveDataRedactor $redactor,
    ) {
    }

    public function sync(): array
    {
        $dimension = (int) config('assistant.qdrant.vector_size', 1024);
        $publicCollection = (string) config('assistant.qdrant.public_collection');
        $internalCollection = (string) config('assistant.qdrant.internal_collection');

        if ($publicCollection === '' || $internalCollection === '' || $publicCollection === $internalCollection) {
            throw new AssistantServiceUnavailable('Nama koleksi publik dan internal harus berbeda.');
        }

        $publicDocuments = $this->publicDocuments();
        $internalDocuments = $this->internalDocuments();

        $publicCount = $this->syncCollection($publicCollection, $publicDocuments, $dimension);
        $internalCount = $this->syncCollection($internalCollection, $internalDocuments, $dimension);

        return [
            'public_sources' => $publicDocuments->count(),
            'public_chunks' => $publicCount,
            'internal_sources' => $internalDocuments->count(),
            'internal_chunks' => $internalCount,
        ];
    }

    private function publicDocuments(): Collection
    {
        $documents = collect();

        HistoricalArticle::query()
            ->where('is_published', true)
            ->orderBy('id')
            ->get(['id', 'title', 'slug', 'summary', 'content', 'category', 'updated_at'])
            ->each(function (HistoricalArticle $article) use ($documents): void {
                $content = collect([$article->title, $article->category, $article->summary, $article->content])
                    ->filter(fn ($value) => is_string($value) && trim($value) !== '')
                    ->implode("\n\n");

                $documents->push($this->document(
                    sourceKey: 'article:' . $article->id,
                    sourceType: 'article',
                    sourceId: (string) $article->id,
                    title: $article->title,
                    url: url('/artikel/' . $article->id),
                    content: $content,
                    sourceUpdatedAt: $article->updated_at?->toISOString(),
                ));
            });

        Order::query()
            ->where('assistant_public_approved', true)
            ->whereNotNull('burial_date')
            ->where('status', '!=', 'cancelled')
            ->with(['block.location'])
            ->orderBy('id')
            ->get(['id', 'block_id', 'deceased_name', 'burial_date', 'status', 'updated_at'])
            ->each(function (Order $order) use ($documents): void {
                $documents->push($this->graveDocument($order, 'public'));
            });

        return $documents;
    }

    private function internalDocuments(): Collection
    {
        $documents = collect();

        HistoricalArticle::query()
            ->where('is_published', true)
            ->orderBy('id')
            ->get(['id', 'title', 'slug', 'summary', 'content', 'category', 'updated_at'])
            ->each(function (HistoricalArticle $article) use ($documents): void {
                $content = collect([$article->title, $article->category, $article->summary, $article->content])
                    ->filter(fn ($value) => is_string($value) && trim($value) !== '')
                    ->implode("\n\n");

                $documents->push($this->document(
                    sourceKey: 'article:' . $article->id,
                    sourceType: 'article',
                    sourceId: (string) $article->id,
                    title: $article->title,
                    url: url('/artikel/' . $article->id),
                    content: $content,
                    sourceUpdatedAt: $article->updated_at?->toISOString(),
                ));
            });

        Order::query()
            ->whereNotNull('burial_date')
            ->where('status', '!=', 'cancelled')
            ->with(['block.location'])
            ->orderBy('id')
            ->get(['id', 'block_id', 'deceased_name', 'burial_date', 'status', 'updated_at'])
            ->each(function (Order $order) use ($documents): void {
                $documents->push($this->graveDocument($order, 'internal'));
            });

        return $documents;
    }

    private function graveDocument(Order $order, string $audience): array
    {
        $locationName = $order->block?->location?->name;
        $details = [
            'Nama almarhum: ' . $order->deceased_name,
            'Tanggal pemakaman: ' . $order->burial_date?->format('d F Y'),
            'Blok makam: ' . $order->block_id,
        ];

        if (is_string($locationName) && $locationName !== '') {
            $details[] = 'Lokasi: ' . $locationName;
        }

        return $this->document(
            sourceKey: 'grave:' . $order->id,
            sourceType: 'grave_record',
            sourceId: (string) $order->id,
            title: 'Data makam: ' . $order->deceased_name,
            url: $audience === 'internal'
                ? route('orders.show', $order->id)
                : route('assistant.public.source.grave', $order->id),
            content: implode("\n", $details),
            sourceUpdatedAt: $order->updated_at?->toISOString(),
        );
    }

    private function document(
        string $sourceKey,
        string $sourceType,
        string $sourceId,
        string $title,
        string $url,
        string $content,
        ?string $sourceUpdatedAt = null,
    ): array {
        $withBoundaries = preg_replace(
            '/<\s*\/?\s*(?:p|br|li|div|h[1-6]|tr|td|blockquote|section)\b[^>]*>/iu',
            ' ',
            $content,
        ) ?? $content;
        $plainText = html_entity_decode(strip_tags($withBoundaries), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plainText = preg_replace('/[\p{Z}\s]+/u', ' ', $plainText) ?? $plainText;
        $plainText = $this->redactor->redact(trim($plainText));

        return [
            'source_key' => $sourceKey,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'title' => $this->redactor->redact($title),
            'url' => $url,
            'content' => $plainText,
            'source_updated_at' => $sourceUpdatedAt,
            'source_checksum' => hash('sha256', implode("\0", [
                $title,
                $url,
                $plainText,
                (string) $sourceUpdatedAt,
                (string) config('assistant.ollama.embedding_model'),
                (string) config('assistant.qdrant.vector_size'),
                (string) config('assistant.index.chunk_size'),
                (string) config('assistant.index.chunk_overlap'),
            ])),
        ];
    }

    private function syncCollection(string $collection, Collection $documents, int $dimension): int
    {
        $this->qdrant->ensureCollection($collection, $dimension);
        $existingBySource = [];
        $existingIds = [];
        $offset = null;

        do {
            $page = $this->qdrant->scroll($collection, $offset);

            foreach ($page['points'] as $point) {
                $id = $point['id'] ?? null;
                $payload = $point['payload'] ?? [];
                $sourceKey = $payload['source_key'] ?? null;

                if (! is_string($id) || ! is_string($sourceKey)) {
                    continue;
                }

                $existingIds[] = $id;
                $existingBySource[$sourceKey]['ids'][] = $id;
                $existingBySource[$sourceKey]['checksums'][] = $payload['source_checksum'] ?? null;
            }

            $offset = $page['next_page_offset'];
        } while ($offset !== null);

        $desiredIds = [];
        $batch = [];
        $pointCount = 0;
        $chunkSize = max(300, (int) config('assistant.index.chunk_size', 1600));
        $overlap = min(max(0, (int) config('assistant.index.chunk_overlap', 200)), (int) floor($chunkSize / 3));

        foreach ($documents as $document) {
            $chunks = $this->chunk($document['content'], $chunkSize, $overlap);
            $existing = $existingBySource[$document['source_key']] ?? ['ids' => [], 'checksums' => []];
            $expectedIds = array_map(
                fn (int $index): string => $this->pointId($document['source_key'], $index),
                array_keys($chunks),
            );
            $existingSourceIds = $existing['ids'];
            sort($expectedIds);
            sort($existingSourceIds);
            $isUnchanged = count($existing['ids']) === count($chunks)
                && count($chunks) > 0
                && count(array_unique($existing['checksums'])) === 1
                && ($existing['checksums'][0] ?? null) === $document['source_checksum']
                && $expectedIds === $existingSourceIds;

            foreach ($chunks as $index => $chunk) {
                $pointId = $this->pointId($document['source_key'], $index);
                $desiredIds[$pointId] = true;
                $pointCount++;

                if ($isUnchanged) {
                    continue;
                }

                $point = [
                    'id' => $pointId,
                    'vector' => $this->ollama->embed($chunk),
                    'payload' => [
                        'source_key' => $document['source_key'],
                        'source_checksum' => $document['source_checksum'],
                        'chunk_index' => $index,
                        'source_type' => $document['source_type'],
                        'source_id' => $document['source_id'],
                        'source_updated_at' => $document['source_updated_at'],
                        'title' => $document['title'],
                        'url' => $document['url'],
                        'text' => $chunk,
                        'excerpt' => mb_substr($chunk, 0, 280),
                    ],
                ];
                $batch[] = $point;

                if (count($batch) === 64) {
                    $this->qdrant->upsert($collection, $batch);
                    $batch = [];
                }
            }
        }

        $this->qdrant->upsert($collection, $batch);
        $staleIds = array_values(array_filter($existingIds, fn (string $id) => ! isset($desiredIds[$id])));

        $this->qdrant->delete($collection, $staleIds);

        return $pointCount;
    }

    private function chunk(string $text, int $size, int $overlap): array
    {
        if (trim($text) === '') {
            return [];
        }

        $chunks = [];
        $length = mb_strlen($text);
        $start = 0;

        while ($start < $length) {
            $remaining = $length - $start;
            $currentSize = min($size, $remaining);
            $slice = mb_substr($text, $start, $currentSize);

            if ($currentSize === $size && $remaining > $size) {
                $breakAt = mb_strrpos($slice, ' ');

                if ($breakAt !== false && $breakAt > (int) ($size * 0.6)) {
                    $slice = mb_substr($slice, 0, $breakAt);
                    $currentSize = mb_strlen($slice);
                }
            }

            if (trim($slice) !== '') {
                $chunks[] = trim($slice);
            }

            if ($currentSize >= $remaining) {
                break;
            }

            $start += max(1, $currentSize - $overlap);
        }

        return $chunks;
    }

    private function pointId(string $sourceKey, int $chunkIndex): string
    {
        $hex = sha1('timgravid-assistant:' . $sourceKey . ':' . $chunkIndex);
        $hex[12] = '5';
        $hex[16] = dechex((hexdec($hex[16]) & 0x3) | 0x8);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12),
        );
    }
}
