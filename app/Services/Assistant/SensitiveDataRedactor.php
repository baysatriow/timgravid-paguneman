<?php

namespace App\Services\Assistant;

class SensitiveDataRedactor
{
    public function redact(string $text): string
    {
        $addressValue = '(?:(?:\b(?:jl|gg|no)\.)|[^\r\n,;.!?])+?';
        $addressEnd = '(?=[ \t]*(?:[,;.!?\r\n]|$|\b(?:lalu|kemudian)\b))';

        $patterns = [
            // Explicit address values and street or neighborhood addresses.
            '/\b(?:alamat|address|domisili)(?:[ \t]+(?:saya|rumah|tinggal))?[ \t]*(?::|=|\b(?:adalah|di)\b)[ \t]*\K' . $addressValue . $addressEnd . '/iu',
            '/\b(?:jalan|jl\.?|gang|gg\.?)[ \t]+' . $addressValue . $addressEnd . '/iu',
            '/\bRT[ \t]*\d{1,3}(?:[ \t]*\/[ \t]*RW[ \t]*\d{1,3})?\b/iu',
            // Labeled account numbers and financial amounts.
            '/\b(?:(?:no(?:mor)?\.?[ \t]*)?rekening|tagihan|invoice|pembayaran|transfer)[ \t]*(?::|=|adalah)?[ \t]*(?:(?:bank[ \t]+\p{L}+|(?!IDR\b|RP\b)(?-i:[A-Z]{2,}))[ \t]*:?[ \t]*)?\K(?:Rp\.?|IDR)?[ \t]*\d(?:[\d., -]*\d)?(?:[ \t]*(?:ribu|rb|juta|jt|miliar))?\b/iu',
            '/\bkontak[ \t]+darurat[ \t]*[:=][ \t]*\K' . $addressValue . $addressEnd . '/iu',
            // NIK, including values with visual separators or labels.
            '/\b\d{4}[ .-]?\d{4}[ .-]?\d{4}[ .-]?\d{4}\b/u',
            // Email addresses.
            '/\b[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}\b/iu',
            // Indonesian mobile or landline numbers, including parenthesized prefixes.
            '/(?<![\d\w])(?:\+?62[ .-]*\(?\d{2,4}\)?|\(?0\d{2,4}\)?)(?:[ .-]?\d){6,10}(?![ .-]?\d)/u',
            // Other explicitly labeled phone numbers.
            '/\b(?:(?:no(?:mor)?\.?[ \t]*)?(?:hp|telepon|telephone|phone|handphone|kontak)(?:[ \t]+darurat)?)[ \t]*[:=][ \t]*\K\+?\d(?:[ .-]*\d){5,14}\b/iu',
        ];

        return trim((string) preg_replace($patterns, '[disamarkan]', $text));
    }
}
