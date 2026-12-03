<?php

namespace App\Shared\Uploads;

use Illuminate\Http\UploadedFile;

/**
 * Pentru componentele Livewire care primesc fișiere prin <x-file-upload>:
 * proprietatea conține jetonul „ssup:…” (sau o listă de jetoane);
 * resolveUploads('file') îl transformă în UploadedFile pentru validare și salvare.
 * La sfârșitul request-ului, ce a rămas UploadedFile redevine jeton (Livewire nu poate păstra obiectul).
 */
trait ResolvesUploads
{
    /** @var array<string, mixed> */
    private array $uploadTokenBackup = [];

    protected function resolveUploads(string ...$properties): void
    {
        $store = app(UploadStore::class);

        foreach ($properties as $property) {
            $value = $this->{$property};
            $this->uploadTokenBackup[$property] = $value;

            if (UploadStore::isToken($value)) {
                $this->{$property} = $store->resolve($value);
            } elseif (is_array($value)) {
                $this->{$property} = array_values(array_filter(array_map(
                    fn ($v) => UploadStore::isToken($v) ? $store->resolve($v) : $v,
                    $value
                )));
            }
        }
    }

    public function dehydrateResolvesUploads(): void
    {
        foreach ($this->uploadTokenBackup as $property => $original) {
            $value = $this->{$property};
            $isFile = fn ($v) => $v instanceof UploadedFile && ! $v instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

            if ($isFile($value) || (is_array($value) && collect($value)->contains($isFile))) {
                $this->{$property} = $original;
            }
        }

        $this->uploadTokenBackup = [];
    }
}
