<?php

namespace App\Modules\Inbox\Providers;

use App\Modules\Inbox\Actions\ImapMailboxReader;
use App\Modules\Inbox\Actions\MailboxReader;
use App\Shared\Providers\ModuleServiceProvider;

class InboxServiceProvider extends ModuleServiceProvider
{
    protected array $livewire = [
        'inbox.index' => \App\Modules\Inbox\Livewire\Index::class,
        'inbox.reply-paste' => \App\Modules\Inbox\Livewire\ReplyPaste::class,
        'inbox.reply-review' => \App\Modules\Inbox\Livewire\ReplyReview::class,
    ];

    protected array $commands = [
        \App\Modules\Inbox\Console\FetchInboxCommand::class,
    ];

    protected function moduleName(): string
    {
        return 'inbox';
    }

    protected function modulePath(): string
    {
        return __DIR__.'/..';
    }

    public function register(): void
    {
        parent::register();
        $this->app->bind(MailboxReader::class, ImapMailboxReader::class);
    }
}
