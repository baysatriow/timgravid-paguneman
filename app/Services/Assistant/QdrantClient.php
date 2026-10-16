<?php

namespace App\Services\Assistant;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

class QdrantClient
{
    public function ensureCollection(string $name, int $dimension): void
    {
        $response = $this->send(fn ($request) => $request->get($this->collectionPath($name)));

        if ($response->status() === 404) {
            $created = $this->send(fn ($request) => $request->put($this->collectionPath($name), [
                'vectors' => ['size' => $dimension, 'distance' => 'Cosine'],
            ]));

            if (! $created->successful()) {
                throw new AssistantServiceUnavailable('Koleksi pengetahuan AI tidak dapat dibuat.');
            }

            return;
        }

        if (! $response->successful()) {
            throw new AssistantServiceUnavailable('Koleksi pengetahuan AI tidak dapat diperiksa.');
        }

        $vectors = $response->json('result.config.params.vectors');
        $size = is_array($vectors) ? ($vectors['size'] ?? null) : null;

        if ((int) $size !== $dimension) {
            throw new AssistantServiceUnavailable('Dimensi koleksi Qdrant berbeda dengan konfigurasi embedding.');
        }
    }

    public function upsert(string $name, array $points): void
    {
        foreach (array_chunk($points, 64) as $batch) {
            $response = $this->send(fn ($request) => $request->put(
                $this->collectionPath($name) . '/points?wait=true',
                ['points' => $batch],
            ));

            if (! $response->successful() || $response->json('status') !== 'ok') {
                throw new AssistantServiceUnavailable('Pengetahuan AI tidak dapat disimpan ke Qdrant.');
            }
        }
    }

    public function search(string $name, array $vector, int $limit, float $scoreThreshold): array
    {
        $response = $this->send(fn ($request) => $request->post($this->collectionPath($name) . '/points/search', [
            'vector' => $vector,
            'limit' => $limit,
            'with_payload' => true,
            'with_vector' => false,
            'score_threshold' => $scoreThreshold,
        ]));

        if (! $response->successful()) {
            throw new AssistantServiceUnavailable('Pengetahuan AI tidak dapat dicari.');
        }

        $results = $response->json('result');

        if (! is_array($results)) {
            throw new AssistantServiceUnavailable('Qdrant mengembalikan hasil pencarian yang tidak valid.');
        }

        return $results;
    }

    public function scroll(string $name, ?string $offset = null): array
    {
        $payload = [
            'limit' => 256,
            'with_payload' => ['source_key', 'source_checksum'],
            'with_vector' => false,
        ];

        if ($offset !== null) {
            $payload['offset'] = $offset;
        }

        $response = $this->send(fn ($request) => $request->post($this->collectionPath($name) . '/points/scroll', $payload));

        if (! $response->successful()) {
            throw new AssistantServiceUnavailable('Isi koleksi pengetahuan AI tidak dapat diperiksa.');
        }

        $points = $response->json('result.points');

        if (! is_array($points)) {
            throw new AssistantServiceUnavailable('Qdrant mengembalikan daftar titik yang tidak valid.');
        }

        return [
            'points' => $points,
            'next_page_offset' => $response->json('result.next_page_offset'),
        ];
    }

    public function delete(string $name, array $ids): void
    {
        foreach (array_chunk($ids, 256) as $batch) {
            $response = $this->send(fn ($request) => $request->post(
                $this->collectionPath($name) . '/points/delete?wait=true',
                ['points' => $batch],
            ));

            if (! $response->successful() || $response->json('status') !== 'ok') {
                throw new AssistantServiceUnavailable('Titik pengetahuan usang tidak dapat dihapus dari Qdrant.');
            }
        }
    }

    private function request()
    {
        $headers = ['Accept' => 'application/json'];
        $apiKey = config('assistant.qdrant.api_key');

        if (is_string($apiKey) && $apiKey !== '') {
            $headers['api-key'] = $apiKey;
        }

        return Http::withHeaders($headers)->timeout((int) config('assistant.ollama.timeout', 90));
    }

    private function send(callable $callback): Response
    {
        try {
            return $callback($this->request());
        } catch (ConnectionException $exception) {
            throw new AssistantServiceUnavailable('Layanan indeks AI sedang tidak tersedia.', previous: $exception);
        } catch (AssistantServiceUnavailable $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new AssistantServiceUnavailable('Layanan indeks AI gagal memproses permintaan.', previous: $exception);
        }
    }

    private function collectionPath(string $name): string
    {
        return rtrim((string) config('assistant.qdrant.url'), '/') . '/collections/' . rawurlencode($name);
    }
}
