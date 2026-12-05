<?php

namespace App\Modules\Inbox\Actions;

interface MailboxReader
{
    /** Emailurile necitite (cele mai vechi primele). @return iterable<IncomingMessage> */
    public function unread(int $limit = 50): iterable;

    /** Marchează emailul ca citit (să nu mai fie preluat). */
    public function markSeen(IncomingMessage $message): void;
}
