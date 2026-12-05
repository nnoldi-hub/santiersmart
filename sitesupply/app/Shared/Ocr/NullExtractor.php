<?php

namespace App\Shared\Ocr;

/**
 * Fără OCR configurat: poza se atașează, cantitățile se completează manual.
 */
class NullExtractor implements DocumentExtractor
{
    public function extract(string $path, array $context = []): ExtractedDocument
    {
        return new ExtractedDocument(pages: 0, driver: 'none');
    }

    public function name(): string
    {
        return 'Fără OCR';
    }

    public function isEnabled(): bool
    {
        return false;
    }
}
