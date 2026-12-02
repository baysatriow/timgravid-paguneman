<?php

namespace App\Services\Assistant;

class SensitiveDataRedactor
{
    public function redact(string $text): string
    {
        $patterns = [
            // NIK, including values with visual separators or labels.
            '/\b\d{4}[ .-]?\d{4}[ .-]?\d{4}[ .-]?\d{4}\b/u',
            // Email addresses.
            '/\b[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}\b/iu',
            // Currency values and labeled financial details.
            '/\b(?:Rp\.?|IDR)\s*[0-9][0-9., ]*/iu',
            '/(?<!\w)[0-9]+(?:[.,][0-9]+)?\s*(?:ribu|rb|juta|jt|miliar)\b/iu',
            '/\b(?:tagihan|invoice|pembayaran|transfer|rekening|no\.?\s*rekening)\b[^\r\n;]*/iu',
            '/\bkontak\s+darurat\b[^\r\n;]*/iu',
            // Indonesian mobile or landline numbers, with optional country prefix and separators (exclude dd-mm-yyyy dates).
            '/(?<!\d)(?!\d{2}-\d{2}-\d{4}\b)(?:\+?62|0)(?:[ .\-]?\d){8,13}(?!\d)/u',
            // Explicitly labeled phone/contact values, including landlines.
            '/\b(?:no\.?\s*(?:hp|telepon|kontak)|telepon|telephone|phone|handphone|hp|kontak(?:\s+darurat)?)\s*[:=]\s*[^\r\n,;]+/iu',
            // Explicit home/contact addresses in user-provided text.
            '/\b(?:alamat|address|domisili)(?:\s+(?:saya|rumah|tinggal))?\s*(?::|=|\b(?:adalah|di)\b)?\s*[^\r\n;]+/iu',
        ];

        return trim((string) preg_replace($patterns, '[disamarkan]', $text));
    }
}
