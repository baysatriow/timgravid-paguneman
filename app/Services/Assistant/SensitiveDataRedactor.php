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
            // Indonesian mobile numbers, with optional country prefix and separators.
            '/(?<!\w)(?:\+?62|0)[ .\-]?8[1-9](?:[ .\-]?\d){6,11}(?!\w)/u',
            // Explicitly labeled phone/contact values, including landlines.
            '/\b(?:no\.?\s*(?:hp|telepon|kontak)|telepon|telephone|phone|handphone|hp|kontak)\s*[:=]\s*[^\r\n,;]+/iu',
            // Explicit home/contact addresses in user-provided text.
            '/\b(?:alamat|address|domisili)\s*[:=]\s*[^\r\n;]+/iu',
        ];

        return trim((string) preg_replace($patterns, '[disamarkan]', $text));
    }
}
