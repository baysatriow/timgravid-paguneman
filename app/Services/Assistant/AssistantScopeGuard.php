<?php

namespace App\Services\Assistant;

class AssistantScopeGuard
{
    private const EXPLICITLY_OUT_OF_SCOPE = '/\b(?:matematika|matematik|aljabar|kalkulus|integral|turunan|diferensial|geometri|trigonometri|statistika|rumus|persamaan|translate|terjemahkan|terjemahin|cuaca|weather|berita|lelucon|joke|jokes|pantun|puisi|coding|programming|resep|saham|kripto|favorit|favorite|kesukaan|hobi|opini|pendapat|prediksi|politik|politic|random|acak|obrolan\s+umum)\b/iu';

    private const WEBSITE_TOPICS = '/\b(?:timbanganten|timgravid|yayasan|makam|kuburan|pemakaman|almarhum(?:ah)?|jenazah|silsilah|keluarga|kerabat|blok|lokasi|pesanan|perpanjangan|penanggung\s+jawab)\b/iu';

    private const ARTICLE_OVERVIEW = '/\b(?:artikel|sejarah|arsip|sumber)\b/iu';

    private const OVERVIEW_ACTION = '/\b(?:ringkas|ringkasan|rangkum|daftar|apa\s+saja|tersedia)\b/iu';

    private const GENERIC_TERMS = [
        'apa', 'siapa', 'apakah', 'bagaimana', 'kapan', 'dimana', 'di', 'ke', 'dari', 'dan', 'yang',
        'untuk', 'dengan', 'tentang', 'ceritakan', 'jelaskan', 'ringkas', 'ringkasan', 'rangkum', 'sumber',
        'artikel', 'sejarah', 'makam', 'kuburan', 'pemakaman', 'almarhum', 'almarhumah', 'jenazah', 'tokoh',
        'tradisi', 'budaya', 'arsip', 'lokasi', 'keluarga', 'kerabat', 'hubungan', 'silsilah', 'tersedia', 'daftar',
        'saja', 'tolong', 'mohon', 'cara', 'mengapa', 'kenapa', 'berapa', 'does', 'were',
        'siapa', 'carikan', 'please', 'show', 'find', 'tell', 'what', 'when', 'where', 'who', 'how', 'about',
        'from', 'with', 'this', 'that', 'history', 'article', 'grave', 'cemetery',
    ];

    public function isClearlyOutOfScope(string $message): bool
    {
        if (preg_match(self::EXPLICITLY_OUT_OF_SCOPE, $message) === 1) {
            return true;
        }

        return preg_match('/^\s*(?:berapa\s+(?:hasil|nilai)\s+)?-?\d+(?:\s*[+*\/=^]\s*-?\d+|\s+-\s+-?\d+)+\s*[?=]?\s*$/u', $message) === 1;
    }

    public function isWithinScope(string $message, array $passages): bool
    {
        if ($this->isClearlyOutOfScope($message)) {
            return false;
        }

        if (preg_match(self::WEBSITE_TOPICS, $message) === 1) {
            return true;
        }

        if (preg_match(self::ARTICLE_OVERVIEW, $message) === 1
            && preg_match(self::OVERVIEW_ACTION, $message) === 1
            && $this->queryEntityTerms($message) === []) {
            return true;
        }

        return $this->isFactualEntityLookup($message)
            && $this->hasQueryEntityInSources($message, $passages);
    }

    private function hasQueryEntityInSources(string $message, array $passages): bool
    {
        $terms = $this->queryEntityTerms($message);

        if ($terms === []) {
            return false;
        }

        foreach ($passages as $passage) {
            $payload = $passage['payload'] ?? [];
            $sourceText = mb_strtolower(implode(' ', [
                (string) ($payload['title'] ?? ''),
                (string) ($payload['text'] ?? ''),
            ]));

            foreach ($terms as $term) {
                $pattern = '/(?<![\p{L}\p{N}])' . preg_quote($term, '/') . '(?![\p{L}\p{N}])/u';

                if (preg_match($pattern, $sourceText) === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    private function isFactualEntityLookup(string $message): bool
    {
        return preg_match('/\b(?:siapa|siapakah|apa|apakah|kapan|dimana|di\s+mana|bagaimana|mengapa|kenapa|berapa|tanggal|tahun|ceritakan|jelaskan|riwayat|profil|biografi|informasi|carikan|cari|who|what|when|where|how|why|find|tell)\b/iu', $message) === 1;
    }

    private function queryEntityTerms(string $message): array
    {
        $terms = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($message), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique(array_filter(
            $terms,
            static fn (string $term): bool => mb_strlen($term) >= 4
                && ! preg_match('/^\d+$/u', $term)
                && ! in_array($term, self::GENERIC_TERMS, true),
        )));
    }
}
