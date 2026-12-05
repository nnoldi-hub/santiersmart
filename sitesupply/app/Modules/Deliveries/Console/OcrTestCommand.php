<?php

namespace App\Modules\Deliveries\Console;

use App\Shared\Ocr\DocumentExtractor;
use Illuminate\Console\Command;

/**
 * Verifică din terminal serviciul de citire a avizelor:  php artisan sitesupply:ocr-test cale/aviz.jpg
 */
class OcrTestCommand extends Command
{
    protected $signature = 'sitesupply:ocr-test {fisier=ultima : Poza / PDF-ul unui aviz, sau „ultima” = ultima poză încărcată în aplicație}';

    protected $description = 'Citește un aviz cu serviciul configurat (Claude / Gemini / Azure) și afișează rezultatul';

    public function handle(DocumentExtractor $extractor): int
    {
        $file = (string) $this->argument('fisier');

        if ($file === 'ultima') {
            $path = \App\Modules\Deliveries\Models\DeliveryDraft::withoutGlobalScopes()->latest('id')->value('file_path');
            if (! $path) {
                $this->error('Nu există încă nicio poză de aviz încărcată. Fă o „Recepție din poză” în aplicație sau dă calea unui fișier.');

                return self::FAILURE;
            }
            $file = \Illuminate\Support\Facades\Storage::disk('local')->path($path);
        }

        if (! is_file($file)) {
            $this->error("Nu găsesc fișierul: {$file}");

            return self::FAILURE;
        }

        if (! $extractor->isEnabled()) {
            $this->error('Citirea automată nu e configurată. În .env: SITESUPPLY_OCR_DRIVER=claude și ANTHROPIC_API_KEY=..., apoi php artisan optimize.');

            return self::FAILURE;
        }

        $this->info('Citesc cu '.$extractor->name().' …');
        $started = microtime(true);

        try {
            $doc = $extractor->extract($file);
        } catch (\Throwable $e) {
            $this->error('Eroare: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->line(sprintf('Furnizor: %s (CUI %s) · Aviz nr. %s din %s · %.1f secunde',
            $doc->supplierName ?? '—', $doc->supplierTaxId ?? '—', $doc->number ?? '—', $doc->date ?? '—', microtime(true) - $started));

        $this->table(['Cod', 'Denumire', 'Cantitate', 'UM', 'Siguranță'], array_map(fn ($i) => [
            $i['code'] ?? '', mb_strimwidth((string) $i['description'], 0, 60, '…'), $i['quantity'] ?? '?', $i['unit'] ?? '', round(($i['confidence'] ?? 0) * 100).'%',
        ], $doc->items));

        $this->info(count($doc->items).' rânduri citite. Rândurile sub 80% apar marcate pentru verificare în aplicație.');

        return self::SUCCESS;
    }
}
