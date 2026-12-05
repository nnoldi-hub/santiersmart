<?php

namespace App\Shared\Push;

use Illuminate\Console\Command;

class GenerateKeysCommand extends Command
{
    protected $signature = 'sitesupply:push-chei';

    protected $description = 'Generează cheile VAPID pentru notificările push (o singură dată)';

    public function handle(): int
    {
        if (config('sitesupply.push.public_key')) {
            $this->warn('Cheile există deja în .env. Dacă le schimbi, toți utilizatorii trebuie să reactiveze notificările.');
        }

        $keys = WebPush::generateKeys();
        $this->info('Adaugă în .env (apoi php artisan optimize):');
        $this->line('VAPID_PUBLIC_KEY='.$keys['public']);
        $this->line('VAPID_PRIVATE_KEY='.$keys['private']);

        return self::SUCCESS;
    }
}
