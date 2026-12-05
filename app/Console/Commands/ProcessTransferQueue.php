<?php

namespace App\Console\Commands;

use App\Services\Telephony\TransferService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('transfers:process-queue')]
#[Description('Expire stale queued transfers, fail stuck legs and promote the next queued transfer for each free agent.')]
class ProcessTransferQueue extends Command
{
    /**
     * Twilio pushes call status via webhooks, so live statuses need no
     * polling — this command is the safety net, run every minute (see
     * routes/console.php). The live screens also run it, throttled.
     */
    public function handle(TransferService $service): int
    {
        $result = $service->sweep();

        $this->info(sprintf(
            'Queue processed: %d expired, %d promoted, %d agents checked.',
            $result['expired'],
            $result['promoted'],
            $result['agents'],
        ));

        return self::SUCCESS;
    }
}
