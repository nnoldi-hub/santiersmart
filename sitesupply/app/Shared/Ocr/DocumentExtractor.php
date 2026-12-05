<?php

namespace App\Shared\Ocr;

/**
 * Orice serviciu OCR (Azure, Google, Tesseract, demo) implementează această interfață.
 * Restul aplicației nu știe care e folosit – se alege din config/sitesupply.php (ocr.driver).
 *
 * $context poate conține site_id / supplier_id (folosit de extractorul demo).
 */
interface DocumentExtractor
{
    public function extract(string $path, array $context = []): ExtractedDocument;

    /** Numele afișat (ex. „Azure Document Intelligence”). */
    public function name(): string;

    /** Dacă extrage efectiv date (false pentru „none”). */
    public function isEnabled(): bool;
}
