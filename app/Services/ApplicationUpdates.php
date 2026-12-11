<?php

namespace App\Services;

use App\Events\ApplicationChanged;
use App\Models\JobApplication;
use Illuminate\Support\Facades\Log;

class ApplicationUpdates
{
    public function publish(JobApplication $application): void
    {
        if (!config('broadcasting.application_updates')) return;
        try {
            $recipients = array_values(array_unique(array_filter([
                (int) $application->job()->value('user_id'),
                (int) $application->student()->value('user_id'),
            ])));
            if ($recipients) {
                try { app(ResourceUpdateVersions::class)->changed('applications', $recipients); }
                catch (\Throwable $error) { Log::warning('Application version unavailable.'); }
            }
            if ($recipients) event(new ApplicationChanged((int) $application->id, (int) $application->job_id, $recipients));
        } catch (\Throwable $error) {
            // A socket outage must not turn a committed hire into an API failure.
            // Clients reconcile on reconnect, foreground, or manual refresh.
            Log::warning('Application realtime delivery failed.', [
                'application_id' => $application->id, 'exception_type' => get_class($error),
            ]);
        }
    }
}
