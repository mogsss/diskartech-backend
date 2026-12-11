<?php

namespace App\Services;

use App\Events\NoticeChanged;
use Illuminate\Support\Facades\Log;

class NoticeUpdates
{
    public function publish(string $topic): void
    {
        if (!config('broadcasting.application_updates')) return;
        // Record invalidation before attempting delivery, so reconnect can
        // recover a missed event without blindly reloading an unchanged page.
        try { app(AdminUpdateVersions::class)->changed($topic); }
        catch (\Throwable $error) { Log::warning('Admin update version unavailable.', ['topic' => $topic]); }
        try { event(new NoticeChanged($topic)); }
        catch (\Throwable $error) {
            // Stored announcements and report writes remain usable during a socket outage.
            Log::warning('Notice broadcast unavailable.', ['topic' => $topic, 'exception_type' => get_class($error)]);
        }
    }
}
