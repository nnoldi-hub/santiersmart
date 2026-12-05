<?php

namespace App\Modules\Inbox\Actions;

/** Un email citit din căsuță (independent de librăria IMAP). */
final class IncomingMessage
{
    /**
     * @param  array<int, array{name: string, content: string, mime: ?string}>  $attachments
     */
    public function __construct(
        public readonly string $id,
        public readonly ?string $fromEmail,
        public readonly ?string $fromName,
        public readonly string $subject,
        public readonly string $text,
        public readonly ?\DateTimeInterface $date,
        public readonly array $attachments,
        public readonly mixed $handle = null,
    ) {}
}
