<?php

namespace App\Modules\Invoices\Actions;

use App\Models\User;
use App\Modules\Invoices\Ubl\UblInvoiceParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Procesează fișierele încărcate: XML-uri e-Factura sau arhivele ZIP descărcate din SPV
 * (care conțin factura XML + semnătura, ignorată).
 */
class UploadInvoiceFiles
{
    public function __construct(
        private readonly UblInvoiceParser $parser,
        private readonly ImportInvoice $import,
    ) {}

    /**
     * @param  array<int, UploadedFile>  $files
     * @return array<int, array{file: string, ok: bool, message: string, invoice_id?: int}>
     */
    public function handle(array $files, User $user): array
    {
        $results = [];

        foreach ($files as $file) {
            $name = $file->getClientOriginalName();
            $extension = strtolower($file->getClientOriginalExtension());

            if ($extension === 'zip') {
                foreach ($this->xmlFromZip($file->getRealPath()) as $entry => $xml) {
                    $results[] = $this->importXml($xml, $name.' / '.$entry, $user);
                }

                continue;
            }

            $results[] = $this->importXml((string) file_get_contents($file->getRealPath()), $name, $user);
        }

        return $results;
    }

    /**
     * @return array{file: string, ok: bool, message: string, invoice_id?: int}
     */
    private function importXml(string $xml, string $name, User $user): array
    {
        try {
            $data = $this->parser->parse($xml);
        } catch (\InvalidArgumentException $e) {
            return ['file' => $name, 'ok' => false, 'message' => $e->getMessage()];
        }

        $path = 'invoices/'.$user->tenant_id.'/'.now()->format('Y/m').'/'.Str::uuid().'.xml';
        Storage::disk('local')->put($path, $xml);

        [$invoice, $existed] = $this->import->handle($data, [
            'file_path' => $path,
            'file_name' => $name,
            'uploaded_by' => $user->id,
        ]);

        return [
            'file' => $name,
            'ok' => true,
            'invoice_id' => $invoice->id,
            'message' => ($existed ? 'Actualizată: ' : '').'factura '.$invoice->number.' · '.($invoice->supplier_name ?? 'furnizor necunoscut')
                .($invoice->issues_count ? ' · '.$invoice->issues_count.' diferențe' : ' · corespunde'),
        ];
    }

    /** @return array<string, string> [nume fișier în arhivă => conținut XML] */
    private function xmlFromZip(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return [];
        }

        $xmls = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string) $zip->getNameIndex($i);
            $base = strtolower(basename($entry));

            if (str_ends_with($base, '.xml') && ! str_starts_with($base, 'semnatura')) {
                $xmls[$entry] = (string) $zip->getFromIndex($i);
            }
        }
        $zip->close();

        return $xmls;
    }
}
