<?php

namespace App\Shared\Uploads;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UploadController
{
    public function __invoke(Request $request, UploadStore $store): JsonResponse
    {
        $kind = (string) $request->input('kind', 'document');
        $allowed = UploadStore::KINDS[$kind] ?? UploadStore::KINDS['document'];

        $request->validate([
            'kind' => ['nullable', Rule::in(array_keys(UploadStore::KINDS))],
            'file' => ['required', 'file', 'max:20480', 'extensions:'.implode(',', $allowed)],
        ], [
            'file.required' => 'Alege un fișier.',
            'file.max' => 'Fișierul e prea mare (maxim 20 MB).',
            'file.extensions' => 'Tip de fișier neacceptat aici. Se acceptă: '.implode(', ', $allowed).'.',
            'file.uploaded' => 'Fișierul nu a putut fi încărcat (prea mare pentru server?).',
        ]);

        $file = $request->file('file');

        return response()->json([
            'token' => $store->put($file),
            'name' => $file->getClientOriginalName(),
            'size' => $file->getSize(),
        ]);
    }
}
