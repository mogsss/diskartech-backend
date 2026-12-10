<?php

namespace App\Services;

use App\Events\NoticeChanged;
use Illuminate\Support\Facades\Log;

class NoticeUpdates
{
    public function publish(string $topic): void
    {
        if (!config('broadcasting.application_updates')) return;
        try { event(new NoticeChanged($topic)); }
        catch (\Throwable $error) {
            // Stored announcements and report writes remain usable during a socket outage.
            Log::warning('Notice broadcast unavailable.', ['topic' => $topic, 'exception_type' => get_class($error)]);
        }
    }
}
