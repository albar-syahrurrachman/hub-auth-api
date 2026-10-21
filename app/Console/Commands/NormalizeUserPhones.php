<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class NormalizeUserPhones extends Command
{
    protected $signature = 'users:normalize-phones';

    protected $description = 'Normalize all stored user phone numbers to the 62 format';

    public function handle(): int
    {
        $updated = 0;

        User::whereNotNull('phone')
            ->where('phone', 'not like', '62%')
            ->chunkById(100, function ($users) use (&$updated): void {
                foreach ($users as $user) {
                    $normalizedPhone = User::normalizePhone($user->phone);

                    if ($normalizedPhone === $user->phone) {
                        continue;
                    }

                    $user->update(['phone' => $normalizedPhone]);
                    $updated++;
                }
            });

        $this->info("Updated {$updated} user phone number(s).");

        return self::SUCCESS;
    }
}