<?php

namespace App\Jobs;

use App\Support\Push\WhasendPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Retire tous les navigateurs d'un compte supprimé, pour qu'il ne reçoive plus rien. */
final class ForgetPushSubscriptions implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    public function __construct(public readonly int $userId)
    {
        $this->onQueue('push');
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(WhasendPush $push): void
    {
        if ($push->enabled()) {
            $response = $push->forgetUser($this->userId);
            if ($response->status() !== 404) {
                $response->throw();
            }
        }
    }
}
