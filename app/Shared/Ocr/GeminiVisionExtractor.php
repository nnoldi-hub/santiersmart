<?php

namespace App\Shared\Ocr;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Citire avize cu Google Gemini (modelele Flash). */
class GeminiVisionExtractor extends VisionExtractor
{
    public function name(): string
    {
        return 'Gemini ('.$this->model.')';
    }

    protected function driverKey(): string
    {
        return 'gemini';
    }

    protected function request(string $data, string $mime): array
    {
        $response = Http::withHeaders(['x-goog-api-key' => $this->key])
            ->timeout(90)
            ->post('https://generativelanguage.googleapis.com/v1beta/models/'.$this->model.':generateContent', [
                'contents' => [[
                    'role' => 'user',
                    'parts' => [
                        ['inline_data' => ['mime_type' => $mime, 'data' => base64_encode($data)]],
                        ['text' => self::PROMPT],
                    ],
                ]],
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                    'responseSchema' => self::geminiSchema(self::schema()),
                    'temperature' => 0,
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Gemini a refuzat documentul ('.$response->status().'): '.mb_substr((string) $response->json('error.message', $response->body()), 0, 300));
        }

        $text = (string) $response->json('candidates.0.content.parts.0.text', '');
        $decoded = json_decode($text, true);

        if (! is_array($decoded)) {
            throw new RuntimeException('Gemini nu a întors date structurate.');
        }

        return $decoded;
    }

    /** Gemini acceptă un subset de JSON Schema (fără „description” pe rădăcină etc.): păstrăm doar ce trebuie. */
    private static function geminiSchema(array $schema): array
    {
        $out = ['type' => strtoupper($schema['type'])];
        if (isset($schema['properties'])) {
            $out['properties'] = array_map(fn ($p) => self::geminiSchema($p), $schema['properties']);
        }
        if (isset($schema['items'])) {
            $out['items'] = self::geminiSchema($schema['items']);
        }
        if (isset($schema['required'])) {
            $out['required'] = $schema['required'];
        }

        return $out;
    }
}
