<?php

namespace Tests\Feature;

use App\Shared\Ocr\ClaudeVisionExtractor;
use App\Shared\Ocr\GeminiVisionExtractor;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VisionOcrTest extends TestCase
{
    private function photo(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'aviz').'.jpg';
        $image = imagecreatetruecolor(2400, 1800);   // > 2000 px → se micșorează înainte de trimitere
        imagejpeg($image, $path, 80);

        return $path;
    }

    private function answer(): array
    {
        return [
            'supplier_name' => 'DEDEMAN SRL', 'supplier_tax_id' => 'RO 2816464', 'number' => '9710227', 'date' => '2026-12-02',
            'items' => [
                ['code' => '1075208', 'description' => 'SET 10 LAME CUTTER', 'quantity' => 20, 'unit' => 'SET', 'confidence' => 0.95],
                ['code' => '7034137', 'description' => 'FOLIE POLIETILENA', 'quantity' => 0, 'unit' => 'KG', 'note' => 'LIPSĂ', 'confidence' => 0.9],
                ['code' => '6025878', 'description' => 'POLISTIREN EPS80', 'quantity' => 55, 'unit' => 'M2', 'note' => 'corectat de mână: 55 în loc de 96'],
            ],
        ];
    }

    public function test_claude_reads_delivery_note_with_handwritten_corrections(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [['type' => 'tool_use', 'name' => 'aviz', 'input' => $this->answer()]],
        ])]);

        $doc = (new ClaudeVisionExtractor('test-key', 'claude-haiku-5-5'))->extract($this->photo());

        $this->assertSame('2816464', $doc->supplierTaxId);
        $this->assertSame('9710227', $doc->number);
        $this->assertSame('2026-12-02', $doc->date);
        $this->assertCount(3, $doc->items);
        $this->assertSame(0.0, $doc->items[1]['quantity']);
        $this->assertStringContainsString('LIPSĂ', $doc->items[1]['description']);
        $this->assertLessThanOrEqual(0.6, $doc->items[2]['confidence']);     // corectură de mână → de verificat
        $this->assertSame(0.95, $doc->items[0]['confidence']);

        Http::assertSent(function ($request) {
            $image = $request['messages'][0]['content'][0];

            return $request->hasHeader('x-api-key', 'test-key')
                && $image['type'] === 'image' && $image['source']['media_type'] === 'image/jpeg'
                && $request['tool_choice']['name'] === 'aviz';
        });
    }

    public function test_gemini_reads_delivery_note(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode($this->answer())]]]]],
        ])]);

        $doc = (new GeminiVisionExtractor('g-key', 'gemini-3.6-flash'))->extract($this->photo());

        $this->assertSame('gemini', $doc->driver);
        $this->assertSame(55.0, $doc->items[2]['quantity']);
    }

    public function test_errors_are_reported_clearly(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['message' => 'invalid x-api-key']], 401)]);

        $this->expectExceptionMessage('invalid x-api-key');
        (new ClaudeVisionExtractor('wrong', 'claude-haiku-5-5'))->extract($this->photo());
    }
}
