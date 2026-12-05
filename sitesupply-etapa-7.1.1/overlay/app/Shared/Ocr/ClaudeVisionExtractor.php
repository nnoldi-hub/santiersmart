<?php

namespace App\Shared\Ocr;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Citire avize cu Claude (Anthropic API), implicit modelul Haiku – cel mai ieftin. */
class ClaudeVisionExtractor extends VisionExtractor
{
    public function name(): string
    {
        return 'Claude ('.$this->model.')';
    }

    protected function driverKey(): string
    {
        return 'claude';
    }

    protected function request(string $data, string $mime): array
    {
        $block = $mime === 'application/pdf'
            ? ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode($data)]]
            : ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => base64_encode($data)]];

        $response = Http::withHeaders([
            'x-api-key' => $this->key,
            'anthropic-version' => '2023-06-01',
        ])->timeout(90)->post('https://api.anthropic.com/v1/messages', [
            'model' => $this->model,
            'max_tokens' => 4096,
            'tools' => [[
                'name' => 'aviz',
                'description' => 'Datele citite de pe aviz',
                'input_schema' => self::schema(),
            ]],
            'tool_choice' => ['type' => 'tool', 'name' => 'aviz'],
            'messages' => [[
                'role' => 'user',
                'content' => [$block, ['type' => 'text', 'text' => self::PROMPT]],
            ]],
        ]);

        if ($response->failed()) {
            throw new RuntimeException('Claude a refuzat documentul ('.$response->status().'): '.mb_substr((string) $response->json('error.message', $response->body()), 0, 300));
        }

        foreach ((array) $response->json('content', []) as $part) {
            if (($part['type'] ?? '') === 'tool_use') {
                return (array) ($part['input'] ?? []);
            }
        }

        throw new RuntimeException('Claude nu a întors date structurate.');
    }
}
