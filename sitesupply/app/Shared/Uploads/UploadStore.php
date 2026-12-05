<?php

namespace App\Shared\Uploads;

use App\Shared\Tenancy\CurrentTenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Încărcare de fișiere proprie (fără mecanismul de upload temporar al Livewire, care pe unele
 * hostinguri se blochează): fișierul se trimite la /fisiere/incarca, se păstrează temporar,
 * iar componenta primește un jeton „ssup:…” pe care îl transformă înapoi în UploadedFile.
 */
class UploadStore
{
    public const PREFIX = 'ssup:';

    private const SESSION_KEY = 'ss_uploads';

    private const DISK = 'local';

    /** Tipuri permise pentru fiecare formular. */
    public const KINDS = [
        'excel' => ['xlsx', 'xls', 'csv'],
        'invoice' => ['xml', 'zip'],
        'document' => ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif', 'pdf'],
    ];

    public function put(UploadedFile $file): string
    {
        $this->cleanup();

        $extension = strtolower($file->getClientOriginalExtension() ?: 'bin');
        $path = $file->storeAs($this->directory(), Str::uuid().'.'.$extension, self::DISK);
        $token = Str::random(40);

        session()->put(self::SESSION_KEY.'.'.$token, [
            'path' => $path,
            'name' => $file->getClientOriginalName(),
            'mime' => $file->getClientMimeType(),
        ]);

        return self::PREFIX.$token;
    }

    /** Un fișier deja pe server (ex. primit pe email) → jeton, ca și cum ar fi fost încărcat. */
    public function putPath(string $diskPath, string $originalName): string
    {
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION) ?: 'bin');
        $path = $this->directory().'/'.Str::uuid().'.'.$extension;
        Storage::disk(self::DISK)->copy($diskPath, $path);
        $token = Str::random(40);

        session()->put(self::SESSION_KEY.'.'.$token, ['path' => $path, 'name' => $originalName, 'mime' => null]);

        return self::PREFIX.$token;
    }

    public static function isToken(mixed $value): bool
    {
        return is_string($value) && str_starts_with($value, self::PREFIX);
    }

    /** Jeton → fișier (sau null dacă a expirat / nu aparține acestei sesiuni). */
    public function resolve(string $token): ?UploadedFile
    {
        $data = session()->get(self::SESSION_KEY.'.'.substr($token, strlen(self::PREFIX)));

        if (! is_array($data) || ! Storage::disk(self::DISK)->exists($data['path'])) {
            return null;
        }

        // test = true: fișierul nu vine din $_FILES în acest request, dar e valid
        return new UploadedFile(Storage::disk(self::DISK)->path($data['path']), $data['name'], $data['mime'] ?? null, null, true);
    }

    private function directory(): string
    {
        return 'uploads/tmp/'.(app(CurrentTenant::class)->id() ?? 0);
    }

    /** Șterge, din când în când, fișierele temporare mai vechi de o zi. */
    private function cleanup(): void
    {
        if (random_int(1, 20) !== 1) {
            return;
        }

        $disk = Storage::disk(self::DISK);
        foreach ($disk->allFiles('uploads/tmp') as $file) {
            if ($disk->lastModified($file) < now()->subDay()->getTimestamp()) {
                $disk->delete($file);
            }
        }
    }
}
