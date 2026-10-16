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
            ->get(['id', 'title', 'slug', 'summary', 'content', 'category'])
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
                ));
            });

        Order::query()
            ->where('assistant_public_approved', true)
            ->whereNotNull('burial_date')
            ->where('status', '!=', 'cancelled')
            ->with(['block.location'])
            ->orderBy('id')
            ->get(['id', 'block_id', 'deceased_name', 'burial_date', 'status'])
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
            ->get(['id', 'title', 'slug', 'summary', 'content', 'category'])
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
                ));
            });

        Order::query()
            ->whereNotNull('burial_date')
            ->where('status', '!=', 'cancelled')
            ->with(['block.location'])
            ->orderBy('id')
            ->get(['id', 'block_id', 'deceased_name', 'burial_date', 'status'])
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
                ? url('/app/pesanan/' . $order->id)
                : url('/asisten-ai'),
            content: implode("\n", $details),
        );
    }

    private function document(
        string $sourceKey,
        string $sourceType,
        string $sourceId,
        string $title,
        string $url,
        string $content,
    ): array {
        $plainText = html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plainText = preg_replace('/[\p{Z}\s]+/u', ' ', $plainText) ?? $plainText;
        $plainText = $this->redactor->redact(trim($plainText));

        return [
            'source_key' => $sourceKey,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'title' => $this->redactor->redact($title),
            'url' => $url,
            'content' => $plainText,
        ];
    }

    private function syncCollection(string $collection, Collection $documents, int $dimension): int
    {
        $this->qdrant->ensureCollection($collection, $dimension);
        $desiredIds = [];
        $batch = [];
        $pointCount = 0;
        $chunkSize = max(300, (int) config('assistant.index.chunk_size', 1600));
        $overlap = min(max(0, (int) config('assistant.index.chunk_overlap', 200)), (int) floor($chunkSize / 3));

        foreach ($documents as $document) {
            foreach ($this->chunk($document['content'], $chunkSize, $overlap) as $index => $chunk) {
                $point = [
                    'id' => $this->pointId($document['source_key'], $index),
                    'vector' => $this->ollama->embed($chunk),
                    'payload' => [
                        'source_key' => $document['source_key'],
                        'source_type' => $document['source_type'],
                        'source_id' => $document['source_id'],
                        'title' => $document['title'],
                        'url' => $document['url'],
                        'text' => $chunk,
                        'excerpt' => mb_substr($chunk, 0, 280),
                    ],
                ];
                $batch[] = $point;
                $desiredIds[$point['id']] = true;
                $pointCount++;

                if (count($batch) === 64) {
                    $this->qdrant->upsert($collection, $batch);
                    $batch = [];
                }
            }
        }

        $this->qdrant->upsert($collection, $batch);
        $staleIds = [];
        $offset = null;

        do {
            $page = $this->qdrant->scroll($collection, $offset);

            foreach ($page['points'] as $point) {
                $id = $point['id'] ?? null;

                if (is_string($id) && ! isset($desiredIds[$id])) {
                    $staleIds[] = $id;
                }
            }

            $offset = $page['next_page_offset'];
        } while ($offset !== null);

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
