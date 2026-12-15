<?php

namespace App\Console\Commands;

use App\Services\SubscriptionService;
use Illuminate\Console\Command;

class CheckSubscriptions extends Command
{
    protected $signature = 'subscriptions:check';

    protected $description = 'Doctor subscriptions check karo: 3 din pehle reminder, expiry par admin notification, grace ke baad account lock.';

    public function handle(SubscriptionService $subscriptions): int
    {
        $result = $subscriptions->check();
        $this->info(sprintf(
            'Subscriptions checked. Reminders: %d, expired: %d, locked: %d.',
            $result['reminders'], $result['expired'], $result['locked']
        ));

        return self::SUCCESS;
    }
}
