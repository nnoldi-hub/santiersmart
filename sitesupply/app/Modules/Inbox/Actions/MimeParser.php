<?php

namespace App\Modules\Inbox\Actions;

/** Parser MIME minimal: antete, text și atașamente dintr-un email brut (RFC 822/2045). */
class MimeParser
{
    /**
     * @return array{headers: array<string, string>, text: string, attachments: array<int, array{name: string, content: string, mime: ?string}>}
     */
    public function parse(string $raw): array
    {
        [$headers, $body] = $this->split($raw);
        $result = ['headers' => $headers, 'text' => '', 'attachments' => []];
        $this->walk($headers, $body, $result);

        return $result;
    }

    /** @return array{0: array<string, string>, 1: string} */
    private function split(string $raw): array
    {
        $raw = str_replace("\r\n", "\n", $raw);
        $pos = strpos($raw, "\n\n");
        $head = $pos === false ? $raw : substr($raw, 0, $pos);
        $body = $pos === false ? '' : substr($raw, $pos + 2);

        $headers = [];
        $head = preg_replace("/\n[ \t]+/", ' ', $head);
        foreach (explode("\n", (string) $head) as $line) {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $name = strtolower(trim($name));
                $headers[$name] ??= trim($value);
            }
        }

        return [$headers, $body];
    }

    /** @param array<string, mixed> $result */
    private function walk(array $headers, string $body, array &$result, int $depth = 0): void
    {
        $type = strtolower($this->value($headers['content-type'] ?? 'text/plain'));

        if (str_starts_with($type, 'multipart/') && $depth < 10) {
            $boundary = $this->param($headers['content-type'] ?? '', 'boundary');
            if ($boundary === null) {
                return;
            }
            $parts = preg_split('/^--'.preg_quote($boundary, '/').'(?:--)?[ \t]*$/m', $body) ?: [];
            array_shift($parts); // preambulul
            foreach ($parts as $part) {
                $part = ltrim($part, "\n");
                if (trim($part) === '') {
                    continue;
                }
                [$h, $b] = $this->split($part);
                $this->walk($h, $b, $result, $depth + 1);
            }

            return;
        }

        $content = $this->decode($body, strtolower(trim($headers['content-transfer-encoding'] ?? '')));
        $disposition = $headers['content-disposition'] ?? '';
        $name = $this->param($disposition, 'filename') ?? $this->param($headers['content-type'] ?? '', 'name');

        if ($name !== null || str_starts_with(strtolower($disposition), 'attachment')) {
            $result['attachments'][] = [
                'name' => $name ?: 'atasament-'.(count($result['attachments']) + 1),
                'content' => $content,
                'mime' => $type ?: null,
            ];
        } elseif ($type === 'text/plain' && $result['text'] === '') {
            $charset = $this->param($headers['content-type'] ?? '', 'charset');
            $result['text'] = $charset && strtolower($charset) !== 'utf-8' ? (string) @mb_convert_encoding($content, 'UTF-8', $charset) : $content;
        }
    }

    private function decode(string $body, string $encoding): string
    {
        return match ($encoding) {
            'base64' => (string) base64_decode(preg_replace('/\s+/', '', $body) ?? ''),
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };
    }

    private function value(string $header): string
    {
        return trim(explode(';', $header, 2)[0]);
    }

    /** Parametru dintr-un antet (inclusiv forma RFC 2231 name*=utf-8''... și cuvinte codate =?utf-8?...?=). */
    public function param(string $header, string $name): ?string
    {
        // RFC 2231, eventual pe bucăți: filename*0*=, filename*1*=
        if (preg_match_all('/'.$name.'\*(\d*)\*?=\s*("?)([^";]*)\2/i', $header, $m, PREG_SET_ORDER)) {
            $joined = implode('', array_map(fn ($x) => $x[3], $m));
            if (preg_match("/^([^']*)'[^']*'(.*)$/", $joined, $enc)) {
                $value = rawurldecode($enc[2]);
                $charset = $enc[1] ?: 'UTF-8';

                return strtolower($charset) === 'utf-8' ? $value : (string) @mb_convert_encoding($value, 'UTF-8', $charset);
            }

            return rawurldecode($joined);
        }

        if (preg_match('/(?:^|;)\s*'.$name.'\s*=\s*(?:"((?:[^"\\\\]|\\\\.)*)"|([^;\s]+))/i', $header, $m)) {
            return $this->words(stripslashes($m[1] !== '' ? $m[1] : ($m[2] ?? '')));
        }

        return null;
    }

    /** Decodează =?charset?B/Q?...?= din antete (subiect, nume). */
    public function words(string $value): string
    {
        if (! str_contains($value, '=?')) {
            return $value;
        }
        $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');

        return $decoded !== false ? $decoded : (string) mb_decode_mimeheader($value);
    }

    /** @return array{0: ?string, 1: ?string} [email, nume] */
    public function address(string $header): array
    {
        $header = $this->words($header);
        if (preg_match('/^\s*"?([^"<]*?)"?\s*<([^>]+)>/', $header, $m)) {
            return [strtolower(trim($m[2])), trim($m[1]) ?: null];
        }
        if (preg_match('/[\w.+\-]+@[\w\-.]+/', $header, $m)) {
            return [strtolower($m[0]), null];
        }

        return [null, null];
    }
}
