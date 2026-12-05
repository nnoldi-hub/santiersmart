<?php

namespace App\Modules\Inbox\Actions;

use RuntimeException;

/**
 * Citire IMAP fără pachete și fără extensia imap: o conexiune SSL simplă
 * (LOGIN, SEARCH UNSEEN, FETCH BODY.PEEK[], STORE \Seen) + parserul MIME propriu.
 */
class ImapMailboxReader implements MailboxReader
{
    /** @var resource|null */
    private $socket = null;

    private int $tag = 0;

    public function __construct(private readonly MimeParser $mime) {}

    public function __destruct()
    {
        if (is_resource($this->socket)) {
            @fwrite($this->socket, 'A'.(++$this->tag)." LOGOUT\r\n");
            @fclose($this->socket);
        }
    }

    private function connect(): void
    {
        if (is_resource($this->socket)) {
            return;
        }

        $c = config('sitesupply.inbox');
        if (! $c['host'] || ! $c['username'] || ! $c['password']) {
            throw new RuntimeException('Lipsesc datele contului de email (SITESUPPLY_INBOX_HOST / _USERNAME / _PASSWORD).');
        }

        $scheme = ($c['encryption'] ?? 'ssl') === 'ssl' ? 'ssl' : 'tcp';
        $socket = @stream_socket_client($scheme.'://'.$c['host'].':'.(int) $c['port'], $errno, $error, 20);
        if (! $socket) {
            throw new RuntimeException("Conectare IMAP eșuată: $error ($errno)");
        }
        stream_set_timeout($socket, 60);
        $this->socket = $socket;
        $this->readLine(); // salutul serverului

        if (($c['encryption'] ?? '') === 'tls') {
            $this->command('STARTTLS');
            stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        }

        $this->command('LOGIN '.$this->quote($c['username']).' '.$this->quote($c['password']));
        $this->command('SELECT '.$this->quote($c['folder'] ?: 'INBOX'));
    }

    public function unread(int $limit = 50): iterable
    {
        $this->connect();
        $uids = [];
        foreach ($this->command('UID SEARCH UNSEEN') as $line) {
            if (str_starts_with($line, '* SEARCH')) {
                $uids = array_filter(array_map('intval', explode(' ', trim(substr($line, 8)))));
            }
        }
        sort($uids);

        foreach (array_slice($uids, 0, $limit) as $uid) {
            $raw = $this->fetch($uid);
            if ($raw === null) {
                continue;
            }
            $mail = $this->mime->parse($raw);
            $h = $mail['headers'];
            [$email, $name] = $this->mime->address($h['from'] ?? '');
            $date = null;
            try {
                $date = isset($h['date']) ? new \DateTimeImmutable(preg_replace('/\s*\(.*\)$/', '', $h['date'])) : null;
            } catch (\Throwable) {
            }

            yield new IncomingMessage(
                id: trim($h['message-id'] ?? '', '<> ') ?: 'uid-'.$uid,
                fromEmail: $email,
                fromName: $name,
                subject: $this->mime->words($h['subject'] ?? ''),
                text: $mail['text'],
                date: $date,
                attachments: $mail['attachments'],
                handle: $uid,
            );
        }
    }

    public function markSeen(IncomingMessage $message): void
    {
        if ($message->handle) {
            $this->command('UID STORE '.(int) $message->handle.' +FLAGS (\Seen)');
        }
    }

    private function fetch(int $uid): ?string
    {
        $tag = 'A'.(++$this->tag);
        $this->write("$tag UID FETCH $uid BODY.PEEK[]");
        $raw = null;

        while (true) {
            $line = $this->readLine();
            if (preg_match('/\{(\d+)\}\r\n$/', $line, $m)) {
                $raw = $this->readBytes((int) $m[1]);

                continue;
            }
            if (str_starts_with($line, $tag.' ')) {
                return str_starts_with($line, $tag.' OK') ? $raw : null;
            }
        }
    }

    /** @return array<int, string> liniile răspunsului */
    private function command(string $command): array
    {
        $tag = 'A'.(++$this->tag);
        $this->write("$tag $command");
        $lines = [];

        while (true) {
            $line = $this->readLine();
            if (preg_match('/\{(\d+)\}\r\n$/', $line, $m)) {
                $this->readBytes((int) $m[1]);
            }
            if (str_starts_with($line, $tag.' ')) {
                if (! str_starts_with($line, $tag.' OK')) {
                    $shown = str_starts_with($command, 'LOGIN') ? 'LOGIN' : $command;
                    throw new RuntimeException("IMAP $shown: ".trim(substr($line, strlen($tag) + 1)));
                }

                return $lines;
            }
            $lines[] = rtrim($line, "\r\n");
        }
    }

    private function write(string $line): void
    {
        fwrite($this->socket, $line."\r\n");
    }

    private function readLine(): string
    {
        $line = fgets($this->socket);
        if ($line === false) {
            throw new RuntimeException('Serverul IMAP a închis conexiunea.');
        }

        return $line;
    }

    private function readBytes(int $length): string
    {
        $data = '';
        while (strlen($data) < $length) {
            $chunk = fread($this->socket, min(65536, $length - strlen($data)));
            if ($chunk === false || $chunk === '') {
                throw new RuntimeException('Citire IMAP întreruptă.');
            }
            $data .= $chunk;
        }

        return $data;
    }

    private function quote(string $value): string
    {
        return '"'.addcslashes($value, '"\\').'"';
    }
}
