<?php
namespace App\Services;

use App\Events\ResourceChanged;
use Illuminate\Support\Facades\Log;

class ResourceUpdates
{
    public function publish(string $topic, array $recipients = [], bool $jobFeed = false): void
    {
        if (!config('broadcasting.application_updates')) return;
        $recipients = array_values(array_unique(array_filter(array_map('intval', $recipients), fn ($id) => $id > 0)));
        if (!$recipients && !$jobFeed) return;
        try { app(ResourceUpdateVersions::class)->changed($topic, $recipients, $jobFeed); }
        catch (\Throwable $error) { Log::warning('Resource version unavailable.', ['topic' => $topic]); }
        try { event(new ResourceChanged($topic, $recipients, $jobFeed)); }
        catch (\Throwable $error) { Log::warning('Resource realtime delivery failed.', ['topic' => $topic, 'exception_type' => get_class($error)]); }
    }
}
